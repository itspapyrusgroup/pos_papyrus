<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('member_cabang', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pelanggan_id')->constrained('pelanggan')->cascadeOnDelete();
            $table->foreignId('cabang_id')->constrained('cabang')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['pelanggan_id', 'cabang_id']);
            $table->index(['cabang_id', 'pelanggan_id']);
        });

        DB::table('pelanggan')->where('is_member', true)->whereNotNull('cabang_id')
            ->select(['id', 'cabang_id'])->chunkById(500, function ($members) {
                $timestamp = now();
                $rows = $members->map(fn ($member) => [
                    'pelanggan_id' => $member->id,
                    'cabang_id' => $member->cabang_id,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all();
                DB::table('member_cabang')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_cabang');
    }
};
