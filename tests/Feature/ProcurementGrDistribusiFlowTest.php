<?php

namespace Tests\Feature;

use App\Models\Distribusi;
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
 * Alur HTTP end-to-end GR → stok → distribusi → konfirmasi → PR selesai, plus stok min/max. Butuh MySQL yang sudah dimigrasi (migrasi lama tidak
 * kompatibel dengan sqlite), jadi dilewati otomatis di CI sqlite. Jalankan lokal dengan:
 *   DB_CONNECTION=mysql DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementGrDistribusiFlowTest.php
 */
class ProcurementGrDistribusiFlowTest extends TestCase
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

    public function test_gr_parsial_via_http_menambah_stok_dan_bisa_dibatalkan(): void
    {
        Storage::fake('local');
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $inv = $this->user('Inventory', 'Inventory');
        [$pr, $item, $po] = $this->poTerbit($pemohon);
        $poItem = $po->items()->first();

        $this->actingAs($inv)->get(route('procurement.gr.index'))->assertOk()->assertSee($po->nomor_po)->assertSee('Input Penerimaan Barang');
        $this->actingAs($inv)->get(route('procurement.gr.create', $po->id))->assertOk()->assertSee('Kanvas 44 inch');

        // Over-receive ditolak dan tidak menyisakan berkas.
        $this->actingAs($inv)->post(route('procurement.gr.store', $po->id), [
            'tanggal_penerimaan' => today()->toDateString(), 'baris' => [$poItem->id => ['qty' => 11]],
            'foto_surat_jalan' => UploadedFile::fake()->image('sj.jpg'),
        ])->assertSessionHasErrors('gr');
        $this->assertSame([], Storage::disk('local')->allFiles('procurement/gr'));
        $this->assertSame(0, StokCabang::query()->where('produk_id', $this->produkId)->count());

        $this->actingAs($inv)->post(route('procurement.gr.store', $po->id), [
            'tanggal_penerimaan' => today()->toDateString(), 'nomor_surat_jalan' => 'SJ-001',
            'baris' => [$poItem->id => ['qty' => 6, 'reject' => 1, 'alasan_reject' => 'Sobek']],
            'foto_surat_jalan' => UploadedFile::fake()->image('sj.jpg'), 'foto_barang' => UploadedFile::fake()->image('brg.jpg'),
        ])->assertRedirect();

        $gr = PenerimaanBarang::query()->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^GR-\d{4}-\d{4}$/', $gr->nomor_penerimaan);
        $this->assertEquals(6, StokCabang::query()->where(['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId])->value('qty'));
        $this->assertSame('PARTIAL_RECEIVED', $po->fresh()->status);
        $this->assertEquals(6, $item->fresh()->qty_diterima);

        $this->actingAs($inv)->get(route('procurement.gr.show', $gr->id))->assertOk()->assertSee('Sobek')->assertSee('SJ-001');
        $this->actingAs($inv)->get(route('procurement.gr.foto', [$gr->id, 'surat-jalan']))->assertOk();
        $this->actingAs($pemohon)->get(route('procurement.gr.foto', [$gr->id, 'surat-jalan']))->assertForbidden();

        // Batal wajib alasan; stok dikembalikan.
        $this->actingAs($inv)->post(route('procurement.gr.batalkan', $gr->id), ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->actingAs($inv)->post(route('procurement.gr.batalkan', $gr->id), ['alasan' => 'Salah input'])->assertRedirect();
        $this->assertEquals(0, StokCabang::query()->where(['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId])->value('qty'));
        $this->assertSame('ORDERED', $po->fresh()->status);
    }

    public function test_distribusi_end_to_end_lewat_http_dan_pr_selesai(): void
    {
        $tujuanId = DB::table('cabang')->insertGetId([
            'kode' => 'TD' . random_int(100, 999), 'perusahaan_id' => $this->perusahaanId, 'nama' => 'Cabang Tujuan', 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pemohon = $this->user('Pemohon', 'Pemohon', false);
        DB::table('cabang_user')->insert(['cabang_id' => $tujuanId, 'user_id' => $pemohon->id, 'created_at' => now(), 'updated_at' => now()]);
        $inv = $this->user('Inventory', 'Inventory');
        $orang = $this->user('Orang Lain', 'Pemohon', false);

        [$pr, $item, $po] = $this->poTerbit($pemohon);
        $pr->update(['cabang_id' => $tujuanId]);
        $this->actingAs($inv)->post(route('procurement.gr.store', $po->id), [
            'tanggal_penerimaan' => today()->toDateString(), 'baris' => [$po->items()->first()->id => ['qty' => 10]],
        ])->assertRedirect();
        $this->assertSame('SELESAI_PO', $pr->fresh()->status);

        $this->actingAs($inv)->get(route('procurement.distribusi.index'))->assertOk()->assertSee($pr->nomor_permintaan);
        $this->actingAs($inv)->get(route('procurement.distribusi.create', $pr->id))->assertOk();
        $this->actingAs($inv)->post(route('procurement.distribusi.store', $pr->id), [
            'gudang_id' => $this->cabangId, 'cabang_tujuan_id' => $tujuanId, 'qty' => [$item->id => 10],
        ])->assertRedirect();

        $d = Distribusi::query()->latest('id')->firstOrFail();
        $this->assertSame('DRAFT', $d->status);
        $this->actingAs($inv)->post(route('procurement.distribusi.kirim', $d->id))->assertRedirect();
        $this->assertEquals(0, StokCabang::query()->where(['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId])->value('qty'));

        // Hanya pemohon/penerima yang berhak mengonfirmasi.
        $itemD = $d->items()->first();
        $this->actingAs($orang)->post(route('procurement.distribusi.konfirmasi', $d->id), ['item' => [$itemD->id => ['qty_diterima' => 10]]])->assertForbidden();
        $this->actingAs($pemohon)->get(route('procurement.distribusi.show', $d->id))->assertOk()->assertSee('Konfirmasi Barang Diterima');
        $this->actingAs($pemohon)->post(route('procurement.distribusi.konfirmasi', $d->id), ['item' => [$itemD->id => ['qty_diterima' => 10]]])->assertRedirect();

        $this->assertEquals(10, StokCabang::query()->where(['produk_id' => $this->produkId, 'cabang_id' => $tujuanId])->value('qty'));
        $this->assertSame('DITERIMA', $d->fresh()->status);
        $this->assertSame('SELESAI', $pr->fresh()->status);
        $this->actingAs($pemohon)->get(route('procurement.notifikasi.index'))->assertOk()->assertSee('PR selesai');
    }

    public function test_stok_min_maks_saran_reorder_dan_prefill_pr(): void
    {
        $inv = $this->user('Inventory', 'Inventory');
        DB::table('stok_cabang')->insert(['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId, 'qty' => 3, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($inv)->post(route('procurement.stok.batas'), ['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId, 'stok_minimum' => 5, 'stok_maksimum' => 2])
            ->assertSessionHasErrors('stok_maksimum');
        $this->actingAs($inv)->post(route('procurement.stok.batas'), ['produk_id' => $this->produkId, 'cabang_id' => $this->cabangId, 'stok_minimum' => 5, 'stok_maksimum' => 20])->assertRedirect();

        // Stok 3 ≤ min 5 → Menipis, saran = 20 − 3 = 17.
        $this->actingAs($inv)->get(route('procurement.stok.index', ['cabang_id' => $this->cabangId]))
            ->assertOk()->assertSee('Kanvas 44 inch')->assertSee('Menipis')->assertSee('Buat PR (17)');
        $this->actingAs($inv)->get(route('procurement.stok.index', ['cabang_id' => $this->cabangId, 'status' => 'MENIPIS']))->assertOk()->assertSee('Kanvas 44 inch');
        $this->actingAs($inv)->get(route('procurement.stok.index', ['cabang_id' => $this->cabangId, 'status' => 'HABIS']))->assertOk()->assertDontSee('Kanvas 44 inch');
        $this->actingAs($inv)->get(route('procurement.stok.kartu', [$this->produkId, 'cabang_id' => $this->cabangId]))->assertOk();
        $this->actingAs($inv)->get(route('procurement.home'))->assertOk()->assertSee('Peringatan Stok Menipis')->assertSee('Kanvas 44 inch');

        // Saran PO yang sedang dipesan mengurangi qty saran.
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->poTerbit($pemohon, 5);
        $this->actingAs($inv)->get(route('procurement.stok.index', ['cabang_id' => $this->cabangId]))->assertSee('Buat PR (12)');

        $purch = $this->user('Purch', 'Purchasing');
        $this->actingAs($purch)->get(route('procurement.pr.create', ['cabang_id' => $this->cabangId, 'isi' => [$this->produkId => 17]]))
            ->assertOk()->assertSee('Kanvas 44 inch')->assertSee('17');
    }

    public function test_izin_gr_distribusi_dan_stok_ditegakkan(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->actingAs($pemohon)->get(route('procurement.gr.index'))->assertForbidden();
        $this->actingAs($pemohon)->get(route('procurement.stok.index'))->assertOk();
        $this->actingAs($pemohon)->post(route('procurement.stok.batas'), [])->assertForbidden();
        $this->actingAs($pemohon)->get(route('procurement.distribusi.index'))->assertOk();
    }
}
