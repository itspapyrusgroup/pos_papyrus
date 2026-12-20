<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Alur HTTP end-to-end PR → approval. Butuh MySQL yang sudah dimigrasi (migrasi lama tidak
 * kompatibel dengan sqlite), jadi dilewati otomatis di CI sqlite. Jalankan lokal dengan:
 *   DB_CONNECTION=mysql DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementPrFlowTest.php
 */
class ProcurementPrFlowTest extends TestCase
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

    private function payload(array $tambahan = [], float $harga = 100000, float $qty = 10): array
    {
        return array_replace([
            'cabang_id' => $this->cabangId,
            'perusahaan_id' => $this->perusahaanId,
            'departemen_id' => $this->departemenId,
            'kategori_budget_id' => $this->kategoriId, 'jenis_barang' => 'INVENTORY',
            'prioritas' => 'URGENT',
            'catatan' => 'Stok menipis',
            'produk_id' => [$this->produkId, ''],
            'nama_bebas' => ['', 'Lakban coklat'],
            'satuan' => ['', 'pack'],
            'qty' => [$qty, 2],
            'harga_estimasi' => [$harga, 15000],
            'pemasok_usulan_id' => ['', ''],
            'catatan_item' => ['', ''],
            'aksi' => 'ajukan',
        ], $tambahan);
    }

    public function test_pr_dari_spv_wajib_disetujui_manager_area_lebih_dulu(): void
    {
        config(['procurement.pr_pengaju_roles' => ['SPV Front', 'Manager Area'], 'procurement.pr_spv_roles' => ['SPV Front', 'SPV Produksi']]);
        $spvFront = $this->user('Spv Front', 'SPV Front');
        $mgrArea = $this->user('Mgr Area', 'Manager Area');
        $spv = $this->user('Spv', 'Supervisor');
        $this->seed(ProcurementSeeder::class); // beri izin approval ke Manager Area

        // Rp 1.030.000 → jalur nominal hanya Supervisor; dari SPV jadi: L1 Manager Area → L2 Supervisor
        $this->actingAs($spvFront)->post(route('procurement.pr.store'), $this->payload())->assertRedirect();
        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();
        $this->assertSame('MENUNGGU_L1', $pr->status);

        $l = Approval::query()->where('dokumen_id', $pr->id)->orderBy('level')->get();
        $this->assertCount(2, $l);
        $this->assertSame($mgrArea->role_id, $l[0]->role_id);
        $this->assertSame($spv->role_id, $l[1]->role_id);

        // Supervisor belum boleh, Manager Area boleh
        $this->actingAs($spv)->post(route('procurement.pr.setujui', $pr), [])->assertSessionHasErrors();
        $this->actingAs($mgrArea)->post(route('procurement.pr.setujui', $pr), [])->assertSessionHasNoErrors();
        $this->assertSame('MENUNGGU_L2', $pr->fresh()->status);
        $this->actingAs($spv)->post(route('procurement.pr.setujui', $pr), [])->assertSessionHasNoErrors();
        $this->assertSame('DISETUJUI', $pr->fresh()->status);
    }

    public function test_pr_dari_manager_area_tidak_ditambah_approver_awal(): void
    {
        config(['procurement.pr_pengaju_roles' => ['Manager Area'], 'procurement.pr_spv_roles' => ['SPV Front']]);
        $mgrArea = $this->user('Mgr Area', 'Manager Area');
        $this->user('Spv', 'Supervisor');
        $this->seed(ProcurementSeeder::class); // role Manager Area baru ada: beri izin dasar PR

        $this->actingAs($mgrArea)->post(route('procurement.pr.store'), $this->payload())->assertRedirect();
        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();
        $this->assertSame(1, Approval::query()->where('dokumen_id', $pr->id)->count());
    }

    public function test_pr_kecil_dibuat_diajukan_dan_disetujui_supervisor(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $spv = $this->user('Spv', 'Supervisor');
        $this->user('Mgr', 'Manager Purchasing', false);
        $this->user('Owner', 'Owner', false);

        // 10 x 100.000 + 2 x 15.000 = Rp 1.030.000 → hanya Level 1
        $this->actingAs($pemohon)->post(route('procurement.pr.store'), $this->payload())->assertRedirect();

        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();
        $this->assertSame('MENUNGGU_L1', $pr->status);
        $this->assertMatchesRegularExpression('/^PR-\d{4}-\d{4}$/', $pr->nomor_permintaan);
        $this->assertEquals(1030000, $pr->total_estimasi);
        $this->assertSame(2, $pr->items()->count());
        $this->assertTrue((bool) $pr->items()->whereNull('produk_id')->value('is_item_baru'));
        $this->assertSame(1, Approval::query()->where('dokumen_id', $pr->id)->count());

        $this->actingAs($spv)->get(route('procurement.approval.index'))->assertOk()->assertSee($pr->nomor_permintaan);
        $this->actingAs($spv)->get(route('procurement.pr.show', $pr->id))->assertOk()->assertSee('Keputusan Anda');
        $this->actingAs($spv)->post(route('procurement.pr.setujui', $pr->id))->assertRedirect(route('procurement.approval.index'));

        $this->assertSame('DISETUJUI', $pr->fresh()->status);
        $this->actingAs($pemohon)->get(route('procurement.notifikasi.index'))->assertOk()->assertSee('PR disetujui');
    }

    public function test_pr_30_juta_butuh_tiga_level_dan_tolak_wajib_komentar(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $spv = $this->user('Spv', 'Supervisor');
        $mgr = $this->user('Mgr', 'Manager Purchasing', false);
        $owner = $this->user('Owner', 'Owner', false);

        $this->actingAs($pemohon)->post(route('procurement.pr.store'), $this->payload([], 3000000, 10))->assertRedirect();
        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();
        $this->assertSame(3, Approval::query()->where('dokumen_id', $pr->id)->count());

        $this->actingAs($mgr)->post(route('procurement.pr.setujui', $pr->id))->assertSessionHasErrors('approval'); // lompat level
        $this->actingAs($spv)->post(route('procurement.pr.setujui', $pr->id));
        $this->assertSame('MENUNGGU_L2', $pr->fresh()->status);
        $this->actingAs($mgr)->post(route('procurement.pr.setujui', $pr->id));
        $this->assertSame('MENUNGGU_L3', $pr->fresh()->status);

        $this->actingAs($owner)->post(route('procurement.pr.tolak', $pr->id), ['komentar' => ''])->assertSessionHasErrors('komentar');
        $this->actingAs($owner)->post(route('procurement.pr.tolak', $pr->id), ['komentar' => 'Tunda dulu'])->assertRedirect();
        $this->assertSame('DITOLAK', $pr->fresh()->status);
    }

    public function test_revisi_lalu_edit_dan_ajukan_ulang(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $spv = $this->user('Spv', 'Supervisor');

        $this->actingAs($pemohon)->post(route('procurement.pr.store'), $this->payload())->assertRedirect();
        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();

        $this->actingAs($spv)->post(route('procurement.pr.revisi', $pr->id), ['komentar' => 'Kurangi qty'])->assertRedirect();
        $this->assertSame('REVISI', $pr->fresh()->status);

        $this->actingAs($pemohon)->get(route('procurement.pr.edit', $pr->id))->assertOk();
        $this->actingAs($pemohon)->put(route('procurement.pr.update', $pr->id), $this->payload([], 100000, 4))->assertRedirect();
        $pr->refresh();
        $this->assertSame('MENUNGGU_L1', $pr->status);
        $this->assertSame(2, $pr->siklus_approval);
        $this->assertEquals(430000, $pr->total_estimasi);
    }

    public function test_hak_akses_dan_visibilitas(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $lain = $this->user('Orang Lain', 'Pemohon', false); // tanpa cabang → tidak boleh lihat PR orang lain
        $this->user('Spv', 'Supervisor');

        $this->actingAs($pemohon)->post(route('procurement.pr.store'), $this->payload());
        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();

        $this->actingAs($lain)->get(route('procurement.pr.show', $pr->id))->assertForbidden();
        $this->actingAs($pemohon)->get(route('procurement.approval.index'))->assertForbidden(); // tidak punya approval.read
        $this->actingAs($pemohon)->get(route('procurement.pengaturan.index'))->assertForbidden();
        $this->actingAs($pemohon)->post(route('procurement.pr.setujui', $pr->id))->assertForbidden();
        $this->actingAs($lain)->get(route('procurement.pr.index'))->assertOk()->assertDontSee($pr->nomor_permintaan);
    }

    public function test_modul_diblokir_di_node_cabang_lokal(): void
    {
        config(['sync.app_mode' => 'local_branch']);
        $pemohon = $this->user('Pemohon', 'Pemohon');

        $this->actingAs($pemohon)->get(route('procurement.home'))->assertForbidden();
    }

    public function test_halaman_dan_endpoint_pendukung(): void
    {
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $admin = $this->user('Admin', 'Super Admin', false);
        $this->user('Spv', 'Supervisor');

        $this->actingAs($pemohon)->get(route('procurement.home'))->assertOk()->assertSee('Buat PR Baru');
        $this->actingAs($pemohon)->get(route('procurement.pr.create'))->assertOk()->assertSee('Daftar Barang Diminta');
        $this->actingAs($pemohon)->get(route('procurement.pr.index'))->assertOk();
        $this->actingAs($pemohon)->getJson(route('procurement.pr.produk-cari', ['q' => 'Kanvas']))
            ->assertOk()->assertJsonPath('results.0.satuan', 'Roll');
        $this->actingAs($pemohon)->getJson(route('procurement.pr.jalur', ['total' => 30000000, 'perusahaan_id' => $this->perusahaanId]))
            ->assertOk()->assertJsonCount(3, 'level');
        $this->actingAs($admin)->get(route('procurement.pengaturan.index'))->assertOk()->assertSee('Aturan Approval');

        // Menu lama dialihkan ke modul baru.
        $this->actingAs($admin)->get(route('permintaan-barang.index'))->assertRedirect(route('procurement.pr.index'));
    }

    public function test_lampiran_tersimpan_privat_dan_bisa_diunduh_pemohon(): void
    {
        Storage::fake('local');
        $pemohon = $this->user('Pemohon', 'Pemohon');
        $this->user('Spv', 'Supervisor');

        $file = \Illuminate\Http\UploadedFile::fake()->create('penawaran.pdf', 100, 'application/pdf');
        $this->actingAs($pemohon)->post(route('procurement.pr.store'), $this->payload(['aksi' => 'draft', 'lampiran' => [$file]]))->assertRedirect();

        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();
        $lampiran = $pr->lampiran()->firstOrFail();
        Storage::disk('local')->assertExists($lampiran->path);
        $this->actingAs($pemohon)->get(route('procurement.lampiran.download', $lampiran->id))->assertOk();
        $this->actingAs($this->user('Lain', 'Pemohon', false))->get(route('procurement.lampiran.download', $lampiran->id))->assertForbidden();
    }
}
