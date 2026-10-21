<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        [
            'kode' => 'member.referral.manage',
            'modul' => 'member.referral',
            'aksi' => 'manage',
            'label' => 'Kelola Kode Referral Member',
            'source' => 'member.update',
        ],
        [
            'kode' => 'laporan.member_referral.view',
            'modul' => 'laporan.member_referral',
            'aksi' => 'report',
            'label' => 'Lihat Rekap Klaim Referral Member',
            'source' => 'laporan.customer.read',
        ],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) {
            $sourceKode = $permission['source'];
            unset($permission['source']);
            $permission['created_at'] = now();
            $permission['updated_at'] = now();
            DB::table('permissions')->updateOrInsert(['kode' => $permission['kode']], $permission);

            $sourceId = DB::table('permissions')->where('kode', $sourceKode)->value('id');
            $targetId = DB::table('permissions')->where('kode', $permission['kode'])->value('id');
            if (!$sourceId || !$targetId) {
                continue;
            }

            $roleIds = DB::table('permission_role')->where('permission_id', $sourceId)->pluck('role_id');
            foreach ($roleIds as $roleId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id' => $roleId,
                    'permission_id' => $targetId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('kode', array_column($this->permissions, 'kode'))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
