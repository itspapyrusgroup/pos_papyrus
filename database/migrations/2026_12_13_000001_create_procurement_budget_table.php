<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Pagu per periode (bulan) × badan usaha × kategori (× cabang opsional).
        Schema::create('budget', function (Blueprint $table) {
            $table->id();
            $table->char('periode', 7); // YYYY-MM
            $table->foreignId('perusahaan_id')->constrained('perusahaan')->cascadeOnDelete();
            $table->foreignId('kategori_budget_id')->constrained('kategori_budget')->cascadeOnDelete();
            $table->foreignId('cabang_id')->nullable()->constrained('cabang')->nullOnDelete();
            $table->decimal('nominal', 18, 2)->default(0);
            $table->string('catatan', 255)->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['periode', 'perusahaan_id', 'kategori_budget_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget');
    }
};
