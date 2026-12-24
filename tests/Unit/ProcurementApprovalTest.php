<?php

namespace Tests\Unit;

use App\Models\Approval;
use App\Models\AturanApproval;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use App\Services\Procurement\BudgetService;
use App\Services\Procurement\ApprovalService;
use App\Services\Procurement\NomorDokumenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementApprovalTest extends TestCase
{
    private ApprovalService $svc;
    private Role $rolePemohon;
    private Role $roleSpv;
    private Role $roleMgr;
    private Role $roleOwner;

    protected function setUp(): void
    {
        parent::setUp();

        // Test ini membuat & menghapus tabel sendiri: HARUS hanya jalan di sqlite in-memory, jangan pernah di DB sungguhan.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Hanya untuk sqlite in-memory.');
        }

        foreach (['notifications', 'audit_log', 'approval', 'aturan_approval', 'permintaan_barang_item', 'permintaan_barang',
                     'nomor_dokumen', 'cabang_user', 'cabang', 'permission_role', 'permissions', 'users', 'roles'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::dropIfExists('budget');
        Schema::create('budget', function ($t) {
            $t->id(); $t->string('periode', 7); $t->unsignedBigInteger('perusahaan_id'); $t->unsignedBigInteger('kategori_budget_id');
            $t->unsignedBigInteger('cabang_id')->nullable(); $t->decimal('nominal', 18, 2)->default(0); $t->string('catatan')->nullable(); $t->unsignedBigInteger('dibuat_oleh')->nullable(); $t->timestamps();
        });
        Schema::create('roles', function ($t) {
            $t->id(); $t->string('nama'); $t->string('deskripsi')->nullable(); $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('users', function ($t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('username')->nullable();
            $t->string('password')->nullable(); $t->unsignedBigInteger('role_id')->nullable();
            $t->boolean('status')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('permissions', function ($t) {
            $t->id(); $t->string('kode'); $t->string('modul')->nullable(); $t->string('aksi')->nullable(); $t->string('label')->nullable(); $t->timestamps();
        });
        Schema::create('permission_role', function ($t) {
            $t->id(); $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('permission_id'); $t->timestamps();
        });
        Schema::create('cabang', function ($t) {
            $t->id(); $t->string('nama')->nullable(); $t->timestamps();
        });
        Schema::create('cabang_user', function ($t) {
            $t->id(); $t->unsignedBigInteger('cabang_id'); $t->unsignedBigInteger('user_id'); $t->timestamps();
        });
        Schema::create('permintaan_barang', function ($t) {
            $t->id(); $t->string('nomor_permintaan')->unique(); $t->unsignedBigInteger('cabang_id');
            $t->unsignedBigInteger('perusahaan_id')->nullable(); $t->unsignedBigInteger('departemen_id')->nullable();
            $t->unsignedBigInteger('kategori_budget_id')->nullable();
            $t->date('tanggal_permintaan'); $t->date('tanggal_dibutuhkan')->nullable();
            $t->string('prioritas')->default('NORMAL'); $t->decimal('total_estimasi', 18, 2)->default(0);
            $t->unsignedSmallInteger('siklus_approval')->default(0); $t->timestamp('diajukan_at')->nullable();
            $t->string('status')->default('DRAFT'); $t->unsignedBigInteger('dibuat_oleh')->nullable();
            $t->text('catatan')->nullable(); $t->timestamps();
        });
        Schema::create('permintaan_barang_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('permintaan_barang_id'); $t->unsignedBigInteger('produk_id')->nullable();
            $t->boolean('is_item_baru')->default(false); $t->string('nama_bebas')->nullable(); $t->string('satuan')->nullable();
            $t->decimal('qty', 14, 2); $t->decimal('harga_estimasi', 18, 2)->default(0); $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('qty_disetujui', 14, 2)->nullable(); $t->text('catatan')->nullable(); $t->text('catatan_approver')->nullable();
            $t->unsignedBigInteger('pemasok_usulan_id')->nullable();
            $t->decimal('qty_po', 14, 2)->default(0); $t->decimal('qty_diterima', 14, 2)->default(0); $t->decimal('qty_didistribusi', 14, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('aturan_approval', function ($t) {
            $t->id(); $t->unsignedBigInteger('perusahaan_id')->nullable(); $t->unsignedBigInteger('kategori_budget_id')->nullable();
            $t->unsignedTinyInteger('level'); $t->decimal('min_nominal', 18, 2)->default(0); $t->decimal('max_nominal', 18, 2)->nullable();
            $t->unsignedBigInteger('role_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable();
            $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('approval', function ($t) {
            $t->id(); $t->string('dokumen_type'); $t->unsignedBigInteger('dokumen_id'); $t->unsignedSmallInteger('siklus')->default(1);
            $t->unsignedTinyInteger('level'); $t->unsignedBigInteger('aturan_approval_id')->nullable(); $t->unsignedBigInteger('role_id')->nullable();
            $t->unsignedBigInteger('approver_user_id')->nullable(); $t->unsignedBigInteger('approver_id')->nullable();
            $t->string('status')->default('ANTRI'); $t->text('komentar')->nullable(); $t->timestamp('acted_at')->nullable(); $t->timestamps();
        });
        Schema::create('audit_log', function ($t) {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('role_nama')->nullable(); $t->string('entitas');
            $t->unsignedBigInteger('entitas_id')->nullable(); $t->string('aksi'); $t->text('komentar')->nullable();
            $t->json('data_lama')->nullable(); $t->json('data_baru')->nullable(); $t->string('ip')->nullable(); $t->timestamps();
        });
        Schema::create('nomor_dokumen', function ($t) {
            $t->id(); $t->string('jenis'); $t->unsignedBigInteger('perusahaan_id')->default(0); $t->string('periode')->default('');
            $t->unsignedInteger('terakhir')->default(0); $t->timestamps(); $t->unique(['jenis', 'perusahaan_id', 'periode']);
        });
        Schema::create('notifications', function ($t) {
            $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps();
        });

        foreach ([1, 2, 3] as $id) {
            DB::table('cabang')->insert(['id' => $id, 'nama' => "Cabang {$id}"]);
        }

        $this->svc = new ApprovalService(new BudgetService());

        // id 1 dicadangkan untuk Super Admin (aturan isSuperAdmin).
        Role::query()->create(['nama' => 'Super Admin']);
        $this->rolePemohon = Role::query()->create(['nama' => 'Pemohon']);
        $this->roleSpv = Role::query()->create(['nama' => 'Supervisor']);
        $this->roleMgr = Role::query()->create(['nama' => 'Manager Purchasing']);
        $this->roleOwner = Role::query()->create(['nama' => 'Owner']);

        $approve = Permission::query()->create(['kode' => 'procurement.approval.approve']);
        foreach ([$this->roleSpv, $this->roleMgr, $this->roleOwner] as $r) {
            $r->permissions()->attach($approve->id);
        }

        // Aturan default: L1 semua nominal, L2 mulai Rp 5 jt, L3 di atas Rp 25 jt.
        AturanApproval::query()->create(['level' => 1, 'min_nominal' => 0, 'role_id' => $this->roleSpv->id]);
        AturanApproval::query()->create(['level' => 2, 'min_nominal' => 5000000, 'role_id' => $this->roleMgr->id]);
        AturanApproval::query()->create(['level' => 3, 'min_nominal' => 25000000.01, 'role_id' => $this->roleOwner->id]);
    }

    private function user(string $nama, Role $role, array $cabang = []): User
    {
        $u = User::query()->create(['name' => $nama, 'role_id' => $role->id, 'status' => true]);
        foreach ($cabang as $c) {
            DB::table('cabang_user')->insert(['cabang_id' => $c, 'user_id' => $u->id]);
        }

        return $u;
    }

    private function pr(User $pemohon, float $total, int $cabang = 1): PermintaanBarang
    {
        $pr = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'PR-T-' . random_int(1000, 999999),
            'cabang_id' => $cabang,
            'tanggal_permintaan' => now()->toDateString(),
            'dibuat_oleh' => $pemohon->id,
            'status' => 'DRAFT',
        ]);
        $pr->items()->create(['nama_bebas' => 'Paper 8"', 'is_item_baru' => true, 'qty' => 10, 'harga_estimasi' => $total / 10]);

        return $pr;
    }

    private function semuaApprover(int $cabang = 1): array
    {
        return [
            'spv' => $this->user('Spv', $this->roleSpv, [$cabang]),
            'mgr' => $this->user('Mgr', $this->roleMgr),
            'owner' => $this->user('Owner', $this->roleOwner),
        ];
    }

    public function test_pr_3_juta_hanya_level_1(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $a = $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 3000000), $pemohon);

        $this->assertSame('MENUNGGU_L1', $pr->status);
        $this->assertSame(1, Approval::query()->count());

        $pr = $this->svc->setujui($pr, $a['spv']);
        $this->assertSame(PermintaanBarang::STATUS_DISETUJUI, $pr->status);
        $this->assertEquals(10, $pr->items->first()->qty_disetujui);
    }

    public function test_pr_30_juta_melewati_l1_l2_l3_berurutan(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $a = $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 30000000), $pemohon);

        $this->assertSame(3, Approval::query()->count());
        $this->assertSame('MENUNGGU_L1', $pr->status);

        // Manager belum boleh melompati Level 1.
        $this->expectException(ValidationException::class);
        try {
            $this->svc->setujui($pr, $a['mgr']);
        } catch (ValidationException $e) {
            $pr = $this->svc->setujui($pr, $a['spv']);
            $this->assertSame('MENUNGGU_L2', $pr->status);
            $pr = $this->svc->setujui($pr, $a['mgr']);
            $this->assertSame('MENUNGGU_L3', $pr->status);
            $pr = $this->svc->setujui($pr, $a['owner']);
            $this->assertSame(PermintaanBarang::STATUS_DISETUJUI, $pr->status);
            throw $e;
        }
    }

    public function test_batas_nominal_jalur_approval(): void
    {
        $this->assertCount(1, $this->svc->jalur(4999999.99, null, null));
        $this->assertCount(2, $this->svc->jalur(5000000, null, null));
        $this->assertCount(2, $this->svc->jalur(25000000, null, null));
        $this->assertCount(3, $this->svc->jalur(25000001, null, null));
    }

    public function test_tolak_wajib_komentar_dan_menutup_sisa_level(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $a = $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 30000000), $pemohon);

        try {
            $this->svc->tolak($pr, $a['spv'], '  ');
            $this->fail('Seharusnya gagal tanpa komentar');
        } catch (ValidationException) {
            $this->assertSame('MENUNGGU_L1', $pr->fresh()->status);
        }

        $pr = $this->svc->tolak($pr, $a['spv'], 'Terlalu mahal');
        $this->assertSame(PermintaanBarang::STATUS_DITOLAK, $pr->status);
        $this->assertSame(2, Approval::query()->where('status', Approval::DIBATALKAN)->count());
        $this->assertSame('Terlalu mahal', Approval::query()->where('status', Approval::DITOLAK)->value('komentar'));
    }

    public function test_revisi_kembali_ke_pemohon_dan_ajukan_ulang_membuat_siklus_baru(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $a = $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 8000000), $pemohon);
        $pr = $this->svc->setujui($pr, $a['spv']);
        $pr = $this->svc->mintaRevisi($pr, $a['mgr'], 'Qty paper terlalu banyak');

        $this->assertSame(PermintaanBarang::STATUS_REVISI, $pr->status);
        $this->assertTrue($pr->bisaDiedit());

        $pr = $this->svc->ajukan($pr, $pemohon);
        $this->assertSame('MENUNGGU_L1', $pr->status);
        $this->assertSame(2, $pr->siklus_approval);
        // Riwayat siklus 1 (2 baris) tetap ada + siklus 2 (2 baris).
        $this->assertSame(4, Approval::query()->count());
        $this->assertSame(2, Approval::query()->where('siklus', 1)->count());
    }

    public function test_pemohon_dan_approver_cabang_lain_tidak_boleh_menyetujui(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $spvLain = $this->user('SpvCabang2', $this->roleSpv, [2]);
        $spvBenar = $this->user('SpvCabang1', $this->roleSpv, [1]);

        $pr = $this->svc->ajukan($this->pr($pemohon, 1000000), $pemohon);

        $this->assertNull($this->svc->tugasUntuk($pr, $spvLain), 'approver cabang lain tidak boleh');
        $this->assertNotNull($this->svc->tugasUntuk($pr, $spvBenar));
    }

    public function test_super_admin_selalu_boleh_dan_dihitung_sebagai_approver(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $admin = $this->user('Admin', Role::query()->find(1));

        // Tidak ada Supervisor sama sekali, tapi Super Admin terhitung sebagai approver yang tersedia.
        $pr = $this->svc->ajukan($this->pr($pemohon, 1000000), $pemohon);
        $this->assertNotNull($this->svc->tugasUntuk($pr, $admin));
    }

    public function test_pengajuan_ditolak_bila_level_tidak_punya_approver(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $this->user('Spv', $this->roleSpv, [1]); // L2 (Manager) tidak ada

        $this->expectException(ValidationException::class);
        $this->svc->ajukan($this->pr($pemohon, 8000000), $pemohon);
    }

    public function test_approver_boleh_mengurangi_qty_dengan_catatan_tapi_tidak_menambah(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $a = $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 3000000), $pemohon);
        $itemId = $pr->items->first()->id;

        foreach ([[[$itemId => 20], [$itemId => 'x']], [[$itemId => 5], []]] as [$qty, $catatan]) {
            try {
                $this->svc->setujui($pr, $a['spv'], null, $qty, $catatan);
                $this->fail('Seharusnya ditolak: tambah qty / pengurangan tanpa catatan');
            } catch (ValidationException) {
                $this->assertSame('MENUNGGU_L1', $pr->fresh()->status);
            }
        }

        $pr = $this->svc->setujui($pr, $a['spv'], null, [$itemId => 6], [$itemId => 'Stok masih ada']);
        $item = $pr->items->first();
        $this->assertEquals(6, $item->qty_disetujui);
        $this->assertEquals(10, $item->qty);
        $this->assertSame('Stok masih ada', $item->catatan_approver);
    }

    public function test_batalkan_pr_menutup_approval_dan_tercatat_di_audit(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 8000000), $pemohon);
        $pr = $this->svc->batalkan($pr, $pemohon, 'Salah input');

        $this->assertSame(PermintaanBarang::STATUS_DIBATALKAN, $pr->status);
        $this->assertSame(0, Approval::query()->whereIn('status', [Approval::MENUNGGU, Approval::ANTRI])->count());
        $this->assertSame(['ajukan', 'batalkan'], AuditLog::query()->orderBy('id')->pluck('aksi')->all());
    }

    public function test_notifikasi_dikirim_ke_approver_lalu_ke_pemohon(): void
    {
        $pemohon = $this->user('Budi', $this->rolePemohon, [1]);
        $a = $this->semuaApprover();
        $pr = $this->svc->ajukan($this->pr($pemohon, 3000000), $pemohon);

        $this->assertSame(1, $a['spv']->notifications()->count());
        $this->svc->setujui($pr, $a['spv']);
        $this->assertSame(1, $pemohon->notifications()->count());
    }

    public function test_nomor_pr_berurutan_per_bulan(): void
    {
        $svc = new NomorDokumenService();
        $ym = now()->format('ym');

        $this->assertSame("PR-{$ym}-0001", $svc->nomorPr());
        $this->assertSame("PR-{$ym}-0002", $svc->nomorPr());
        $this->assertSame('PR-2701-0001', $svc->nomorPr(new \DateTimeImmutable('2027-01-15')));
        $this->assertSame("PR-{$ym}-0003", $svc->nomorPr());
    }

    public function test_pengaju_manager_area_disetujui_otomatis_jika_total_di_levelnya(): void
    {
        $approve = Permission::query()->where('kode', 'procurement.approval.approve')->firstOrFail();
        $roleMgrArea = Role::query()->create(['nama' => 'Manager Area']);
        $roleMgrArea->permissions()->attach($approve->id);
        $mgrArea = $this->user('Mgr Area', $roleMgrArea, [1]);
        AturanApproval::query()->where('level', 1)->update(['role_id' => $roleMgrArea->id, 'user_id' => $mgrArea->id]);

        $pr = $this->svc->ajukan($this->pr($mgrArea, 3000000), $mgrArea);

        $this->assertSame(PermintaanBarang::STATUS_DISETUJUI, $pr->status);
        $approval = Approval::query()->where('dokumen_id', $pr->id)->firstOrFail();
        $this->assertSame(Approval::DISETUJUI, $approval->status);
        $this->assertSame((int) $mgrArea->id, (int) $approval->approver_id);
        $this->assertEquals(10, (float) $pr->items()->first()->qty_disetujui);
        $this->assertSame(['ajukan', 'setujui'], AuditLog::query()
            ->where('entitas', 'permintaan_barang')->where('entitas_id', $pr->id)->orderBy('id')->pluck('aksi')->all());
        $this->assertSame(1, $mgrArea->notifications()->count());
    }

    public function test_tidak_disetujui_otomatis_bila_jalur_masih_butuh_role_lain(): void
    {
        $this->user('Spv', $this->roleSpv, [1]);
        $mgr = $this->user('Mgr', $this->roleMgr);
        $this->user('Mgr Lain', $this->roleMgr);

        $pr = $this->svc->ajukan($this->pr($mgr, 8000000), $mgr);

        $this->assertSame('MENUNGGU_L1', $pr->status);
        $this->assertSame(2, Approval::query()->where('dokumen_id', $pr->id)->count());
        $this->assertSame(Approval::MENUNGGU, Approval::query()->where('dokumen_id', $pr->id)->where('level', 1)->value('status'));
    }
}

