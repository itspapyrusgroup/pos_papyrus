<?php

namespace Tests\Feature;

use App\Models\FakturPembelian;
use App\Models\ReturPembelian;
use App\Models\PenerimaanBarang;
use App\Models\StokCabang;
use App\Services\Procurement\PurchaseOrderService;
use App\Models\Pemasok;
use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Tagihan supplier (faktur, pembayaran, hutang) dan retur di modul Purchasing. Butuh MySQL yang sudah dimigrasi (migrasi lama tidak
 * kompatibel dengan sqlite), jadi dilewati otomatis di CI sqlite. Jalankan lokal dengan:
 *   DB_CONNECTION=mysql DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementTagihanReturTest.php
 */
class ProcurementTagihanReturTest extends TestCase
{
    use DatabaseTransactions;

    private int $cabangId;
    private int $perusahaanId;
    private int $departemenId;
    private int $kategoriId;
    private int $produkId;

    protected function setUp(): void
    {
        parent::setUp();
        // Role uji dianggap pengaju PR (aturan produksi: SPV Front, SPV Produksi, Manager Area; diuji di ProcurementPrPengajuTest).
        config(['procurement.pr_pengaju_roles' => ['Pemohon', 'Supervisor', 'Purchasing', 'Inventory', 'Manager Purchasing', 'Owner', 'Finance']]);

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL yang sudah dimigrasi.');
        }

        // Role id 1 diperlakukan sebagai Super Admin oleh aplikasi; pastikan ia tidak terambil role uji pada DB yang baru dimigrasi.
        Role::query()->firstOrCreate(['nama' => 'Super Admin'], ['status' => true]);
        $this->seed(ProcurementSeeder::class);
        config(['sync.app_mode' => 'cloud_center']); // pengadaan hanya berjalan di server pusat

