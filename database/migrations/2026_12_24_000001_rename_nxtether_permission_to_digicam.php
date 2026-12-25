<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('permissions')
            ->where('kode', 'studio.nxtether.manage')
            ->update([
                'kode' => 'studio.digicam.manage',
                'modul' => 'studio.digicam',
                'label' => 'Pilih Folder Digicam',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('permissions')
            ->where('kode', 'studio.digicam.manage')
            ->update([
                'kode' => 'studio.nxtether.manage',
                'modul' => 'studio.nxtether',
                'label' => 'Pilih Folder NX Tether',
                'updated_at' => now(),
            ]);
    }
};
