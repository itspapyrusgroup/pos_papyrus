<?php

namespace Database\Seeders;

use App\Models\AturanApproval;
use App\Models\Departemen;
use App\Models\KategoriBudget;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Data awal modul Purchasing. Aman dijalankan berulang (idempotent) dan tidak menimpa data yang sudah ada:
 * role yang sudah ada hanya ditambah permission, aturan approval hanya dibuat bila masih kosong.
 *
 *   php artisan db:seed --class=ProcurementSeeder
 */
class ProcurementSeeder extends Seeder
{
    public function run(): void
    {
        $this->permissionDariConfig();

        $akses = [
            'Pemohon' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.create', 'procurement.pr.update', 'procurement.pr.cancel',
                'procurement.distribusi.read', 'procurement.distribusi.confirm', 'procurement.stok.read'],
            'Supervisor' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.create', 'procurement.pr.update', 'procurement.pr.cancel',
                'procurement.approval.read', 'procurement.approval.approve'],
            'Manager Purchasing' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.read_all', 'procurement.pr.create', 'procurement.pr.update',
                'procurement.pr.cancel', 'procurement.approval.read', 'procurement.approval.approve',
                'procurement.vendor.read', 'procurement.vendor.manage', 'procurement.po.read', 'procurement.po.manage',
                'procurement.gr.read', 'procurement.distribusi.read', 'procurement.stok.read', 'procurement.budget.read', 'procurement.laporan.read',
                'procurement.tagihan.read', 'procurement.retur.read'],
            'Owner' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.read_all', 'procurement.approval.read', 'procurement.approval.approve',
                'procurement.vendor.read', 'procurement.po.read', 'procurement.gr.read', 'procurement.distribusi.read', 'procurement.stok.read',
                'procurement.budget.read', 'procurement.budget.manage', 'procurement.budget.override', 'procurement.laporan.read', 'procurement.tagihan.read', 'procurement.retur.read'],
            'Purchasing' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.read_all', 'procurement.pr.create', 'procurement.pr.update', 'procurement.pr.cancel',
                'procurement.vendor.read', 'procurement.vendor.manage', 'procurement.po.read', 'procurement.po.manage',
                'procurement.gr.read', 'procurement.distribusi.read', 'procurement.stok.read', 'procurement.budget.read', 'procurement.laporan.read', 'procurement.import.manage',
                'procurement.tagihan.read', 'procurement.tagihan.manage', 'procurement.retur.read', 'procurement.retur.manage'],
            'Inventory' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.create', 'procurement.pr.update', 'procurement.pr.cancel', 'procurement.po.read', 'procurement.gr.read', 'procurement.gr.manage',
                'procurement.distribusi.read', 'procurement.distribusi.manage', 'procurement.distribusi.confirm', 'procurement.stok.read', 'procurement.stok.manage', 'procurement.retur.read', 'procurement.retur.manage'],
            'Finance' => ['procurement.access', 'procurement.pr.read', 'procurement.pr.read_all', 'procurement.vendor.read', 'procurement.po.read', 'procurement.gr.read', 'procurement.stok.read', 'procurement.budget.read', 'procurement.laporan.read',
                'procurement.tagihan.read', 'procurement.tagihan.manage', 'procurement.retur.read'],
        ];

        $roles = [];
        foreach ($akses as $nama => $kodePermission) {
            $role = Role::query()->firstOrCreate(['nama' => $nama], ['deskripsi' => "Role {$nama} (modul Purchasing)", 'status' => true]);
            $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('kode', $kodePermission)->pluck('id'));
            $roles[$nama] = $role;
        }

        // Role pengaju PR (config procurement.pr_pengaju_roles: SPV Front, SPV Produksi, Manager Area) yang SUDAH ada di POS diberi akses setara Pemohon.
        // Role tidak dibuat di sini agar tidak menggandakan role dengan ejaan berbeda.
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $s));
        $pengaju = array_map($norm, (array) config('procurement.pr_pengaju_roles', []));
        $izinPengaju = Permission::query()->whereIn('kode', $akses['Pemohon'])->pluck('id');
        foreach (Role::query()->get() as $r) {
            if (in_array($norm($r->nama), $pengaju, true)) {
                $r->permissions()->syncWithoutDetaching($izinPengaju);
            }
        }

        // Manager Area menyetujui PR dari SPV lebih dulu → perlu izin approval (role harus sudah ada).
        $normA = fn ($s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $s));
        $izinApprover = Permission::query()->whereIn('kode', ['procurement.approval.read', 'procurement.approval.approve'])->pluck('id');
        foreach (Role::query()->get() as $r) {
            if ($normA($r->nama) === $normA(config('procurement.pr_approver_awal_role', 'Manager Area'))) {
                $r->permissions()->syncWithoutDetaching($izinApprover);
            }
        }

        foreach (['PRODUKSI', 'CABANG', 'FRONT', 'M. OPERASIONAL', 'PRODUKSI FFW'] as $nama) {
            Departemen::query()->firstOrCreate(['nama' => $nama], ['status' => true]);
        }

        foreach (['BBP' => 'Bahan Baku Produksi', 'SUP' => 'Supplies Operasional'] as $kode => $nama) {
            KategoriBudget::query()->firstOrCreate(['kode' => $kode], ['nama' => $nama, 'status' => true]);
        }

        if (AturanApproval::query()->doesntExist()) {
            // < Rp 5 jt: L1 | Rp 5 jt s.d. Rp 25 jt: L1 → L2 | > Rp 25 jt: L1 → L2 → L3.
            // Batas atas L3 dimulai Rp 25.000.000,01 agar nominal tepat Rp 25 jt masih berhenti di L2.
            AturanApproval::query()->create(['level' => 1, 'min_nominal' => 0, 'role_id' => $roles['Supervisor']->id]);
            AturanApproval::query()->create(['level' => 2, 'min_nominal' => 5000000, 'role_id' => $roles['Manager Purchasing']->id]);
            AturanApproval::query()->create(['level' => 3, 'min_nominal' => 25000000.01, 'role_id' => $roles['Owner']->id]);
        }
    }

    /** Pastikan baris permission ada (di production biasanya sudah dibuat oleh migrasi). */
    private function permissionDariConfig(): void
    {
        foreach (config('rbac.permissions', []) as $item) {
            if (!str_starts_with($item['kode'], 'procurement.')) {
                continue;
            }
            Permission::query()->updateOrCreate(['kode' => $item['kode']], [
                'modul' => $item['modul'], 'aksi' => $item['aksi'], 'label' => $item['label'],
            ]);
        }
    }
}
