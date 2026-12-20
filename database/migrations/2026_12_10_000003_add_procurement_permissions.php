<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        ['kode' => 'procurement.access', 'modul' => 'procurement', 'aksi' => 'view', 'label' => 'Buka Modul Purchasing'],
        ['kode' => 'procurement.pr.read', 'modul' => 'procurement.pr', 'aksi' => 'read', 'label' => 'Lihat Purchase Request (cabang sendiri)'],
        ['kode' => 'procurement.pr.read_all', 'modul' => 'procurement.pr', 'aksi' => 'read', 'label' => 'Lihat Semua Purchase Request'],
        ['kode' => 'procurement.pr.create', 'modul' => 'procurement.pr', 'aksi' => 'create', 'label' => 'Buat & Ajukan Purchase Request'],
        ['kode' => 'procurement.pr.update', 'modul' => 'procurement.pr', 'aksi' => 'update', 'label' => 'Ubah Purchase Request'],
        ['kode' => 'procurement.pr.cancel', 'modul' => 'procurement.pr', 'aksi' => 'delete', 'label' => 'Batalkan Purchase Request'],
        ['kode' => 'procurement.approval.read', 'modul' => 'procurement.approval', 'aksi' => 'read', 'label' => 'Lihat Inbox Approval'],
        ['kode' => 'procurement.approval.approve', 'modul' => 'procurement.approval', 'aksi' => 'approve', 'label' => 'Setujui / Tolak / Minta Revisi PR'],
        ['kode' => 'procurement.pengaturan.manage', 'modul' => 'procurement.pengaturan', 'aksi' => 'update', 'label' => 'Kelola Pengaturan Purchasing'],
    ];

    /** Role yang sudah memakai menu Permintaan Barang otomatis mendapat akses PR setara. */
    private array $warisan = [
        'permintaan_barang.read' => ['procurement.access', 'procurement.pr.read'],
        'permintaan_barang.create' => ['procurement.pr.create'],
        'permintaan_barang.update' => ['procurement.pr.update'],
        'permintaan_barang.delete' => ['procurement.pr.cancel'],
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
