<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('pelanggan') && Schema::hasColumn('pelanggan', 'referral_code')) {
            $indexes = Schema::getIndexes('pelanggan');
            $hasReferralIndex = false;

            foreach ($indexes as $index) {
                if (($index['columns'] ?? []) !== ['referral_code']) {
                    continue;
                }

                if ($index['unique'] ?? false) {
                    Schema::table('pelanggan', function ($table) use ($index) {
                        $table->dropUnique($index['name']);
                    });
                } else {
                    $hasReferralIndex = true;
                }
            }

            if (!$hasReferralIndex) {
                Schema::table('pelanggan', function ($table) {
                    $table->index('referral_code', 'pelanggan_referral_code_index');
                });
            }
        }
    }

    public function down(): void
    {
        // Kode yang sama mungkin sudah diklaim beberapa member; jangan menambahkan
        // kembali unique index dan membuat rollback gagal atau merusak data.
    }
};
