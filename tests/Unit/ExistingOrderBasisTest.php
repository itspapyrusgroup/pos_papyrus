<?php

namespace Tests\Unit;

use App\Http\Controllers\TransaksiPenjualanController;
use App\Models\PesananPenjualan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExistingOrderBasisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('pesanan_penjualan_item');
        Schema::create('pesanan_penjualan_item', function ($table) {
            $table->id();
            $table->unsignedBigInteger('pesanan_penjualan_id');
            $table->unsignedBigInteger('produk_id')->nullable();
            $table->unsignedBigInteger('paket_id')->nullable();
            $table->decimal('qty', 18, 2)->default(0);
            $table->decimal('harga', 18, 2)->default(0);
            $table->decimal('diskon', 18, 2)->default(0);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->boolean('is_void')->default(false);
        });

        DB::table('pesanan_penjualan_item')->insert([
            [
                'id' => 1,
                'pesanan_penjualan_id' => 10,
                'paket_id' => 437,
                'produk_id' => null,
                'qty' => 1,
                'harga' => 1200000,
                'diskon' => 0,
                'subtotal' => 1200000,
                'is_void' => false,
            ],
            [
                'id' => 2,
                'pesanan_penjualan_id' => 10,
                'paket_id' => null,
                'produk_id' => 5,
                'qty' => 3,
                'harga' => 100000,
                'diskon' => 30000,
                'subtotal' => 270000,
                'is_void' => false,
            ],
        ]);
    }

    private function basis(array $existingItems): array
    {
        $instance = new class extends TransaksiPenjualanController {};
        $ref = new \ReflectionMethod(TransaksiPenjualanController::class, 'buildExistingOrderBasis');
        $ref->setAccessible(true);

        $order = new PesananPenjualan();
        $order->id = 10;

        return $ref->invoke($instance, $order, $existingItems);
    }

    public function test_basis_memakai_qty_existing_yang_diedit(): void
    {
        $basis = $this->basis([['id' => 2, 'qty' => 2]]);

        $this->assertCount(2, $basis['items']);
        $edited = collect($basis['items'])->firstWhere('produk_id', 5);
        $this->assertNotNull($edited);
        $this->assertSame(2.0, $edited['qty']);
        $this->assertSame(20000.0, $edited['diskon']);
        $this->assertSame(180000.0, $edited['subtotal']);
        $this->assertSame(-90000.0, $basis['net_delta']);
    }

    public function test_basis_menghapus_item_qty_nol_dari_perhitungan_promo(): void
    {
        $basis = $this->basis([['id' => 1, 'qty' => 0]]);

        $this->assertCount(1, $basis['items']);
        $this->assertNull(collect($basis['items'])->firstWhere('paket_id', 437));
        $this->assertSame(-1200000.0, $basis['net_delta']);
    }
}
