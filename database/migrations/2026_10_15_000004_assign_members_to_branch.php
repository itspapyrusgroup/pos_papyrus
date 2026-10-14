<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->foreignId('cabang_id')->nullable()->after('id')->constrained('cabang')->nullOnDelete();
        });

        $fallbackCabangId = DB::table('cabang')->where('status', true)->orderBy('id')->value('id')
            ?? DB::table('cabang')->orderBy('id')->value('id');

        DB::table('pelanggan')->where('is_member', true)->orderBy('id')->pluck('id')->each(function ($memberId) use ($fallbackCabangId) {
            $firstTransactionBranch = DB::table('pesanan_penjualan')
                ->where('pelanggan_id', $memberId)
                ->whereNotNull('cabang_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->value('cabang_id');

            DB::table('pelanggan')->where('id', $memberId)->update([
                'cabang_id' => $firstTransactionBranch ?: $fallbackCabangId,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->dropForeign(['cabang_id']);
            $table->dropColumn('cabang_id');
        });
    }
};
