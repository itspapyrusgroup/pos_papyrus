<?php

namespace App\Services\Procurement\Import;

use App\Models\Divisi;
use App\Models\KategoriProduk;
use App\Models\Produk;
use App\Models\Satuan;

/** Membuat master barang (produk, satuan, kategori) dari data impor riwayat; mencari yang sudah ada lebih dulu agar tidak duplikat. */
class MasterBarangImporter
{
    /** Singkatan satuan yang sering ditulis di spreadsheet → nama baku. */
    public const ALIAS_SATUAN = [
        'btl' => 'BOTOL', 'mtr' => 'METER', 'm' => 'METER', 'btg' => 'BATANG', 'kartin' => 'CARTON', 'ctn' => 'CARTON', 'karton' => 'CARTON',
        'jrg' => 'JERIGEN', 'jirigen' => 'JERIGEN', 'jerigen' => 'JERIGEN', 'jerrycan' => 'JERIGEN', 'lsn' => 'LUSIN', 'pc' => 'PCS', 'pcs' => 'PCS',
        'lbr' => 'LEMBAR', 'pak' => 'PACK', 'pck' => 'PACK', 'rol' => 'ROLL', 'unit' => 'UNIT', 'ltr' => 'LITER',
    ];

    private ?array $satuan = null;
    private ?array $kategori = null;

    public static function bakuSatuan(string $s): string
    {
        $s = trim(preg_replace('/\s+/', ' ', $s));
        $k = mb_strtolower(preg_replace('/[^a-z0-9 ]/i', '', $s));

        return $s === '' ? '' : (self::ALIAS_SATUAN[$k] ?? mb_strtoupper($s));
    }

    /** Buang catatan pemesan di nama barang: "(untuk SMB)", "(URGENT)", "(krm langsung ...)", "=2ROLL". Nama merek dalam kurung tetap dipertahankan. */
    public static function bersihkan(string $s): string
    {
        $s = preg_replace('/\(\s*(untuk|utk|urgent|cancel|batal|cek|krm|kirim|req)\b[^)]*\)?/iu', ' ', $s);
        $s = preg_replace('/\s*=\s*\d+\s*[a-z]+\s*$/iu', '', $s);

        return trim(preg_replace('/\s+/', ' ', $s));
    }

    /** Kunci pencocokan nama barang: huruf kecil tanpa simbol/spasi. */
    public static function kunciBarang(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    }

    /** Nama barang dirapikan: spasi ganda dibuang, huruf besar semua (konsisten dengan data sumber). */
    public static function rapikanNama(string $s): string
    {
        return mb_substr(mb_strtoupper(trim(preg_replace('/\s+/', ' ', $s))), 0, 150);
    }

    public function satuanId(?string $nama): ?int
    {
        $baku = self::bakuSatuan((string) $nama);
        if ($baku === '') {
            return null;
        }
        $this->satuan ??= Satuan::query()->get(['id', 'kode', 'nama'])->flatMap(fn ($s) => [self::kunciBarang($s->nama) => $s->id, self::kunciBarang($s->kode) => $s->id])->all();
        $k = self::kunciBarang($baku);
        if (isset($this->satuan[$k])) {
            return $this->satuan[$k];
        }
        $kode = mb_substr($k !== '' ? strtoupper($k) : 'SAT', 0, 30);
        $s = Satuan::query()->firstOrCreate(['nama' => ucfirst(mb_strtolower($baku))], ['kode' => Satuan::query()->where('kode', $kode)->exists() ? $kode . random_int(10, 99) : $kode, 'status' => true]);

        return $this->satuan[$k] = $s->id;
    }

    /** @return string kode kategori produk (tipe BARANG) */
    public function kategoriKode(?string $nama): string
    {
        $nama = mb_strtoupper(trim((string) $nama)) ?: 'SUPPLIES';
        $this->kategori ??= KategoriProduk::query()->where('tipe', 'BARANG')->get(['kode', 'nama'])->mapWithKeys(fn ($k) => [self::kunciBarang($k->nama) => $k->kode])->all();
        $kunci = self::kunciBarang($nama);
        if (isset($this->kategori[$kunci])) {
            return $this->kategori[$kunci];
        }

        $divisi = Divisi::query()->orderBy('id')->first() ?? Divisi::query()->create(['nama' => 'Umum', 'status' => true]);
        $angka = (int) KategoriProduk::query()->where('kode', 'like', 'GLN-%')->get(['kode'])->map(fn ($k) => (int) substr($k->kode, 4))->max();
        $kat = KategoriProduk::query()->create([
            'kode' => 'GLN-' . str_pad((string) ($angka + 1), 4, '0', STR_PAD_LEFT), 'id_divisi' => $divisi->id, 'nama' => mb_substr(ucwords(mb_strtolower($nama)), 0, 100),
            'tipe' => 'BARANG', 'status' => true,
        ]);

        return $this->kategori[$kunci] = $kat->kode;
    }

    public function buatProduk(string $nama, ?string $satuan, ?string $kategori, float $hargaDefault): Produk
    {
        $angka = (int) Produk::query()->where('kode', 'like', 'BRG-%')->get(['kode'])->map(fn ($p) => (int) substr($p->kode, 4))->max();

        return Produk::query()->create([
            'kode' => 'BRG-' . str_pad((string) ($angka + 1), 5, '0', STR_PAD_LEFT), 'nama' => $nama,
            'kategori_produk_kode' => $this->kategoriKode($kategori), 'satuan_id' => $this->satuanId($satuan),
            'kelompok' => str_contains(mb_strtolower((string) ($kategori ?: 'SUPPLIES')), 'suppl') ? Produk::KELOMPOK_SUPPLIES : Produk::KELOMPOK_INVENTORY,
            'track_stok' => true, 'wajib_lampiran' => false, 'harga_default' => $hargaDefault, 'status' => true,
        ]);
    }
}
