<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('antrian_studio', 'deskripsi_background')) {
            Schema::table('antrian_studio', function (Blueprint $table) {
                $table->string('deskripsi_background', 500)->nullable()->after('catatan');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('antrian_studio', 'deskripsi_background')) {
            Schema::table('antrian_studio', function (Blueprint $table) {
                $table->dropColumn('deskripsi_background');
            });
        }
    }
};