        $this->perusahaanId = DB::table('perusahaan')->insertGetId([
            'kode' => 'T' . random_int(100, 999), 'nama' => 'CV Tes', 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->cabangId = DB::table('cabang')->insertGetId([
            'kode' => 'TC' . random_int(100, 999), 'perusahaan_id' => $this->perusahaanId, 'nama' => 'Cabang Tes', 'no_hp' => '08',
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->departemenId = (int) DB::table('departemen')->value('id');
        $this->kategoriId = (int) DB::table('kategori_budget')->value('id');

        $divisi = DB::table('divisi')->insertGetId(['nama' => 'Tes ' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $kodeKat = 'TK' . random_int(100, 999);
        DB::table('kategori_produk')->insert(['kode' => $kodeKat, 'id_divisi' => $divisi, 'nama' => 'Bahan Tes', 'tipe' => 'BARANG', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $satuan = DB::table('satuan')->insertGetId(['kode' => 'TS' . random_int(100, 999), 'nama' => 'Roll', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->produkId = DB::table('produk')->insertGetId([
            'kode' => 'BB-' . random_int(1000, 9999), 'nama' => 'Kanvas 44 inch', 'kategori_produk_kode' => $kodeKat, 'satuan_id' => $satuan,
            'track_stok' => 1, 'wajib_lampiran' => 0, 'harga_default' => 100000, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function user(string $nama, string $roleNama, bool $cabang = true): User
    {
        $u = User::query()->create([
            'name' => $nama, 'email' => uniqid() . '@t.test', 'username' => uniqid('u'), 'password' => 'x', 'status' => true,
            'role_id' => Role::query()->firstOrCreate(['nama' => $roleNama], ['status' => true])->id,
        ]);
        if ($cabang) {
            DB::table('cabang_user')->insert(['cabang_id' => $this->cabangId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $u;
    }

    private function poTerbit(User $pemohon, float $qty = 10): array
    {
        $vendor = Pemasok::query()->create(['kode' => 'SUP-G' . random_int(100, 999), 'nama' => 'Vendor G', 'tipe' => 'SUPPLIER', 'top_kode' => 'CASH', 'lead_time_hari' => 2, 'status' => true]);
        $pr = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'PR-G-' . uniqid(), 'cabang_id' => $this->cabangId, 'perusahaan_id' => $this->perusahaanId, 'departemen_id' => $this->departemenId,
            'kategori_budget_id' => $this->kategoriId, 'tanggal_permintaan' => today(), 'status' => PermintaanBarang::STATUS_DISETUJUI, 'dibuat_oleh' => $pemohon->id,
        ]);
        $item = $pr->items()->create(['produk_id' => $this->produkId, 'qty' => $qty, 'harga_estimasi' => 100000, 'satuan' => 'Roll']);
        $svc = app(PurchaseOrderService::class);
        $purch = $this->user('Purch ' . uniqid(), 'Purchasing');
        $po = $svc->buatDraft([['item_id' => $item->id, 'qty' => $qty, 'pemasok_id' => $vendor->id, 'harga' => 90000]], $this->cabangId, $purch)->first();

        return [$pr, $item, $svc->terbitkan($po, $purch)];
    }

    private function terimaGr(User $inv, $po, float $qty): PenerimaanBarang
    {
        $this->actingAs($inv)->post(route('procurement.gr.store', $po->id), [
            'tanggal_penerimaan' => today()->toDateString(), 'baris' => [$po->items()->first()->id => ['qty' => $qty]],
        ])->assertRedirect();

        return PenerimaanBarang::query()->latest('id')->firstOrFail();
    }

    public function test_faktur_pembayaran_dan_hutang(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $inv = $this->user('Inventory', 'Inventory');
        $fin = $this->user('Fin', 'Purchasing');
        [, , $po] = $this->poTerbit($pemohon, 10);
        $this->terimaGr($inv, $po, 6); // baru 6 dari 10 diterima

        $url = route('procurement.tagihan.store', $po->id);
        $base = ['tanggal_faktur' => today()->toDateString(), 'nomor_faktur_supplier' => 'INV-77'];

        // Melebihi barang diterima → ditolak
        $this->actingAs($fin)->post($url, $base + ['baris' => [$this->produkId => ['qty' => 8, 'harga' => 90000]]])->assertSessionHasErrors('tagihan');
        // Harga menyimpang >2% tanpa alasan → ditolak
        $this->actingAs($fin)->post($url, $base + ['baris' => [$this->produkId => ['qty' => 6, 'harga' => 100000]]])->assertSessionHasErrors('tagihan');
        $this->assertSame(0, FakturPembelian::query()->count());

        // Sesuai: qty 4 dulu
        $this->actingAs($fin)->post($url, $base + ['baris' => [$this->produkId => ['qty' => 4, 'harga' => 90000]]])->assertRedirect();
        $f = FakturPembelian::query()->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^FPB-\d{4}-\d{4}$/', $f->nomor_faktur);
        $this->assertEquals(360000, $f->total);

        // Nomor faktur vendor sama → ditolak (faktur ganda); sisa tagih hanya 2
        $this->actingAs($fin)->post($url, $base + ['baris' => [$this->produkId => ['qty' => 2, 'harga' => 90000]]])->assertSessionHasErrors('tagihan');
        $this->actingAs($fin)->post($url, ['nomor_faktur_supplier' => 'INV-78'] + $base + ['baris' => [$this->produkId => ['qty' => 3, 'harga' => 90000]]])->assertSessionHasErrors('tagihan');

        // Pembayaran: tidak boleh melebihi sisa, lalu sebagian, lalu lunas
        $bayar = route('procurement.tagihan.bayar', $f->id);
        $this->actingAs($fin)->post($bayar, ['tanggal_bayar' => today()->toDateString(), 'nominal' => 400000])->assertSessionHasErrors('tagihan');
        $this->actingAs($fin)->post($bayar, ['tanggal_bayar' => today()->toDateString(), 'nominal' => 100000, 'referensi' => 'TRF1'])->assertRedirect();
        $this->assertSame('PARTIAL', $f->fresh()->status);
        $this->actingAs($fin)->get(route('procurement.tagihan.index'))->assertOk()->assertSee('INV-77')->assertSee('Rp 260.000');
        $this->actingAs($fin)->post($bayar, ['tanggal_bayar' => today()->toDateString(), 'nominal' => 260000])->assertRedirect();
        $this->assertSame('PAID', $f->fresh()->status);

        // Faktur berbayar tidak bisa dibatalkan; batalkan pembayaran dulu
        $this->actingAs($fin)->post(route('procurement.tagihan.batalkan', $f->id), ['alasan' => 'salah'])->assertSessionHasErrors('tagihan');
        $b = $f->pembayaran()->orderByDesc('id')->first();
        $this->actingAs($fin)->post(route('procurement.tagihan.batal-bayar', $b->id), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->actingAs($fin)->post(route('procurement.tagihan.batal-bayar', $b->id), ['alasan' => 'Transfer gagal'])->assertRedirect();
        $this->assertSame('PARTIAL', $f->fresh()->status);

        // Izin: hanya baca bagi Owner (tidak ada tagihan.manage)
        $owner = $this->user('Owner', 'Owner');
        $this->actingAs($owner)->get(route('procurement.tagihan.show', $f->id))->assertOk();
        $this->actingAs($owner)->post($bayar, ['tanggal_bayar' => today()->toDateString(), 'nominal' => 1000])->assertForbidden();
        $this->actingAs($pemohon)->get(route('procurement.tagihan.index'))->assertForbidden();
    }

    public function test_retur_mengurangi_stok_dan_sisa_tagih_dan_bisa_dibatalkan(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $inv = $this->user('Inventory', 'Inventory');
        $fin = $this->user('Fin', 'Purchasing');
        [, , $po] = $this->poTerbit($pemohon, 10);
        $gr = $this->terimaGr($inv, $po, 10);
        $item = $gr->items()->first();
        $stok = fn () => (float) StokCabang::query()->where(['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId])->value('qty');
        $this->assertEquals(10, $stok());

        $url = route('procurement.retur.store', $gr->id);
        $this->actingAs($inv)->get(route('procurement.retur.index'))->assertOk()->assertSee($gr->nomor_penerimaan);
        $this->actingAs($inv)->post($url, ['tanggal_retur' => today()->toDateString(), 'baris' => [$item->id => ['qty' => 3]]])->assertSessionHasErrors('retur'); // tanpa alasan
        $this->actingAs($inv)->post($url, ['tanggal_retur' => today()->toDateString(), 'baris' => [$item->id => ['qty' => 11, 'alasan' => 'rusak']]])->assertSessionHasErrors('retur');
        $this->actingAs($inv)->post($url, ['tanggal_retur' => today()->toDateString(), 'baris' => [$item->id => ['qty' => 3, 'alasan' => 'rusak']]])->assertRedirect();

        $r = ReturPembelian::query()->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^RTB-\d{4}-\d{4}$/', $r->nomor_retur);
        $this->assertEquals(7, $stok());

        // Retur mengurangi barang yang boleh ditagih: 10 − 3 = 7
        $this->actingAs($fin)->post(route('procurement.tagihan.store', $po->id), ['tanggal_faktur' => today()->toDateString(), 'baris' => [$this->produkId => ['qty' => 8, 'harga' => 90000]]])->assertSessionHasErrors('tagihan');
        $this->actingAs($fin)->post(route('procurement.tagihan.store', $po->id), ['tanggal_faktur' => today()->toDateString(), 'baris' => [$this->produkId => ['qty' => 7, 'harga' => 90000]]])->assertRedirect();

        // Batalkan retur → stok kembali, sisa retur pulih
        $this->actingAs($inv)->post(route('procurement.retur.batal', $r->id), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->actingAs($inv)->post(route('procurement.retur.batal', $r->id), ['alasan' => 'Salah input'])->assertRedirect();
        $this->assertEquals(10, $stok());
        $this->actingAs($inv)->post(route('procurement.retur.batal', $r->id), ['alasan' => 'lagi'])->assertSessionHasErrors('retur');

        $this->actingAs($inv)->get(route('procurement.retur.show', $r->id))->assertOk()->assertSee('Dibatalkan');
        $this->actingAs($pemohon)->get(route('procurement.retur.index'))->assertForbidden();
    }

    public function test_rute_lama_diarahkan_ke_purchasing(): void
    {
        $admin = User::query()->where('role_id', 1)->first() ?? $this->user('Admin', 'Super Admin');
        $this->actingAs($admin)->get('/pembelian/faktur')->assertRedirect(route('procurement.tagihan.index'));
        $this->actingAs($admin)->get('/pembelian/retur')->assertRedirect(route('procurement.retur.index'));
        $this->actingAs($admin)->get('/pembelian/pesanan')->assertRedirect(route('procurement.po.index'));
    }
}
