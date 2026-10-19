<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('antrian_studio', 'jumlah_orang_difoto')) {
            Schema::table('antrian_studio', function (Blueprint $table) {
                $table->unsignedSmallInteger('jumlah_orang_difoto')->nullable()->after('kostum');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('antrian_studio', 'jumlah_orang_difoto')) {
            Schema::table('antrian_studio', function (Blueprint $table) {
                $table->dropColumn('jumlah_orang_difoto');
            });
        }
    }
};
