<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            [
                'kode' => 'pos.input_order.read',
                'modul' => 'pos.input_order',
                'aksi' => 'read',
                'label' => 'Lihat Input Order',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'kode' => 'pos.input_order.create',
                'modul' => 'pos.input_order',
                'aksi' => 'create',
                'label' => 'Simpan Input Order',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        foreach ($permissions as $perm) {
            DB::table('permissions')->updateOrInsert(
                ['kode' => $perm['kode']],
                $perm
            );
        }

        // Grant to Super Admin role
        $superAdmin = DB::table('roles')->where('nama', 'Super Admin')->first();
        if ($superAdmin) {
            $permIds = DB::table('permissions')
                ->whereIn('kode', ['pos.input_order.read', 'pos.input_order.create'])
                ->pluck('id');

            foreach ($permIds as $permId) {
                DB::table('permission_role')->updateOrInsert([
                    'role_id' => $superAdmin->id,
                    'permission_id' => $permId,
                ]);
            }
        }
    }

    public function down(): void
    {
        $permIds = DB::table('permissions')
            ->whereIn('kode', ['pos.input_order.read', 'pos.input_order.create'])
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permIds)->delete();
        DB::table('permissions')->whereIn('id', $permIds)->delete();
    }
};
