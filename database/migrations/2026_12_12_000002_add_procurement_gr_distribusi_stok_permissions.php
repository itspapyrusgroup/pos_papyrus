<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        ['kode' => 'procurement.gr.read', 'modul' => 'procurement.gr', 'aksi' => 'read', 'label' => 'Lihat Penerimaan Barang (GR)'],
        ['kode' => 'procurement.gr.manage', 'modul' => 'procurement.gr', 'aksi' => 'create', 'label' => 'Terima Barang & Batalkan GR'],
        ['kode' => 'procurement.distribusi.read', 'modul' => 'procurement.distribusi', 'aksi' => 'read', 'label' => 'Lihat Distribusi Barang'],
        ['kode' => 'procurement.distribusi.manage', 'modul' => 'procurement.distribusi', 'aksi' => 'create', 'label' => 'Buat, Kirim & Batalkan Distribusi'],
        ['kode' => 'procurement.distribusi.confirm', 'modul' => 'procurement.distribusi', 'aksi' => 'update', 'label' => 'Konfirmasi Penerimaan Distribusi'],
        ['kode' => 'procurement.stok.read', 'modul' => 'procurement.stok', 'aksi' => 'read', 'label' => 'Lihat Stok Bahan & Operasional'],
        ['kode' => 'procurement.stok.manage', 'modul' => 'procurement.stok', 'aksi' => 'update', 'label' => 'Atur Stok Minimum/Maksimum'],
    ];

    /** Role yang sudah memakai menu Penerimaan Barang lama mendapat akses GR setara. */
    private array $warisan = [
        'pembelian.penerimaan.read' => ['procurement.access', 'procurement.gr.read'],
        'pembelian.penerimaan.create' => ['procurement.gr.manage'],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) {
            DB::table('permissions')->updateOrInsert(['kode' => $permission['kode']], $permission + ['created_at' => now(), 'updated_at' => now()]);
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
                    DB::table('permission_role')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $targetId], ['created_at' => now(), 'updated_at' => now()]);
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
