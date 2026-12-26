<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_promosi_produk', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_promosi_id')->constrained('voucher_promosi')->cascadeOnDelete();
            $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['voucher_promosi_id', 'produk_id'], 'voucher_promosi_produk_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_promosi_produk');
    }
};
