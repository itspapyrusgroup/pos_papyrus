<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('departemen')) {
            Schema::create('departemen', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 100)->unique();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('kategori_budget')) {
            Schema::create('kategori_budget', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 30)->unique();
                $table->string('nama', 100);
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        // Satu baris = satu level approval yang berlaku untuk rentang nominal tertentu.
        // Cocok bila: min_nominal <= total  DAN  (max_nominal kosong ATAU total < max_nominal).
        if (!Schema::hasTable('aturan_approval')) {
            Schema::create('aturan_approval', function (Blueprint $table) {
                $table->id();
                $table->foreignId('perusahaan_id')->nullable()->constrained('perusahaan')->cascadeOnDelete();
                $table->foreignId('kategori_budget_id')->nullable()->constrained('kategori_budget')->cascadeOnDelete();
                $table->unsignedTinyInteger('level');
                $table->decimal('min_nominal', 18, 2)->default(0);
                $table->decimal('max_nominal', 18, 2)->nullable();
                $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('status')->default(true);
                $table->timestamps();
                $table->index(['status', 'level']);
            });
        }

        if (!Schema::hasTable('approval')) {
            Schema::create('approval', function (Blueprint $table) {
                $table->id();
                $table->string('dokumen_type', 60);
                $table->unsignedBigInteger('dokumen_id');
                $table->unsignedSmallInteger('siklus')->default(1);
                $table->unsignedTinyInteger('level');
                $table->foreignId('aturan_approval_id')->nullable()->constrained('aturan_approval')->nullOnDelete();
                $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
                $table->foreignId('approver_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('status', 20)->default('ANTRI'); // ANTRI, MENUNGGU, DISETUJUI, DITOLAK, REVISI, DIBATALKAN
                $table->text('komentar')->nullable();
                $table->timestamp('acted_at')->nullable();
                $table->timestamps();
                $table->index(['dokumen_type', 'dokumen_id', 'siklus']);
                $table->index(['status', 'role_id']);
            });
        }

        // Tabel audit_log sudah ada sejak fondasi awal (belum dipakai kode lain): diperluas, bukan dibuat ulang.
        // entitas = tipe dokumen (mis. 'permintaan_barang'), entitas_id = id dokumen.
        if (Schema::hasTable('audit_log')) {
            $hasRoleNama = Schema::hasColumn('audit_log', 'role_nama');
            $hasKomentar = Schema::hasColumn('audit_log', 'komentar');
            $hasIp = Schema::hasColumn('audit_log', 'ip');

            Schema::table('audit_log', function (Blueprint $table) use ($hasRoleNama, $hasKomentar, $hasIp) {
                if (!$hasRoleNama) {
                    $table->string('role_nama', 100)->nullable()->after('user_id');
                }
                if (!$hasKomentar) {
                    $table->text('komentar')->nullable()->after('aksi');
                }
                if (!$hasIp) {
                    $table->string('ip', 45)->nullable()->after('data_baru');
                }
            });
        }

        // perusahaan_id = 0 berarti counter global (hindari NULL agar unique index bekerja).
        if (!Schema::hasTable('nomor_dokumen')) {
            Schema::create('nomor_dokumen', function (Blueprint $table) {
                $table->id();
                $table->string('jenis', 20);
                $table->unsignedBigInteger('perusahaan_id')->default(0);
                $table->string('periode', 10)->default('');
                $table->unsignedInteger('terakhir')->default(0);
                $table->timestamps();
                $table->unique(['jenis', 'perusahaan_id', 'periode']);
            });
        }

        if (!Schema::hasTable('lampiran')) {
            Schema::create('lampiran', function (Blueprint $table) {
                $table->id();
                $table->string('lampiranable_type', 60);
                $table->unsignedBigInteger('lampiranable_id');
                $table->string('jenis', 30)->nullable();
                $table->string('nama_asli', 255);
                $table->string('path', 500);
                $table->string('mime', 100)->nullable();
                $table->unsignedBigInteger('ukuran')->default(0);
                $table->foreignId('diunggah_oleh')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['lampiranable_type', 'lampiranable_id']);
            });
        }

        if (!Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('lampiran');
        Schema::dropIfExists('nomor_dokumen');
        Schema::table('audit_log', function (Blueprint $table) {
            $table->dropColumn(['role_nama', 'komentar', 'ip']);
        });
        Schema::dropIfExists('approval');
        Schema::dropIfExists('aturan_approval');
        Schema::dropIfExists('kategori_budget');
        Schema::dropIfExists('departemen');
    }
};
