<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->unsignedBigInteger('member_points_balance')->default(0)->after('is_member');
        });
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->unsignedBigInteger('member_points_awarded')->default(0)->after('status_pembayaran');
            $table->foreignId('member_points_member_id')->nullable()->after('member_points_awarded')
                ->constrained('pelanggan')->nullOnDelete();
        });
        Schema::create('member_point_ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pelanggan_id')->constrained('pelanggan')->restrictOnDelete();
            $table->foreignId('pesanan_penjualan_id')->constrained('pesanan_penjualan')->restrictOnDelete();
            $table->bigInteger('points_delta');
            $table->unsignedBigInteger('balance_after');
            $table->unsignedBigInteger('amount_basis')->default(0);
            $table->string('event', 30);
            $table->timestamps();
            $table->index(['pelanggan_id', 'created_at']);
            $table->index(['pesanan_penjualan_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_point_ledgers');
        Schema::table('pesanan_penjualan', function (Blueprint $table) {
            $table->dropForeign(['member_points_member_id']);
            $table->dropColumn(['member_points_awarded', 'member_points_member_id']);
        });
        Schema::table('pelanggan', function (Blueprint $table) {
            $table->dropColumn('member_points_balance');
        });
    }
};
