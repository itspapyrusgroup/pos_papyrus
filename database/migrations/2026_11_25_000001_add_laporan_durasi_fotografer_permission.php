<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const CODE = 'laporan.durasi_fotografer.view';
    private const SOURCE = 'laporan.performa_karyawan.view';

    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['kode' => self::CODE],
            [
                'modul' => 'laporan.durasi_fotografer',
                'aksi' => 'report',
                'label' => 'Lihat Laporan Durasi Fotografer',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $sourceId = DB::table('permissions')->where('kode', self::SOURCE)->value('id');
        $targetId = DB::table('permissions')->where('kode', self::CODE)->value('id');
        if (!$sourceId || !$targetId) {
            return;
        }

        foreach (DB::table('permission_role')->where('permission_id', $sourceId)->pluck('role_id') as $roleId) {
            DB::table('permission_role')->updateOrInsert([
                'role_id' => $roleId,
                'permission_id' => $targetId,
            ]);
        }
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('kode', self::CODE)->value('id');
        if (!$id) {
            return;
        }
        DB::table('permission_role')->where('permission_id', $id)->delete();
        DB::table('permissions')->where('id', $id)->delete();
    }
};
