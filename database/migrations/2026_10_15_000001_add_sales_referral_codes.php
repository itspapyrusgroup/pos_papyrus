<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 20)->nullable()->unique();
        });
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->foreignId('referral_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referral_code', 20)->nullable()->index();
        });

        DB::table('karyawan')->whereNotNull('user_id')->orderBy('user_id')->pluck('user_id')->each(function ($userId) {
            $code = 'SLS-' . str_pad((string) $userId, 8, '0', STR_PAD_LEFT);
            DB::table('users')->where('id', $userId)->whereNull('referral_code')->update(['referral_code' => $code]);
        });
    }

    public function down(): void
    {
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->dropForeign(['referral_user_id']);
            $table->dropIndex(['referral_code']);
            $table->dropColumn(['referral_user_id', 'referral_code']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
