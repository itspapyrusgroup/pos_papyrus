<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('antrian_studio', function (Blueprint $table) {
            if (!Schema::hasColumn('antrian_studio', 'is_ready')) {
                $table->boolean('is_ready')->default(false)->after('status');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('antrian_studio', function (Blueprint $table) {
            $table->dropColumn('is_ready');
        });
    }
};
