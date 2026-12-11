<?php

namespace App\Services\Procurement\Import;

use App\Models\AuditLog;
use App\Models\HargaSupplierHistory;
use App\Models\Pemasok;
use App\Models\Perusahaan;
use App\Models\Produk;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;

/**
 * Import spreadsheet: baca → petakan kolom → analisis (preview) → proses baris terpilih.
 * Analisis tidak pernah menulis; proses selalu menganalisis ulang dari berkas, bukan dari data kiriman klien.
 */
class ImportService
{
    public const MAKS_BARIS = 5000;

    public const JENIS = [
        'supplier' => 'Master Supplier',
        'riwayat' => 'Riwayat Pembelian (harga awal)',
    ];

    /** field => [label, wajib, sinonim header (sudah dinormalisasi: huruf kecil tanpa simbol)] */
    public const FIELD = [
        'supplier' => [
            'nama' => ['Nama supplier', true, ['nama', 'namasupplier', 'supplier', 'namapemasok', 'pemasok', 'vendor', 'namavendor', 'toko']],
            'tipe' => ['Tipe (Supplier Tetap/Toko Lokal/Marketplace)', false, ['tipe', 'jenis', 'tipevendor']],
            'kontak' => ['Nama kontak', false, ['kontak', 'namakontak', 'pic', 'cp']],
            'telepon' => ['Telepon', false, ['telepon', 'telp', 'notelp', 'nohp', 'hp', 'phone']],
            'whatsapp' => ['WhatsApp', false, ['whatsapp', 'wa', 'nowa']],
            'email' => ['Email', false, ['email', 'surel']],
            'alamat' => ['Alamat', false, ['alamat', 'address']],
            'npwp' => ['NPWP', false, ['npwp']],
            'top' => ['Term of payment', false, ['top', 'termofpayment', 'termin', 'pembayaran']],
        ],
        'riwayat' => [
            'tanggal' => ['Tanggal', true, ['tanggal', 'tgl', 'date', 'tanggalpembelian', 'tglbeli', 'tglpo']],
            'supplier' => ['Supplier', true, ['supplier', 'namasupplier', 'pemasok', 'vendor', 'toko']],
            'barang' => ['Kode / nama barang', true, ['kodebarang', 'kode', 'sku', 'barang', 'namabarang', 'item', 'namaitem', 'produk']],
            'qty' => ['Qty', true, ['qty', 'jumlah', 'kuantitas', 'jml']],
            'satuan' => ['Satuan', false, ['satuan', 'unit', 'uom']],
            'harga' => ['Harga satuan', true, ['harga', 'hargasatuan', 'hargabeli', 'price', 'hargaunit']],
            'nomor_po' => ['No. PO / nota', false, ['nopo', 'nomorpo', 'po', 'nonota', 'nota', 'noinvoice', 'invoice', 'nomor']],
            'badan_usaha' => ['Badan usaha (kode)', false, ['badanusaha', 'bu', 'entitas', 'perusahaan', 'kodebu']],
        ],
    ];

    public function __construct(private TanggalParser $tanggal)
    {
    }

    // ───────────────────────── Baca berkas ─────────────────────────

