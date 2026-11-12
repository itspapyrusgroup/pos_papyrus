<?php

namespace App\Http\Controllers;

use App\Models\PesananPenjualanItem;
use App\Services\XlsxExportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LaporanRekapPenjualanController extends Controller
{
    public function index(Request $request)
    {
        $cabangId = $this->resolveCabangFilter($request);
        $dateFrom = $request->input('date_from', now()->startOfMonth()->toDateString());
        $dateTo = $request->input('date_to', now()->toDateString());
        $allowedCabangIds = $this->accessibleCabangIds();
        $baseQuery = PesananPenjualanItem::query()->where('is_void', false);

        if ($allowedCabangIds) {
            $baseQuery->whereIn('cabang_id', $allowedCabangIds);
        }
        if ($cabangId) {
            $baseQuery->where('cabang_id', $cabangId);
        }
        if ($dateFrom || $dateTo) {
            $baseQuery->whereHas('pesananPenjualan', function (Builder $query) use ($dateFrom, $dateTo) {
                if ($dateFrom) {
                    $query->whereDate('created_at', '>=', $dateFrom);
                }
                if ($dateTo) {
                    $query->whereDate('created_at', '<=', $dateTo);
                }
            });
        }
        if ($request->filled('no_ko')) {
            $keyword = trim((string) $request->input('no_ko'));
            $baseQuery->whereHas('pesananPenjualan.kantongOrder', fn (Builder $query) => $query->where('nomor_ko', 'like', '%' . $keyword . '%'));
        }

        $barangJasaQuery = (clone $baseQuery)->whereNull('paket_id')->whereNotNull('produk_id');
        if ($request->filled('produk')) {
            $keyword = trim((string) $request->input('produk'));
            $barangJasaQuery->whereHas('produk', fn (Builder $query) => $query->where('nama', 'like', '%' . $keyword . '%')->orWhere('kode', 'like', '%' . $keyword . '%'));
        }
        $paketQuery = (clone $baseQuery)->whereNotNull('paket_id');
        if ($request->filled('paket')) {
            $keyword = trim((string) $request->input('paket'));
            $paketQuery->whereHas('paket', fn (Builder $query) => $query->where('nama', 'like', '%' . $keyword . '%')->orWhere('kode', 'like', '%' . $keyword . '%'));
        }

        $netSubtotal = $this->netSubtotalPerItemSql();
        $barangJasaRows = (clone $barangJasaQuery)
            ->with(['produk.satuan', 'produk.kategoriProduk'])
            ->select('produk_id', DB::raw('SUM(qty) as total_qty'), DB::raw("SUM({$netSubtotal}) as total_subtotal"), DB::raw('COUNT(*) as jumlah_transaksi'))
            ->groupBy('produk_id')->orderByDesc('total_qty')->get();
        $barangRows = (clone $barangJasaQuery)
            ->where(function (Builder $query) {
                $query->whereHas('produk.kategoriProduk', fn (Builder $category) => $category->where('tipe', 'BARANG'))
                    ->orWhereDoesntHave('produk.kategoriProduk');
            })
            ->with(['produk.satuan', 'produk.kategoriProduk'])
            ->select('produk_id', DB::raw('SUM(qty) as total_qty'), DB::raw("SUM({$netSubtotal}) as total_subtotal"), DB::raw('COUNT(*) as jumlah_transaksi'))
            ->groupBy('produk_id')->orderByDesc('total_qty')->get();
        $jasaRows = (clone $barangJasaQuery)
            ->whereHas('produk.kategoriProduk', fn (Builder $category) => $category->where('tipe', 'JASA'))
            ->with(['produk.satuan', 'produk.kategoriProduk'])
            ->select('produk_id', DB::raw('SUM(qty) as total_qty'), DB::raw("SUM({$netSubtotal}) as total_subtotal"), DB::raw('COUNT(*) as jumlah_transaksi'))
            ->groupBy('produk_id')->orderByDesc('total_qty')->get();
        $paketRows = (clone $paketQuery)
            ->with('paket')
            ->select('paket_id', DB::raw('SUM(qty) as total_qty'), DB::raw("SUM(diskon + subtotal - ({$netSubtotal})) as total_diskon"), DB::raw("SUM({$netSubtotal}) as total_subtotal"), DB::raw('COUNT(*) as jumlah_baris'), DB::raw('COUNT(DISTINCT pesanan_penjualan_id) as jumlah_transaksi'))
            ->groupBy('paket_id')->orderByDesc('total_qty')->get();

        $barangJasaSummary = ['produk' => $barangJasaRows->count(), 'qty' => (float) $barangJasaRows->sum('total_qty'), 'subtotal' => (float) $barangJasaRows->sum('total_subtotal')];
        $barangSummary = ['produk' => $barangRows->count(), 'qty' => (float) $barangRows->sum('total_qty'), 'subtotal' => (float) $barangRows->sum('total_subtotal')];
        $jasaSummary = ['produk' => $jasaRows->count(), 'qty' => (float) $jasaRows->sum('total_qty'), 'subtotal' => (float) $jasaRows->sum('total_subtotal')];
        $paketSummary = ['paket' => $paketRows->count(), 'qty' => (float) $paketRows->sum('total_qty'), 'transaksi' => (int) (clone $paketQuery)->distinct()->count('pesanan_penjualan_id'), 'subtotal' => (float) $paketRows->sum('total_subtotal')];
        $gabunganSummary = [
            'jenis' => $barangJasaSummary['produk'] + $paketSummary['paket'],
            'qty' => $barangJasaSummary['qty'] + $paketSummary['qty'],
            'subtotal' => $barangJasaSummary['subtotal'] + $paketSummary['subtotal'],
        ];

        if ($request->boolean('export_xlsx')) {
            $rows = [];
            foreach ($barangJasaRows as $row) {
                $kategori = strtoupper((string) $row->produk?->kategoriProduk?->tipe) === 'JASA' ? 'Jasa' : 'Barang';
                $rows[] = [$kategori, $row->produk?->kode ?? '-', $row->produk?->nama ?? 'Produk dihapus', $row->produk?->satuan?->nama ?? '-', (float) $row->total_qty, (int) $row->jumlah_transaksi, 0, 0, (float) $row->total_subtotal];
            }
            foreach ($paketRows as $row) {
                $rows[] = ['Paket', $row->paket?->kode ?? '-', $row->paket?->nama ?? 'Paket dihapus', '-', (float) $row->total_qty, (int) $row->jumlah_baris, (int) $row->jumlah_transaksi, (float) $row->total_diskon, (float) $row->total_subtotal];
            }

            return app(XlsxExportService::class)->download(
                'rekap-penjualan-' . now()->format('Ymd-His') . '.xlsx',
                ['Kategori', 'Kode', 'Nama', 'Satuan', 'Qty Terjual', 'Jumlah Baris', 'Jumlah Transaksi', 'Total Diskon', 'Total Penjualan'],
                $rows,
                'Rekap Penjualan'
            );
        }

        if ($request->boolean('export_pdf')) {
            return Pdf::loadView('pdf.laporan-rekap-penjualan', compact(
                'barangRows', 'jasaRows', 'paketRows', 'barangSummary', 'jasaSummary', 'paketSummary', 'gabunganSummary', 'dateFrom', 'dateTo'
            ))->setPaper('a4', 'landscape')->download('rekap-penjualan-' . now()->format('Ymd-His') . '.pdf');
        }

        return view('pages.pos.laporan-rekap-penjualan', [
            'barangJasaRows' => $barangJasaRows,
            'barangRows' => $barangRows,
            'jasaRows' => $jasaRows,
            'paketRows' => $paketRows,
            'cabangs' => $this->accessibleCabangQuery()->get(['id', 'nama']),
            'barangJasaSummary' => $barangJasaSummary,
            'barangSummary' => $barangSummary,
            'jasaSummary' => $jasaSummary,
            'paketSummary' => $paketSummary,
            'gabunganSummary' => $gabunganSummary,
            'selectedCabangId' => $cabangId,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    private function netSubtotalPerItemSql(): string
    {
        $itemSubtotal = 'pesanan_penjualan_item.subtotal';
        $orderId = 'pesanan_penjualan_item.pesanan_penjualan_id';
        $activeItemsSubtotal = "(SELECT COALESCE(SUM(ppi_alloc.subtotal), 0) FROM pesanan_penjualan_item as ppi_alloc WHERE ppi_alloc.pesanan_penjualan_id = {$orderId} AND ppi_alloc.is_void = 0)";
        $orderTotal = "(SELECT COALESCE(pz_alloc.total, 0) FROM pesanan_penjualan as pz_alloc WHERE pz_alloc.id = {$orderId})";

        return "CASE WHEN {$activeItemsSubtotal} > 0 THEN {$itemSubtotal} * {$orderTotal} / {$activeItemsSubtotal} ELSE 0 END";
    }
}
