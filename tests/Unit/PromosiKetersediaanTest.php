<?php

namespace Tests\Unit;

use App\Models\VoucherPromosi;
use App\Services\PromoKetersediaan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PromosiKetersediaanTest extends TestCase
{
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
    }

    private function buatVoucher(array $overrides = []): VoucherPromosi
    {
        $kode = $overrides['kode'] ?? 'VOU-' . uniqid();
        $v = VoucherPromosi::query()->create(array_merge([
            'kode' => $kode,
            'nama' => 'Voucher Uji',
            'tipe_diskon' => 'PERSEN',
            'nilai_diskon' => 10,
            'minimum_pembelian' => 0,
            'cabang_id' => null,
            'aktif_mulai' => Carbon::today()->subDay()->toDateString(),
            'aktif_sampai' => Carbon::today()->addDay()->toDateString(),
            'aktif_24_jam' => true,
            'hari_aktif' => null,
            'kuota' => null,
            'terpakai' => 0,
            'status' => true,
        ], $overrides));
        if (!empty($overrides['cabang_ids'])) {
            $v->cabangs()->sync($overrides['cabang_ids']);
        }

        return $v;
    }

    private function layakDari(array $entries, string $kode): array
    {
        $found = collect($entries)->first(fn ($e) => $e['kode'] === $kode);
        $this->assertNotNull($found, "Voucher {$kode} harus muncul di daftar");

        return $found;
    }

    public function test_semua_voucher_aktif_muncul_di_daftar(): void
    {
        $this->buatVoucher(['kode' => 'VOU-A']);
        $this->buatVoucher(['kode' => 'VOU-B', 'minimum_pembelian' => 999999]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertCount(2, collect($entries)->filter(fn ($e) => $e['sumber'] === 'VOUCHER'));
        $this->assertTrue($this->layakDari($entries, 'VOU-A')['layak']);
        $this->assertFalse($this->layakDari($entries, 'VOU-B')['layak']);
        $this->assertStringContainsString('minimum pembelian', $this->layakDari($entries, 'VOU-B')['alasan']);
    }

    public function test_diskon_hitung_dibatasi_maksimum_diskon(): void
    {
        $this->buatVoucher(['kode' => 'VOU-MAX', 'nilai_diskon' => 10, 'minimum_pembelian' => 0, 'maksimum_diskon' => 5000000]);

        $entry = $this->layakDari(
            app(PromoKetersediaan::class)->voucherEntries(1, 100000000, Carbon::today()->setTimeFrom(now())),
            'VOU-MAX'
        );

        $this->assertSame(5000000.0, (float) $entry['diskon_hitung']);
        $this->assertSame(5000000.0, (float) $entry['maksimum_diskon']);
    }

    public function test_voucher_dengan_produk_tertentu_menghitung_diskon_dari_produk_terpilih(): void
    {
        $voucher = $this->buatVoucher([
            'kode' => 'VOU-PRODUK',
            'minimum_pembelian' => 0,
        ]);
        $voucher->produks()->sync([1]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(
            1,
            700000,
            Carbon::today()->setTimeFrom(now()),
            [
                ['jenis_item' => 'PRODUK', 'produk_id' => 1, 'subtotal' => 200000],
                ['jenis_item' => 'PRODUK', 'produk_id' => 2, 'subtotal' => 500000],
            ]
        );
        $entry = $this->layakDari($entries, 'VOU-PRODUK');

        $this->assertTrue($entry['layak']);
        $this->assertSame([1], $entry['produk_ids']);
        $this->assertSame(20000.0, (float) $entry['diskon_hitung']);
    }

    public function test_voucher_dengan_paket_tertentu_menghitung_diskon_dari_paket_terpilih(): void
    {
        $voucher = $this->buatVoucher([
            'kode' => 'VOU-PAKET',
            'minimum_pembelian' => 0,
        ]);
        $voucher->pakets()->sync([10]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(
            1,
            500000,
            Carbon::today()->setTimeFrom(now()),
            [
                ['jenis_item' => 'PAKET', 'paket_id' => 10, 'subtotal' => 200000],
                ['jenis_item' => 'PAKET', 'paket_id' => 20, 'subtotal' => 300000],
            ]
        );
        $entry = $this->layakDari($entries, 'VOU-PAKET');

        $this->assertTrue($entry['layak']);
        $this->assertSame([10], $entry['paket_ids']);
        $this->assertSame(20000.0, (float) $entry['diskon_hitung']);
    }

    public function test_voucher_produk_tidak_cocok_tidak_layak(): void
    {
        $voucher = $this->buatVoucher([
            'kode' => 'VOU-PRODUK-NO',
            'minimum_pembelian' => 0,
        ]);
        $voucher->produks()->sync([99]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(
            1,
            500000,
            Carbon::today()->setTimeFrom(now()),
            [['jenis_item' => 'PRODUK', 'produk_id' => 1, 'subtotal' => 500000]]
        );
        $entry = $this->layakDari($entries, 'VOU-PRODUK-NO');

        $this->assertFalse($entry['layak']);
        $this->assertStringContainsString('tidak ada produk yang termasuk', $entry['alasan']);
    }

    public function test_voucher_non_aktif_tidak_muncul_di_daftar(): void
    {
        $this->buatVoucher(['kode' => 'VOU-OFF', 'status' => false]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertCount(0, collect($entries));
    }

    public function test_reason_kuota_habis(): void
    {
        $this->buatVoucher(['kode' => 'VOU-Q', 'kuota' => 3, 'terpakai' => 3]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertFalse($this->layakDari($entries, 'VOU-Q')['layak']);
        $this->assertStringContainsString('kuota habis (3/3)', $this->layakDari($entries, 'VOU-Q')['alasan']);
    }

    public function test_reason_masa_aktif(): void
    {
        $this->buatVoucher([
            'kode' => 'VOU-EXP',
            'aktif_mulai' => Carbon::today()->subDays(10)->toDateString(),
            'aktif_sampai' => Carbon::today()->subDay()->toDateString(),
        ]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertStringContainsString('masa aktif berakhir', $this->layakDari($entries, 'VOU-EXP')['alasan']);
    }

    public function test_reason_jam_aktif(): void
    {
        $this->buatVoucher(['kode' => 'VOU-JAM', 'aktif_24_jam' => false, 'jam_mulai' => '01:00', 'jam_sampai' => '02:00']);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertStringContainsString('di luar jam aktif', $this->layakDari($entries, 'VOU-JAM')['alasan']);
    }

    public function test_reason_cabang_tidak_sesuai(): void
    {
        $this->buatVoucher(['kode' => 'VOU-CAB', 'cabang_ids' => [2]]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertStringContainsString('cabang tidak sesuai', $this->layakDari($entries, 'VOU-CAB')['alasan']);
        $nya = app(PromoKetersediaan::class)->voucherEntries(2, 8000, Carbon::today()->setTimeFrom(now()));
        $this->assertTrue($this->layakDari($nya, 'VOU-CAB')['layak']);
    }

    public function test_reason_hari_aktif(): void
    {
        $hariIni = (int) Carbon::today()->dayOfWeekIso;
        $hariLain = collect(range(1, 7))->reject(fn ($d) => $d === $hariIni)->values()->all();
        $this->buatVoucher(['kode' => 'VOU-HARI', 'hari_aktif' => $hariLain]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertStringContainsString('hari ini bukan hari aktif', $this->layakDari($entries, 'VOU-HARI')['alasan']);
    }

    public function test_reason_diskon_nihil(): void
    {
        $this->buatVoucher(['kode' => 'VOU-NOL', 'minimum_pembelian' => 0]);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 0, Carbon::today()->setTimeFrom(now()));

        $this->assertFalse($this->layakDari($entries, 'VOU-NOL')['layak']);
        $this->assertStringContainsString('nilai diskon nihil', $this->layakDari($entries, 'VOU-NOL')['alasan']);
    }

    public function test_voucher_layak_muncul_paling_atas(): void
    {
        $this->buatVoucher(['kode' => 'VOU-TIDAK-LAYAK', 'minimum_pembelian' => 999999]);
        $this->buatVoucher(['kode' => 'VOU-LAYAK']);

        $entries = app(PromoKetersediaan::class)->voucherEntries(1, 8000, Carbon::today()->setTimeFrom(now()));

        $this->assertSame('VOU-LAYAK', $entries[0]['kode']);
    }
}
