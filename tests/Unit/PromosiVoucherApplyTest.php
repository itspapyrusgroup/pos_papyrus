<?php

namespace Tests\Unit;

use App\Http\Controllers\InputOrderController;
use App\Http\Controllers\TransaksiPenjualanController;
use App\Models\VoucherPromosi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PromosiVoucherApplyTest extends TestCase
{
    private ?VoucherPromosi $voucher = null;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('voucher_promosi_cabang');
        Schema::dropIfExists('voucher_promosi_produk');
        Schema::dropIfExists('voucher_promosi_paket');
        Schema::dropIfExists('paket');
        Schema::dropIfExists('produk');
        Schema::dropIfExists('voucher_promosi');
        Schema::dropIfExists('cabang');

        Schema::create('cabang', function ($table) {
            $table->id();
            $table->string('kode', 30)->nullable();
            $table->unsignedBigInteger('perusahaan_id')->nullable();
            $table->string('nama');
            $table->boolean('status')->default(true);
        });

        foreach ([1 => 'Cabang Pusat', 2 => 'Cabang Aji'] as $cid => $cnama) {
            \DB::table('cabang')->updateOrInsert(['id' => $cid], ['nama' => $cnama, 'status' => true]);
        }

        Schema::create('produk', function ($table) {
            $table->id();
            $table->string('kode', 50)->nullable();
            $table->string('nama');
            $table->boolean('status')->default(true);
        });

        foreach ([1 => 'Produk Satu', 2 => 'Produk Dua', 99 => 'Produk Lain'] as $pid => $pnama) {
            \DB::table('produk')->updateOrInsert(['id' => $pid], ['kode' => 'P' . $pid, 'nama' => $pnama, 'status' => true]);
        }

        Schema::create('paket', function ($table) {
            $table->id();
            $table->string('nama');
            $table->boolean('status')->default(true);
        });
        foreach ([1 => 'Paket Satu', 10 => 'Paket Sepuluh', 20 => 'Paket Dua Puluh'] as $pkid => $pknama) {
            \DB::table('paket')->updateOrInsert(['id' => $pkid], ['nama' => $pknama, 'status' => true]);
        }

        Schema::create('voucher_promosi_paket', function ($table) {
            $table->id();
            $table->foreignId('voucher_promosi_id');
            $table->foreignId('paket_id');
            $table->timestamps();
        });

        Schema::create('voucher_promosi_produk', function ($table) {
            $table->id();
            $table->foreignId('voucher_promosi_id');
            $table->foreignId('produk_id');
            $table->timestamps();
        });

        Schema::create('voucher_promosi', function ($table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 100);
            $table->enum('tipe_diskon', ['PERSEN', 'NOMINAL']);
            $table->decimal('nilai_diskon', 18, 2);
            $table->decimal('maksimum_diskon', 18, 2)->nullable();
            $table->decimal('minimum_pembelian', 18, 2)->default(0);
            $table->foreignId('cabang_id')->nullable();
            $table->date('aktif_mulai');
            $table->date('aktif_sampai');
            $table->boolean('aktif_24_jam')->default(true);
            $table->time('jam_mulai')->nullable();
            $table->time('jam_sampai')->nullable();
            $table->json('hari_aktif')->nullable();
            $table->unsignedInteger('kuota')->nullable();
            $table->unsignedInteger('terpakai')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('voucher_promosi_cabang', function ($table) {
            $table->id();
            $table->foreignId('voucher_promosi_id');
            $table->foreignId('cabang_id');
            $table->timestamps();
        });

        $this->voucher = VoucherPromosi::query()->create([
            'kode' => 'VOU-TEST',
            'nama' => 'Voucher Uji',
            'tipe_diskon' => 'PERSEN',
            'nilai_diskon' => 10,
            'minimum_pembelian' => 100000,
            'cabang_id' => 1,
            'aktif_mulai' => Carbon::today()->subDay()->toDateString(),
            'aktif_sampai' => Carbon::today()->addDay()->toDateString(),
            'aktif_24_jam' => true,
            'hari_aktif' => null,
            'kuota' => 5,
            'terpakai' => 0,
            'status' => true,
        ]);
        $this->voucher->cabangs()->sync([1, 2]);
    }

    private function apply(string $controller, array $items, string $kode, Carbon $tanggal, int $cabangId): array
    {
        if ($controller === 'transaksi') {
            $instance = new class extends TransaksiPenjualanController {};
            $ref = new \ReflectionMethod(TransaksiPenjualanController::class, 'applyPromoToItemPayload');
        } else {
            $instance = new class extends InputOrderController {};
            $ref = new \ReflectionMethod(InputOrderController::class, 'applyPromoToItemPayload');
        }
        $ref->setAccessible(true);

        return $ref->invoke($instance, $items, 'VOUCHER', $kode, $tanggal, $cabangId);
    }

    private function items(): array
    {
        return [[
            'jenis_item' => 'PAKET',
            'produk_id' => null,
            'paket_id' => 10,
            'qty' => 2,
            'harga' => 100000,
            'diskon' => 0,
            'subtotal' => 200000,
        ]];
    }

    public function test_voucher_valid_persen_menghasilkan_diskon(): void
    {
        [$items, $diskon] = $this->apply('input-order', $this->items(), 'vou-test', $this->jamSekarang(), 1);

        $this->assertSame(20000.0, $diskon);
        $this->assertSame(0.0, (float) $items[0]['diskon'], 'Voucher tidak boleh dipangkas per item');
    }

    public function test_voucher_persen_relevan_juga_di_controller_transaksi_penjualan(): void
    {
        [, $diskon] = $this->apply('transaksi', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(20000.0, $diskon);
    }

    public function test_voucher_nominal_diskon_dibatasi_maksimum_selisih(): void
    {
        $this->voucher->forceFill(['tipe_diskon' => 'NOMINAL', 'nilai_diskon' => 500000])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(200000.0, $diskon);
    }

    public function test_voucher_persen_dibatasi_maksimum_diskon(): void
    {
        $this->voucher->forceFill([
            'maksimum_diskon' => 5000000,
            'minimum_pembelian' => 0,
        ])->save();

        $items = [[
            'jenis_item' => 'PAKET',
            'produk_id' => null,
            'paket_id' => 10,
            'qty' => 1,
            'harga' => 100000000,
            'diskon' => 0,
            'subtotal' => 100000000,
        ]];

        [, $diskon] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(5000000.0, $diskon);
    }

    public function test_voucher_nominal_dibatasi_maksimum_diskon(): void
    {
        $this->voucher->forceFill([
            'tipe_diskon' => 'NOMINAL',
            'nilai_diskon' => 8000000,
            'maksimum_diskon' => 5000000,
            'minimum_pembelian' => 0,
        ])->save();

        $items = [[
            'jenis_item' => 'PAKET',
            'produk_id' => null,
            'paket_id' => 10,
            'qty' => 1,
            'harga' => 10000000,
            'diskon' => 0,
            'subtotal' => 10000000,
        ]];

        [, $diskon] = $this->apply('input-order', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(5000000.0, $diskon);
    }

    public function test_voucher_tanpa_maksimum_tidak_dibatasi(): void
    {
        $this->voucher->forceFill(['minimum_pembelian' => 0, 'maksimum_diskon' => null])->save();

        $items = [[
            'jenis_item' => 'PAKET',
            'produk_id' => null,
            'paket_id' => 10,
            'qty' => 1,
            'harga' => 100000000,
            'diskon' => 0,
            'subtotal' => 100000000,
        ]];

        [, $diskon] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(10000000.0, $diskon);
    }

    public function test_voucher_dengan_produk_berlaku_hanya_menghitung_produk_terpilih(): void
    {
        $this->voucher->forceFill(['minimum_pembelian' => 0])->save();
        $this->voucher->produks()->sync([1]);
        $items = [
            ['jenis_item' => 'PRODUK', 'produk_id' => 1, 'paket_id' => null, 'qty' => 2, 'harga' => 100000, 'diskon' => 0, 'subtotal' => 200000],
            ['jenis_item' => 'PRODUK', 'produk_id' => 2, 'paket_id' => null, 'qty' => 1, 'harga' => 500000, 'diskon' => 0, 'subtotal' => 500000],
            ['jenis_item' => 'PAKET', 'produk_id' => null, 'paket_id' => 10, 'qty' => 1, 'harga' => 300000, 'diskon' => 0, 'subtotal' => 300000],
        ];

        [$itemsTransaksi, $diskonTransaksi, $distribusiTransaksi] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);
        [$itemsInputOrder, $diskonInputOrder, $distribusiInputOrder] = $this->apply('input-order', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(20000.0, $diskonTransaksi);
        $this->assertSame(20000.0, $diskonInputOrder);
        $this->assertTrue($distribusiTransaksi);
        $this->assertTrue($distribusiInputOrder);
        $this->assertSame(20000.0, (float) $itemsTransaksi[0]['diskon']);
        $this->assertSame(180000.0, (float) $itemsTransaksi[0]['subtotal']);
        $this->assertSame(0.0, (float) $itemsTransaksi[1]['diskon']);
        $this->assertSame(0.0, (float) $itemsInputOrder[1]['diskon']);
    }

    public function test_voucher_produk_tidak_ada_di_keranjang_menghasilkan_diskon_nol(): void
    {
        $this->voucher->forceFill(['minimum_pembelian' => 0])->save();
        $this->voucher->produks()->sync([99]);

        $items = [[
            'jenis_item' => 'PRODUK',
            'produk_id' => 1,
            'paket_id' => null,
            'qty' => 1,
            'harga' => 500000,
            'diskon' => 0,
            'subtotal' => 500000,
        ]];

        [, $diskon] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_produk_dibatasi_maksimum_diskon(): void
    {
        $this->voucher->forceFill([
            'minimum_pembelian' => 0,
            'maksimum_diskon' => 5000000,
        ])->save();
        $this->voucher->produks()->sync([1]);

        $items = [[
            'jenis_item' => 'PRODUK',
            'produk_id' => 1,
            'paket_id' => null,
            'qty' => 1,
            'harga' => 100000000,
            'diskon' => 0,
            'subtotal' => 100000000,
        ]];

        [, $diskon] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(5000000.0, $diskon);
    }

    public function test_voucher_dengan_paket_berlaku_hanya_menghitung_paket_terpilih_dan_order_level(): void
    {
        $this->voucher->forceFill(['minimum_pembelian' => 0])->save();
        $this->voucher->pakets()->sync([10]);

        $items = [
            ['jenis_item' => 'PAKET', 'produk_id' => null, 'paket_id' => 10, 'qty' => 1, 'harga' => 200000, 'diskon' => 0, 'subtotal' => 200000],
            ['jenis_item' => 'PAKET', 'produk_id' => null, 'paket_id' => 20, 'qty' => 1, 'harga' => 300000, 'diskon' => 0, 'subtotal' => 300000],
            ['jenis_item' => 'PRODUK', 'produk_id' => 1, 'paket_id' => null, 'qty' => 1, 'harga' => 500000, 'diskon' => 0, 'subtotal' => 500000],
        ];

        [$itemsTransaksi, $diskonTransaksi, $distribusiTransaksi] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);
        [$itemsInput, $diskonInput, $distribusiInput] = $this->apply('input-order', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(20000.0, $diskonTransaksi);
        $this->assertSame(20000.0, $diskonInput);
        $this->assertTrue($distribusiTransaksi);
        $this->assertTrue($distribusiInput);
        $this->assertSame(20000.0, (float) $itemsTransaksi[0]['diskon']);
        $this->assertSame(180000.0, (float) $itemsTransaksi[0]['subtotal']);
        $this->assertSame(20000.0, (float) $itemsInput[0]['diskon']);
        $this->assertSame(0.0, (float) $itemsTransaksi[1]['diskon']);
        $this->assertSame(0.0, (float) $itemsTransaksi[2]['diskon']);
    }

    public function test_voucher_produk_dan_paket_berlaku_menjumlahkan_item_yang_cocok(): void
    {
        $this->voucher->forceFill(['minimum_pembelian' => 0])->save();
        $this->voucher->produks()->sync([1]);
        $this->voucher->pakets()->sync([10]);

        $items = [
            ['jenis_item' => 'PRODUK', 'produk_id' => 1, 'paket_id' => null, 'qty' => 1, 'harga' => 100000, 'diskon' => 0, 'subtotal' => 100000],
            ['jenis_item' => 'PAKET', 'produk_id' => null, 'paket_id' => 10, 'qty' => 1, 'harga' => 200000, 'diskon' => 0, 'subtotal' => 200000],
            ['jenis_item' => 'PRODUK', 'produk_id' => 2, 'paket_id' => null, 'qty' => 1, 'harga' => 500000, 'diskon' => 0, 'subtotal' => 500000],
        ];

        [$hasil, $diskon, $distribusi] = $this->apply('transaksi', $items, 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(30000.0, $diskon);
        $this->assertTrue($distribusi);
        $this->assertSame(10000.0, (float) $hasil[0]['diskon']);
        $this->assertSame(20000.0, (float) $hasil[1]['diskon']);
        $this->assertSame(0.0, (float) $hasil[2]['diskon']);
    }

    public function test_voucher_legacy_cabang_id_tanpa_pivot_tetap_diterapkan(): void
    {
        $this->voucher->cabangs()->sync([]);
        $this->voucher->forceFill(['cabang_id' => null])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 999);

        $this->assertSame(20000.0, $diskon, 'Voucher "semua cabang" harus valid di cabang mana pun');
    }

    public function test_voucher_non_aktif_menghasilkan_diskon_nol(): void
    {
        $this->voucher->forceFill(['status' => false])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_kuota_habis_menghasilkan_diskon_nol(): void
    {
        $this->voucher->forceFill(['terpakai' => 5])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_minimum_pembelian_belum_tercapai_menghasilkan_diskon_nol(): void
    {
        $this->voucher->forceFill(['minimum_pembelian' => 300000])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_di_luar_jam_aktif_menghasilkan_diskon_nol(): void
    {
        $this->voucher->forceFill(['aktif_24_jam' => false, 'jam_mulai' => '01:00', 'jam_sampai' => '02:00'])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_hari_aktif_tidak_sesuai_menghasilkan_diskon_nol(): void
    {
        $hariIni = $this->jamSekarang()->dayOfWeekIso;
        $hariTidakAktif = ($hariIni % 7) + 1;
        $this->voucher->forceFill(['hari_aktif' => [$hariTidakAktif]])->save();

        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_cabang_tidak_sesuai_menghasilkan_diskon_nol(): void
    {
        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', $this->jamSekarang(), 999);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_masa_aktif_sudah_berakhir_menghasilkan_diskon_nol(): void
    {
        [, $diskon] = $this->apply('input-order', $this->items(), 'VOU-TEST', Carbon::today()->addDays(2)->setTimeFrom(now()), 1);

        $this->assertSame(0.0, $diskon);
    }

    public function test_voucher_kode_tidak_dikenal_menghasilkan_diskon_nol(): void
    {
        [, $diskon] = $this->apply('input-order', $this->items(), 'TIDAK-ADA', $this->jamSekarang(), 1);

        $this->assertSame(0.0, $diskon);
    }

    private function jamSekarang(): Carbon
    {
        return Carbon::today()->setTimeFrom(now());
    }
}
