<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->string('referral_code', 20)->nullable()->unique();
        });
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->foreignId('referral_member_id')->nullable()->constrained('pelanggan')->nullOnDelete();
        });

        DB::table('pelanggan')->where('is_member', true)->orderBy('id')->pluck('id')->each(function ($memberId) {
            DB::table('pelanggan')->where('id', $memberId)->whereNull('referral_code')->update([
                'referral_code' => 'REF-' . str_pad((string) $memberId, 8, '0', STR_PAD_LEFT),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->dropForeign(['referral_member_id']);
            $table->dropColumn('referral_member_id');
        });
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
