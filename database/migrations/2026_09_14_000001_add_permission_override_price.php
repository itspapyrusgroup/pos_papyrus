<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            [
                'kode' => 'pos.transaksi.override_price',
                'modul' => 'pos.transaksi',
                'aksi' => 'authorize',
                'label' => 'Otorisasi Perubahan Harga POS',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'kode' => 'laporan.customer.read',
                'modul' => 'laporan.customer',
                'aksi' => 'read',
                'label' => 'Lihat Laporan Customer',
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
                ->whereIn('kode', ['pos.transaksi.override_price', 'laporan.customer.read'])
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
            ->whereIn('kode', ['pos.transaksi.override_price', 'laporan.customer.read'])
            ->pluck('id');

        DB::table('permission_role')->whereIn('permission_id', $permIds)->delete();
        DB::table('permissions')->whereIn('id', $permIds)->delete();
    }
};
