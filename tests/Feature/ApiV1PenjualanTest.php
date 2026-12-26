<?php

namespace Tests\Feature;

use App\Models\ApiKlien;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** API baca-saja /api/v1 untuk aplikasi eksternal. Butuh MySQL yang sudah dimigrasi (dilewati di sqlite). */
class ApiV1PenjualanTest extends TestCase
{
    use DatabaseTransactions;

    private int $cabangA;
    private int $cabangB;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL yang sudah dimigrasi.');
        }

        $p = DB::table('perusahaan')->insertGetId(['kode' => 'A' . random_int(100, 999), 'nama' => 'CV Api', 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($n) => DB::table('cabang')->insertGetId(['kode' => $n . random_int(100, 999), 'perusahaan_id' => $p, 'nama' => 'Cabang ' . $n, 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->cabangA = $mk('A');
        $this->cabangB = $mk('B');
    }

    private function so(int $cabang, string $nomor, float $total, ?string $void = null): int
    {
        return DB::table('pesanan_penjualan')->insertGetId([
            'nomor_so' => $nomor, 'cabang_id' => $cabang, 'total' => $total, 'paid_total' => $total, 'balance' => 0,
            'status_pembayaran' => 'PAID', 'voided_at' => $void, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ko(int $soId, int $cabang, string $nomor): int
    {
        return DB::table('kantong_order')->insertGetId([
            'nomor_ko' => $nomor, 'pesanan_penjualan_id' => $soId, 'cabang_id' => $cabang,
            'status' => 'CREATED', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_token_wajib_dan_dibatasi_cabang(): void
    {
        $a = $this->so($this->cabangA, 'SO-API-A1', 100000);
        $this->ko($a, $this->cabangA, 'KO-API-A1');
        $b = $this->so($this->cabangB, 'SO-API-B1', 200000);
        $this->ko($b, $this->cabangB, 'KO-API-B1');
        $this->so($this->cabangA, 'SO-API-A2', 50000, now()->toDateTimeString());

        $this->getJson('/api/v1/penjualan')->assertUnauthorized();
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer salah'])->assertUnauthorized();

        [$klien, $token] = ApiKlien::buat('BI Tes', [$this->cabangA]);
        $h = ['Authorization' => 'Bearer ' . $token];

        $res = $this->getJson('/api/v1/penjualan?per_page=50', $h)->assertOk();
        $nomor = collect($res->json('data'))->pluck('nomor_so')->all();
        $this->assertContains('SO-API-A1', $nomor);
        $this->assertNotContains('SO-API-B1', $nomor);   // cabang lain tidak terlihat
        $this->assertNotContains('SO-API-A2', $nomor);   // void disembunyikan secara default

        $this->getJson('/api/v1/penjualan?termasuk_void=1', $h)->assertOk()->assertJsonFragment(['nomor_so' => 'SO-API-A2', 'void' => true]);
        $this->getJson('/api/v1/penjualan/SO-API-A1', $h)->assertOk()
            ->assertJsonPath('data.total', 100000)->assertJsonPath('data.cabang.id', $this->cabangA)
            ->assertJsonPath('data.nomor_ko', 'KO-API-A1');
        $this->getJson('/api/v1/penjualan/SO-API-B1', $h)->assertNotFound();

        // Filter dan endpoint berdasarkan No. KO, tetap dibatasi cabang token.
        $this->getJson('/api/v1/penjualan?no_ko=KO-API-A1', $h)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.nomor_ko', 'KO-API-A1')->assertJsonPath('data.0.nomor_so', 'SO-API-A1');
        $this->getJson('/api/v1/penjualan?no_ko=KO-API-B1', $h)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/penjualan/ko/KO-API-A1', $h)->assertOk()
            ->assertJsonPath('data.nomor_ko', 'KO-API-A1')->assertJsonPath('data.nomor_so', 'SO-API-A1');
        $this->getJson('/api/v1/penjualan/ko/KO-API-B1', $h)->assertNotFound();
        $this->getJson('/api/v1/penjualan/ko/KO-TIDAK-ADA', $h)->assertNotFound();
        $this->getJson('/api/v1/penjualan?dari=bukan-tanggal', $h)->assertStatus(422);

        // Hanya baca: metode tulis tidak ada.
        $this->postJson('/api/v1/penjualan', [], $h)->assertStatus(405);
        $this->assertNotNull($klien->fresh()->terakhir_dipakai_pada);
    }

    public function test_token_dicabut_atau_kedaluwarsa_ditolak_dan_hanya_hash_tersimpan(): void
    {
        [$klien, $token] = ApiKlien::buat('Lama', null, now()->subDay());
        $this->assertNotSame($token, $klien->token_hash);
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $token])->assertUnauthorized();

        [$k2, $t2] = ApiKlien::buat('Aktif');
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $t2])->assertOk();
        $k2->update(['aktif' => false]);
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $t2])->assertUnauthorized();
    }

    public function test_updated_since_dan_modul_purchasing_tidak_terbuka(): void
    {
        $id = $this->so($this->cabangA, 'SO-API-U1', 1000);
        DB::table('pesanan_penjualan')->where('id', $id)->update(['updated_at' => now()->subDays(5)]);
        $this->so($this->cabangA, 'SO-API-U2', 2000);
        [, $token] = ApiKlien::buat('Sinkron');
        $h = ['Authorization' => 'Bearer ' . $token];

        $nomor = collect($this->getJson('/api/v1/penjualan?updated_since=' . urlencode(now()->subDay()->toDateTimeString()), $h)->json('data'))->pluck('nomor_so')->all();
        $this->assertContains('SO-API-U2', $nomor);
        $this->assertNotContains('SO-API-U1', $nomor);

        $this->getJson('/api/v1/procurement/pr', $h)->assertNotFound();
    }
}
