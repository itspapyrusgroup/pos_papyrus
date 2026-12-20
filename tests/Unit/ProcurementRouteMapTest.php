<?php

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Middleware permission.route menolak (403) route yang belum dipetakan di config/rbac.php.
 * Test ini mencegah route baru lupa dipetakan (penyebab error "permission belum dipetakan").
 */
class ProcurementRouteMapTest extends TestCase
{
    private function permissionUntuk(string $namaRoute): ?string
    {
        $peta = config('rbac.route_permission_map', []);
        if ($langsung = Arr::get($peta, $namaRoute)) {
            return $langsung;
        }
        foreach ($peta as $pola => $permission) {
            if (Str::contains($pola, '*') && Str::is($pola, $namaRoute)) {
                return $permission;
            }
        }

        return null;
    }

    public function test_semua_route_procurement_terpetakan_ke_permission_yang_terdaftar(): void
    {
        $terdaftar = collect(config('rbac.permissions'))->pluck('kode')->all();
        $routes = collect(Route::getRoutes()->getRoutesByName())->keys()->filter(fn ($n) => str_starts_with($n, 'procurement.'));

        $this->assertGreaterThan(20, $routes->count());

        foreach ($routes as $nama) {
            $permission = $this->permissionUntuk($nama);
            $this->assertNotNull($permission, "Route {$nama} belum dipetakan di config/rbac.php");
            $this->assertContains($permission, $terdaftar, "Permission {$permission} (route {$nama}) tidak ada di daftar permissions");
        }
    }

    public function test_modul_procurement_diblokir_di_node_cabang_lokal(): void
    {
        $this->assertContains('procurement.*', (array) config('sync.local_blocked_route_names'));
    }

    public function test_route_lampiran_penjualan_terpetakan(): void
    {
        // Regresi: upload lampiran POS pernah ditolak karena belum dipetakan.
        $this->assertNotNull($this->permissionUntuk('transaksi-penjualan.lampiran'));
        $this->assertNotNull($this->permissionUntuk('transaksi-penjualan.lampiran.download'));
    }
}
