<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('penjualan_void_logs')) {
            return;
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE penjualan_void_logs MODIFY COLUMN tipe_void ENUM('FULL', 'PARTIAL', 'REMOVE') NOT NULL");
    }

    public function down(): void
    {
        if (!Schema::hasTable('penjualan_void_logs')) {
            return;
        }

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Data log REMOVE harus tetap valid setelah rollback migrasi.
        DB::statement("ALTER TABLE penjualan_void_logs MODIFY COLUMN tipe_void ENUM('FULL', 'PARTIAL', 'REMOVE') NOT NULL");
    }
};