    /** @return array{sheets: string[], header: string[], rows: array<int,array>} rows: nomor baris Excel => sel */
    public function baca(string $path, int $sheet = 0): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false);
        $wb = $reader->load($path);
        $sheets = $wb->getSheetNames();
        $ws = $wb->getSheet(min(max($sheet, 0), count($sheets) - 1));

        $maxKol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($ws->getHighestDataColumn());
        $maxBaris = min($ws->getHighestDataRow(), self::MAKS_BARIS + 20);

        $semua = [];
        for ($r = 1; $r <= $maxBaris; $r++) {
            $baris = [];
            $isi = false;
            for ($c = 1; $c <= $maxKol; $c++) {
                $sel = $ws->getCell([$c, $r]);
                $v = $sel->getValue();
                if ($sel->getDataType() === 'f') {
                    $v = $sel->getCalculatedValue();
                }
                if (is_numeric($v) && XlsDate::isDateTime($sel)) {
                    $v = XlsDate::excelToDateTimeObject((float) $v);
                }
                if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $v = $v->getPlainText();
                }
                $baris[] = is_string($v) ? trim($v) : $v;
                $isi = $isi || ($v !== null && $v !== '');
            }
            if ($isi) {
                $semua[$r] = $baris;
            }
        }
        $wb->disconnectWorksheets();

        $header = [];
        $rows = $semua;
        if ($semua) {
            $kunci = array_key_first($semua);
            $header = array_map(fn ($h) => trim((string) $h), $semua[$kunci]);
            unset($rows[$kunci]);
        }

        return ['sheets' => $sheets, 'header' => $header, 'rows' => array_slice($rows, 0, self::MAKS_BARIS, true)];
    }

    public static function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    }

    /** Kunci pencocokan nama supplier: tanpa simbol, awalan badan usaha dibuang, huruf ganda dilebur ("Shoopee" = "Shopee"). */
    public static function kunciNama(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/^(pt|cv|ud|tk|toko)[\.\s]+/u', '', $s);
        $s = preg_replace('/[^a-z0-9]/', '', $s);

        return preg_replace('/(.)\1+/', '$1', $s);
    }

    /** @return array<string,?int> field => indeks kolom */
    public function tebakPemetaan(string $jenis, array $header): array
    {
        $norm = array_map(fn ($h) => self::norm((string) $h), $header);
        $peta = [];
        foreach (self::FIELD[$jenis] as $field => [, , $sinonim]) {
            $peta[$field] = null;
            foreach ($sinonim as $s) {
                $i = array_search($s, $norm, true);
                if ($i !== false) {
                    $peta[$field] = $i;
                    break;
                }
            }
        }

        return $peta;
    }

    // ───────────────────────── Analisis ─────────────────────────

    /**
     * @param array<int,array> $rows
     * @param array<string,?int> $peta
     * @param array{tahun?:int, perusahaan_id?:?int} $opsi
     * @return array<int,array{baris:int,data:array,status:string,pesan:array,pilih:bool,bisa:bool}>
     *   status: ok | peringatan | duplikat | error
     */
    public function analisis(string $jenis, array $rows, array $peta, array $opsi = []): array
    {
        return $jenis === 'supplier' ? $this->analisisSupplier($rows, $peta) : $this->analisisRiwayat($rows, $peta, $opsi);
    }

    private function sel(array $baris, array $peta, string $field): mixed
    {
        $i = $peta[$field] ?? null;

        return $i === null || $i === '' ? null : ($baris[(int) $i] ?? null);
    }

    private function teks(array $baris, array $peta, string $field): string
    {
        $v = $this->sel($baris, $peta, $field);

        return $v instanceof \DateTimeInterface ? $v->format('d/m/Y') : trim((string) $v);
    }

    private function angka(mixed $v): ?float
    {
        if (is_numeric($v)) {
            return (float) $v;
        }
        $t = trim(preg_replace('/(rp\.?|idr|\s)/i', '', (string) $v));
        if ($t === '') {
            return null;
        }
        // 1.250.000,50 (id) atau 1,250,000.50 (en)
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $t)) {
            return (float) str_replace(',', '.', str_replace('.', '', $t));
        }
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $t)) {
            return (float) str_replace(',', '', $t);
        }
        $t = str_replace(',', '.', $t);

        return is_numeric($t) ? (float) $t : null;
    }

    private function hasil(int $baris, array $data, string $status, array $pesan, bool $pilih): array
    {
        return ['baris' => $baris, 'data' => $data, 'status' => $status, 'pesan' => $pesan, 'pilih' => $pilih, 'bisa' => in_array($status, ['ok', 'peringatan'], true)];
    }

    /** Cari pemasok yang sama/mirip. @return array{0:?Pemasok,1:string} [pemasok, 'sama'|'mirip'|''] */
    private function cariPemasok(string $nama, array $indeks): array
    {
        $k = self::kunciNama($nama);
        if ($k === '') {
            return [null, ''];
        }
        if (isset($indeks[$k])) {
            return [$indeks[$k], 'sama'];
        }
        foreach ($indeks as $kk => $p) {
            if (strlen($k) >= 5 && strlen($kk) >= 5) {
                similar_text($k, $kk, $persen);
                if ($persen >= 85 || levenshtein($k, $kk) <= 1) {
                    return [$p, 'mirip'];
                }
            }
        }

        return [null, ''];
    }

    private function indeksPemasok(): array
    {
        $idx = [];
        foreach (Pemasok::query()->get(['id', 'kode', 'nama']) as $p) {
            $idx[self::kunciNama($p->nama)] ??= $p;
        }

        return $idx;
    }

    private function analisisSupplier(array $rows, array $peta): array
    {
        $indeks = $this->indeksPemasok();
        $dalamBerkas = [];
        $out = [];

        foreach ($rows as $no => $baris) {
            $nama = $this->teks($baris, $peta, 'nama');
            $data = [
                'nama' => $nama, 'tipe' => $this->teks($baris, $peta, 'tipe'), 'kontak' => $this->teks($baris, $peta, 'kontak'),
                'telepon' => $this->teks($baris, $peta, 'telepon'), 'whatsapp' => $this->teks($baris, $peta, 'whatsapp'), 'email' => $this->teks($baris, $peta, 'email'),
                'alamat' => $this->teks($baris, $peta, 'alamat'), 'npwp' => $this->teks($baris, $peta, 'npwp'), 'top' => $this->teks($baris, $peta, 'top'),
            ];
            if ($nama === '') {
                $out[$no] = $this->hasil($no, $data, 'error', ['Nama supplier kosong.'], false);
                continue;
            }
            if (mb_strlen($nama) > 150) {
                $out[$no] = $this->hasil($no, $data, 'error', ['Nama terlalu panjang (maks 150).'], false);
                continue;
            }
            $k = self::kunciNama($nama);
            if (isset($dalamBerkas[$k])) {
                $out[$no] = $this->hasil($no, $data, 'duplikat', ["Sama/mirip dengan baris {$dalamBerkas[$k]} di berkas ini."], false);
                continue;
            }
            [$ada, $jenis] = $this->cariPemasok($nama, $indeks);
            if ($ada && $jenis === 'sama') {
                $out[$no] = $this->hasil($no, $data, 'duplikat', ["Sudah ada: {$ada->nama} ({$ada->kode})."], false);
            } elseif ($ada) {
                $out[$no] = $this->hasil($no, $data, 'peringatan', ["Mirip dengan \"{$ada->nama}\" ({$ada->kode}). Centang hanya bila benar-benar supplier berbeda."], false);
            } else {
                $out[$no] = $this->hasil($no, $data, 'ok', [], true);
            }
            $dalamBerkas[$k] = $no;
        }

        return $out;
    }

    private function analisisRiwayat(array $rows, array $peta, array $opsi): array
    {
        $tahun = (int) ($opsi['tahun'] ?? now()->year);
        $indeksPemasok = $this->indeksPemasok();
        $produkKode = [];
        $produkNama = [];
        foreach (Produk::query()->get(['id', 'kode', 'nama']) as $p) {
            $produkKode[mb_strtolower($p->kode)] = $p;
            $produkNama[self::norm($p->nama)] ??= $p;
        }
        $perusahaan = [];
        foreach (Perusahaan::query()->get(['id', 'kode', 'nama']) as $bu) {
            $perusahaan[self::norm($bu->kode)] = $bu;
            $perusahaan[self::norm($bu->nama)] = $bu;
        }
        $buDefault = !empty($opsi['perusahaan_id']) ? Perusahaan::query()->find($opsi['perusahaan_id']) : null;

        $out = [];
        $kandidat = [];
        $supplierBaru = [];
        foreach ($rows as $no => $baris) {
            $pesan = [];
            $status = 'ok';
            $ubah = function (string $s) use (&$status) {
                $urut = ['ok' => 0, 'peringatan' => 1, 'duplikat' => 2, 'error' => 3];
                if ($urut[$s] > $urut[$status]) {
                    $status = $s;
                }
            };

            $tglMentah = $this->sel($baris, $peta, 'tanggal');
            $p = $this->tanggal->parse($tglMentah, $tahun);
            if (!$p['tanggal']) {
                $pesan[] = $p['catatan'];
                $ubah('error');
            } elseif ($p['ambigu']) {
                $pesan[] = $p['catatan'];
                $ubah('peringatan');
            } elseif ($p['catatan'] && !str_starts_with($p['catatan'], 'Serial')) {
                $pesan[] = $p['catatan'];
                $ubah('peringatan');
            }

            $namaSup = $this->teks($baris, $peta, 'supplier');
            $pemasok = null;
            $namaPemasokBaru = null;
            if ($namaSup === '') {
                $pesan[] = 'Supplier kosong.';
                $ubah('error');
            } else {
                [$pemasok, $jenis] = $this->cariPemasok($namaSup, $indeksPemasok);
                if ($pemasok && $jenis === 'mirip') {
                    $pesan[] = "Supplier \"{$namaSup}\" dipetakan ke \"{$pemasok->nama}\" (mirip).";
                    $ubah('peringatan');
                } elseif (!$pemasok) {
                    $namaPemasokBaru = $namaSup;
                    $supplierBaru[self::kunciNama($namaSup)] ??= $namaSup;
                    $pesan[] = 'Supplier baru akan dibuat.';
                    $ubah('peringatan');
                }
            }

            $kodeBarang = $this->teks($baris, $peta, 'barang');
            $produk = $kodeBarang === '' ? null : ($produkKode[mb_strtolower($kodeBarang)] ?? $produkNama[self::norm($kodeBarang)] ?? null);
            if ($kodeBarang === '') {
                $pesan[] = 'Barang kosong.';
                $ubah('error');
            } elseif (!$produk) {
                $pesan[] = "Barang \"{$kodeBarang}\" tidak ditemukan di master barang POS.";
                $ubah('error');
            }

            $qty = $this->angka($this->sel($baris, $peta, 'qty'));
            if ($qty === null || $qty <= 0) {
                $pesan[] = 'Qty harus lebih dari 0.';
                $ubah('error');
            }
            $harga = $this->angka($this->sel($baris, $peta, 'harga'));
            if ($harga === null || $harga <= 0) {
                $pesan[] = 'Harga harus lebih dari 0.';
                $ubah('error');
            }

            $kodeBu = $this->teks($baris, $peta, 'badan_usaha');
            $bu = $kodeBu !== '' ? ($perusahaan[self::norm($kodeBu)] ?? null) : $buDefault;
            if ($kodeBu !== '' && !$bu) {
                $pesan[] = "Badan usaha \"{$kodeBu}\" tidak dikenal; dikosongkan.";
                $ubah('peringatan');
                $bu = $buDefault;
            }

            $data = [
                'tanggal' => $p['tanggal']?->toDateString(), 'tanggal_mentah' => $tglMentah instanceof \DateTimeInterface ? $tglMentah->format('d/m/Y') : (string) $tglMentah,
                'supplier' => $namaSup, 'pemasok_id' => $pemasok?->id, 'pemasok_baru' => $namaPemasokBaru,
                'produk_id' => $produk?->id, 'barang' => $kodeBarang, 'barang_nama' => $produk?->nama,
                'qty' => $qty, 'harga' => $harga, 'satuan' => $this->teks($baris, $peta, 'satuan') ?: null,
                'nomor_po' => $this->teks($baris, $peta, 'nomor_po') ?: null, 'perusahaan_id' => $bu?->id,
            ];

            if ($status !== 'error') {
                $kunci = implode('|', [self::kunciNama($namaSup), $produk->id, $data['tanggal'], round($harga, 2), round($qty, 2), $data['nomor_po']]);
                if (isset($kandidat[$kunci])) {
                    $pesan[] = "Sama dengan baris {$kandidat[$kunci]} di berkas ini.";
                    $ubah('duplikat');
                }
                $kandidat[$kunci] ??= $no;
            }
            $out[$no] = $this->hasil($no, $data, $status, $pesan, $status === 'ok' || ($status === 'peringatan' && !$p['ambigu']));
        }

        // Duplikat terhadap data yang sudah ada di database.
        $produkIds = collect($out)->pluck('data.produk_id')->filter()->unique()->values();
        if ($produkIds->isNotEmpty()) {
            $ada = HargaSupplierHistory::query()->whereIn('produk_id', $produkIds)->get(['pemasok_id', 'produk_id', 'tanggal', 'harga', 'qty', 'nomor_po'])
                ->mapWithKeys(fn ($h) => [implode('|', [$h->pemasok_id, $h->produk_id, Carbon::parse($h->tanggal)->toDateString(), round((float) $h->harga, 2), round((float) $h->qty, 2), $h->nomor_po]) => true]);
            foreach ($out as $no => $r) {
                $d = $r['data'];
                if ($r['bisa'] && $d['pemasok_id'] && $ada->has(implode('|', [$d['pemasok_id'], $d['produk_id'], $d['tanggal'], round($d['harga'], 2), round($d['qty'], 2), $d['nomor_po']]))) {
                    $out[$no] = $this->hasil($no, $d, 'duplikat', [...$r['pesan'], 'Sudah ada di riwayat harga (diimpor sebelumnya?).'], false);
                }
            }
        }

        return $out;
    }

    // ───────────────────────── Proses ─────────────────────────

    /**
     * @param array<int,array> $analisis hasil analisis()
     * @param int[] $terpilih nomor baris yang dicentang
     * @return array{dibuat:int,dilewati:int,pemasok_baru:int,masalah:array}
     */
    public function proses(string $jenis, array $analisis, array $terpilih, User $user, string $namaBerkas): array
    {
        $terpilih = array_flip(array_map('intval', $terpilih));
        $dibuat = 0;
        $pemasokBaru = 0;
        $masalah = [];

        DB::transaction(function () use ($jenis, $analisis, $terpilih, &$dibuat, &$pemasokBaru, &$masalah) {
            $baruPerKunci = [];
            foreach ($analisis as $no => $r) {
                if (!$r['bisa'] || !isset($terpilih[$no])) {
                    $masalah[] = ['baris' => $no, 'status' => $r['bisa'] ? 'dilewati' : $r['status'], 'ringkas' => $this->ringkas($jenis, $r['data']), 'pesan' => $r['pesan'] ?: ['Tidak dicentang.']];
                    continue;
                }
                $d = $r['data'];

                if ($jenis === 'supplier') {
                    $this->buatPemasok($d);
                    $dibuat++;
                    $pemasokBaru++;
                    continue;
                }

                $pemasokId = $d['pemasok_id'];
                if (!$pemasokId) {
                    $k = self::kunciNama($d['pemasok_baru']);
                    if (!isset($baruPerKunci[$k])) {
                        $baruPerKunci[$k] = $this->buatPemasok(['nama' => $d['pemasok_baru']])->id;
                        $pemasokBaru++;
                    }
                    $pemasokId = $baruPerKunci[$k];
                }
                HargaSupplierHistory::query()->create([
                    'pemasok_id' => $pemasokId, 'produk_id' => $d['produk_id'], 'perusahaan_id' => $d['perusahaan_id'], 'pesanan_pembelian_id' => null,
                    'tanggal' => $d['tanggal'], 'qty' => $d['qty'], 'satuan' => $d['satuan'], 'harga' => $d['harga'], 'nomor_po' => $d['nomor_po'], 'sumber' => 'IMPORT',
                ]);
                $dibuat++;
            }
        });

        AuditLog::query()->create([
            'user_id' => $user->id, 'role_nama' => $user->role?->nama, 'entitas' => 'import_' . $jenis, 'entitas_id' => 0, 'aksi' => 'import',
            'komentar' => $namaBerkas, 'data_baru' => ['dibuat' => $dibuat, 'pemasok_baru' => $pemasokBaru, 'dilewati' => count($masalah)], 'ip' => request()?->ip(),
        ]);

        return ['dibuat' => $dibuat, 'dilewati' => count($masalah), 'pemasok_baru' => $pemasokBaru, 'masalah' => $masalah];
    }

    private function ringkas(string $jenis, array $d): string
    {
        return $jenis === 'supplier'
            ? $d['nama']
            : trim(($d['tanggal_mentah'] ?? '') . ' · ' . ($d['supplier'] ?? '') . ' · ' . ($d['barang'] ?? '') . ' · ' . ($d['qty'] ?? '') . ' × ' . ($d['harga'] ?? ''));
    }

    private function buatPemasok(array $d): Pemasok
    {
        $angka = (int) Pemasok::query()->where('kode', 'like', 'SUP-%')->get(['kode'])->map(fn ($p) => (int) substr($p->kode, 4))->max();
        $tipe = array_search(mb_strtolower((string) ($d['tipe'] ?? '')), array_map('mb_strtolower', config('procurement.tipe_vendor')), true);
        $top = strtoupper(str_replace(' ', '', (string) ($d['top'] ?? '')));
        $top = array_key_exists($top, config('procurement.top')) ? $top : 'CASH';

        $p = Pemasok::query()->create([
            'kode' => 'SUP-' . str_pad((string) ($angka + 1), 4, '0', STR_PAD_LEFT),
            'nama' => mb_substr($d['nama'], 0, 150),
            'tipe' => $tipe !== false ? $tipe : 'SUPPLIER',
            'kategori' => 'Default',
            'kontak' => ($d['kontak'] ?? '') ?: null,
            'telepon' => ($d['telepon'] ?? '') ? mb_substr($d['telepon'], 0, 20) : null,
            'whatsapp' => ($d['whatsapp'] ?? '') && preg_match('/^[0-9+\s\-]*$/', $d['whatsapp']) ? mb_substr($d['whatsapp'], 0, 30) : null,
            'email' => ($d['email'] ?? '') && filter_var($d['email'], FILTER_VALIDATE_EMAIL) ? $d['email'] : null,
            'alamat' => ($d['alamat'] ?? '') ?: null,
            'npwp' => ($d['npwp'] ?? '') ? mb_substr($d['npwp'], 0, 30) : null,
            'top_kode' => $top,
            'credit_terms_hari' => (int) (config("procurement.top.{$top}.1") ?? 0),
            'lead_time_hari' => 0,
            'status' => true,
        ]);

        return $p;
    }
}
