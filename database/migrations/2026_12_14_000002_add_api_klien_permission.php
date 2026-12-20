<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private string $kode = 'konfigurasi.api_klien.manage';

    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['kode' => $this->kode],
            ['modul' => 'konfigurasi.api_klien', 'aksi' => 'update', 'label' => 'Kelola Token API Aplikasi Eksternal', 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('kode', $this->kode)->value('id');
        if ($id) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
