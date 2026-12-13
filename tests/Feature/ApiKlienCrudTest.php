<?php

namespace Tests\Feature;

use App\Models\ApiKlien;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** CRUD pengelolaan token API di web POS. Butuh MySQL yang sudah dimigrasi (dilewati di sqlite). */
class ApiKlienCrudTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL yang sudah dimigrasi.');
        }
        config(['sync.app_mode' => 'cloud_center']); // menu konfigurasi master dikunci di node cabang lokal
        // Aplikasi memperlakukan role id 1 sebagai Super Admin; pastikan id 1 ada (auto-increment tidak ikut di-rollback).
        if (!DB::table('roles')->where('id', 1)->exists()) {
            DB::table('roles')->where('nama', 'Super Admin')->delete();
            DB::table('roles')->insert(['id' => 1, 'nama' => 'Super Admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'name' => $role, 'email' => uniqid() . '@t.test', 'username' => uniqid('u'), 'password' => 'x', 'status' => true,
            'role_id' => Role::query()->firstOrCreate(['nama' => $role], ['status' => true])->id,
        ]);
    }

    public function test_crud_token_dan_hak_akses(): void
    {
        $admin = $this->user('Super Admin');
        $biasa = $this->user('Kasir Tes');

        $this->actingAs($biasa)->get(route('konfigurasi.api-klien'))->assertForbidden();
        $this->actingAs($biasa)->post(route('konfigurasi.api-klien.store'), ['nama' => 'X'])->assertForbidden();

        $res = $this->actingAs($admin)->post(route('konfigurasi.api-klien.store'), ['nama' => 'BI Tes']);
        $res->assertRedirect(route('konfigurasi.api-klien'))->assertSessionHas('token_baru');
        $token = session('token_baru')['token'];
        $klien = ApiKlien::query()->where('nama', 'BI Tes')->firstOrFail();
        $this->assertSame(ApiKlien::hash($token), $klien->token_hash);

        $this->actingAs($admin)->get(route('konfigurasi.api-klien'))->assertOk()->assertSee('BI Tes')->assertSee('Semua cabang');
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $token])->assertOk();

        $this->actingAs($admin)->put(route('konfigurasi.api-klien.update', $klien), ['nama' => 'BI Baru', 'aktif' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($klien->fresh()->aktif);
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $token])->assertUnauthorized();

        $this->actingAs($admin)->put(route('konfigurasi.api-klien.update', $klien), ['nama' => 'BI Baru', 'aktif' => 1, 'kedaluwarsa_pada' => now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('kedaluwarsa_pada');
        $this->actingAs($admin)->put(route('konfigurasi.api-klien.update', $klien), ['nama' => 'BI Baru', 'aktif' => 1]);

        $this->actingAs($admin)->post(route('konfigurasi.api-klien.token', $klien))->assertSessionHas('token_baru');
        $tokenBaru = session('token_baru')['token'];
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $token])->assertUnauthorized(); // token lama mati
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $tokenBaru])->assertOk();

        $this->actingAs($admin)->delete(route('konfigurasi.api-klien.destroy', $klien))->assertSessionHasNoErrors();
        $this->assertNull(ApiKlien::query()->find($klien->id));
        $this->getJson('/api/v1/penjualan', ['Authorization' => 'Bearer ' . $tokenBaru])->assertUnauthorized();
    }
}
