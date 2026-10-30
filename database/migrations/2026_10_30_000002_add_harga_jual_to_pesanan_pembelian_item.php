<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pesanan_pembelian_item', function (Blueprint $table) {
            $table->decimal('harga_jual', 18, 2)->default(0)->after('harga');
        });

        DB::table('pesanan_pembelian_item as po_item')
            ->join('produk', 'produk.id', '=', 'po_item.produk_id')
            ->update(['po_item.harga_jual' => DB::raw('produk.harga_default')]);
    }

    public function down(): void
    {
        Schema::table('pesanan_pembelian_item', function (Blueprint $table) {
            $table->dropColumn('harga_jual');
        });
    }
};
