<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('antrian_studio', 'kostum')) {
            Schema::table('antrian_studio', function (Blueprint $table) {
                $table->string('kostum', 500)->nullable()->after('deskripsi_background');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('antrian_studio', 'kostum')) {
            Schema::table('antrian_studio', function (Blueprint $table) {
                $table->dropColumn('kostum');
            });
        }
    }
};
