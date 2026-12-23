<?php

namespace Tests\Unit;

use App\Models\HargaSupplierHistory;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\PesananPembelian;
use App\Models\User;
use App\Models\Distribusi;
use App\Models\KartuStok;
use App\Models\PenerimaanBarang;
use App\Models\StokCabang;
use App\Services\Procurement\BudgetService;
use App\Services\Procurement\DistribusiService;
use App\Services\Procurement\GoodsReceiptService;
use App\Services\Procurement\NomorDokumenService;
use App\Services\Procurement\ReturService;
use App\Services\Procurement\VendorPerformaService;
use App\Services\StokService;
use App\Services\Procurement\PurchaseOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementGrDistribusiTest extends TestCase
{
    private PurchaseOrderService $svc;
    private GoodsReceiptService $gr;
    private DistribusiService $dist;
    private StokService $stok;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Membuat & menghapus tabel sendiri: hanya boleh di sqlite in-memory.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Hanya untuk sqlite in-memory.');
        }

        foreach (['distribusi_item', 'distribusi', 'retur_pembelian_item', 'retur_pembelian', 'penerimaan_barang_item', 'kartu_stok', 'stok_cabang', 'notifications', 'audit_log', 'nomor_dokumen', 'harga_supplier_history', 'penerimaan_barang', 'pesanan_pembelian_item',
                     'pesanan_pembelian', 'permintaan_barang_item', 'permintaan_barang', 'produk', 'satuan', 'pemasok', 'cabang_user', 'cabang', 'perusahaan', 'users', 'roles'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::dropIfExists('budget');
        Schema::create('budget', function ($t) {
            $t->id(); $t->string('periode', 7); $t->unsignedBigInteger('perusahaan_id'); $t->unsignedBigInteger('kategori_budget_id');
            $t->unsignedBigInteger('cabang_id')->nullable(); $t->decimal('nominal', 18, 2)->default(0); $t->string('catatan')->nullable(); $t->unsignedBigInteger('dibuat_oleh')->nullable(); $t->timestamps();
        });
        Schema::create('roles', fn ($t) => [$t->id(), $t->string('nama'), $t->string('deskripsi')->nullable(), $t->boolean('status')->default(true), $t->timestamps()]);
        Schema::create('users', function ($t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('username')->nullable(); $t->string('password')->nullable();
            $t->unsignedBigInteger('role_id')->nullable(); $t->boolean('status')->default(true); $t->rememberToken(); $t->timestamps();
        });
        Schema::create('perusahaan', function ($t) {
            $t->id(); $t->string('kode'); $t->string('kode_po')->nullable(); $t->string('nama'); $t->string('npwp')->nullable(); $t->text('alamat')->nullable();
            $t->string('no_hp')->nullable(); $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('cabang', fn ($t) => [$t->id(), $t->unsignedBigInteger('perusahaan_id')->nullable(), $t->string('nama'), $t->timestamps()]);
        Schema::create('cabang_user', function ($t) {
            $t->id(); $t->unsignedBigInteger('cabang_id'); $t->unsignedBigInteger('user_id'); $t->timestamps();
        });
        Schema::create('satuan', fn ($t) => [$t->id(), $t->string('nama'), $t->timestamps()]);
        Schema::create('produk', function ($t) {
            $t->id(); $t->string('kode'); $t->string('nama'); $t->unsignedBigInteger('satuan_id')->nullable(); $t->timestamps();
        });
        Schema::create('pemasok', function ($t) {
            $t->id(); $t->string('kode'); $t->string('nama'); $t->string('tipe')->default('SUPPLIER'); $t->string('top_kode')->default('CASH');
            $t->unsignedSmallInteger('lead_time_hari')->default(0); $t->decimal('rating_manual', 2, 1)->nullable(); $t->decimal('rating_otomatis', 2, 1)->nullable(); $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('permintaan_barang', function ($t) {
            $t->id(); $t->string('nomor_permintaan'); $t->unsignedBigInteger('cabang_id'); $t->unsignedBigInteger('perusahaan_id')->nullable();
            $t->unsignedBigInteger('kategori_budget_id')->nullable(); $t->date('tanggal_permintaan'); $t->unsignedBigInteger('departemen_id')->nullable(); $t->string('status')->default('DRAFT'); $t->unsignedBigInteger('dibuat_oleh')->nullable(); $t->timestamps();
        });
        Schema::create('permintaan_barang_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('permintaan_barang_id'); $t->unsignedBigInteger('produk_id')->nullable(); $t->boolean('is_item_baru')->default(false);
            $t->string('nama_bebas')->nullable(); $t->string('satuan')->nullable(); $t->decimal('qty', 14, 2); $t->decimal('harga_estimasi', 18, 2)->default(0);
            $t->decimal('qty_disetujui', 14, 2)->nullable(); $t->text('catatan')->nullable(); $t->unsignedBigInteger('pemasok_usulan_id')->nullable();
            $t->decimal('qty_po', 14, 2)->default(0); $t->decimal('qty_diterima', 14, 2)->default(0); $t->decimal('qty_didistribusi', 14, 2)->default(0); $t->timestamps();
        });
        Schema::create('pesanan_pembelian', function ($t) {
            $t->id(); $t->string('nomor_po')->unique(); $t->unsignedBigInteger('permintaan_barang_id')->nullable(); $t->unsignedBigInteger('pemasok_id');
            $t->unsignedBigInteger('cabang_id'); $t->unsignedBigInteger('perusahaan_id')->nullable(); $t->string('tipe')->default('STANDAR');
            $t->date('tanggal_po'); $t->date('tanggal_kirim')->nullable(); $t->date('estimasi_tiba')->nullable(); $t->string('top_kode')->nullable();
            $t->string('status')->default('DRAFT'); $t->unsignedBigInteger('dibuat_oleh')->nullable(); $t->text('catatan')->nullable();
            $t->decimal('subtotal', 18, 2)->default(0); $t->decimal('diskon', 18, 2)->default(0); $t->boolean('ppn_aktif')->default(false);
            $t->decimal('ppn_nilai', 18, 2)->default(0); $t->decimal('ongkir', 18, 2)->default(0); $t->decimal('biaya_lain', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0); $t->text('catatan_supplier')->nullable(); $t->unsignedSmallInteger('versi')->default(1);
            $t->unsignedBigInteger('po_sebelumnya_id')->nullable(); $t->timestamp('diterbitkan_at')->nullable(); $t->unsignedBigInteger('diterbitkan_oleh')->nullable();
            $t->timestamp('dibatalkan_at')->nullable(); $t->text('alasan_batal')->nullable(); $t->string('nama_toko')->nullable();
            $t->string('nomor_pesanan_marketplace')->nullable(); $t->string('link_pesanan')->nullable(); $t->string('bukti_bayar_path')->nullable();
            $t->string('bukti_bayar_nama')->nullable(); $t->timestamps();
        });
        Schema::create('pesanan_pembelian_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('pesanan_pembelian_id'); $t->unsignedBigInteger('permintaan_barang_item_id')->nullable();
            $t->unsignedBigInteger('produk_id'); $t->decimal('qty', 14, 2); $t->string('satuan')->nullable(); $t->decimal('harga', 18, 2)->default(0);
            $t->decimal('diskon', 18, 2)->default(0); $t->decimal('harga_jual', 18, 2)->nullable(); $t->decimal('subtotal', 18, 2)->default(0);
            $t->text('catatan')->nullable(); $t->timestamps();
        });
        Schema::create('penerimaan_barang', function ($t) {
            $t->id(); $t->string('nomor_penerimaan')->unique(); $t->string('nomor_surat_jalan')->nullable(); $t->unsignedBigInteger('pesanan_pembelian_id');
            $t->unsignedBigInteger('cabang_id'); $t->date('tanggal_penerimaan'); $t->string('status')->default('POSTED'); $t->unsignedBigInteger('dibuat_oleh')->nullable();
            $t->text('catatan')->nullable(); $t->string('foto_surat_jalan_path')->nullable(); $t->string('foto_barang_path')->nullable();
            $t->timestamp('dibatalkan_at')->nullable(); $t->unsignedBigInteger('dibatalkan_oleh')->nullable(); $t->text('alasan_batal')->nullable(); $t->timestamps();
        });
        Schema::create('penerimaan_barang_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('penerimaan_barang_id'); $t->unsignedBigInteger('pesanan_pembelian_item_id'); $t->unsignedBigInteger('produk_id');
            $t->decimal('qty_terima', 14, 2); $t->decimal('qty_reject', 14, 2)->default(0); $t->decimal('qty_dibatalkan', 14, 2)->default(0);
            $t->string('alasan_reject')->nullable(); $t->string('batch')->nullable(); $t->date('expired_date')->nullable(); $t->text('catatan')->nullable(); $t->timestamps();
        });
        Schema::create('stok_cabang', function ($t) {
            $t->id(); $t->unsignedBigInteger('produk_id'); $t->unsignedBigInteger('cabang_id'); $t->decimal('qty', 18, 2)->default(0); $t->timestamps(); $t->unique(['produk_id', 'cabang_id']);
        });
        Schema::create('kartu_stok', function ($t) {
            $t->id(); $t->unsignedBigInteger('produk_id'); $t->unsignedBigInteger('cabang_id'); $t->string('tipe_mutasi'); $t->string('referensi_tipe')->nullable();
            $t->unsignedBigInteger('referensi_id')->nullable(); $t->decimal('qty_masuk', 18, 2)->default(0); $t->decimal('qty_keluar', 18, 2)->default(0);
            $t->decimal('saldo_akhir', 18, 2)->default(0); $t->text('catatan')->nullable(); $t->timestamp('tanggal_mutasi')->nullable(); $t->timestamps();
        });
        Schema::create('kategori_budget', function ($t) {
            $t->id(); $t->string('nama'); $t->timestamps();
        });
        Schema::create('retur_pembelian', function ($t) {
            $t->id(); $t->string('nomor_retur')->nullable(); $t->unsignedBigInteger('penerimaan_barang_id'); $t->unsignedBigInteger('pesanan_pembelian_id');
            $t->unsignedBigInteger('pemasok_id')->nullable(); $t->unsignedBigInteger('cabang_id'); $t->date('tanggal_retur')->nullable();
            $t->string('status')->default('POSTED'); $t->unsignedBigInteger('dibuat_oleh')->nullable(); $t->text('catatan')->nullable();
            $t->timestamp('dibatalkan_at')->nullable(); $t->unsignedBigInteger('dibatalkan_oleh')->nullable(); $t->text('alasan_batal')->nullable(); $t->timestamps();
        });
        Schema::create('retur_pembelian_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('retur_pembelian_id'); $t->unsignedBigInteger('penerimaan_barang_item_id');
            $t->unsignedBigInteger('produk_id')->nullable(); $t->decimal('qty', 14, 2)->default(0); $t->text('alasan_retur')->nullable(); $t->timestamps();
        });
        Schema::create('distribusi', function ($t) {
            $t->id(); $t->string('nomor')->unique(); $t->unsignedBigInteger('permintaan_barang_id')->nullable(); $t->unsignedBigInteger('gudang_id'); $t->unsignedBigInteger('cabang_tujuan_id');
            $t->unsignedBigInteger('departemen_id')->nullable(); $t->date('tanggal'); $t->string('status')->default('DRAFT'); $t->unsignedBigInteger('dibuat_oleh')->nullable();
            $t->unsignedBigInteger('dikirim_oleh')->nullable(); $t->timestamp('dikirim_at')->nullable(); $t->unsignedBigInteger('dikonfirmasi_oleh')->nullable();
            $t->timestamp('dikonfirmasi_at')->nullable(); $t->text('catatan')->nullable(); $t->text('catatan_konfirmasi')->nullable(); $t->text('alasan_batal')->nullable(); $t->timestamps();
        });
        Schema::create('distribusi_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('distribusi_id'); $t->unsignedBigInteger('permintaan_barang_item_id')->nullable(); $t->unsignedBigInteger('produk_id');
            $t->decimal('qty_kirim', 14, 2); $t->decimal('qty_diterima', 14, 2)->nullable(); $t->text('catatan')->nullable(); $t->timestamps();
        });
        Schema::create('harga_supplier_history', function ($t) {
            $t->id(); $t->unsignedBigInteger('pemasok_id'); $t->unsignedBigInteger('produk_id'); $t->unsignedBigInteger('perusahaan_id')->nullable();
            $t->unsignedBigInteger('pesanan_pembelian_id')->nullable(); $t->date('tanggal'); $t->decimal('qty', 14, 2)->default(0); $t->string('satuan')->nullable();
            $t->decimal('harga', 18, 2); $t->string('nomor_po')->nullable(); $t->string('sumber')->default('PO'); $t->timestamps();
        });
        Schema::create('audit_log', function ($t) {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('role_nama')->nullable(); $t->string('entitas'); $t->unsignedBigInteger('entitas_id')->nullable();
            $t->string('aksi'); $t->text('komentar')->nullable(); $t->json('data_lama')->nullable(); $t->json('data_baru')->nullable(); $t->string('ip')->nullable(); $t->timestamps();
        });
        Schema::create('nomor_dokumen', function ($t) {
            $t->id(); $t->string('jenis'); $t->unsignedBigInteger('perusahaan_id')->default(0); $t->string('periode')->default('');
            $t->unsignedInteger('terakhir')->default(0); $t->timestamps(); $t->unique(['jenis', 'perusahaan_id', 'periode']);
        });
        Schema::create('notifications', function ($t) {
            $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps();
        });

        $nomor = new NomorDokumenService();
        $this->svc = new PurchaseOrderService($nomor, new BudgetService());
        $this->stok = new StokService();
        $this->gr = new GoodsReceiptService($this->stok, $nomor, new VendorPerformaService());
        $this->dist = new DistribusiService($this->stok, $nomor);
        $this->user = User::query()->create(['name' => 'Purchasing', 'email' => 'p@t.test', 'username' => 'p', 'password' => 'x']);
    }

    private function bu(string $kode, ?string $kodePo = null): int
    {
        return DB::table('perusahaan')->insertGetId(['kode' => $kode, 'kode_po' => $kodePo, 'nama' => "BU {$kode}", 'created_at' => now(), 'updated_at' => now()]);
    }

    private function cabang(int $buId): int
    {
        return DB::table('cabang')->insertGetId(['perusahaan_id' => $buId, 'nama' => 'Gudang', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function vendor(string $nama, int $lead = 3): int
    {
        return DB::table('pemasok')->insertGetId(['kode' => 'V' . uniqid(), 'nama' => $nama, 'lead_time_hari' => $lead, 'top_kode' => 'NET14', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function produk(string $nama): int
    {
        return DB::table('produk')->insertGetId(['kode' => 'P' . uniqid(), 'nama' => $nama, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{PermintaanBarang, PermintaanBarangItem[]} PR berstatus DISETUJUI dengan item [produkId => qty]. */
    private function pr(int $cabangId, int $buId, array $items): array
    {
        $pr = PermintaanBarang::query()->create([
            'nomor_permintaan' => 'PR-' . uniqid(), 'cabang_id' => $cabangId, 'perusahaan_id' => $buId,
            'tanggal_permintaan' => today(), 'status' => PermintaanBarang::STATUS_DISETUJUI, 'dibuat_oleh' => $this->user->id,
        ]);
        $baris = [];
        foreach ($items as $produkId => $qty) {
            $baris[] = $pr->items()->create(['produk_id' => $produkId, 'qty' => $qty, 'harga_estimasi' => 1000, 'satuan' => 'pcs']);
        }

        return [$pr, $baris];
    }

    /** PO terbit 10 unit dari PR 10 unit; mengembalikan [pr, itemPr, po, poItem, gudangId, produkId, vendorId]. */
    private function poTerbit(float $qtyPr = 10, float $qtyPo = 10, ?string $estimasi = null): array
    {
        $bu = $this->bu('C001', 'CKU');
        $gudang = $this->cabang($bu);
        $produk = $this->produk('Kertas A4');
        $v = $this->vendor('Vendor A');
        [$pr, [$item]] = $this->pr($gudang, $bu, [$produk => $qtyPr]);
        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => $qtyPo, 'pemasok_id' => $v, 'harga' => 1000]], $gudang, $this->user)->first();
        if ($estimasi) {
            $po->update(['tanggal_po' => $estimasi, 'estimasi_tiba' => $estimasi]);
        }
        $po = $this->svc->terbitkan($po, $this->user);

        return [$pr, $item, $po, $po->items()->first(), $gudang, $produk, $v];
    }

    public function test_gr_parsial_menambah_stok_dan_memperbarui_po_dan_pr(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();

        $gr1 = $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 4]], $this->user);
        $this->assertMatchesRegularExpression('/^GR-\d{4}-\d{4}$/', $gr1->nomor_penerimaan);
        $this->assertEquals(4, $this->stok->saldo($produk, $gudang));
        $this->assertSame(PesananPembelian::SEBAGIAN, $po->refresh()->status);
        $this->assertEquals(4, $item->refresh()->qty_diterima);
        $kartu = KartuStok::query()->where('referensi_tipe', 'penerimaan_barang')->first();
        $this->assertSame('PEMBELIAN', $kartu->tipe_mutasi);
        $this->assertEquals(4, $kartu->qty_masuk);

        $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 6]], $this->user);
        $this->assertEquals(10, $this->stok->saldo($produk, $gudang));
        $this->assertSame(PesananPembelian::DITERIMA, $po->refresh()->status);
        $this->assertEquals(10, $item->refresh()->qty_diterima);
    }

    public function test_gr_menolak_over_receive_dan_toleransi_configurable(): void
    {
        [, , $po, $poItem, $gudang, $produk] = $this->poTerbit();

        try {
            $this->gr->terima($po, [], [$poItem->id => ['qty' => 10.5]], $this->user);
            $this->fail('Over-receive harus ditolak');
        } catch (ValidationException) {
            $this->assertEquals(0, $this->stok->saldo($produk, $gudang), 'transaksi di-rollback');
        }

        config(['procurement.toleransi_terima_persen' => 10]);
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 10.5]], $this->user);
        $this->assertEquals(10.5, $this->stok->saldo($produk, $gudang));
    }

    public function test_reject_qc_tidak_menambah_stok_dan_wajib_alasan(): void
    {
        [, , $po, $poItem, $gudang, $produk] = $this->poTerbit();

        try {
            $this->gr->terima($po, [], [$poItem->id => ['qty' => 5, 'reject' => 2]], $this->user);
            $this->fail('Alasan reject wajib');
        } catch (ValidationException) {
        }

        $this->gr->terima($po, [], [$poItem->id => ['qty' => 5, 'reject' => 2, 'alasan_reject' => 'Sobek']], $this->user);
        $this->assertEquals(5, $this->stok->saldo($produk, $gudang));
        $this->assertSame(PesananPembelian::SEBAGIAN, $po->refresh()->status, 'reject tidak dihitung sebagai diterima');
    }

    public function test_po_belum_terbit_atau_gr_kosong_ditolak(): void
    {
        [, , $po, $poItem] = $this->poTerbit();
        try {
            $this->gr->terima($po, [], [$poItem->id => ['qty' => 0]], $this->user);
            $this->fail('GR kosong');
        } catch (ValidationException) {
        }

        $po->update(['status' => PesananPembelian::DRAFT]);
        $this->expectException(ValidationException::class);
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 1]], $this->user);
    }

    public function test_pembatalan_gr_membuat_mutasi_balik_dan_memulihkan_status(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $gr = $this->gr->terima($po, [], [$poItem->id => ['qty' => 10]], $this->user);
        $this->assertSame(PesananPembelian::DITERIMA, $po->refresh()->status);

        try {
            $this->gr->batalkan($gr, ' ', $this->user);
            $this->fail('Alasan wajib');
        } catch (ValidationException) {
        }

        $this->gr->batalkan($gr, 'Salah input', $this->user);
        $this->assertSame('CANCELLED', $gr->refresh()->status);
        $this->assertEquals(0, $this->stok->saldo($produk, $gudang));
        $this->assertSame(PesananPembelian::DITERBITKAN, $po->refresh()->status);
        $this->assertEquals(0, $item->refresh()->qty_diterima);
        $this->assertEquals(0, $gr->items()->first()->qty_terima);
        $this->assertEquals(10, $gr->items()->first()->qty_dibatalkan);
        $this->assertSame('PEMBATALAN_GR', KartuStok::query()->latest('id')->first()->tipe_mutasi);

        $this->expectException(ValidationException::class); // tidak bisa dibatalkan dua kali
        $this->gr->batalkan($gr, 'lagi', $this->user);
    }

    public function test_pembatalan_gr_ditolak_bila_stok_sudah_terpakai(): void
    {
        [, , $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $gr = $this->gr->terima($po, [], [$poItem->id => ['qty' => 10]], $this->user);
        $this->stok->keluar($produk, $gudang, 7, 'PENJUALAN', 'tes', 1);

        $this->expectException(ValidationException::class);
        $this->gr->batalkan($gr, 'Salah', $this->user);
    }

    public function test_rating_vendor_otomatis_dari_gr(): void
    {
        [, , $po, $poItem, , , $vendor] = $this->poTerbit(10, 10, today()->subDays(2)->toDateString()); // terlambat 2 hari

        $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 10]], $this->user);
        $terlambat = (float) DB::table('pemasok')->where('id', $vendor)->value('rating_otomatis');
        // ontime 0, sesuai 1, bebas reject 1 → 1 + 4 × (0 + 0.3 + 0.2) = 3.0
        $this->assertEquals(3.0, $terlambat);
    }

    /** Skenario lengkap: GR ke gudang → distribusi ke cabang lain → konfirmasi → PR SELESAI. */
    public function test_distribusi_memindahkan_stok_dan_menyelesaikan_pr(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $bu = (int) DB::table('perusahaan')->value('id');
        $cabangPemohon = $this->cabang($bu);
        $pr->update(['cabang_id' => $cabangPemohon]);
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 10]], $this->user);
        $this->assertSame(PermintaanBarang::STATUS_SELESAI_PO, $pr->refresh()->status);

        $d = $this->dist->buat($pr, $gudang, $cabangPemohon, [$item->id => 10], null, $this->user);
        $this->assertMatchesRegularExpression('/^DST-\d{4}-\d{4}$/', $d->nomor);
        $this->assertEquals(0, $this->dist->sisaDistribusi($item->refresh()), 'qty dalam distribusi aktif tidak bisa dialokasikan lagi');

        $d = $this->dist->kirim($d, $this->user);
        $this->assertEquals(0, $this->stok->saldo($produk, $gudang), 'stok gudang berkurang saat dikirim');
        $this->assertSame(Distribusi::DIKIRIM, $d->status);

        $dItem = $d->items->first();
        $d = $this->dist->konfirmasi($d, [$dItem->id => ['qty_diterima' => 10]], null, $this->user);
        $this->assertEquals(10, $this->stok->saldo($produk, $cabangPemohon), 'stok cabang bertambah');
        $this->assertSame(Distribusi::DITERIMA, $d->status);
        $this->assertEquals(10, $item->refresh()->qty_didistribusi);
        $this->assertSame(PermintaanBarang::STATUS_SELESAI, $pr->refresh()->status);
    }

    public function test_konfirmasi_kurang_wajib_catatan_dan_selisih_kembali_ke_gudang(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $tujuan = $this->cabang((int) DB::table('perusahaan')->value('id'));
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 10]], $this->user);
        $d = $this->dist->kirim($this->dist->buat($pr, $gudang, $tujuan, [$item->id => 10], null, $this->user), $this->user);
        $dItem = $d->items->first();

        try {
            $this->dist->konfirmasi($d, [$dItem->id => ['qty_diterima' => 8]], null, $this->user);
            $this->fail('Catatan wajib bila kurang');
        } catch (ValidationException) {
        }
        try {
            $this->dist->konfirmasi($d, [$dItem->id => ['qty_diterima' => 11, 'catatan' => 'x']], null, $this->user);
            $this->fail('Tidak boleh melebihi qty kirim');
        } catch (ValidationException) {
        }

        $this->dist->konfirmasi($d, [$dItem->id => ['qty_diterima' => 8, 'catatan' => '2 rusak di jalan']], null, $this->user);
        $this->assertEquals(8, $this->stok->saldo($produk, $tujuan));
        $this->assertEquals(2, $this->stok->saldo($produk, $gudang), 'selisih kembali ke gudang');
        $this->assertSame(PermintaanBarang::STATUS_SELESAI_PO, $pr->refresh()->status, 'belum selesai: 2 unit belum terdistribusi');
        $this->assertEquals(2, $this->dist->sisaDistribusi($item->refresh()));
    }

    public function test_distribusi_ditolak_melebihi_qty_gr_dan_stok_gudang_kurang(): void
    {
        [$pr, $item, $po, $poItem, $gudang] = $this->poTerbit();
        $tujuan = $this->cabang((int) DB::table('perusahaan')->value('id'));
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 4]], $this->user);

        try {
            $this->dist->buat($pr, $gudang, $tujuan, [$item->id => 5], null, $this->user);
            $this->fail('Melebihi qty yang sudah diterima');
        } catch (ValidationException) {
        }

        $d = $this->dist->buat($pr, $gudang, $tujuan, [$item->id => 4], null, $this->user);
        $this->stok->keluar($item->produk_id, $gudang, 3, 'PENJUALAN', 'tes', 1); // stok gudang terpakai
        $this->expectException(ValidationException::class);
        $this->dist->kirim($d, $this->user);
    }

    public function test_batalkan_distribusi_terkirim_mengembalikan_stok_gudang(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $tujuan = $this->cabang((int) DB::table('perusahaan')->value('id'));
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 10]], $this->user);
        $d = $this->dist->kirim($this->dist->buat($pr, $gudang, $tujuan, [$item->id => 10], null, $this->user), $this->user);

        $this->dist->batalkan($d, 'Salah tujuan', $this->user);
        $this->assertEquals(10, $this->stok->saldo($produk, $gudang));
        $this->assertSame(Distribusi::DIBATALKAN, $d->refresh()->status);
        $this->assertEquals(10, $this->dist->sisaDistribusi($item->refresh()), 'qty bebas lagi');
    }

    public function test_distribusi_di_lokasi_sama_tidak_memutasi_stok(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $this->gr->terima($po, [], [$poItem->id => ['qty' => 10]], $this->user);
        $d = $this->dist->kirim($this->dist->buat($pr, $gudang, $gudang, [$item->id => 10], null, $this->user), $this->user);
        $this->assertEquals(10, $this->stok->saldo($produk, $gudang));
        $this->dist->konfirmasi($d, [$d->items->first()->id => ['qty_diterima' => 10]], null, $this->user);
        $this->assertEquals(10, $this->stok->saldo($produk, $gudang));
        $this->assertSame(PermintaanBarang::STATUS_SELESAI, $pr->refresh()->status);
    }

    public function test_stok_service_menolak_saldo_negatif(): void
    {
        $this->expectException(ValidationException::class);
        $this->stok->keluar($this->produk('X'), 1, 1, 'ADJUSTMENT', 'tes', 1);
    }

    public function test_retur_menyinkronkan_po_dan_memblokir_batal_gr(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $gr = $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 10]], $this->user);
        $grItem = $gr->items()->first();
        $retur = new ReturService($this->stok, new NomorDokumenService(), $this->gr);

        $retur->buat($gr, today()->toDateString(), [$grItem->id => ['qty' => 4, 'alasan' => 'Rusak']], null, $this->user);
        $this->assertSame(PesananPembelian::SEBAGIAN, $po->refresh()->status);
        $this->assertEquals(6, $item->refresh()->qty_diterima);
        $this->assertEquals(6, $this->stok->saldo($produk, $gudang));

        try {
            $this->gr->batalkan($gr, 'Salah input', $this->user);
            $this->fail('GR dengan retur aktif tidak boleh dibatalkan');
        } catch (ValidationException) {
        }

        $returTerakhir = \App\Models\ReturPembelian::query()->latest('id')->firstOrFail();
        $retur->batal($returTerakhir, 'Batal retur', $this->user);
        $this->assertSame(PesananPembelian::DITERIMA, $po->refresh()->status);
        $this->assertEquals(10, $item->refresh()->qty_diterima);
        $this->assertEquals(10, $this->stok->saldo($produk, $gudang));
    }

    public function test_gr_pengganti_setelah_retur_dan_reject_dibatasi(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        $gr = $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 10]], $this->user);
        $retur = new ReturService($this->stok, new NomorDokumenService(), $this->gr);
        $retur->buat($gr, today()->toDateString(), [$gr->items()->first()->id => ['qty' => 4, 'alasan' => 'Rusak']], null, $this->user);
        $this->assertSame(PesananPembelian::SEBAGIAN, $po->refresh()->status);

        // Sisa PO setelah retur boleh diterima kembali sebagai pengganti.
        $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 4]], $this->user);
        $this->assertSame(PesananPembelian::DITERIMA, $po->refresh()->status);
        $this->assertEquals(10, $this->stok->saldo($produk, $gudang));
        $this->assertEquals(10, $item->refresh()->qty_diterima);

        try {
            $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 1, 'reject' => 1, 'alasan_reject' => 'x']], $this->user);
            $this->fail('PO selesai tidak boleh menerima lagi');
        } catch (ValidationException) {
        }
    }

    public function test_reject_melebihi_sisa_po_ditolak(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk] = $this->poTerbit();
        try {
            $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 8, 'reject' => 3, 'alasan_reject' => 'Rusak']], $this->user);
            $this->fail('Total qty + reject melebihi PO harus ditolak');
        } catch (ValidationException) {
        }
        $this->assertEquals(0, $this->stok->saldo($produk, $gudang));
    }

    public function test_rating_vendor_dikosongkan_bila_semua_gr_dibatalkan(): void
    {
        [$pr, $item, $po, $poItem, $gudang, $produk, $vendor] = $this->poTerbit();
        $gr = $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 10]], $this->user);
        $this->assertNotNull(DB::table('pemasok')->where('id', $vendor)->value('rating_otomatis'));
        $this->gr->batalkan($gr, 'Salah', $this->user);
        $this->assertNull(DB::table('pemasok')->where('id', $vendor)->value('rating_otomatis'));
    }

    public function test_budget_aktual_net_retur_dan_pagu_difilter_cabang(): void
    {
        $bu = $this->bu('C001');
        $cab1 = $this->cabang($bu);
        $cab2 = $this->cabang($bu);
        $produk = $this->produk('Kertas');
        $v = $this->vendor('V');
        [$pr, [$item]] = $this->pr($cab1, $bu, [$produk => 10]);
        $pr->update(['kategori_budget_id' => 7]);
        DB::table('kategori_budget')->insert(['id' => 7, 'nama' => 'ATK', 'created_at' => now(), 'updated_at' => now()]);

        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 10, 'pemasok_id' => $v, 'harga' => 1000]], $cab1, $this->user)->first();
        $po = $this->svc->terbitkan($po, $this->user);
        $poItem = $po->items()->first();
        $gr = $this->gr->terima($po, ['tanggal_penerimaan' => today()->toDateString()], [$poItem->id => ['qty' => 10]], $this->user);
        $retur = new ReturService($this->stok, new NomorDokumenService(), $this->gr);
        $retur->buat($gr, today()->toDateString(), [$gr->items()->first()->id => ['qty' => 4, 'alasan' => 'Rusak']], null, $this->user);

        $bs = new BudgetService();
        $aktual = $bs->aktualPerKategori(now()->format('Y-m'), $bu, [$cab1]);
        $this->assertEquals(6000, $aktual[7] ?? 0, 'aktual GR dikurangi retur');

        foreach ([[null, 1000], [$cab1, 500], [$cab2, 300]] as [$cab, $nominal]) {
            DB::table('budget')->insert([
                'periode' => now()->format('Y-m'), 'perusahaan_id' => $bu, 'kategori_budget_id' => 7,
                'cabang_id' => $cab, 'nominal' => $nominal, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $ring = collect($bs->ringkasan(now()->format('Y-m'), $bu, [$cab1]))->firstWhere('kategori_id', 7);
        $this->assertEquals(1500, $ring['pagu'], 'pagu umum + pagu cabang saja');
        $this->assertEquals(10000, $ring['komitmen']);
        $this->assertEquals(6000, $ring['aktual']);
    }

    public function test_budget_cek_po_memakai_grand_total_dan_pr_terbuka_memakai_qty_disetujui(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $produk = $this->produk('Kertas');
        $v = $this->vendor('V');
        DB::table('kategori_budget')->insert(['id' => 7, 'nama' => 'ATK', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('budget')->insert([
            'periode' => now()->format('Y-m'), 'perusahaan_id' => $bu, 'kategori_budget_id' => 7,
            'cabang_id' => null, 'nominal' => 12000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        [$pr, [$item]] = $this->pr($cab, $bu, [$produk => 10]);
        $pr->update(['kategori_budget_id' => 7]);
        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 10, 'pemasok_id' => $v, 'harga' => 1000]], $cab, $this->user)->first();
        $baris = $po->items()->first();
        $po = $this->svc->simpanDraft($po, ['ongkir' => 5000], [$baris->id => ['qty' => 10, 'harga' => 1000, 'diskon' => 0]], $this->user);
        $bs = new BudgetService();
        $cek = $bs->cekPo($po);
        $this->assertTrue($cek['lewat'], 'ongkir ikut dihitung dalam nilai PO');

        // PR terbuka memakai qty_disetujui, bukan qty awal.
        $item->update(['qty_disetujui' => 4, 'qty_po' => 0]);
        PermintaanBarang::query()->whereKey($pr->id)->update(['status' => PermintaanBarang::STATUS_DISETUJUI]);
        $terbuka = $bs->prTerbukaPerKategori(now()->format('Y-m'), $bu, null, [$cab]);
        $this->assertEquals(4000, $terbuka[7] ?? 0);
    }
}

