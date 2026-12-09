<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan Barang lama di-upgrade menjadi Purchase Request (PR).
 * Hanya additive; status lama dipetakan:
 *   APPROVED -> DISETUJUI, PROCESSED -> SELESAI_PO, CANCELLED -> DIBATALKAN, DRAFT tetap.
 */
return new class extends Migration {
    private array $map = [
        'APPROVED' => 'DISETUJUI',
        'PROCESSED' => 'SELESAI_PO',
        'CANCELLED' => 'DIBATALKAN',
    ];

    public function up(): void
    {
        Schema::table('permintaan_barang', function (Blueprint $table) {
            $table->string('status', 30)->default('DRAFT')->change();
        });

        foreach ($this->map as $lama => $baru) {
            DB::table('permintaan_barang')->where('status', $lama)->update(['status' => $baru]);
        }

        Schema::table('permintaan_barang', function (Blueprint $table) {
            $table->foreignId('perusahaan_id')->nullable()->after('cabang_id')->constrained('perusahaan')->nullOnDelete();
            $table->foreignId('departemen_id')->nullable()->after('perusahaan_id')->constrained('departemen')->nullOnDelete();
            $table->foreignId('kategori_budget_id')->nullable()->after('departemen_id')->constrained('kategori_budget')->nullOnDelete();
            $table->string('prioritas', 10)->default('NORMAL')->after('tanggal_dibutuhkan'); // NORMAL, URGENT, KRITIS
            $table->decimal('total_estimasi', 18, 2)->default(0)->after('prioritas');
            $table->unsignedSmallInteger('siklus_approval')->default(0)->after('total_estimasi');
            $table->timestamp('diajukan_at')->nullable()->after('siklus_approval');
        });

        // Backfill badan usaha dari cabang (subquery ANSI, jalan di MySQL & sqlite).
        DB::statement(
            'UPDATE permintaan_barang SET perusahaan_id = '
            . '(SELECT perusahaan_id FROM cabang WHERE cabang.id = permintaan_barang.cabang_id)'
        );

        Schema::table('permintaan_barang_item', function (Blueprint $table) {
            $table->unsignedBigInteger('produk_id')->nullable()->change();
        });

        Schema::table('permintaan_barang_item', function (Blueprint $table) {
            $table->boolean('is_item_baru')->default(false)->after('produk_id');
            $table->string('nama_bebas', 150)->nullable()->after('is_item_baru');
            $table->string('satuan', 30)->nullable()->after('nama_bebas');
            $table->decimal('harga_estimasi', 18, 2)->default(0)->after('qty');
            $table->decimal('subtotal', 18, 2)->default(0)->after('harga_estimasi');
            $table->decimal('qty_disetujui', 14, 2)->nullable()->after('subtotal');
            $table->text('catatan_approver')->nullable()->after('catatan');
            $table->foreignId('pemasok_usulan_id')->nullable()->after('catatan_approver')->constrained('pemasok')->nullOnDelete();
            $table->decimal('qty_po', 14, 2)->default(0)->after('pemasok_usulan_id');
            $table->decimal('qty_diterima', 14, 2)->default(0)->after('qty_po');
            $table->decimal('qty_didistribusi', 14, 2)->default(0)->after('qty_diterima');
        });
    }

    public function down(): void
    {
        Schema::table('permintaan_barang_item', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pemasok_usulan_id');
            $table->dropColumn([
                'is_item_baru', 'nama_bebas', 'satuan', 'harga_estimasi', 'subtotal',
                'qty_disetujui', 'catatan_approver', 'qty_po', 'qty_diterima', 'qty_didistribusi',
            ]);
        });

        Schema::table('permintaan_barang', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kategori_budget_id');
            $table->dropConstrainedForeignId('departemen_id');
            $table->dropConstrainedForeignId('perusahaan_id');
            $table->dropColumn(['prioritas', 'total_estimasi', 'siklus_approval', 'diajukan_at']);
        });

        // Pemetaan balik bersifat lossy: status baru yang tak dikenal dianggap DRAFT.
        foreach (array_flip($this->map) as $baru => $lama) {
            DB::table('permintaan_barang')->where('status', $baru)->update(['status' => $lama]);
        }
        DB::table('permintaan_barang')
            ->whereNotIn('status', ['DRAFT', 'APPROVED', 'PROCESSED', 'CANCELLED'])
            ->update(['status' => 'DRAFT']);
    }
};
