<?php

namespace App\Services\Procurement;

use App\Models\Produk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Pembacaan stok ringkas per lokasi: stok, min/maks, qty dalam pemesanan (outstanding PO), status, dan saran reorder. */
class StokMonitorService
{
    public const AMAN = 'AMAN';
    public const MENIPIS = 'MENIPIS';
    public const HABIS = 'HABIS';

    public const LABEL = ['AMAN' => 'Aman', 'MENIPIS' => 'Menipis', 'HABIS' => 'Habis'];

    /** Query produk BARANG yang dilacak stoknya, dengan kolom stok/min/maks/outstanding/harga untuk satu cabang. */
    public function query(int $cabangId, ?string $kelompok = null): Builder
    {
        $po = "'ORDERED','PARTIAL_RECEIVED'";

        return Produk::query()
            ->with(['kategoriProduk:id,kode,nama', 'satuan:id,nama'])
            ->where('track_stok', true)
            ->when($kelompok, fn ($q) => $q->where('produk.kelompok', $kelompok))
            ->whereHas('kategoriProduk', fn ($q) => $q->where('tipe', 'BARANG'))
            ->select('produk.*')
            ->selectSub("SELECT COALESCE(qty,0) FROM stok_cabang WHERE produk_id = produk.id AND cabang_id = {$cabangId} LIMIT 1", 'stok')
            ->selectSub("SELECT stok_minimum FROM stok_batas WHERE produk_id = produk.id AND cabang_id = {$cabangId} LIMIT 1", 'stok_min')
            ->selectSub("SELECT stok_maksimum FROM stok_batas WHERE produk_id = produk.id AND cabang_id = {$cabangId} LIMIT 1", 'stok_maks')
            ->selectSub(
                "SELECT COALESCE((SELECT SUM(i.qty) FROM pesanan_pembelian_item i JOIN pesanan_pembelian p ON p.id = i.pesanan_pembelian_id "
                . "WHERE i.produk_id = produk.id AND p.cabang_id = {$cabangId} AND p.status IN ({$po})),0) "
                . "- COALESCE((SELECT SUM(pi.qty_terima) FROM penerimaan_barang_item pi JOIN penerimaan_barang g ON g.id = pi.penerimaan_barang_id "
                . "JOIN pesanan_pembelian_item i2 ON i2.id = pi.pesanan_pembelian_item_id JOIN pesanan_pembelian p2 ON p2.id = i2.pesanan_pembelian_id "
                . "WHERE i2.produk_id = produk.id AND p2.cabang_id = {$cabangId} AND p2.status IN ({$po}) AND g.status = 'POSTED'),0) "
                . "+ COALESCE((SELECT SUM(ri.qty) FROM retur_pembelian_item ri JOIN retur_pembelian r ON r.id = ri.retur_pembelian_id "
                . "JOIN penerimaan_barang_item gi ON gi.id = ri.penerimaan_barang_item_id JOIN pesanan_pembelian_item i3 ON i3.id = gi.pesanan_pembelian_item_id "
                . "JOIN pesanan_pembelian p3 ON p3.id = i3.pesanan_pembelian_id WHERE i3.produk_id = produk.id AND p3.cabang_id = {$cabangId} "
                . "AND p3.status IN ({$po}) AND r.dibatalkan_at IS NULL),0)",
                'dalam_pesanan'
            )
            ->selectSub(
                "SELECT h.harga FROM harga_supplier_history h WHERE h.produk_id = produk.id ORDER BY h.tanggal DESC, h.id DESC LIMIT 1",
                'harga_terakhir'
            );
    }

    public function status(float $stok, float $min): string
    {
        if ($stok <= 0) {
            return self::HABIS;
        }

        return ($min > 0 && $stok <= $min) ? self::MENIPIS : self::AMAN;
    }

    /** Qty saran PR: isi sampai maksimum (atau 2× minimum bila maksimum kosong), dikurangi yang sudah dipesan. */
    public function saranQty(float $stok, float $min, float $maks, float $dalamPesanan): float
    {
        $target = $maks > 0 ? $maks : $min * 2;

        return max(round($target - $stok - max($dalamPesanan, 0), 2), 0);
    }

    /** Item di bawah/sama dengan stok minimum (untuk peringatan di beranda), dibatasi cabang yang boleh diakses. */
    public function menipis(array $cabangIds, int $limit = 20)
    {
        return DB::table('stok_batas as b')
            ->join('produk', 'produk.id', '=', 'b.produk_id')
            ->leftJoin('stok_cabang as s', fn ($j) => $j->on('s.produk_id', '=', 'b.produk_id')->on('s.cabang_id', '=', 'b.cabang_id'))
            ->join('cabang', 'cabang.id', '=', 'b.cabang_id')
            ->where('b.stok_minimum', '>', 0)
            ->whereRaw('COALESCE(s.qty,0) <= b.stok_minimum')
            ->when($cabangIds !== [], fn ($q) => $q->whereIn('b.cabang_id', $cabangIds))
            ->orderByRaw('COALESCE(s.qty,0) / b.stok_minimum')
            ->limit($limit)
            ->get(['produk.id as produk_id', 'produk.kode', 'produk.nama', 'cabang.id as cabang_id', 'cabang.nama as cabang',
                DB::raw('COALESCE(s.qty,0) as stok'), 'b.stok_minimum', 'b.stok_maksimum']);
    }
}
