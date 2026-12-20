<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        ['kode' => 'procurement.vendor.read', 'modul' => 'procurement.vendor', 'aksi' => 'read', 'label' => 'Lihat Database Vendor'],
        ['kode' => 'procurement.vendor.manage', 'modul' => 'procurement.vendor', 'aksi' => 'update', 'label' => 'Kelola Database Vendor'],
        ['kode' => 'procurement.po.read', 'modul' => 'procurement.po', 'aksi' => 'read', 'label' => 'Lihat Purchase Order'],
        ['kode' => 'procurement.po.manage', 'modul' => 'procurement.po', 'aksi' => 'create', 'label' => 'Buat, Terbitkan & Batalkan Purchase Order'],
    ];

    /** Role yang sudah memakai menu Pesanan Pembelian lama mendapat akses PO setara. */
    private array $warisan = [
        'pembelian.pesanan.read' => ['procurement.access', 'procurement.po.read', 'procurement.vendor.read'],
        'pembelian.pesanan.create' => ['procurement.po.manage'],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['kode' => $permission['kode']],
                $permission + ['created_at' => now(), 'updated_at' => now()]
            );
        }

        foreach ($this->warisan as $sumber => $targets) {
            $sumberId = DB::table('permissions')->where('kode', $sumber)->value('id');
            if (!$sumberId) {
                continue;
            }
            $roleIds = DB::table('permission_role')->where('permission_id', $sumberId)->pluck('role_id');
            foreach ($targets as $kode) {
                $targetId = DB::table('permissions')->where('kode', $kode)->value('id');
                foreach ($roleIds as $roleId) {
                    DB::table('permission_role')->updateOrInsert(
                        ['role_id' => $roleId, 'permission_id' => $targetId],
                        ['created_at' => now(), 'updated_at' => now()]
                    );
                }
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
