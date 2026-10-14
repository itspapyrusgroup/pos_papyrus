<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        ['kode' => 'member.read', 'modul' => 'member', 'aksi' => 'read', 'label' => 'Lihat Data Member'],
        ['kode' => 'member.create', 'modul' => 'member', 'aksi' => 'create', 'label' => 'Daftarkan Member'],
        ['kode' => 'member.update', 'modul' => 'member', 'aksi' => 'update', 'label' => 'Ubah Data dan Status Member'],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) {
            $permission['created_at'] = now();
            $permission['updated_at'] = now();
            DB::table('permissions')->updateOrInsert(['kode' => $permission['kode']], $permission);
        }

        $superAdmin = DB::table('roles')->where('nama', 'Super Admin')->first();
        if ($superAdmin) {
            $permissionIds = DB::table('permissions')->whereIn('kode', array_column($this->permissions, 'kode'))->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id' => $superAdmin->id,
                    'permission_id' => $permissionId,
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
