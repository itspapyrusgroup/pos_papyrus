<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 Purchasing: GR (memperluas penerimaan_barang), distribusi ke cabang, stok minimum/maksimum.
 * Hanya additive. Catatan: GR yang dibatalkan memindahkan qty_terima ke qty_dibatalkan (qty_terima jadi 0)
 * agar semua laporan/hitungan lama yang menjumlahkan qty_terima otomatis benar.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('kartu_stok', function (Blueprint $table) {
            $table->string('tipe_mutasi', 30)->change(); // + DISTRIBUSI, PEMBATALAN_GR
        });

        Schema::table('penerimaan_barang', function (Blueprint $table) {
            $table->string('status', 12)->default('POSTED')->change(); // + CANCELLED
        });

        Schema::table('penerimaan_barang', function (Blueprint $table) {
            $table->string('foto_surat_jalan_path', 255)->nullable()->after('catatan');
            $table->string('foto_barang_path', 255)->nullable()->after('foto_surat_jalan_path');
            $table->timestamp('dibatalkan_at')->nullable()->after('foto_barang_path');
            $table->foreignId('dibatalkan_oleh')->nullable()->after('dibatalkan_at')->constrained('users')->nullOnDelete();
            $table->text('alasan_batal')->nullable()->after('dibatalkan_oleh');
        });

        Schema::table('penerimaan_barang_item', function (Blueprint $table) {
            $table->decimal('qty_reject', 14, 2)->default(0)->after('qty_terima');
            $table->decimal('qty_dibatalkan', 14, 2)->default(0)->after('qty_reject');
            $table->string('alasan_reject', 255)->nullable()->after('qty_dibatalkan');
            $table->string('batch', 50)->nullable()->after('alasan_reject');
            $table->date('expired_date')->nullable()->after('batch');
        });

        Schema::create('stok_batas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $table->foreignId('cabang_id')->constrained('cabang')->cascadeOnDelete();
            $table->decimal('stok_minimum', 14, 2)->default(0);
            $table->decimal('stok_maksimum', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['produk_id', 'cabang_id']);
        });

        Schema::create('distribusi', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 30)->unique();
            $table->foreignId('permintaan_barang_id')->nullable()->constrained('permintaan_barang')->nullOnDelete();
            $table->foreignId('gudang_id')->constrained('cabang')->cascadeOnDelete();   // asal
            $table->foreignId('cabang_tujuan_id')->constrained('cabang')->cascadeOnDelete();
            $table->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
            $table->date('tanggal');
            $table->string('status', 12)->default('DRAFT'); // DRAFT, DIKIRIM, DITERIMA, DIBATALKAN
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dikirim_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dikirim_at')->nullable();
            $table->foreignId('dikonfirmasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dikonfirmasi_at')->nullable();
            $table->text('catatan')->nullable();
            $table->text('catatan_konfirmasi')->nullable();
            $table->text('alasan_batal')->nullable();
            $table->timestamps();
        });

        Schema::create('distribusi_item', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distribusi_id')->constrained('distribusi')->cascadeOnDelete();
            $table->foreignId('permintaan_barang_item_id')->nullable()->constrained('permintaan_barang_item')->nullOnDelete();
            $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
            $table->decimal('qty_kirim', 14, 2);
            $table->decimal('qty_diterima', 14, 2)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribusi_item');
        Schema::dropIfExists('distribusi');
        Schema::dropIfExists('stok_batas');

        Schema::table('penerimaan_barang_item', function (Blueprint $table) {
            $table->dropColumn(['qty_reject', 'qty_dibatalkan', 'alasan_reject', 'batch', 'expired_date']);
        });

        Schema::table('penerimaan_barang', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dibatalkan_oleh');
            $table->dropColumn(['foto_surat_jalan_path', 'foto_barang_path', 'dibatalkan_at', 'alasan_batal']);
        });
    }
};
