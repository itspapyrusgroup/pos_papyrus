<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher_promosi', function (Blueprint $table) {
            $table->decimal('maksimum_diskon', 18, 2)->nullable()->after('nilai_diskon');
        });

        DB::table('voucher_promosi')
            ->where('kode', 'DISC10%TREAT')
            ->update(['maksimum_diskon' => 5000000]);
    }

    public function down(): void
    {
        Schema::table('voucher_promosi', function (Blueprint $table) {
            $table->dropColumn('maksimum_diskon');
        });
    }
};
