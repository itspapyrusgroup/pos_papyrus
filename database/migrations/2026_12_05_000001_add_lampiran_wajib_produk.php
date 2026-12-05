<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->boolean('wajib_lampiran')->default(false)->after('track_stok');
        });

        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->string('lampiran_path')->nullable();
            $table->string('lampiran_nama')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->dropColumn(['lampiran_path', 'lampiran_nama']);
        });

        Schema::table('produk', function (Blueprint $table) {
            $table->dropColumn('wajib_lampiran');
        });
    }
};
