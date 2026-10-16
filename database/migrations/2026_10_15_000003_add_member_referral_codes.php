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
        if (Schema::hasTable('pesanan_penjualan') && Schema::hasColumn('pesanan_penjualan', 'referral_member_id')) {
            $foreignKey = collect(Schema::getForeignKeys('pesanan_penjualan'))
                ->first(fn ($key) => ($key['columns'] ?? []) === ['referral_member_id']);

            Schema::table('pesanan_penjualan', function (Blueprint $table) use ($foreignKey) {
                if ($foreignKey) {
                    $table->dropForeign($foreignKey['name']);
                }
                $table->dropColumn('referral_member_id');
            });
        }

        if (Schema::hasTable('pelanggan') && Schema::hasColumn('pelanggan', 'referral_code')) {
            $uniqueIndex = collect(Schema::getIndexes('pelanggan'))
                ->first(fn ($index) => ($index['unique'] ?? false) && ($index['columns'] ?? []) === ['referral_code']);

            Schema::table('pelanggan', function (Blueprint $table) use ($uniqueIndex) {
                if ($uniqueIndex) {
                    $table->dropUnique($uniqueIndex['name']);
                }
                $table->dropColumn('referral_code');
            });
        }
    }
};
