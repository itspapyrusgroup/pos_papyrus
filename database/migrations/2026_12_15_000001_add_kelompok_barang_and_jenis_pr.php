<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('produk', function (Blueprint $table) {
            $table->string('kelompok', 20)->default('INVENTORY')->after('kategori_produk_kode'); // INVENTORY (stok bahan) | SUPPLIES
            $table->index('kelompok');
        });

        Schema::table('permintaan_barang', function (Blueprint $table) {
            $table->string('jenis_barang', 20)->default('INVENTORY')->after('kategori_budget_id'); // INVENTORY | SUPPLIES
        });

        // Barang yang golongannya bernama "Supplies" otomatis masuk kelompok SUPPLIES; sisanya tetap INVENTORY.
        $kode = DB::table('kategori_produk')->whereRaw('LOWER(nama) LIKE ?', ['%supplies%'])->pluck('kode');
        if ($kode->isNotEmpty()) {
            DB::table('produk')->whereIn('kategori_produk_kode', $kode)->update(['kelompok' => 'SUPPLIES']);
        }
    }

    public function down(): void
    {
        Schema::table('permintaan_barang', fn (Blueprint $t) => $t->dropColumn('jenis_barang'));
        Schema::table('produk', function (Blueprint $t) {
            $t->dropIndex(['kelompok']);
            $t->dropColumn('kelompok');
        });
    }
};
