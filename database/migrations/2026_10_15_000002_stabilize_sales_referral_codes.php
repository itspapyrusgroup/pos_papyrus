<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('karyawan')->whereNotNull('user_id')->orderBy('user_id')->pluck('user_id')->each(function ($userId) {
            DB::table('users')->where('id', $userId)->update([
                'referral_code' => 'SLS-' . str_pad((string) $userId, 8, '0', STR_PAD_LEFT),
            ]);
        });
    }

    public function down(): void
    {
        // Referral code values are kept stable after assignment.
    }
};
