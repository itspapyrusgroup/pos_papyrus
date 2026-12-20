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
        Schema::table('pemasok', function (Blueprint $table) {
            $table->string('tipe', 20)->default('SUPPLIER')->after('nama'); // SUPPLIER, TOKO_LOKAL, MARKETPLACE
            $table->string('whatsapp', 30)->nullable()->after('telepon');
            $table->string('email', 120)->nullable()->after('whatsapp');
            $table->string('top_kode', 10)->default('CASH')->after('credit_terms_hari'); // CASH, COD, NET7, NET14, NET30
            $table->unsignedSmallInteger('lead_time_hari')->default(0)->after('top_kode');
            $table->string('rekening_bank', 150)->nullable()->after('lead_time_hari');
            $table->decimal('rating_manual', 2, 1)->nullable()->after('rekening_bank');
            $table->decimal('rating_otomatis', 2, 1)->nullable()->after('rating_manual');
        });

        Schema::table('perusahaan', function (Blueprint $table) {
            $table->string('kode_po', 10)->nullable()->after('kode'); // mis. CKU; kosong = pakai kode perusahaan
        });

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

        Schema::table('pesanan_pembelian', function (Blueprint $table) {
            $table->string('status', 20)->default('DRAFT')->change(); // + CANCELLED
        });

        Schema::table('pesanan_pembelian', function (Blueprint $table) {
            $table->foreignId('perusahaan_id')->nullable()->after('cabang_id')->constrained('perusahaan')->nullOnDelete();
            $table->string('tipe', 12)->default('STANDAR')->after('perusahaan_id'); // STANDAR, MARKETPLACE
            $table->date('estimasi_tiba')->nullable()->after('tanggal_kirim');
            $table->string('top_kode', 10)->nullable()->after('estimasi_tiba');
            $table->decimal('subtotal', 18, 2)->default(0)->after('top_kode');
            $table->decimal('diskon', 18, 2)->default(0)->after('subtotal');
            $table->boolean('ppn_aktif')->default(false)->after('diskon');
            $table->decimal('ppn_nilai', 18, 2)->default(0)->after('ppn_aktif');
            $table->decimal('ongkir', 18, 2)->default(0)->after('ppn_nilai');
            $table->decimal('biaya_lain', 18, 2)->default(0)->after('ongkir');
            $table->decimal('grand_total', 18, 2)->default(0)->after('biaya_lain');
            $table->text('catatan_supplier')->nullable()->after('catatan');
            $table->unsignedSmallInteger('versi')->default(1)->after('catatan_supplier');
            $table->foreignId('po_sebelumnya_id')->nullable()->after('versi')->constrained('pesanan_pembelian')->nullOnDelete();
            $table->timestamp('diterbitkan_at')->nullable()->after('po_sebelumnya_id');
            $table->foreignId('diterbitkan_oleh')->nullable()->after('diterbitkan_at')->constrained('users')->nullOnDelete();
            $table->timestamp('dibatalkan_at')->nullable()->after('diterbitkan_oleh');
            $table->text('alasan_batal')->nullable()->after('dibatalkan_at');
            $table->string('nama_toko', 150)->nullable()->after('alasan_batal');
            $table->string('nomor_pesanan_marketplace', 100)->nullable()->after('nama_toko');
            $table->string('link_pesanan', 500)->nullable()->after('nomor_pesanan_marketplace');
            $table->string('bukti_bayar_path', 255)->nullable()->after('link_pesanan');
            $table->string('bukti_bayar_nama', 255)->nullable()->after('bukti_bayar_path');
        });

        // (kolom baru PO ditambahkan di bawah; backfill riwayat harga dilakukan setelahnya)
        Schema::table('pesanan_pembelian_item', function (Blueprint $table) {
            $table->foreignId('permintaan_barang_item_id')->nullable()->after('pesanan_pembelian_id')
                ->constrained('permintaan_barang_item')->nullOnDelete();
            $table->string('satuan', 30)->nullable()->after('qty');
            $table->decimal('diskon', 18, 2)->default(0)->after('harga');
        });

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
