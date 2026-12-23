<?php

namespace App\Services\Procurement;

use App\Models\Pemasok;
use Illuminate\Support\Facades\DB;

/**
 * Rating otomatis vendor (1.0–5.0) dari data GR yang diposting:
 * 50% ketepatan waktu (tanggal terima ≤ estimasi tiba), 30% kesesuaian qty (diterima/dipesan), 20% bebas reject QC.
 * Override manual (`rating_manual`) tetap diprioritaskan saat ditampilkan.
 */
class VendorPerformaService
{
    public function hitung(Pemasok $pemasok): ?float
    {
        $gr = DB::table('penerimaan_barang as g')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'g.pesanan_pembelian_id')
            ->where('p.pemasok_id', $pemasok->id)->where('g.status', 'POSTED')
            ->get(['g.id', 'g.tanggal_penerimaan', 'p.estimasi_tiba']);

        if ($gr->isEmpty()) {
            $pemasok->update(['rating_otomatis' => null]);

            return null;
        }

        $tepat = $gr->filter(fn ($g) => !$g->estimasi_tiba || $g->tanggal_penerimaan <= $g->estimasi_tiba)->count() / $gr->count();

        $agregat = DB::table('penerimaan_barang_item as pi')
            ->whereIn('pi.penerimaan_barang_id', $gr->pluck('id'))
            ->selectRaw('COALESCE(SUM(pi.qty_terima),0) as terima, COALESCE(SUM(pi.qty_reject),0) as reject')->first();

        $dipesan = (float) DB::table('pesanan_pembelian_item as i')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->where('p.pemasok_id', $pemasok->id)->whereIn('p.status', ['PARTIAL_RECEIVED', 'RECEIVED', 'CLOSED'])->sum('i.qty');

        $sesuai = $dipesan > 0 ? min((float) $agregat->terima / $dipesan, 1) : 1;
        $fisik = (float) $agregat->terima + (float) $agregat->reject;
        $bebasReject = $fisik > 0 ? 1 - ((float) $agregat->reject / $fisik) : 1;

        $rating = round(min(max(1 + 4 * (0.5 * $tepat + 0.3 * $sesuai + 0.2 * $bebasReject), 1), 5), 1);
        $pemasok->update(['rating_otomatis' => $rating]);

        return $rating;
    }
}
