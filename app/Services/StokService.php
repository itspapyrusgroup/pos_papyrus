<?php

namespace App\Services;

use App\Models\KartuStok;
use App\Models\StokCabang;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu mutasi stok untuk modul Purchasing: stok_cabang + kartu_stok diubah dalam satu transaksi dengan row lock.
 * Controller POS lama masih menulis stok sendiri-sendiri; ini fondasi untuk konsolidasi bertahap.
 */
class StokService
{
    public function masuk(int $produkId, int $cabangId, float $qty, string $tipe, string $refTipe, int $refId, ?string $catatan = null): KartuStok
    {
        return $this->mutasi($produkId, $cabangId, $qty, 0, $tipe, $refTipe, $refId, $catatan);
    }

    /** @throws ValidationException bila saldo akan negatif (kecuali $izinMinus) */
    public function keluar(int $produkId, int $cabangId, float $qty, string $tipe, string $refTipe, int $refId, ?string $catatan = null, bool $izinMinus = false): KartuStok
    {
        return $this->mutasi($produkId, $cabangId, 0, $qty, $tipe, $refTipe, $refId, $catatan, $izinMinus);
    }

    public function saldo(int $produkId, int $cabangId): float
    {
        return (float) StokCabang::query()->where(['produk_id' => $produkId, 'cabang_id' => $cabangId])->value('qty');
    }

    private function mutasi(int $produkId, int $cabangId, float $masuk, float $keluar, string $tipe, string $refTipe, int $refId, ?string $catatan, bool $izinMinus = false): KartuStok
    {
        if ($masuk < 0 || $keluar < 0 || ($masuk == 0 && $keluar == 0)) {
            throw ValidationException::withMessages(['stok' => 'Qty mutasi stok tidak valid.']);
        }

        return DB::transaction(function () use ($produkId, $cabangId, $masuk, $keluar, $tipe, $refTipe, $refId, $catatan, $izinMinus) {
            StokCabang::query()->firstOrCreate(['produk_id' => $produkId, 'cabang_id' => $cabangId], ['qty' => 0]);
            $stok = StokCabang::query()->where(['produk_id' => $produkId, 'cabang_id' => $cabangId])->lockForUpdate()->first();

            $saldo = round((float) $stok->qty + $masuk - $keluar, 2);
            if ($saldo < 0 && !$izinMinus) {
                throw ValidationException::withMessages(['stok' => 'Stok tidak mencukupi (saldo akan menjadi ' . $saldo . ').']);
            }

            $stok->update(['qty' => $saldo]);

            return KartuStok::query()->create([
                'produk_id' => $produkId,
                'cabang_id' => $cabangId,
                'tipe_mutasi' => $tipe,
                'referensi_tipe' => $refTipe,
                'referensi_id' => $refId,
                'qty_masuk' => $masuk,
                'qty_keluar' => $keluar,
                'saldo_akhir' => $saldo,
                'catatan' => $catatan,
                'tanggal_mutasi' => now(),
            ]);
        });
    }
}
