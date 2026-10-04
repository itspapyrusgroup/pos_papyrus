<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesanan_penjualan_item', function (Blueprint $table) {
            if (!Schema::hasColumn('pesanan_penjualan_item', 'cabang_id')) {
                $table->unsignedBigInteger('cabang_id')->nullable()->after('pesanan_penjualan_id');
                $table->foreign('cabang_id')->references('id')->on('cabang')->nullOnDelete();
            }
            if (!Schema::hasColumn('pesanan_penjualan_item', 'catatan')) {
                $table->string('catatan', 255)->nullable()->after('subtotal');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pesanan_penjualan_item', function (Blueprint $table) {
            if (Schema::hasColumn('pesanan_penjualan_item', 'cabang_id')) {
                $table->dropForeign(['cabang_id']);
                $table->dropColumn('cabang_id');
            }
            if (Schema::hasColumn('pesanan_penjualan_item', 'catatan')) {
                $table->dropColumn('catatan');
            }
        });
    }
};
