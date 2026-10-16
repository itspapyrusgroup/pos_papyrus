<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('member_referral_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('claimed_member_id')->nullable()->constrained('pelanggan')->nullOnDelete();
            $table->timestamps();
            $table->index('claimed_member_id');
        });

        DB::table('pelanggan')->where('is_member', true)->whereNotNull('referral_code')->orderBy('id')->get(['id', 'referral_code'])->each(function ($member) {
            DB::table('member_referral_codes')->insertOrIgnore([
                'code' => strtoupper($member->referral_code),
                'claimed_member_id' => $member->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_referral_codes');
        Schema::dropIfExists('member_referral_settings');
    }
};
