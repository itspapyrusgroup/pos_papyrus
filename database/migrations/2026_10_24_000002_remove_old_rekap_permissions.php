<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private array $codes = [
        'laporan.rekap_paket.view',
        'laporan.rekap_barang_jasa.view',
    ];

    public function up(): void
    {
        $ids = DB::table('permissions')->whereIn('kode', $this->codes)->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }

    public function down(): void
    {
        foreach ($this->codes as $kode) {
            DB::table('permissions')->updateOrInsert(['kode' => $kode], [
                'modul' => str_replace('laporan.', '', $kode),
                'aksi' => 'report',
                'label' => $kode === 'laporan.rekap_paket.view' ? 'Lihat Rekap Penjualan Paket' : 'Lihat Rekap Barang/Jasa Terjual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
