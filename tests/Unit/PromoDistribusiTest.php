<?php

namespace Tests\Unit;

use App\Http\Controllers\TransaksiPenjualanController;
use App\Models\DiskonOtomatis;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PromoDistribusiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['voucher_promosi_paket', 'voucher_promosi_produk', 'voucher_promosi_cabang', 'voucher_promosi', 'produk', 'diskon_otomatis_cabang', 'diskon_otomatis_paket', 'diskon_otomatis', 'paket', 'cabang'] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('cabang', function ($table) {
            $table->id();
            $table->string('nama');
            $table->boolean('status')->default(true);
        });
        Schema::create('paket', function ($table) {
            $table->id();
            $table->string('nama');
            $table->boolean('status')->default(true);
        });
        Schema::create('diskon_otomatis', function ($table) {
            $table->id();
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
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('diskon_otomatis_cabang', function ($table) {
            $table->id();
            $table->foreignId('diskon_otomatis_id');
            $table->foreignId('cabang_id');
            $table->timestamps();
        });
        Schema::create('diskon_otomatis_paket', function ($table) {
            $table->id();
            $table->foreignId('diskon_otomatis_id');
            $table->foreignId('paket_id');
            $table->timestamps();
        });

        foreach ([1 => 'Cabang Test'] as $cid => $cnama) {
            \DB::table('cabang')->updateOrInsert(['id' => $cid], ['nama' => $cnama, 'status' => true]);
        }
        foreach ([1 => 'Paket Test', 2 => 'Paket Lain'] as $pid => $pnama) {
            \DB::table('paket')->updateOrInsert(['id' => $pid], ['nama' => $pnama, 'status' => true]);
        }

        Schema::create('produk', function ($table) {
            $table->id();
            $table->string('kode', 50)->nullable();
            $table->string('nama');
            $table->boolean('status')->default(true);
        });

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
    }

    private function apply(array $items, string $sumber, string $kode): array
    {
        $instance = new class extends TransaksiPenjualanController {};
        $ref = new \ReflectionMethod(TransaksiPenjualanController::class, 'applyPromoToItemPayload');
        $ref->setAccessible(true);

        return $ref->invoke($instance, $items, $sumber, $kode, Carbon::today()->setTimeFrom(now()), 1);
    }

    public function test_promo_otomatis_per_paket_didistribusikan_ke_item(): void
    {
        $d = DiskonOtomatis::query()->create([
            'nama' => 'Promo Paket Test', 'tipe_diskon' => 'PERSEN', 'nilai_diskon' => 10,
            'minimum_pembelian' => 0, 'cabang_id' => 1,
            'aktif_mulai' => Carbon::today()->subDay()->toDateString(),
            'aktif_sampai' => Carbon::today()->addDay()->toDateString(),
            'aktif_24_jam' => true, 'hari_aktif' => null, 'status' => true,
        ]);
        $d->cabangs()->sync([1]);
        $d->pakets()->sync([1]);

        $items = [[
            'jenis_item' => 'PAKET', 'paket_id' => 1, 'produk_id' => null,
            'qty' => 1, 'harga' => 200000, 'diskon' => 0, 'subtotal' => 200000,
        ]];

        [$items, $diskon, $distribusi] = $this->apply($items, 'OTOMATIS', 'AUTO-1');

        $this->assertTrue($distribusi, 'Promo paket harus ditandai distribusi ke item');
        $this->assertSame(20000.0, $diskon);
        $this->assertSame(20000.0, (float) $items[0]['diskon']);
        $this->assertSame(180000.0, (float) $items[0]['subtotal']);

        // Simulasi createNewOrder: diskon order-level harus 0 agar TIDAK double-discount
        $diskonOrderLevel = $distribusi ? 0.0 : $diskon;
        $total = max(collect($items)->sum('subtotal') - $diskonOrderLevel, 0);
        $this->assertSame(180000.0, $total, 'Total order akhir harus 180.000 (bukan 160.000)');
    }

    public function test_voucher_order_level_diskon_dipotong_di_order(): void
    {
        $v = \App\Models\VoucherPromosi::query()->create([
            'kode' => 'VOU-ORD', 'nama' => 'Voucher Order Level', 'tipe_diskon' => 'PERSEN',
            'nilai_diskon' => 10, 'minimum_pembelian' => 0, 'cabang_id' => null,
            'aktif_mulai' => Carbon::today()->subDay()->toDateString(),
            'aktif_sampai' => Carbon::today()->addDay()->toDateString(),
            'aktif_24_jam' => true, 'hari_aktif' => null, 'kuota' => null, 'terpakai' => 0, 'status' => true,
        ]);
        $v->cabangs()->sync([1]);

        $items = [[
            'jenis_item' => 'PRODUK', 'paket_id' => null, 'produk_id' => 10,
            'qty' => 1, 'harga' => 200000, 'diskon' => 0, 'subtotal' => 200000,
        ]];

        [$items, $diskon, $distribusi] = $this->apply($items, 'VOUCHER', 'VOU-ORD');

        $this->assertFalse($distribusi, 'Voucher bersifat order-level');
        $this->assertSame(20000.0, $diskon);
        $this->assertSame(0.0, (float) $items[0]['diskon'], 'Voucher tidak boleh memangkas item');

        $diskonOrderLevel = $distribusi ? 0.0 : $diskon;
        $total = max(collect($items)->sum('subtotal') - $diskonOrderLevel, 0);
        $this->assertSame(180000.0, $total);
    }
}
