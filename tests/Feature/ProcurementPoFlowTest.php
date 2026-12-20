<?php

namespace Tests\Feature;

use App\Models\HargaSupplierHistory;
use App\Models\Pemasok;
use App\Models\PesananPembelian;
use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Alur HTTP end-to-end vendor → PO (PR disetujui → bandingkan → draft → terbit → batal/revisi). Butuh MySQL yang sudah dimigrasi (migrasi lama tidak
 * kompatibel dengan sqlite), jadi dilewati otomatis di CI sqlite. Jalankan lokal dengan:
 *   DB_CONNECTION=mysql DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementPoFlowTest.php
 */
class ProcurementPoFlowTest extends TestCase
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

    private function prDisetujui(array $items): PermintaanBarang
    {
        $pr = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'PR-T-' . uniqid(), 'cabang_id' => $this->cabangId, 'perusahaan_id' => $this->perusahaanId,
            'departemen_id' => $this->departemenId, 'kategori_budget_id' => $this->kategoriId, 'tanggal_permintaan' => today(),
            'status' => PermintaanBarang::STATUS_DISETUJUI, 'dibuat_oleh' => $this->user('Pemohon ' . uniqid(), 'Pemohon')->id,
        ]);
        foreach ($items as $qty) {
            $pr->items()->create(['produk_id' => $this->produkId, 'qty' => $qty, 'harga_estimasi' => 100000, 'satuan' => 'Roll']);
        }

        return $pr;
    }

    public function test_vendor_dibuat_dan_diubah_lewat_http(): void
    {
        $purch = $this->user('Purch', 'Purchasing');
        $this->actingAs($purch)->post(route('procurement.vendor.store'), [
            'nama' => 'CV Kertas Jaya', 'tipe' => 'SUPPLIER', 'top_kode' => 'NET14', 'lead_time_hari' => 5, 'whatsapp' => '0812-3456-7890', 'status' => 1,
        ])->assertRedirect();

        $v = Pemasok::query()->where('nama', 'CV Kertas Jaya')->firstOrFail();
        $this->assertSame(14, (int) $v->credit_terms_hari);
        $this->assertMatchesRegularExpression('/^SUP-\d{4}$/', $v->kode);
        $this->actingAs($purch)->get(route('procurement.vendor.index', ['q' => 'Kertas']))->assertOk()->assertSee('CV Kertas Jaya');
        $this->actingAs($purch)->get(route('procurement.vendor.show', $v->id))->assertOk();
        $this->actingAs($purch)->put(route('procurement.vendor.update', $v->id), [
            'nama' => 'CV Kertas Jaya', 'tipe' => 'TOKO_LOKAL', 'top_kode' => 'CASH', 'lead_time_hari' => 1, 'status' => 1,
        ])->assertRedirect();
        $this->assertSame('TOKO_LOKAL', $v->fresh()->tipe);

        // Pemohon biasa tidak boleh mengelola vendor.
        $this->actingAs($this->user('Pemohon', 'Pemohon'))->get(route('procurement.vendor.index'))->assertForbidden();
    }

    public function test_dua_pr_digabung_jadi_po_terbit_pdf_whatsapp_lalu_dibatalkan(): void
    {
        $purch = $this->user('Purch', 'Purchasing');
        DB::table('perusahaan')->where('id', $this->perusahaanId)->update(['kode_po' => 'CKU']);
        $vendor = Pemasok::query()->create(['kode' => 'SUP-T' . random_int(100, 999), 'nama' => 'Vendor Tes', 'tipe' => 'SUPPLIER', 'top_kode' => 'NET7',
            'lead_time_hari' => 3, 'whatsapp' => '081234567890', 'status' => true]);
        $pr1 = $this->prDisetujui([10]);
        $pr2 = $this->prDisetujui([5]);

        $this->actingAs($purch)->get(route('procurement.po.antrean'))->assertOk()->assertSee($pr1->nomor_permintaan)->assertSee($pr2->nomor_permintaan);

        $i1 = $pr1->items()->first();
        $i2 = $pr2->items()->first();
        $this->actingAs($purch)->get(route('procurement.po.bandingkan', ['item' => [$i1->id, $i2->id]]))->assertOk()->assertSee('Kanvas 44 inch');

        $this->actingAs($purch)->post(route('procurement.po.store'), [
            'cabang_id' => $this->cabangId,
            'baris' => [
                ['item_id' => $i1->id, 'pilih' => 1, 'qty' => 10, 'pemasok_id' => $vendor->id, 'harga' => 90000, 'diskon' => 0],
                ['item_id' => $i2->id, 'pilih' => 1, 'qty' => 5, 'pemasok_id' => $vendor->id, 'harga' => 90000, 'diskon' => 0],
            ],
        ])->assertRedirect();

        $this->assertSame(1, PesananPembelian::query()->where('pemasok_id', $vendor->id)->count(), 'digabung jadi satu PO');
        $po = PesananPembelian::query()->where('pemasok_id', $vendor->id)->firstOrFail();
        $this->assertMatchesRegularExpression('#^\d{6}/1/CKU$#', $po->nomor_po);
        $this->assertSame(2, $po->items()->count());
        $this->assertEquals(1350000, $po->grand_total);
        $this->assertSame('SELESAI_PO', $pr1->fresh()->status);
        $this->assertSame('SELESAI_PO', $pr2->fresh()->status);

        // Edit draft: PPN + ongkir, qty baris 2 dikurangi → PR2 menjadi sebagian.
        $baris2 = $po->items()->orderBy('id')->get()[1];
        $this->actingAs($purch)->get(route('procurement.po.edit', $po->id))->assertOk();
        $this->actingAs($purch)->put(route('procurement.po.update', $po->id), [
            'cabang_id' => $this->cabangId, 'tanggal_po' => today()->toDateString(), 'top_kode' => 'NET7', 'ppn_aktif' => 1, 'ongkir' => 20000,
            'baris' => [
                $po->items()->orderBy('id')->first()->id => ['qty' => 10, 'harga' => 90000, 'diskon' => 0],
                $baris2->id => ['qty' => 3, 'harga' => 90000, 'diskon' => 0],
            ],
        ])->assertRedirect(route('procurement.po.show', $po->id));
        $po->refresh();
        $this->assertEquals(1170000, $po->subtotal);
        $this->assertEquals(128700, $po->ppn_nilai);
        $this->assertEquals(1170000 + 128700 + 20000, $po->grand_total);
        $this->assertSame('SEBAGIAN_PO', $pr2->fresh()->status);

        $this->actingAs($purch)->post(route('procurement.po.terbitkan', $po->id))->assertRedirect();
        $this->assertSame('ORDERED', $po->fresh()->status);
        $this->assertSame(2, HargaSupplierHistory::query()->where('pesanan_pembelian_id', $po->id)->count());

        // PDF internal & tautan WhatsApp bertanda tangan.
        $this->actingAs($purch)->get(route('procurement.po.pdf', $po->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($purch)->get(route('procurement.po.show', $po->id))->assertOk()->assertSee('wa.me/6281234567890', false);
        $this->get(route('po.pdf-publik', $po->id))->assertForbidden(); // tanpa signature
        $url = URL::temporarySignedRoute('po.pdf-publik', now()->addDay(), ['pesananPembelian' => $po->id]);
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');

        // PO terbit tidak bisa diedit; batal wajib alasan dan membebaskan qty.
        $this->actingAs($purch)->get(route('procurement.po.edit', $po->id))->assertRedirect(route('procurement.po.show', $po->id));
        $this->actingAs($purch)->post(route('procurement.po.batalkan', $po->id), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->actingAs($purch)->post(route('procurement.po.batalkan', $po->id), ['alasan' => 'Salah vendor'])->assertRedirect();
        $this->assertSame('CANCELLED', $po->fresh()->status);
        $this->assertSame('DISETUJUI', $pr1->fresh()->status);
        $this->assertSame(0, HargaSupplierHistory::query()->where('pesanan_pembelian_id', $po->id)->count());

        $this->actingAs($purch)->get(route('procurement.po.index'))->assertOk()->assertSee($po->nomor_po);
    }

    public function test_item_baru_ditautkan_ke_master_dan_legacy_po_dialihkan(): void
    {
        $purch = $this->user('Purch', 'Purchasing');
        $pr = $this->prDisetujui([]);
        $item = $pr->items()->create(['produk_id' => null, 'is_item_baru' => true, 'nama_bebas' => 'Lakban', 'qty' => 2, 'satuan' => 'pack']);

        $this->actingAs($purch)->get(route('procurement.po.antrean'))->assertOk()->assertSee('Tautkan ke master');
        $this->actingAs($purch)->post(route('procurement.po.tautkan'), ['item_id' => $item->id, 'produk_id' => $this->produkId])->assertRedirect();
        $this->assertSame($this->produkId, (int) $item->fresh()->produk_id);

        // Role lama yang masih memegang izin menu Pesanan Pembelian diarahkan ke alur baru.
        DB::table('permission_role')->insert([
            'role_id' => $purch->role_id, 'permission_id' => \App\Models\Permission::query()->firstOrCreate(
                ['kode' => 'pembelian.pesanan.create'], ['modul' => 'pembelian.pesanan', 'aksi' => 'create', 'label' => 'Tambah Pesanan Pembelian']
            )->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($purch->fresh())->get(route('pembelian.pesanan.create'))->assertRedirect(route('procurement.po.antrean'));
    }

    public function test_user_tanpa_izin_po_ditolak(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->actingAs($pemohon)->get(route('procurement.po.index'))->assertForbidden();
        $this->actingAs($pemohon)->get(route('procurement.po.antrean'))->assertForbidden();
        $this->actingAs($pemohon)->post(route('procurement.po.store'), [])->assertForbidden();
    }
}
