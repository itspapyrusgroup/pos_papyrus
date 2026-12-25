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
        if (Schema::hasTable('kartu_stok')) {
            Schema::table('kartu_stok', function (Blueprint $table) {
                $table->string('tipe_mutasi', 30)->change(); // + DISTRIBUSI, PEMBATALAN_GR
            });
        }

        Schema::table('penerimaan_barang', function (Blueprint $table) {
            $table->string('status', 12)->default('POSTED')->change(); // + CANCELLED
        });

        $missingGrColumns = array_filter([
            'foto_surat_jalan_path', 'foto_barang_path', 'dibatalkan_at', 'dibatalkan_oleh', 'alasan_batal',
        ], fn ($column) => !Schema::hasColumn('penerimaan_barang', $column));

        if ($missingGrColumns !== []) {
            Schema::table('penerimaan_barang', function (Blueprint $table) use ($missingGrColumns) {
                if (in_array('foto_surat_jalan_path', $missingGrColumns, true)) {
                    $table->string('foto_surat_jalan_path', 255)->nullable()->after('catatan');
                }
                if (in_array('foto_barang_path', $missingGrColumns, true)) {
                    $table->string('foto_barang_path', 255)->nullable()->after('foto_surat_jalan_path');
                }
                if (in_array('dibatalkan_at', $missingGrColumns, true)) {
                    $table->timestamp('dibatalkan_at')->nullable()->after('foto_barang_path');
                }
                if (in_array('dibatalkan_oleh', $missingGrColumns, true)) {
                    $table->foreignId('dibatalkan_oleh')->nullable()->after('dibatalkan_at')->constrained('users')->nullOnDelete();
                }
                if (in_array('alasan_batal', $missingGrColumns, true)) {
                    $table->text('alasan_batal')->nullable()->after('dibatalkan_oleh');
                }
            });
        }

        $missingGrItemColumns = array_filter([
            'qty_reject', 'qty_dibatalkan', 'alasan_reject', 'batch', 'expired_date',
        ], fn ($column) => !Schema::hasColumn('penerimaan_barang_item', $column));

        if ($missingGrItemColumns !== []) {
            Schema::table('penerimaan_barang_item', function (Blueprint $table) use ($missingGrItemColumns) {
                if (in_array('qty_reject', $missingGrItemColumns, true)) {
                    $table->decimal('qty_reject', 14, 2)->default(0)->after('qty_terima');
                }
                if (in_array('qty_dibatalkan', $missingGrItemColumns, true)) {
                    $table->decimal('qty_dibatalkan', 14, 2)->default(0)->after('qty_reject');
                }
                if (in_array('alasan_reject', $missingGrItemColumns, true)) {
                    $table->string('alasan_reject', 255)->nullable()->after('qty_dibatalkan');
                }
                if (in_array('batch', $missingGrItemColumns, true)) {
                    $table->string('batch', 50)->nullable()->after('alasan_reject');
                }
                if (in_array('expired_date', $missingGrItemColumns, true)) {
                    $table->date('expired_date')->nullable()->after('batch');
                }
            });
        }

        if (!Schema::hasTable('stok_batas')) {
            Schema::create('stok_batas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
                $table->foreignId('cabang_id')->constrained('cabang')->cascadeOnDelete();
                $table->decimal('stok_minimum', 14, 2)->default(0);
                $table->decimal('stok_maksimum', 14, 2)->default(0);
                $table->timestamps();
                $table->unique(['produk_id', 'cabang_id']);
            });
        }

        if (!Schema::hasTable('distribusi')) {
            Schema::create('distribusi', function (Blueprint $table) {
                $table->id();
                $table->string('nomor', 30)->unique();
                $table->foreignId('permintaan_barang_id')->nullable()->constrained('permintaan_barang')->nullOnDelete();
                $table->foreignId('gudang_id')->constrained('cabang')->cascadeOnDelete();
                $table->foreignId('cabang_tujuan_id')->constrained('cabang')->cascadeOnDelete();
                $table->foreignId('departemen_id')->nullable()->constrained('departemen')->nullOnDelete();
                $table->date('tanggal');
                $table->string('status', 12)->default('DRAFT');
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
        }

        if (!Schema::hasTable('distribusi_item')) {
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
