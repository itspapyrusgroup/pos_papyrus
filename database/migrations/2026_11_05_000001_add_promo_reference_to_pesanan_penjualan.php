<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->string('promo_kode', 30)->nullable()->after('diskon_otomatis');
            $table->string('promo_sumber', 20)->nullable()->after('promo_kode');
        });

        DB::table('pesanan_penjualan')->whereNotNull('catatan')->orderBy('id')->chunkById(500, function ($orders) {
            foreach ($orders as $order) {
                if (!preg_match('/Promo dipakai:\s*([A-Z0-9_-]+)/i', (string) $order->catatan, $matches)) {
                    continue;
                }
                $kode = strtoupper($matches[1]);
                DB::table('pesanan_penjualan')->where('id', $order->id)->update([
                    'promo_kode' => $kode,
                    'promo_sumber' => str_starts_with($kode, 'AUTO-') ? 'OTOMATIS' : 'VOUCHER',
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->dropColumn(['promo_kode', 'promo_sumber']);
        });
    }
};
