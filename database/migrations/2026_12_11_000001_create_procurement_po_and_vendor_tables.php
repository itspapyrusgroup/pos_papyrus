<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 Purchasing: vendor (memperluas tabel pemasok), riwayat harga, dan PO (memperluas pesanan_pembelian).
 * Hanya additive. Kode status PO lama dipertahankan (ORDERED = Diterbitkan) supaya alur penerimaan/faktur lama tetap jalan.
 */
return new class extends Migration {
    public function up(): void
    {
        $missingPemasokColumns = array_filter([
            'tipe', 'whatsapp', 'email', 'top_kode', 'lead_time_hari',
            'rekening_bank', 'rating_manual', 'rating_otomatis',
        ], fn ($column) => !Schema::hasColumn('pemasok', $column));

        if ($missingPemasokColumns !== []) {
            Schema::table('pemasok', function (Blueprint $table) use ($missingPemasokColumns) {
                if (in_array('tipe', $missingPemasokColumns, true)) {
                    $table->string('tipe', 20)->default('SUPPLIER')->after('nama'); // SUPPLIER, TOKO_LOKAL, MARKETPLACE
                }
                if (in_array('whatsapp', $missingPemasokColumns, true)) {
                    $table->string('whatsapp', 30)->nullable()->after('telepon');
                }
                if (in_array('email', $missingPemasokColumns, true)) {
                    $table->string('email', 120)->nullable()->after('whatsapp');
                }
                if (in_array('top_kode', $missingPemasokColumns, true)) {
                    $table->string('top_kode', 10)->default('CASH')->after('credit_terms_hari'); // CASH, COD, NET7, NET14, NET30
                }
                if (in_array('lead_time_hari', $missingPemasokColumns, true)) {
                    $table->unsignedSmallInteger('lead_time_hari')->default(0)->after('top_kode');
                }
                if (in_array('rekening_bank', $missingPemasokColumns, true)) {
                    $table->string('rekening_bank', 150)->nullable()->after('lead_time_hari');
                }
                if (in_array('rating_manual', $missingPemasokColumns, true)) {
                    $table->decimal('rating_manual', 2, 1)->nullable()->after('rekening_bank');
                }
                if (in_array('rating_otomatis', $missingPemasokColumns, true)) {
                    $table->decimal('rating_otomatis', 2, 1)->nullable()->after('rating_manual');
                }
            });
        }

        if (!Schema::hasColumn('perusahaan', 'kode_po')) {
            Schema::table('perusahaan', function (Blueprint $table) {
                $table->string('kode_po', 10)->nullable()->after('kode'); // mis. CKU; kosong = pakai kode perusahaan
            });
        }

        if (!Schema::hasTable('harga_supplier_history')) {
            Schema::create('harga_supplier_history', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pemasok_id')->constrained('pemasok')->cascadeOnDelete();
                $table->foreignId('produk_id')->constrained('produk')->cascadeOnDelete();
                $table->foreignId('perusahaan_id')->nullable()->constrained('perusahaan')->nullOnDelete();
                $table->foreignId('pesanan_pembelian_id')->nullable()->constrained('pesanan_pembelian')->nullOnDelete();
                $table->date('tanggal');
                $table->decimal('qty', 14, 2)->default(0);
                $table->string('satuan', 30)->nullable();
                $table->decimal('harga', 18, 2);
                $table->string('nomor_po', 40)->nullable();
                $table->string('sumber', 12)->default('PO'); // PO, PENAWARAN, IMPORT
                $table->timestamps();

                $table->index(['produk_id', 'pemasok_id', 'tanggal']);
            });
        }

        Schema::table('pesanan_pembelian', function (Blueprint $table) {
            $table->string('status', 20)->default('DRAFT')->change(); // + CANCELLED
        });

        $missingPoColumns = array_filter([
            'perusahaan_id', 'tipe', 'estimasi_tiba', 'top_kode', 'subtotal', 'diskon', 'ppn_aktif',
            'ppn_nilai', 'ongkir', 'biaya_lain', 'grand_total', 'catatan_supplier', 'versi',
            'po_sebelumnya_id', 'diterbitkan_at', 'diterbitkan_oleh', 'dibatalkan_at', 'alasan_batal',
            'nama_toko', 'nomor_pesanan_marketplace', 'link_pesanan', 'bukti_bayar_path', 'bukti_bayar_nama',
        ], fn ($column) => !Schema::hasColumn('pesanan_pembelian', $column));

        if ($missingPoColumns !== []) {
            Schema::table('pesanan_pembelian', function (Blueprint $table) use ($missingPoColumns) {
                if (in_array('perusahaan_id', $missingPoColumns, true)) {
                    $table->foreignId('perusahaan_id')->nullable()->after('cabang_id')->constrained('perusahaan')->nullOnDelete();
                }
                if (in_array('tipe', $missingPoColumns, true)) {
                    $table->string('tipe', 12)->default('STANDAR')->after('perusahaan_id'); // STANDAR, MARKETPLACE
                }
                if (in_array('estimasi_tiba', $missingPoColumns, true)) {
                    $table->date('estimasi_tiba')->nullable()->after('tanggal_kirim');
                }
                if (in_array('top_kode', $missingPoColumns, true)) {
                    $table->string('top_kode', 10)->nullable()->after('estimasi_tiba');
                }
                if (in_array('subtotal', $missingPoColumns, true)) {
                    $table->decimal('subtotal', 18, 2)->default(0)->after('top_kode');
                }
                if (in_array('diskon', $missingPoColumns, true)) {
                    $table->decimal('diskon', 18, 2)->default(0)->after('subtotal');
                }
                if (in_array('ppn_aktif', $missingPoColumns, true)) {
                    $table->boolean('ppn_aktif')->default(false)->after('diskon');
                }
                if (in_array('ppn_nilai', $missingPoColumns, true)) {
                    $table->decimal('ppn_nilai', 18, 2)->default(0)->after('ppn_aktif');
                }
                if (in_array('ongkir', $missingPoColumns, true)) {
                    $table->decimal('ongkir', 18, 2)->default(0)->after('ppn_nilai');
                }
                if (in_array('biaya_lain', $missingPoColumns, true)) {
                    $table->decimal('biaya_lain', 18, 2)->default(0)->after('ongkir');
                }
                if (in_array('grand_total', $missingPoColumns, true)) {
                    $table->decimal('grand_total', 18, 2)->default(0)->after('biaya_lain');
                }
                if (in_array('catatan_supplier', $missingPoColumns, true)) {
                    $table->text('catatan_supplier')->nullable()->after('catatan');
                }
                if (in_array('versi', $missingPoColumns, true)) {
                    $table->unsignedSmallInteger('versi')->default(1)->after('catatan_supplier');
                }
                if (in_array('po_sebelumnya_id', $missingPoColumns, true)) {
                    $table->foreignId('po_sebelumnya_id')->nullable()->after('versi')->constrained('pesanan_pembelian')->nullOnDelete();
                }
                if (in_array('diterbitkan_at', $missingPoColumns, true)) {
                    $table->timestamp('diterbitkan_at')->nullable()->after('po_sebelumnya_id');
                }
                if (in_array('diterbitkan_oleh', $missingPoColumns, true)) {
                    $table->foreignId('diterbitkan_oleh')->nullable()->after('diterbitkan_at')->constrained('users')->nullOnDelete();
                }
                if (in_array('dibatalkan_at', $missingPoColumns, true)) {
                    $table->timestamp('dibatalkan_at')->nullable()->after('diterbitkan_oleh');
                }
                if (in_array('alasan_batal', $missingPoColumns, true)) {
                    $table->text('alasan_batal')->nullable()->after('dibatalkan_at');
                }
                if (in_array('nama_toko', $missingPoColumns, true)) {
                    $table->string('nama_toko', 150)->nullable()->after('alasan_batal');
                }
                if (in_array('nomor_pesanan_marketplace', $missingPoColumns, true)) {
                    $table->string('nomor_pesanan_marketplace', 100)->nullable()->after('nama_toko');
                }
                if (in_array('link_pesanan', $missingPoColumns, true)) {
                    $table->string('link_pesanan', 500)->nullable()->after('nomor_pesanan_marketplace');
                }
                if (in_array('bukti_bayar_path', $missingPoColumns, true)) {
                    $table->string('bukti_bayar_path', 255)->nullable()->after('link_pesanan');
                }
                if (in_array('bukti_bayar_nama', $missingPoColumns, true)) {
                    $table->string('bukti_bayar_nama', 255)->nullable()->after('bukti_bayar_path');
                }
            });
        }

        // (kolom baru PO ditambahkan di bawah; backfill riwayat harga dilakukan setelahnya)
        $missingPoItemColumns = array_filter([
            'permintaan_barang_item_id', 'satuan', 'diskon',
        ], fn ($column) => !Schema::hasColumn('pesanan_pembelian_item', $column));

        if ($missingPoItemColumns !== []) {
            Schema::table('pesanan_pembelian_item', function (Blueprint $table) use ($missingPoItemColumns) {
                if (in_array('permintaan_barang_item_id', $missingPoItemColumns, true)) {
                    $table->foreignId('permintaan_barang_item_id')->nullable()->after('pesanan_pembelian_id')
                        ->constrained('permintaan_barang_item')->nullOnDelete();
                }
                if (in_array('satuan', $missingPoItemColumns, true)) {
                    $table->string('satuan', 30)->nullable()->after('qty');
                }
                if (in_array('diskon', $missingPoItemColumns, true)) {
                    $table->decimal('diskon', 18, 2)->default(0)->after('harga');
                }
            });
        }

        // Riwayat pembelian lama (PO yang sudah terbit) menjadi data harga awal; tidak menyentuh stok.
        DB::statement(
            "INSERT INTO harga_supplier_history (pemasok_id, produk_id, pesanan_pembelian_id, tanggal, qty, harga, nomor_po, sumber, created_at, updated_at) "
            . "SELECT p.pemasok_id, i.produk_id, p.id, p.tanggal_po, i.qty, i.harga, p.nomor_po, 'PO', p.created_at, p.created_at "
            . "FROM pesanan_pembelian_item i JOIN pesanan_pembelian p ON p.id = i.pesanan_pembelian_id "
            . "WHERE p.status <> 'DRAFT' AND i.harga > 0"
        );
    }

    public function down(): void
    {
        Schema::table('pesanan_pembelian_item', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permintaan_barang_item_id');
            $table->dropColumn(['satuan', 'diskon']);
        });

        Schema::table('pesanan_pembelian', function (Blueprint $table) {
            $table->dropConstrainedForeignId('diterbitkan_oleh');
            $table->dropConstrainedForeignId('po_sebelumnya_id');
            $table->dropConstrainedForeignId('perusahaan_id');
            $table->dropColumn([
                'tipe', 'estimasi_tiba', 'top_kode', 'subtotal', 'diskon', 'ppn_aktif', 'ppn_nilai', 'ongkir', 'biaya_lain',
                'grand_total', 'catatan_supplier', 'versi', 'diterbitkan_at', 'dibatalkan_at', 'alasan_batal', 'nama_toko',
                'nomor_pesanan_marketplace', 'link_pesanan', 'bukti_bayar_path', 'bukti_bayar_nama',
            ]);
        });

        Schema::dropIfExists('harga_supplier_history');

        Schema::table('perusahaan', function (Blueprint $table) {
            $table->dropColumn('kode_po');
        });

        Schema::table('pemasok', function (Blueprint $table) {
            $table->dropColumn(['tipe', 'whatsapp', 'email', 'top_kode', 'lead_time_hari', 'rekening_bank', 'rating_manual', 'rating_otomatis']);
        });
    }
};
