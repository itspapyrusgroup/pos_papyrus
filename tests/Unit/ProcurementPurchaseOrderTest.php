<?php

namespace Tests\Unit;

use App\Models\HargaSupplierHistory;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\PesananPembelian;
use App\Models\User;
use App\Services\Procurement\BudgetService;
use App\Services\Procurement\NomorDokumenService;
use App\Services\Procurement\PurchaseOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcurementPurchaseOrderTest extends TestCase
{
    private PurchaseOrderService $svc;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Membuat & menghapus tabel sendiri: hanya boleh di sqlite in-memory.
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Hanya untuk sqlite in-memory.');
        }

        foreach (['notifications', 'audit_log', 'nomor_dokumen', 'harga_supplier_history', 'penerimaan_barang', 'pesanan_pembelian_item',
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
            $t->unsignedSmallInteger('lead_time_hari')->default(0); $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('permintaan_barang', function ($t) {
            $t->id(); $t->string('nomor_permintaan'); $t->unsignedBigInteger('cabang_id'); $t->unsignedBigInteger('perusahaan_id')->nullable();
            $t->unsignedBigInteger('kategori_budget_id')->nullable(); $t->date('tanggal_permintaan'); $t->string('status')->default('DRAFT'); $t->unsignedBigInteger('dibuat_oleh')->nullable(); $t->timestamps();
        });
        Schema::create('permintaan_barang_item', function ($t) {
            $t->id(); $t->unsignedBigInteger('permintaan_barang_id'); $t->unsignedBigInteger('produk_id')->nullable(); $t->boolean('is_item_baru')->default(false);
            $t->string('nama_bebas')->nullable(); $t->string('satuan')->nullable(); $t->decimal('qty', 14, 2); $t->decimal('harga_estimasi', 18, 2)->default(0);
            $t->decimal('qty_disetujui', 14, 2)->nullable(); $t->text('catatan')->nullable(); $t->unsignedBigInteger('pemasok_usulan_id')->nullable();
            $t->decimal('qty_po', 14, 2)->default(0); $t->decimal('qty_diterima', 14, 2)->default(0); $t->timestamps();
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
        Schema::create('penerimaan_barang', fn ($t) => [$t->id(), $t->unsignedBigInteger('pesanan_pembelian_id'), $t->timestamps()]);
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

        $this->svc = new PurchaseOrderService(new NomorDokumenService(), new BudgetService());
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

    public function test_nomor_po_mengikuti_format_per_badan_usaha_dan_urut_harian(): void
    {
        $cku = DB::table('perusahaan')->find($this->bu('C001', 'CKU'));
        $tanpaKode = DB::table('perusahaan')->find($this->bu('C002'));
        $tgl = now()->setDate(2026, 7, 12);

        $m = fn ($row) => \App\Models\Perusahaan::query()->find($row->id);

        $this->assertSame('260712/1/CKU', $this->svc->nomorPo($m($cku), $tgl));
        $this->assertSame('260712/2/CKU', $this->svc->nomorPo($m($cku), $tgl));
        $this->assertSame('260712/1/C002', $this->svc->nomorPo($m($tanpaKode), $tgl), 'urut terpisah per badan usaha, kode fallback ke kode perusahaan');
        $this->assertSame('260713/1/CKU', $this->svc->nomorPo($m($cku), $tgl->copy()->addDay()), 'urut reset tiap hari');
    }

    public function test_dua_pr_digabung_menjadi_po_per_vendor_dan_status_pr_terupdate_per_baris(): void
    {
        $bu = $this->bu('C001', 'CKU');
        $cab = $this->cabang($bu);
        $kertas = $this->produk('Kertas A4');
        $tinta = $this->produk('Tinta');
        $vA = $this->vendor('Vendor A');
        $vB = $this->vendor('Vendor B');

        [$pr1, [$p1k, $p1t]] = $this->pr($cab, $bu, [$kertas => 10, $tinta => 4]);
        [$pr2, [$p2k]] = $this->pr($cab, $bu, [$kertas => 5]);

        // Kertas dari kedua PR → Vendor A (digabung), tinta → Vendor B.
        $hasil = $this->svc->buatDraft([
            ['item_id' => $p1k->id, 'qty' => 10, 'pemasok_id' => $vA, 'harga' => 50000],
            ['item_id' => $p2k->id, 'qty' => 5, 'pemasok_id' => $vA, 'harga' => 50000, 'diskon' => 5000],
            ['item_id' => $p1t->id, 'qty' => 4, 'pemasok_id' => $vB, 'harga' => 100000],
        ], $cab, $this->user);

        $this->assertCount(2, $hasil, 'satu PO per vendor');
        $poA = $hasil->firstWhere('pemasok_id', $vA);
        $this->assertCount(2, $poA->items);
        $this->assertEquals(15 * 50000 - 5000, $poA->grand_total);
        $this->assertStringEndsWith('/CKU', $poA->nomor_po);
        $this->assertSame(PesananPembelian::DRAFT, $poA->status);

        // PR2 seluruhnya teralokasi, PR1 juga (kertas 10 + tinta 4).
        $this->assertSame(PermintaanBarang::STATUS_SELESAI_PO, $pr1->refresh()->status);
        $this->assertSame(PermintaanBarang::STATUS_SELESAI_PO, $pr2->refresh()->status);
    }

    public function test_satu_pr_dipecah_ke_beberapa_vendor_dan_status_sebagian_po(): void
    {
        $bu = $this->bu('C001', 'CKU');
        $cab = $this->cabang($bu);
        $kertas = $this->produk('Kertas');
        $vA = $this->vendor('A');
        $vB = $this->vendor('B');
        [$pr, [$item]] = $this->pr($cab, $bu, [$kertas => 10]);

        $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 4, 'pemasok_id' => $vA, 'harga' => 1000]], $cab, $this->user);
        $this->assertSame(PermintaanBarang::STATUS_SEBAGIAN_PO, $pr->refresh()->status);
        $this->assertEquals(6, $this->svc->outstanding($item->refresh()));

        $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 6, 'pemasok_id' => $vB, 'harga' => 1100]], $cab, $this->user);
        $this->assertSame(PermintaanBarang::STATUS_SELESAI_PO, $pr->refresh()->status);
    }

    public function test_qty_melebihi_sisa_pr_atau_pr_belum_disetujui_ditolak(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $produk = $this->produk('X');
        $v = $this->vendor('V');
        [$pr, [$item]] = $this->pr($cab, $bu, [$produk => 10]);

        try {
            $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 11, 'pemasok_id' => $v, 'harga' => 1]], $cab, $this->user);
            $this->fail('Qty melebihi sisa harus ditolak');
        } catch (ValidationException) {
            $this->assertEquals(0, PesananPembelian::query()->count(), 'transaksi di-rollback');
        }

        $pr->update(['status' => PermintaanBarang::STATUS_MENUNGGU_PREFIX . '1']);
        $this->expectException(ValidationException::class);
        $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 1, 'pemasok_id' => $v, 'harga' => 1]], $cab, $this->user);
    }

    public function test_item_baru_belum_ditautkan_tidak_bisa_di_po(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $v = $this->vendor('V');
        [$pr] = $this->pr($cab, $bu, []);
        $item = $pr->items()->create(['produk_id' => null, 'is_item_baru' => true, 'nama_bebas' => 'Lakban', 'qty' => 2, 'satuan' => 'pack']);

        $this->expectException(ValidationException::class);
        $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 2, 'pemasok_id' => $v, 'harga' => 1]], $cab, $this->user);
    }

    public function test_terbitkan_mencatat_riwayat_harga_dan_batalkan_membebaskan_qty(): void
    {
        $bu = $this->bu('C001', 'CKU');
        $cab = $this->cabang($bu);
        $produk = $this->produk('Kertas');
        $v = $this->vendor('V');
        [$pr, [$item]] = $this->pr($cab, $bu, [$produk => 10]);

        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 10, 'pemasok_id' => $v, 'harga' => 2500]], $cab, $this->user)->first();
        $po = $this->svc->terbitkan($po, $this->user);

        $this->assertSame(PesananPembelian::DITERBITKAN, $po->status);
        $this->assertEquals(2500, HargaSupplierHistory::query()->where('produk_id', $produk)->value('harga'));
        $this->assertCount(1, $this->svc->hargaTerakhir($produk));

        // PO terbit tidak bisa diedit.
        try {
            $this->svc->simpanDraft($po, [], [], $this->user);
            $this->fail('PO terbit tidak boleh diedit');
        } catch (ValidationException) {
        }

        // Pembatalan wajib alasan, melepas reservasi, dan menghapus riwayat harga PO tsb.
        try {
            $this->svc->batalkan($po, '  ', $this->user);
            $this->fail('Alasan wajib');
        } catch (ValidationException) {
        }
        $this->svc->batalkan($po, 'Vendor kehabisan stok', $this->user);

        $this->assertSame(PesananPembelian::DIBATALKAN, $po->refresh()->status);
        $this->assertEquals(0, $item->refresh()->qty_po);
        $this->assertSame(PermintaanBarang::STATUS_DISETUJUI, $pr->refresh()->status);
        $this->assertSame(0, HargaSupplierHistory::query()->count());
    }

    public function test_po_dengan_penerimaan_tidak_bisa_dibatalkan(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $produk = $this->produk('X');
        $v = $this->vendor('V');
        [, [$item]] = $this->pr($cab, $bu, [$produk => 3]);
        $po = $this->svc->terbitkan($this->svc->buatDraft([['item_id' => $item->id, 'qty' => 3, 'pemasok_id' => $v, 'harga' => 100]], $cab, $this->user)->first(), $this->user);
        DB::table('penerimaan_barang')->insert(['pesanan_pembelian_id' => $po->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->expectException(ValidationException::class);
        $this->svc->batalkan($po, 'terlambat', $this->user);
    }

    public function test_simpan_draft_menghitung_ppn_dan_menyesuaikan_reservasi_qty(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $produk = $this->produk('X');
        $v = $this->vendor('V');
        [$pr, [$item]] = $this->pr($cab, $bu, [$produk => 10]);
        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 10, 'pemasok_id' => $v, 'harga' => 1000]], $cab, $this->user)->first();
        $baris = $po->items->first();

        $po = $this->svc->simpanDraft($po, ['ppn_aktif' => true, 'ongkir' => 5000, 'diskon' => 1000], [$baris->id => ['qty' => 6, 'harga' => 1000]], $this->user);

        // (6 × 1000 − diskon 1000) = 5000 → PPN 11% = 550 → + ongkir 5000 = 10550
        $this->assertEquals(6000, $po->subtotal);
        $this->assertEquals(550, $po->ppn_nilai);
        $this->assertEquals(10550, $po->grand_total);
        $this->assertEquals(6, $item->refresh()->qty_po);
        $this->assertSame(PermintaanBarang::STATUS_SEBAGIAN_PO, $pr->refresh()->status);
    }

    public function test_revisi_membuat_draft_versi_baru_dan_membatalkan_po_lama(): void
    {
        $bu = $this->bu('C001', 'CKU');
        $cab = $this->cabang($bu);
        $produk = $this->produk('X');
        $v = $this->vendor('V');
        [$pr, [$item]] = $this->pr($cab, $bu, [$produk => 10]);
        $lama = $this->svc->terbitkan($this->svc->buatDraft([['item_id' => $item->id, 'qty' => 10, 'pemasok_id' => $v, 'harga' => 1000]], $cab, $this->user)->first(), $this->user);

        $baru = $this->svc->revisi($lama, $this->user);

        $this->assertSame(PesananPembelian::DIBATALKAN, $lama->refresh()->status);
        $this->assertSame(PesananPembelian::DRAFT, $baru->status);
        $this->assertSame(2, $baru->versi);
        $this->assertSame($lama->nomor_po . '-R2', $baru->nomor_po);
        $this->assertSame($lama->id, $baru->po_sebelumnya_id);
        $this->assertEquals(10, $item->refresh()->qty_po, 'qty tetap teralokasi ke draft revisi');
        $this->assertSame(PermintaanBarang::STATUS_SELESAI_PO, $pr->refresh()->status);
    }

    public function test_po_marketplace_wajib_nama_toko_sebelum_terbit(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $produk = $this->produk('X');
        $shopee = DB::table('pemasok')->insertGetId(['kode' => 'MP1', 'nama' => 'Shopee', 'tipe' => 'MARKETPLACE', 'created_at' => now(), 'updated_at' => now()]);
        [, [$item]] = $this->pr($cab, $bu, [$produk => 2]);
        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 2, 'pemasok_id' => $shopee, 'harga' => 100]], $cab, $this->user)->first();

        $this->assertSame('MARKETPLACE', $po->tipe);
        try {
            $this->svc->terbitkan($po, $this->user);
            $this->fail('Nama toko wajib');
        } catch (ValidationException) {
        }
        $po->update(['nama_toko' => 'Toko Kertas Jaya']);
        $this->assertSame(PesananPembelian::DITERBITKAN, $this->svc->terbitkan($po, $this->user)->status);
    }

    public function test_tanggal_po_draft_dipertahankan_saat_terbit(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        $produk = $this->produk('X');
        $v = $this->vendor('V');
        [, [$item]] = $this->pr($cab, $bu, [$produk => 10]);
        $po = $this->svc->buatDraft([['item_id' => $item->id, 'qty' => 10, 'pemasok_id' => $v, 'harga' => 1000]], $cab, $this->user)->first();
        $baris = $po->items->first();
        $tgl = today()->subDays(5)->toDateString();
        $po = $this->svc->simpanDraft($po, ['tanggal_po' => $tgl, 'estimasi_tiba' => today()->subDays(1)->toDateString()], [$baris->id => ['qty' => 10, 'harga' => 1000, 'diskon' => 0]], $this->user);
        $po = $this->svc->terbitkan($po, $this->user);

        $this->assertSame($tgl, $po->tanggal_po->toDateString());
        $this->assertSame($tgl, HargaSupplierHistory::query()->where('pesanan_pembelian_id', $po->id)->firstOrFail()->tanggal->toDateString());
    }

    public function test_pr_disetujui_tanpa_po_bisa_dibatalkan(): void
    {
        $bu = $this->bu('C001');
        $cab = $this->cabang($bu);
        [$pr] = $this->pr($cab, $bu, [$this->produk('X') => 1]);
        $this->assertTrue($pr->fresh()->bisaDibatalkan());
    }
}

