<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $permissions = [
        ['kode' => 'procurement.budget.read', 'modul' => 'procurement.budget', 'aksi' => 'read', 'label' => 'Lihat Budget & Realisasi'],
        ['kode' => 'procurement.budget.manage', 'modul' => 'procurement.budget', 'aksi' => 'update', 'label' => 'Kelola Pagu Budget'],
        ['kode' => 'procurement.budget.override', 'modul' => 'procurement.budget', 'aksi' => 'approve', 'label' => 'Melewati Blokir Budget'],
        ['kode' => 'procurement.laporan.read', 'modul' => 'procurement.laporan', 'aksi' => 'read', 'label' => 'Lihat & Ekspor Laporan Purchasing'],
        ['kode' => 'procurement.import.manage', 'modul' => 'procurement.import', 'aksi' => 'create', 'label' => 'Import Data Spreadsheet Purchasing'],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $p) {
            DB::table('permissions')->updateOrInsert(['kode' => $p['kode']], $p + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('kode', array_column($this->permissions, 'kode'))->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
