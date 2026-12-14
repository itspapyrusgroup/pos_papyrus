<?php

namespace Tests\Feature;

use App\Models\HargaSupplierHistory;
use App\Models\Pemasok;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Import riwayat versi spreadsheet perencanaan: supplier & barang dibuat, ejaan supplier digabung, baris tanpa harga hanya mengisi master. Butuh MySQL. */
class ProcurementImportPerencanaanTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL yang sudah dimigrasi.');
        }
        Role::query()->firstOrCreate(['nama' => 'Super Admin'], ['status' => true]);
        $this->seed(ProcurementSeeder::class);
        config(['sync.app_mode' => 'cloud_center']);
    }

    private function purch(): User
    {
        return User::query()->create([
            'name' => 'Purch', 'email' => uniqid() . '@t.test', 'username' => uniqid('u'), 'password' => 'x', 'status' => true,
            'role_id' => Role::query()->firstOrCreate(['nama' => 'Purchasing'], ['status' => true])->id,
        ]);
    }

    public function test_import_membuat_supplier_barang_dan_riwayat_dengan_ejaan_digabung(): void
    {
        Storage::fake('local');
        $purch = $this->purch();
        $csv = "Tanggal,Supplier,Nama Barang,Qty,Satuan,Harga,No PO,Kategori,Status\n"
            . "15/05/2026,PRINTMATE,Kanvas 44 inch,2,roll,1000000,PO-1,BAHAN BAKU,\n"
            . "16/05/2026,Prinmate,KANVAS  44 INCH,3,ROLL,1100000,PO-2,BAHAN BAKU,\n"       // ejaan supplier & barang beda → digabung
            . "17/05/2026,SAEATK,Lakban Kuning (untuk SMB),12,btl,8000,PO-3,SUPPLIES,\n"      // catatan dalam kurung dibuang
            . "18/05/2026,SAE ATK,Lakban Kuning,12,btl,8500,PO-4,SUPPLIES,\n"
            . "19/05/2026,ONLINE,Karbol,2,botol,15000,PO-5,SUPPLIES,\n"                       // supplier placeholder: barang saja
            . "20/05/2026,PRINTMATE,Barang Sekali,1,pcs,5000,PO-6,SUPPLIES,\n"                // muncul 1x → dilewati (supplier tetap)
            . "21/05/2026,PRINTMATE,Lakban Kuning,1,pcs,9000,PO-7,SUPPLIES,CANCEL DARI USER\n" // dibatalkan
            . ",SHOPEE,Karbol,2,botol,,,SUPPLIES,\n";                                          // tanpa harga/tanggal
        $stokSebelum = DB::table('kartu_stok')->count();
        $res = $this->actingAs($purch)->post(route('procurement.import.unggah'), ['jenis' => 'riwayat', 'berkas' => UploadedFile::fake()->createWithContent('p.csv', $csv)]);
        $url = $res->headers->get('Location');
        $token = basename($url);

        $this->actingAs($purch)->get($url)->assertOk()->assertSee('digabung')->assertSee('Dibatalkan');

        $peta = ['tanggal' => 0, 'supplier' => 1, 'barang' => 2, 'qty' => 3, 'satuan' => 4, 'harga' => 5, 'nomor_po' => 6, 'kategori' => 7, 'status' => 8];
        $svc = app(\App\Services\Procurement\Import\ImportService::class);
        $berkas = $svc->baca(Storage::disk('local')->path("procurement/import/{$token}/berkas.csv"));
        $analisis = $svc->analisis('riwayat', $berkas['rows'], $peta, ['tahun' => 2026, 'buat_barang' => true, 'min_frekuensi' => 2]);
        $pilih = array_keys(array_filter($analisis, fn ($r) => $r['pilih'] && $r['bisa']));

        $this->actingAs($purch)->post(route('procurement.import.proses', $token), ['peta' => $peta, 'tahun' => 2026, 'buat_barang' => 1, 'min_frekuensi' => 2, 'pilih' => $pilih])->assertRedirect();

        // Supplier: PRINTMATE (2 ejaan → 1), SAE ATK (2 ejaan → 1; seri → yang lebih panjang), SHOPEE (marketplace). ONLINE bukan supplier.
        $nama = Pemasok::query()->orderBy('nama')->pluck('nama')->all();
        $this->assertSame(['PRINTMATE', 'SAE ATK', 'SHOPEE'], array_values(array_filter($nama, fn ($n) => in_array($n, ['PRINTMATE', 'SAEATK', 'SHOPEE', 'PRINMATE', 'SAE ATK', 'ONLINE'], true))));
        $this->assertSame('MARKETPLACE', Pemasok::query()->where('nama', 'SHOPEE')->value('tipe'));

        // Barang: Kanvas 44 inch (2×), Lakban Kuning (2× setelah catatan dibuang; baris batal tak dihitung), Karbol (2×). "Barang Sekali" tidak dibuat.
        $produk = DB::table('produk')->whereIn('nama', ['KANVAS 44 INCH', 'LAKBAN KUNING', 'KARBOL', 'BARANG SEKALI'])->pluck('nama')->sort()->values()->all();
        $this->assertSame(['KANVAS 44 INCH', 'KARBOL', 'LAKBAN KUNING'], $produk);
        $kanvas = DB::table('produk')->where('nama', 'KANVAS 44 INCH')->first();
        $this->assertEquals(1100000, $kanvas->harga_default); // harga terbaru di berkas
        $this->assertSame('ROLL', DB::table('satuan')->where('id', $kanvas->satuan_id)->value('nama') ? strtoupper(DB::table('satuan')->where('id', $kanvas->satuan_id)->value('nama')) : null);
        $this->assertTrue(DB::table('kategori_produk')->where('kode', $kanvas->kategori_produk_kode)->where('tipe', 'BARANG')->exists());

        // Riwayat: 2 Kanvas + 2 Lakban (karbol ONLINE & shopee tanpa riwayat, barang sekali & batal dilewati) = 4.
        $this->assertSame(4, HargaSupplierHistory::query()->where('sumber', 'IMPORT')->count());
        $this->assertSame($stokSebelum, DB::table('kartu_stok')->count()); // tanpa mutasi stok

        // Import ulang: supplier & barang tidak dibuat dobel, riwayat terdeteksi duplikat.
        $jumlahSup = Pemasok::query()->count();
        $jumlahProduk = DB::table('produk')->count();
        $res2 = $this->actingAs($purch)->post(route('procurement.import.unggah'), ['jenis' => 'riwayat', 'berkas' => UploadedFile::fake()->createWithContent('p.csv', $csv)]);
        $token2 = basename($res2->headers->get('Location'));
        $analisis2 = $svc->analisis('riwayat', $svc->baca(Storage::disk('local')->path("procurement/import/{$token2}/berkas.csv"))['rows'], $peta, ['tahun' => 2026, 'buat_barang' => true, 'min_frekuensi' => 2]);
        $pilih2 = array_keys(array_filter($analisis2, fn ($r) => $r['pilih'] && $r['bisa']));
        $this->actingAs($purch)->post(route('procurement.import.proses', $token2), ['peta' => $peta, 'tahun' => 2026, 'buat_barang' => 1, 'min_frekuensi' => 2, 'pilih' => $pilih2]);
        $this->assertSame($jumlahSup, Pemasok::query()->count());
        $this->assertSame($jumlahProduk, DB::table('produk')->count());
        $this->assertSame(4, HargaSupplierHistory::query()->where('sumber', 'IMPORT')->count());
    }
}
