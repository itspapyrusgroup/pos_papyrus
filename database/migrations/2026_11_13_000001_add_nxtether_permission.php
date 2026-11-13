<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const PERMISSION_CODE = 'studio.nxtether.manage';

    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['kode' => self::PERMISSION_CODE],
            [
                'modul' => 'studio.nxtether',
                'aksi' => 'manage',
                'label' => 'Pilih Folder NX Tether',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $permissionId = DB::table('permissions')->where('kode', self::PERMISSION_CODE)->value('id');
        $superAdminRoleIds = DB::table('roles')->where('nama', 'Super Admin')->pluck('id');

        foreach ($superAdminRoleIds as $roleId) {
            DB::table('permission_role')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('kode', self::PERMISSION_CODE)->value('id');
        if (!$permissionId) {
            return;
        }

        DB::table('permission_role')->where('permission_id', $permissionId)->delete();
        DB::table('permissions')->where('id', $permissionId)->delete();
    }
};
