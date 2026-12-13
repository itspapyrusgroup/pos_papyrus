<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('api_klien', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->char('token_hash', 64)->unique(); // sha256 dari token; token asli hanya tampil sekali saat dibuat
            $table->json('cabang_ids')->nullable();   // null = semua cabang
            $table->boolean('aktif')->default(true);
            $table->timestamp('kedaluwarsa_pada')->nullable();
            $table->timestamp('terakhir_dipakai_pada')->nullable();
            $table->string('terakhir_dipakai_ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_klien');
    }
};
