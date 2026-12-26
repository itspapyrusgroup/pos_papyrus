<?php

use App\Http\Controllers\Api\SyncInboundController;
use App\Http\Controllers\Api\SyncBootstrapController;
use Illuminate\Support\Facades\Route;

Route::middleware(['sync.ip', 'throttle:sync-api'])->group(function () {
    Route::post('/sync/push', [SyncInboundController::class, 'push'])->name('api.sync.push');
    Route::get('/sync/bootstrap/master', [SyncBootstrapController::class, 'master'])->name('api.sync.bootstrap.master');
    Route::post('/sync/pull/master', [SyncBootstrapController::class, 'masterIncremental'])->name('api.sync.pull.master');
});

// API baca-saja untuk aplikasi eksternal (token per aplikasi: php artisan api:klien buat "Nama").
Route::prefix('v1')->middleware(['api.klien', 'throttle:api-klien'])->group(function () {
    Route::get('/penjualan', [\App\Http\Controllers\Api\V1\PenjualanController::class, 'index'])->name('api.v1.penjualan.index');
    Route::get('/penjualan/ko/{nomorKo}', [\App\Http\Controllers\Api\V1\PenjualanController::class, 'showKo'])->name('api.v1.penjualan.ko');
    Route::get('/penjualan/{nomorSo}', [\App\Http\Controllers\Api\V1\PenjualanController::class, 'show'])->name('api.v1.penjualan.show');
});
