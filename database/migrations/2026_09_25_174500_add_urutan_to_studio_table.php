<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('studio', function (Blueprint $table) {
            if (!Schema::hasColumn('studio', 'urutan')) {
                $table->integer('urutan')->default(0)->after('nama');
            }
        });

        // Inisialisasi urutan untuk studio yang sudah ada per cabang
        $cabangIds = DB::table('studio')->select('cabang_id')->distinct()->pluck('cabang_id');
        foreach ($cabangIds as $cabangId) {
            $studios = DB::table('studio')
                ->where('cabang_id', $cabangId)
                ->orderBy('nama')
                ->get();

            $order = 1;
            foreach ($studios as $studio) {
                DB::table('studio')
                    ->where('id', $studio->id)
                    ->update(['urutan' => $order++]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('studio', function (Blueprint $table) {
            if (Schema::hasColumn('studio', 'urutan')) {
                $table->dropColumn('urutan');
            }
        });
    }
};
