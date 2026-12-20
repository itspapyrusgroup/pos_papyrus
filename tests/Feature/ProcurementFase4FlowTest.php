<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\AuditLog;
use App\Models\HargaSupplierHistory;
use App\Services\Procurement\PurchaseOrderService;
use App\Models\Pemasok;
use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Alur HTTP end-to-end GR → stok → distribusi → konfirmasi → PR selesai, plus stok min/max. Butuh MySQL yang sudah dimigrasi (migrasi lama tidak
 * kompatibel dengan sqlite), jadi dilewati otomatis di CI sqlite. Jalankan lokal dengan:
 *   DB_CONNECTION=mysql DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementFase4FlowTest.php
 */
class ProcurementFase4FlowTest extends TestCase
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

    private function poDraft(User $pemohon, float $qty = 10, float $harga = 90000): array
    {
        $vendor = Pemasok::query()->create(['kode' => 'SUP-F' . random_int(100, 999), 'nama' => 'Vendor F ' . uniqid(), 'tipe' => 'SUPPLIER', 'top_kode' => 'CASH', 'lead_time_hari' => 2, 'status' => true]);
        $pr = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'PR-F-' . uniqid(), 'cabang_id' => $this->cabangId, 'perusahaan_id' => $this->perusahaanId, 'departemen_id' => $this->departemenId,
            'kategori_budget_id' => $this->kategoriId, 'tanggal_permintaan' => today(), 'status' => PermintaanBarang::STATUS_DISETUJUI, 'dibuat_oleh' => $pemohon->id,
        ]);
        $item = $pr->items()->create(['produk_id' => $this->produkId, 'qty' => $qty, 'harga_estimasi' => 100000, 'satuan' => 'Roll']);
        $purch = $this->user('Purch ' . uniqid(), 'Purchasing');
        $po = app(PurchaseOrderService::class)->buatDraft([['item_id' => $item->id, 'qty' => $qty, 'pemasok_id' => $vendor->id, 'harga' => $harga]], $this->cabangId, $purch)->first();

        return [$pr, $item, $po, $purch];
    }

    private function pagu(float $nominal): Budget
    {
        return Budget::query()->create(['periode' => now()->format('Y-m'), 'perusahaan_id' => $this->perusahaanId, 'kategori_budget_id' => $this->kategoriId, 'nominal' => $nominal]);
    }

    public function test_budget_mode_peringatan_meloloskan_dan_mencatat_audit(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->pagu(500000);
        config(['procurement.budget_mode' => 'warn']);
        [$pr, , $po, $purch] = $this->poDraft($pemohon); // 10 × 90.000 = 900.000 > 500.000

        $svc = app(PurchaseOrderService::class);
        $terbit = $svc->terbitkan($po, $purch);
        $this->assertSame('ORDERED', $terbit->status);
        $this->assertSame(1, AuditLog::query()->where(['entitas' => 'pesanan_pembelian', 'entitas_id' => $po->id, 'aksi' => 'peringatan_budget'])->count());

        // PR yang nilainya melewati pagu terdeteksi (komitmen 900.000 + PR 1.000.000 > 500.000).
        $cek = app(\App\Services\Procurement\BudgetService::class)->cekPr($pr->fresh());
        $this->assertTrue($cek['ada_pagu']);
        $this->assertTrue($cek['lewat']);
    }

    public function test_budget_mode_blokir_menolak_kecuali_izin_override(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->pagu(500000);
        config(['procurement.budget_mode' => 'block']);
        [, , $po, $purch] = $this->poDraft($pemohon);
        $svc = app(PurchaseOrderService::class);

        try {
            $svc->terbitkan($po, $purch);
            $this->fail('PO seharusnya diblokir.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('melewati pagu budget', $e->errors()['budget'][0]);
        }
        $this->assertSame('DRAFT', $po->fresh()->status);

        $owner = $this->user('Owner', 'Owner');
        $svc->terbitkan($po->fresh(), $owner);
        $this->assertSame('ORDERED', $po->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where(['entitas_id' => $po->id, 'aksi' => 'lewati_budget'])->count());
    }

    public function test_tanpa_pagu_tidak_dibatasi_dan_pagu_cukup_lolos(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        config(['procurement.budget_mode' => 'block']);
        [, , $po, $purch] = $this->poDraft($pemohon);
        $this->assertSame('ORDERED', app(PurchaseOrderService::class)->terbitkan($po, $purch)->status); // tidak ada pagu

        $this->pagu(2000000);
        [, , $po2, $purch2] = $this->poDraft($pemohon); // komitmen 900.000 + 900.000 = 1.800.000 ≤ 2.000.000
        $this->assertSame('ORDERED', app(PurchaseOrderService::class)->terbitkan($po2, $purch2)->status);
    }

    public function test_halaman_budget_dashboard_dan_izin(): void
    {
        $owner = $this->user('Owner', 'Owner');
        $this->actingAs($owner)->post(route('procurement.budget.store'), [
            'periode' => now()->format('Y-m'), 'perusahaan_id' => $this->perusahaanId, 'kategori_budget_id' => $this->kategoriId, 'nominal' => 1000000,
        ])->assertRedirect();
        $this->actingAs($owner)->post(route('procurement.budget.store'), [
            'periode' => now()->format('Y-m'), 'perusahaan_id' => $this->perusahaanId, 'kategori_budget_id' => $this->kategoriId, 'nominal' => 5,
        ])->assertSessionHasErrors('nominal'); // kombinasi sama

        $b = Budget::query()->where('perusahaan_id', $this->perusahaanId)->firstOrFail();
        $this->actingAs($owner)->put(route('procurement.budget.update', $b->id), ['nominal' => 2000000])->assertRedirect();
        $this->assertEquals(2000000, $b->fresh()->nominal);

        $pemohon = $this->user('Pemohon', 'Pemohon');
        [, , $po, $purch] = $this->poDraft($pemohon);
        app(PurchaseOrderService::class)->terbitkan($po, $purch);

        $this->actingAs($owner)->get(route('procurement.budget.index', ['perusahaan_id' => $this->perusahaanId]))->assertOk()->assertSee('Realisasi vs Pagu')->assertSee('45%');
        $this->actingAs($owner)->get(route('procurement.home', ['perusahaan_id' => $this->perusahaanId]))->assertOk()
            ->assertSee('Sisa Budget Tersedia')->assertSee('Rp 1.100.000')->assertSee('Tugas Saya');
        $this->actingAs($pemohon)->get(route('procurement.budget.index'))->assertForbidden();
        $this->actingAs($pemohon)->post(route('procurement.budget.store'), [])->assertForbidden();

        $this->actingAs($owner)->post(route('procurement.budget.salin'), ['dari' => now()->format('Y-m'), 'ke' => now()->addMonth()->format('Y-m')])->assertRedirect();
        $this->assertSame(1, Budget::query()->where('periode', now()->addMonth()->format('Y-m'))->count());
        $this->actingAs($owner)->delete(route('procurement.budget.destroy', $b->id))->assertRedirect();
    }

    public function test_semua_laporan_tampil_dan_bisa_diekspor(): void
    {
        $owner = $this->user('Owner', 'Owner');
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->pagu(2000000);
        [, , $po, $purch] = $this->poDraft($pemohon);
        $po = app(PurchaseOrderService::class)->terbitkan($po, $purch);
        $inv = $this->user('Inv', 'Inventory');
        $this->actingAs($inv)->post(route('procurement.gr.store', $po->id), ['tanggal_penerimaan' => today()->toDateString(), 'baris' => [$po->items()->first()->id => ['qty' => 4, 'reject' => 1, 'alasan_reject' => 'Sobek']]])->assertRedirect();

        $this->actingAs($owner)->get(route('procurement.laporan.index'))->assertOk();
        foreach (array_keys(\App\Services\Procurement\LaporanService::DAFTAR) + ['a' => 0] as $k) {
        }
        foreach (['pr-outstanding', 'po-outstanding', 'pengeluaran', 'harga', 'vendor', 'leadtime', 'budget', 'akuntansi-po', 'akuntansi-gr'] as $kode) {
            $this->actingAs($owner)->get(route('procurement.laporan.show', $kode))->assertOk();
            $r = $this->actingAs($owner)->get(route('procurement.laporan.export', [$kode, 'xlsx']));
            $r->assertOk();
            $this->assertStringContainsString('spreadsheetml', $r->headers->get('content-type'));
            $this->actingAs($owner)->get(route('procurement.laporan.export', [$kode, 'csv']))->assertOk();
        }
        $this->actingAs($owner)->get(route('procurement.laporan.show', 'po-outstanding'))->assertSee($po->nomor_po)->assertSee('Vendor F');
        $this->actingAs($owner)->get(route('procurement.laporan.show', 'pengeluaran', ['dimensi' => 'kategori']))->assertOk();
        $this->actingAs($owner)->get(route('procurement.laporan.show', 'akuntansi-gr') . '?dari=' . today()->toDateString())->assertSee($po->nomor_po)->assertSee('Kanvas 44 inch');
        $this->actingAs($owner)->get(route('procurement.laporan.show', 'vendor'))->assertSee('Vendor F');
        $this->actingAs($owner)->get(route('procurement.laporan.show', 'tidak-ada'))->assertNotFound();
        $this->actingAs($pemohon)->get(route('procurement.laporan.index'))->assertForbidden();
    }

    public function test_import_supplier_mendeteksi_duplikat_dan_nama_mirip(): void
    {
        Storage::fake('local');
        $purch = $this->user('Purch', 'Purchasing');
        Pemasok::query()->create(['kode' => 'SUP-9001', 'nama' => 'Shopee', 'tipe' => 'MARKETPLACE', 'top_kode' => 'CASH', 'status' => true]);

        $csv = "Nama Supplier,Telepon,Tipe\nSHOOPEE,0811,Marketplace\nPT Baru Jaya,0812,Supplier Tetap\npt baru jaya,0812,\nBaru Jayaa,0813,\n,0814,\nToko Lain,0815,Toko Lokal\n";
        $res = $this->actingAs($purch)->post(route('procurement.import.unggah'), ['jenis' => 'supplier', 'berkas' => UploadedFile::fake()->createWithContent('sup.csv', $csv)]);
        $res->assertRedirect();
        $url = $res->headers->get('Location');

        $prev = $this->actingAs($purch)->get($url)->assertOk();
        $prev->assertSee('Sudah ada: Shopee')->assertSee('Nama supplier kosong')->assertSee('Sama/mirip dengan baris');

        $token = basename($url);
        $this->actingAs($this->user('Lain', 'Purchasing'))->get($url)->assertForbidden(); // berkas milik user lain

        $peta = ['nama' => 0, 'telepon' => 1, 'tipe' => 2];
        $this->actingAs($purch)->post(route('procurement.import.proses', $token), ['peta' => $peta, 'pilih' => [3, 7, 99]])->assertRedirect(route('procurement.import.hasil', $token));

        $this->assertSame(1, Pemasok::query()->where('nama', 'PT Baru Jaya')->count());
        $this->assertSame(1, Pemasok::query()->where('nama', 'Toko Lain')->count());
        $this->assertSame('SUPPLIER', Pemasok::query()->where('nama', 'PT Baru Jaya')->value('tipe'));
        $this->assertSame('TOKO_LOKAL', Pemasok::query()->where('nama', 'Toko Lain')->value('tipe'));
        $this->assertSame(1, Pemasok::query()->where('nama', 'like', '%hopee%')->count()); // duplikat tidak dibuat
        $this->assertSame(0, Pemasok::query()->where('nama', 'Baru Jayaa')->count()); // mirip: tidak dicentang
        $this->actingAs($purch)->get(route('procurement.import.hasil', $token))->assertOk()->assertSee('Sudah ada: Shopee');
        $this->actingAs($purch)->get($url)->assertStatus(410); // berkas sudah diproses
    }

    public function test_import_riwayat_pembelian_menjadi_harga_awal_tanpa_mutasi_stok(): void
    {
        Storage::fake('local');
        $purch = $this->user('Purch', 'Purchasing');
        $kode = DB::table('produk')->where('id', $this->produkId)->value('kode');
        Pemasok::query()->create(['kode' => 'SUP-9002', 'nama' => 'Interdelta', 'tipe' => 'SUPPLIER', 'top_kode' => 'CASH', 'status' => true]);
        $bu = DB::table('perusahaan')->where('id', $this->perusahaanId)->value('kode');

        $csv = "Tanggal,Supplier,Kode Barang,Qty,Satuan,Harga,No PO,BU\n"
            . "15/05/2026,INTERDELTA,{$kode},10,Roll,\"1.250.000\",PO-1,{$bu}\n"   // jelas dd/mm
            . "4 Mei 2026,Interdelta,{$kode},5,Roll,1100000,PO-2,{$bu}\n"           // teks bulan
            . "04/05/2026,Interdelta,{$kode},2,Roll,1000000,PO-3,{$bu}\n"           // ambigu
            . "15/05/2026,Interdelta,{$kode},10,Roll,\"1.250.000\",PO-1,{$bu}\n"   // duplikat dalam berkas
            . "01/02/2026,Interdelta,BARANG-TAK-ADA,1,Roll,1000,PO-4,{$bu}\n"       // barang tidak ada
            . "tidak jelas,Interdelta,{$kode},1,Roll,1000,PO-5,{$bu}\n"             // tanggal salah
            . "20/06/2026,Supplier Anyar,{$kode},3,Roll,900000,PO-6,{$bu}\n";       // supplier baru
        $res = $this->actingAs($purch)->post(route('procurement.import.unggah'), ['jenis' => 'riwayat', 'berkas' => UploadedFile::fake()->createWithContent('riwayat.csv', $csv)]);
        $url = $res->headers->get('Location');
        $token = basename($url);

        $this->actingAs($purch)->get($url . '?buat_barang=0')->assertOk()->assertSee('Ambigu')->assertSee('tidak ditemukan di master barang')->assertSee('Supplier baru')->assertSee('tidak dikenali');

        $stokSebelum = DB::table('kartu_stok')->count();
        $peta = ['tanggal' => 0, 'supplier' => 1, 'barang' => 2, 'qty' => 3, 'satuan' => 4, 'harga' => 5, 'nomor_po' => 6, 'badan_usaha' => 7];
        // Baris 2,3,7,8 siap; baris 4 (ambigu) sengaja tidak dicentang.
        $this->actingAs($purch)->post(route('procurement.import.proses', $token), ['peta' => $peta, 'tahun' => 2026, 'pilih' => [2, 3, 5, 8]])->assertRedirect();

        $h = HargaSupplierHistory::query()->where('sumber', 'IMPORT')->orderBy('tanggal')->get();
        $this->assertCount(3, $h); // baris 2, 3, 8 (baris 5 = duplikat berkas tidak bisa diimpor)
        $this->assertSame(['2026-05-04', '2026-05-15', '2026-06-20'], $h->map(fn ($x) => $x->tanggal->toDateString())->all());
        $this->assertEquals(1250000, $h[1]->harga);
        $this->assertSame($this->perusahaanId, (int) $h[1]->perusahaan_id);
        $this->assertSame(1, Pemasok::query()->where('nama', 'Supplier Anyar')->count());
        $this->assertSame($stokSebelum, DB::table('kartu_stok')->count()); // tanpa mutasi stok

        // Impor ulang berkas yang sama: semua yang sudah ada terdeteksi duplikat.
        $res2 = $this->actingAs($purch)->post(route('procurement.import.unggah'), ['jenis' => 'riwayat', 'berkas' => UploadedFile::fake()->createWithContent('riwayat.csv', $csv)]);
        $this->actingAs($purch)->get($res2->headers->get('Location'))->assertSee('Sudah ada di riwayat harga');
        $this->actingAs($this->user('Pemohon', 'Pemohon'))->get(route('procurement.import.index'))->assertForbidden();
    }
}
