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
 * Backlog kecil: tutup PR, kode PO per badan usaha, pratinjau budget di form PR. Butuh MySQL yang sudah dimigrasi (migrasi lama tidak
 * kompatibel dengan sqlite), jadi dilewati otomatis di CI sqlite. Jalankan lokal dengan:
 *   DB_CONNECTION=mysql DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementBacklogFlowTest.php
 */
class ProcurementBacklogFlowTest extends TestCase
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

    private function pr(string $status, User $pemohon): PermintaanBarang
    {
        $pr = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'PR-B-' . uniqid(), 'cabang_id' => $this->cabangId, 'perusahaan_id' => $this->perusahaanId, 'departemen_id' => $this->departemenId,
            'kategori_budget_id' => $this->kategoriId, 'tanggal_permintaan' => today(), 'status' => $status, 'dibuat_oleh' => $pemohon->id,
        ]);
        $pr->items()->create(['produk_id' => $this->produkId, 'qty' => 10, 'harga_estimasi' => 100000, 'satuan' => 'Roll', 'qty_po' => 4]);

        return $pr;
    }

    public function test_tutup_pr_wajib_alasan_dan_hanya_untuk_status_sebagian_atau_selesai_po(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $purch = $this->user('Purch', 'Purchasing');
        $pr = $this->pr(PermintaanBarang::STATUS_SEBAGIAN_PO, $pemohon);

        $this->actingAs($pemohon)->post(route('procurement.pr.tutup', $pr->id), ['alasan' => 'x'])->assertForbidden();
        $this->actingAs($purch)->post(route('procurement.pr.tutup', $pr->id), [])->assertSessionHasErrors('alasan');
        $this->assertSame('SEBAGIAN_PO', $pr->fresh()->status);

        $this->actingAs($purch)->post(route('procurement.pr.tutup', $pr->id), ['alasan' => 'Sisa dibatalkan vendor'])->assertRedirect();
        $this->assertSame('SELESAI', $pr->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('aksi', 'tutup')->where('entitas_id', $pr->id)->exists());

        // Tidak bisa ditutup dua kali / dari status lain.
        $draft = $this->pr(PermintaanBarang::STATUS_DRAFT, $pemohon);
        $this->actingAs($purch)->post(route('procurement.pr.tutup', $pr->id), ['alasan' => 'lagi'])->assertSessionHasErrors();
        $this->actingAs($purch)->post(route('procurement.pr.tutup', $draft->id), ['alasan' => 'tes'])->assertSessionHasErrors();
        $this->assertSame('DRAFT', $draft->fresh()->status);
    }

    public function test_kode_po_per_badan_usaha_divalidasi_dan_dipakai_nomor_po(): void
    {
        $owner = $this->user('Admin', 'Super Admin', false); // izin pengaturan hanya dimiliki admin
        $url = route('procurement.pengaturan.perusahaan.update', $this->perusahaanId);

        $this->actingAs($owner)->put($url, ['kode_po' => 'ab c'])->assertSessionHasErrors('kode_po');
        $this->actingAs($owner)->put($url, ['kode_po' => 'cku'])->assertSessionHasNoErrors();
        $this->assertSame('CKU', DB::table('perusahaan')->where('id', $this->perusahaanId)->value('kode_po'));

        $lain = DB::table('perusahaan')->insertGetId(['kode' => 'L' . random_int(100, 999), 'nama' => 'CV Lain', 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->put(route('procurement.pengaturan.perusahaan.update', $lain), ['kode_po' => 'CKU'])->assertSessionHasErrors('kode_po');

        $this->actingAs($owner)->put($url, ['kode_po' => ''])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('perusahaan')->where('id', $this->perusahaanId)->value('kode_po'));

        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->actingAs($pemohon)->put($url, ['kode_po' => 'ZZZ'])->assertForbidden();
    }

    public function test_pratinjau_budget_di_endpoint_jalur(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $q = ['total' => 900000, 'perusahaan_id' => $this->perusahaanId, 'kategori_budget_id' => $this->kategoriId, 'cabang_id' => $this->cabangId];

        $this->actingAs($pemohon)->getJson(route('procurement.pr.jalur', $q))->assertOk()->assertJsonPath('budget', null);

        Budget::query()->create(['periode' => now()->format('Y-m'), 'perusahaan_id' => $this->perusahaanId, 'kategori_budget_id' => $this->kategoriId, 'nominal' => 500000]);
        config(['procurement.budget_mode' => 'block']);
        $this->actingAs($pemohon)->getJson(route('procurement.pr.jalur', $q))->assertOk()
            ->assertJsonPath('budget.lewat', true)->assertJsonPath('budget.mode', 'block')->assertJsonPath('budget.sisa', -400000);

        $q['total'] = 100000;
        $this->actingAs($pemohon)->getJson(route('procurement.pr.jalur', $q))->assertJsonPath('budget.lewat', false);
    }
}
