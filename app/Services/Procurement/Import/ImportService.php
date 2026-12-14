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
            'tanggal' => ['Tanggal', true, ['tanggalefektif', 'tanggal', 'tgl', 'date', 'tanggalpembelian', 'tglbeli', 'tglpo', 'tanggalpesan', 'tglpesan']],
            'supplier' => ['Supplier', true, ['supplier', 'namasupplier', 'pemasok', 'vendor', 'toko']],
            'barang' => ['Kode / nama barang', true, ['kodebarang', 'kode', 'sku', 'barang', 'namabarang', 'item', 'namaitem', 'produk']],
            'qty' => ['Qty', true, ['qty', 'jumlah', 'kuantitas', 'jml']],
            'satuan' => ['Satuan', false, ['satuan', 'unit', 'uom']],
            'harga' => ['Harga satuan (kosong = hanya isi master)', false, ['harga', 'hargasatuan', 'hargabeli', 'price', 'hargaunit']],
            'nomor_po' => ['No. PO / nota', false, ['nopo', 'nomorpo', 'po', 'nonota', 'nota', 'noinvoice', 'invoice', 'nomor']],
            'badan_usaha' => ['Badan usaha (kode/nama)', false, ['badanusaha', 'bu', 'entitas', 'perusahaan', 'kodebu']],
            'kategori' => ['Kategori barang (Supplies/Bahan Baku)', false, ['kategori', 'kategoribarang', 'kategorisuppliesbahanbaku', 'jenisbarang']],
            'status' => ['Status (baris dibatalkan dilewati)', false, ['status', 'statuspermintaan']],
        ],
    ];

    public function __construct(private TanggalParser $tanggal, private ?MasterBarangImporter $master = null)
    {
        $this->master ??= new MasterBarangImporter();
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
                $v = is_string($v) ? trim($v) : $v;
                $baris[] = $v;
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

            $hn = array_map(fn ($h) => self::norm($h), $header);
            if (in_array('tglpo', $hn, true) || in_array('tglpengajuan', $hn, true)) {
                [$rows, $header] = $this->ratakanBlok($rows, $header, $hn);
            }
        }

        return ['sheets' => $sheets, 'header' => $header, 'rows' => array_slice($rows, 0, self::MAKS_BARIS, true)];
    }

    /**
     * Format "perencanaan pembelian": satu sheet berisi banyak blok (header diulang, baris TOTAL, supplier/tgl PO/no PO hanya di baris pertama
     * tiap PO). Diratakan menjadi tabel biasa: header ulang dan baris TOTAL dibuang, sel kosong diisi dari baris atasnya dalam blok yang sama,
     * dan ditambah kolom "Tanggal Efektif" (tgl PO, bila kosong tgl pengajuan).
     *
     * @param array<int,array> $rows nomor baris Excel => sel
     * @return array{0: array<int,array>, 1: string[]}
     */
    private function ratakanBlok(array $rows, array $header, array $hn): array
    {
        $idx = fn (array $names) => collect($names)->map(fn ($n) => array_search($n, $hn, true))->first(fn ($i) => $i !== false);
        $kSup = $idx(['namasupplier', 'supplier']);
        $kBarang = $idx(['namabarang', 'namaitem', 'barang']);
        $kPo = $idx(['tglpo']);
        $kNoPo = $idx(['nopo']);
        $kAju = $idx(['tglpengajuan']);
        $isi = array_values(array_filter([$kAju, $kSup, $kPo, $kNoPo], fn ($i) => $i !== null && $i !== false));
        if ($kBarang === null || $kBarang === false) {
            return [$rows, $header];
        }

        $t = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : trim((string) ($v ?? ''));
        $kosong = fn ($v) => $t($v) === '';
        $out = [];
        $bawa = [];
        $prev = null;
        foreach ($rows as $no => $baris) {
            if ($prev !== null && $no !== $prev + 1) {
                $bawa = []; // ada baris kosong → blok baru
            }
            $prev = $no;

            $sama = 0;
            foreach ($hn as $i => $h) {
                if ($h !== '' && self::norm($t($baris[$i] ?? null)) === $h) {
                    $sama++;
                }
            }
            $supTeks = $kSup !== null && $kSup !== false ? $t($baris[$kSup] ?? null) : '';
            if ($sama >= 3 || preg_match('/^total\b/i', $supTeks) || $kosong($baris[$kBarang] ?? null)) {
                $bawa = [];
                continue;
            }

            if ($kSup !== null && $kSup !== false && !$kosong($baris[$kSup] ?? null) && isset($bawa[$kSup]) && self::kunciNama($t($bawa[$kSup])) !== self::kunciNama($supTeks)) {
                unset($bawa[$kPo], $bawa[$kNoPo]); // supplier berganti → tgl PO/no PO sebelumnya tidak berlaku
            }
            foreach ($isi as $i) {
                if ($kosong($baris[$i] ?? null)) {
                    if (isset($bawa[$i])) {
                        $baris[$i] = $bawa[$i];
                    }
                } else {
                    $bawa[$i] = $baris[$i];
                }
            }

            $efektif = $kPo !== null && $kPo !== false && !$kosong($baris[$kPo] ?? null) ? $baris[$kPo] : ($kAju !== null && $kAju !== false ? ($baris[$kAju] ?? null) : null);
            $baris[count($header)] = $efektif;
            $out[$no] = $baris;
        }
        $header[] = 'Tanggal Efektif';

        return [$out, $header];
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
        if ($v instanceof \DateTimeInterface) {
            return null; // sel berformat tanggal bukan angka (salah petakan atau salah format)
        }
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

    /** Nama supplier placeholder ("ONLINE", "XYZ", "LAINNYA") bukan supplier sebenarnya. */
    private function supplierAbaikan(string $nama): bool
    {
        return $nama === '' || in_array(preg_replace('/[^a-z0-9\-]/', '', mb_strtolower($nama)), (array) config('procurement.import.supplier_abaikan', []), true);
    }

    /** Kelompokkan ejaan supplier yang sama/mirip ke satu kunci (mis. "PRINMATE"/"PRINTMATE", "SAEATK"/"SAE ATK", "TUNGGAL BERKAH"/"...SELALU"). */
    private function kelompokSupplier(string $nama, array &$wakil): string
    {
        $k = self::kunciNama($nama);
        foreach ($wakil as $rk => $_) {
            if ($rk === $k) {
                return $rk;
            }
            $kecil = min(strlen($k), strlen($rk));
            if ($kecil >= 5) {
                similar_text($k, $rk, $persen);
                if ($persen >= 85 || levenshtein($k, $rk) <= 1) {
                    return $rk;
                }
            }
            if ($kecil >= 6 && (str_starts_with($k, $rk) || str_starts_with($rk, $k))) {
                return $rk;
            }
        }
        $wakil[$k] = true;

        return $k;
    }

    private function terbanyak(array $hitung): string
    {
        uksort($hitung, fn ($a, $b) => $hitung[$b] <=> $hitung[$a] ?: strlen($b) <=> strlen($a));

        return (string) array_key_first($hitung);
    }

    private function analisisRiwayat(array $rows, array $peta, array $opsi): array
    {
        $tahun = (int) ($opsi['tahun'] ?? now()->year);
        $buatBarang = !empty($opsi['buat_barang']);
        $minFrekuensi = max(1, (int) ($opsi['min_frekuensi'] ?? 2));
        $marketplace = array_map(fn ($m) => self::kunciNama($m), (array) config('procurement.import.marketplace', []));

        $indeksPemasok = $this->indeksPemasok();
        $produkKode = [];
        $produkNama = [];
        foreach (Produk::query()->get(['id', 'kode', 'nama']) as $p) {
            $produkKode[mb_strtolower($p->kode)] = $p;
            $produkNama[self::norm($p->nama)] ??= $p;
        }
        $perusahaan = [];
        foreach (Perusahaan::query()->get(['id', 'kode', 'nama']) as $bu) {
            $perusahaan[self::kunciNama($bu->kode)] = $bu;
            $perusahaan[self::kunciNama($bu->nama)] = $bu;
        }
        $cariBu = function (string $teks) use ($perusahaan) {
            $k = self::kunciNama($teks);
            if (isset($perusahaan[$k])) {
                return $perusahaan[$k];
            }
            foreach ($perusahaan as $kk => $bu) {
                if (strlen($k) >= 5 && strlen($kk) >= 5) {
                    similar_text($k, $kk, $persen);
                    if ($persen >= 85 || levenshtein($k, $kk) <= 1) {
                        return $bu;
                    }
                }
            }

            return null;
        };
        $buDefault = !empty($opsi['perusahaan_id']) ? Perusahaan::query()->find($opsi['perusahaan_id']) : null;

        // ── Lintasan 1: kumpulkan frekuensi barang dan kelompok supplier di seluruh berkas.
        $pra = [];
        $frek = [];
        $varNama = [];
        $varSatuan = [];
        $varKategori = [];
        $wakil = [];
        $varSup = [];
        foreach ($rows as $no => $baris) {
            $sup = preg_replace('/\s+/', ' ', $this->teks($baris, $peta, 'supplier'));
            $brgAsli = $this->teks($baris, $peta, 'barang');
            $brg = MasterBarangImporter::bersihkan($brgAsli);
            $status = $this->teks($baris, $peta, 'status');
            $batal = ($status !== '' && preg_match('/cancel|batal|tolak/i', $status) === 1) || preg_match('/\(\s*(cancel|batal)/i', $brgAsli) === 1;
            $gk = null;
            if (!$this->supplierAbaikan($sup)) {
                $gk = $this->kelompokSupplier($sup, $wakil);
                $varSup[$gk][$sup] = ($varSup[$gk][$sup] ?? 0) + 1;
            }
            $kb = MasterBarangImporter::kunciBarang($brg);
            if (!$batal && $kb !== '') {
                $frek[$kb] = ($frek[$kb] ?? 0) + 1;
                $nm = MasterBarangImporter::rapikanNama($brg);
                $varNama[$kb][$nm] = ($varNama[$kb][$nm] ?? 0) + 1;
                $st = MasterBarangImporter::bakuSatuan($this->teks($baris, $peta, 'satuan'));
                if ($st !== '') {
                    $varSatuan[$kb][$st] = ($varSatuan[$kb][$st] ?? 0) + 1;
                }
                $kt = mb_strtoupper($this->teks($baris, $peta, 'kategori'));
                if ($kt !== '') {
                    $varKategori[$kb][$kt] = ($varKategori[$kb][$kt] ?? 0) + 1;
                }
            }
            $pra[$no] = ['sup' => $sup, 'gk' => $gk, 'brg' => $brg, 'kb' => $kb, 'batal' => $batal, 'status' => $status];
        }
        $namaSupKanonik = array_map(fn ($v) => mb_strtoupper($this->terbanyak($v)), $varSup);
        $cacheSup = [];
        $laporSup = [];

        $out = [];
        $kandidat = [];
        foreach ($rows as $no => $baris) {
            $pesan = [];
            $status = 'ok';
            $jarang = false;
            $ubah = function (string $s) use (&$status) {
                $urut = ['ok' => 0, 'peringatan' => 1, 'duplikat' => 2, 'error' => 3];
                if ($urut[$s] > $urut[$status]) {
                    $status = $s;
                }
            };
            ['sup' => $namaSup, 'gk' => $gk, 'brg' => $kodeBarang, 'kb' => $kb, 'batal' => $batal] = $pra[$no];

            if ($batal) {
                $pesan[] = 'Dibatalkan (' . $pra[$no]['status'] . ') — dilewati.';
                $ubah('error');
            }

            // Harga: kosong = hanya mengisi master supplier/barang (tanpa riwayat harga); angka ≤ 0 = error.
            $hargaMentah = $this->sel($baris, $peta, 'harga');
            $harga = $this->angka($hargaMentah);
            $adaHarga = $hargaMentah instanceof \DateTimeInterface || ($hargaMentah !== null && trim((string) $hargaMentah) !== '');
            if ($adaHarga && ($harga === null || $harga <= 0)) {
                $pesan[] = 'Harga harus lebih dari 0.';
                $ubah('error');
            }
            $riwayat = $adaHarga && $harga !== null && $harga > 0;

            $pemasok = null;
            $namaPemasokBaru = null;
            $tanpaSupplier = $gk === null;
            if ($tanpaSupplier) {
                $pesan[] = ($namaSup === '' ? 'Supplier kosong' : "Supplier \"{$namaSup}\" tidak spesifik") . ' — hanya barang yang diisi' . ($riwayat ? ', riwayat harga dilewati.' : '.');
                $ubah('peringatan');
                $riwayat = false;
            } else {
                $kanonik = $namaSupKanonik[$gk];
                $cacheSup[$gk] ??= $this->cariPemasok($kanonik, $indeksPemasok);
                [$pemasok, $jenis] = $cacheSup[$gk];
                if ($pemasok && $jenis === 'mirip') {
                    $pesan[] = "Supplier \"{$namaSup}\" dipetakan ke \"{$pemasok->nama}\" (mirip).";
                    $ubah('peringatan');
                } elseif ($pemasok && mb_strtoupper($namaSup) !== mb_strtoupper($pemasok->nama)) {
                    $pesan[] = "Supplier \"{$namaSup}\" = \"{$pemasok->nama}\".";
                } elseif (!$pemasok) {
                    $namaPemasokBaru = $kanonik;
                    $pesan[] = 'Supplier baru "' . $kanonik . '" akan dibuat' . (mb_strtoupper($namaSup) !== mb_strtoupper($kanonik) ? " (ejaan \"{$namaSup}\" digabung)." : '.');
                    $ubah('peringatan');
                    $laporSup[$gk] = true;
                }
            }

            $produk = $kodeBarang === '' ? null : ($produkKode[mb_strtolower($kodeBarang)] ?? $produkNama[self::norm($kodeBarang)] ?? null);
            $produkBaru = null;
            $infoBaru = null;
            if ($kodeBarang === '') {
                $pesan[] = 'Barang kosong.';
                $ubah('error');
            } elseif (!$produk) {
                if ($buatBarang && !$batal) {
                    $produkBaru = $kb;
                    $n = $frek[$kb] ?? 1;
                    $infoBaru = [
                        'nama' => $this->terbanyak($varNama[$kb] ?? [MasterBarangImporter::rapikanNama($kodeBarang) => 1]),
                        'satuan' => isset($varSatuan[$kb]) ? $this->terbanyak($varSatuan[$kb]) : null,
                        'kategori' => isset($varKategori[$kb]) ? $this->terbanyak($varKategori[$kb]) : null,
                    ];
                    $jarang = $n < $minFrekuensi;
                    $pesan[] = $jarang
                        ? "Barang \"{$infoBaru['nama']}\" hanya muncul {$n}× — barang & riwayat harganya dilewati (supplier tetap diisi). Turunkan batas jumlah muncul untuk membuatnya."
                        : "Barang baru \"{$infoBaru['nama']}\" akan dibuat (muncul {$n}×).";
                    $ubah('peringatan');
                } else {
                    $pesan[] = "Barang \"{$kodeBarang}\" tidak ditemukan di master barang POS.";
                    $ubah('error');
                }
            }

            $tglMentah = $this->sel($baris, $peta, 'tanggal');
            $p = $this->tanggal->parse($tglMentah, $tahun);
            $qty = $this->angka($this->sel($baris, $peta, 'qty'));
            $tglKosong = $tglMentah === null || trim((string) ($tglMentah instanceof \DateTimeInterface ? 'x' : $tglMentah)) === '';
            if ($riwayat) {
                if (!$p['tanggal'] && $tglKosong) {
                    $pesan[] = 'Tanggal kosong — hanya master yang diisi, riwayat harga dilewati.';
                    $ubah('peringatan');
                    $riwayat = false;
                } elseif (!$p['tanggal']) {
                    $pesan[] = $p['catatan'];
                    $ubah('error');
                } elseif ($p['ambigu'] || ($p['catatan'] && !str_starts_with($p['catatan'], 'Serial'))) {
                    $pesan[] = $p['catatan'];
                    $ubah('peringatan');
                }
            }
            if ($riwayat && ($qty === null || $qty <= 0)) {
                $pesan[] = 'Qty kosong/0 — hanya master yang diisi, riwayat harga dilewati.';
                $ubah('peringatan');
                $riwayat = false;
            }
            if (!$riwayat && !$batal && !$tanpaSupplier && !$adaHarga) {
                $pesan[] = 'Tanpa harga — tidak masuk riwayat harga.';
                $ubah('peringatan');
            }

            $kodeBu = $this->teks($baris, $peta, 'badan_usaha');
            $bu = $kodeBu !== '' ? $cariBu($kodeBu) : $buDefault;
            if ($kodeBu !== '' && !$bu) {
                $pesan[] = "Badan usaha \"{$kodeBu}\" tidak dikenal; dikosongkan.";
                $ubah('peringatan');
                $bu = $buDefault;
            }

            $data = [
                'tanggal' => $p['tanggal']?->toDateString(), 'tanggal_mentah' => $tglMentah instanceof \DateTimeInterface ? $tglMentah->format('d/m/Y') : (string) $tglMentah,
                'supplier' => $namaSup, 'pemasok_id' => $pemasok?->id, 'pemasok_baru' => $namaPemasokBaru, 'grup_sup' => $gk, 'tanpa_supplier' => $tanpaSupplier,
                'tipe_key' => $gk !== null && in_array(self::kunciNama($namaSupKanonik[$gk]), $marketplace, true) ? 'MARKETPLACE' : null,
                'produk_id' => $produk?->id, 'produk_baru' => $produkBaru, 'produk_info' => $infoBaru, 'lewati_barang' => $jarang, 'barang' => $kodeBarang, 'barang_nama' => $produk?->nama ?? $infoBaru['nama'] ?? null,
                'qty' => $qty, 'harga' => $riwayat ? $harga : null, 'riwayat' => $riwayat,
                'satuan' => $this->teks($baris, $peta, 'satuan') ?: null,
                'nomor_po' => $this->teks($baris, $peta, 'nomor_po') ?: null, 'perusahaan_id' => $bu?->id,
            ];

            if ($status !== 'error' && $riwayat) {
                $kunci = implode('|', [$gk, $produk?->id ?? 'N' . $kb, $data['tanggal'], round($harga, 2), round((float) $qty, 2), $data['nomor_po']]);
                if (isset($kandidat[$kunci])) {
                    $pesan[] = "Sama dengan baris {$kandidat[$kunci]} di berkas ini.";
                    $ubah('duplikat');
                }
                $kandidat[$kunci] ??= $no;
            }
            $ambigu = $riwayat && $p['ambigu'];
            $out[$no] = $this->hasil($no, $data, $status, $pesan, $status === 'ok' || ($status === 'peringatan' && !$ambigu));
        }

        // Duplikat terhadap data yang sudah ada di database.
        $produkIds = collect($out)->pluck('data.produk_id')->filter()->unique()->values();
        if ($produkIds->isNotEmpty()) {
            $ada = HargaSupplierHistory::query()->whereIn('produk_id', $produkIds)->get(['pemasok_id', 'produk_id', 'tanggal', 'harga', 'qty', 'nomor_po'])
                ->mapWithKeys(fn ($h) => [implode('|', [$h->pemasok_id, $h->produk_id, Carbon::parse($h->tanggal)->toDateString(), round((float) $h->harga, 2), round((float) $h->qty, 2), $h->nomor_po]) => true]);
            foreach ($out as $no => $r) {
                $d = $r['data'];
                if ($r['bisa'] && $d['riwayat'] && $d['pemasok_id'] && $ada->has(implode('|', [$d['pemasok_id'], $d['produk_id'], $d['tanggal'], round($d['harga'], 2), round((float) $d['qty'], 2), $d['nomor_po']]))) {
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
     * @return array{dibuat:int,riwayat:int,dilewati:int,pemasok_baru:int,barang_baru:int,masalah:array}
     */
    public function proses(string $jenis, array $analisis, array $terpilih, User $user, string $namaBerkas): array
    {
        $terpilih = array_flip(array_map('intval', $terpilih));
        $dibuat = 0;
        $riwayat = 0;
        $pemasokBaru = 0;
        $barangBaru = 0;
        $masalah = [];

        DB::transaction(function () use ($jenis, $analisis, $terpilih, &$dibuat, &$riwayat, &$pemasokBaru, &$barangBaru, &$masalah) {
            $baruPerKunci = [];
            $produkBaruId = $jenis === 'riwayat' ? $this->buatBarangBaru($analisis, $terpilih, $barangBaru) : [];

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
                if (!$pemasokId && !empty($d['pemasok_baru'])) {
                    $k = $d['grup_sup'] ?? self::kunciNama($d['pemasok_baru']);
                    if (!isset($baruPerKunci[$k])) {
                        $baruPerKunci[$k] = $this->buatPemasok(['nama' => $d['pemasok_baru'], 'tipe_key' => $d['tipe_key'] ?? null])->id;
                        $pemasokBaru++;
                    }
                    $pemasokId = $baruPerKunci[$k];
                }
                $dibuat++;

                $produkId = $d['produk_id'] ?? ($d['produk_baru'] ? ($produkBaruId[$d['produk_baru']] ?? null) : null);
                if (!empty($d['riwayat']) && $pemasokId && $produkId) {
                    HargaSupplierHistory::query()->create([
                        'pemasok_id' => $pemasokId, 'produk_id' => $produkId, 'perusahaan_id' => $d['perusahaan_id'], 'pesanan_pembelian_id' => null,
                        'tanggal' => $d['tanggal'], 'qty' => $d['qty'], 'satuan' => $d['satuan'], 'harga' => $d['harga'], 'nomor_po' => $d['nomor_po'], 'sumber' => 'IMPORT',
                    ]);
                    $riwayat++;
                }
            }
        });

        AuditLog::query()->create([
            'user_id' => $user->id, 'role_nama' => $user->role?->nama, 'entitas' => 'import_' . $jenis, 'entitas_id' => 0, 'aksi' => 'import',
            'komentar' => $namaBerkas, 'data_baru' => ['dibuat' => $dibuat, 'riwayat' => $riwayat, 'pemasok_baru' => $pemasokBaru, 'barang_baru' => $barangBaru, 'dilewati' => count($masalah)], 'ip' => request()?->ip(),
        ]);

        return ['dibuat' => $dibuat, 'riwayat' => $riwayat, 'dilewati' => count($masalah), 'pemasok_baru' => $pemasokBaru, 'barang_baru' => $barangBaru, 'masalah' => $masalah];
    }

    /**
     * Buat master barang untuk baris terpilih yang barangnya belum ada. Satu barang per kunci nama; harga default = harga pembelian terbaru di berkas.
     *
     * @return array<string,int> kunci barang => id produk
     */
    private function buatBarangBaru(array $analisis, array $terpilih, int &$jumlah): array
    {
        $perKunci = [];
        foreach ($analisis as $no => $r) {
            $d = $r['data'];
            if (!$r['bisa'] || !isset($terpilih[$no]) || empty($d['produk_baru']) || !empty($d['lewati_barang'])) {
                continue;
            }
            $k = $d['produk_baru'];
            $perKunci[$k] ??= ['info' => $d['produk_info'], 'harga' => 0.0, 'tanggal' => ''];
            if (!empty($d['riwayat']) && ($d['tanggal'] ?? '') >= $perKunci[$k]['tanggal']) {
                $perKunci[$k]['harga'] = (float) $d['harga'];
                $perKunci[$k]['tanggal'] = (string) $d['tanggal'];
            }
        }

        $peta = [];
        foreach ($perKunci as $k => $x) {
            // Lindungi dari tabrakan nama dengan barang yang baru dibuat di sesi lain.
            $ada = Produk::query()->get(['id', 'nama'])->first(fn ($p) => self::norm($p->nama) === $k);
            $peta[$k] = ($ada ?? $this->master->buatProduk($x['info']['nama'], $x['info']['satuan'], $x['info']['kategori'], $x['harga']))->id;
            $jumlah += $ada ? 0 : 1;
        }

        return $peta;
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
        $tipe = $d['tipe_key'] ?? array_search(mb_strtolower((string) ($d['tipe'] ?? '')), array_map('mb_strtolower', config('procurement.tipe_vendor')), true);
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
