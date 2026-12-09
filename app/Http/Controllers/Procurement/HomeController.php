<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PermintaanBarang;
use App\Services\Procurement\ApprovalService;

class HomeController extends Controller
{
    public function index(ApprovalService $approval)
    {
        $user = auth()->user();
        $saya = PermintaanBarang::query()->where('dibuat_oleh', $user->id);

        $menungguSemua = PermintaanBarang::query()->visibleTo($user)->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%');
        $poAktif = $this->applyCabangScope(\App\Models\PesananPembelian::query()->whereIn('status', ['ORDERED', 'PARTIAL_RECEIVED']));
        $poBulanIni = $this->applyCabangScope(\App\Models\PesananPembelian::query()->whereIn('status', ['ORDERED', 'PARTIAL_RECEIVED', 'RECEIVED', 'CLOSED'])
            ->whereYear('tanggal_po', now()->year)->whereMonth('tanggal_po', now()->month));

        // Realisasi (komitmen PO terbit bulan ini) per kategori budget, lewat baris PR asal.
        $realisasi = \Illuminate\Support\Facades\DB::table('pesanan_pembelian_item as i')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->join('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
            ->join('permintaan_barang as pr', 'pr.id', '=', 'pi.permintaan_barang_id')
            ->leftJoin('kategori_budget as k', 'k.id', '=', 'pr.kategori_budget_id')
            ->whereIn('p.status', ['ORDERED', 'PARTIAL_RECEIVED', 'RECEIVED', 'CLOSED'])
            ->whereYear('p.tanggal_po', now()->year)->whereMonth('p.tanggal_po', now()->month)
            ->when($this->hasCabangRestriction(), fn ($q) => $q->whereIn('p.cabang_id', $this->accessibleCabangIds()))
            ->groupBy('k.id', 'k.nama')
            ->selectRaw("COALESCE(k.nama, 'Tanpa kategori') as nama, SUM(i.subtotal) as total")
            ->orderByDesc('total')->get();

        $logGudang = \App\Models\KartuStok::query()
            ->where('tipe_mutasi', 'PEMBELIAN')->where('qty_masuk', '>', 0)
            ->when($this->hasCabangRestriction(), fn ($q) => $q->whereIn('cabang_id', $this->accessibleCabangIds()))
            ->latest('tanggal_mutasi')->limit(5)->get();
        $produkLog = \App\Models\Produk::query()->with('satuan')->whereIn('id', $logGudang->pluck('produk_id'))->get()->keyBy('id');

        $stokMenipis = $user->hasPermission('procurement.stok.read')
            ? app(\App\Services\Procurement\StokMonitorService::class)->menipis($this->accessibleCabangIds(), 8)
            : collect();

        return view('procurement.home', [
            'stokMenipis' => $stokMenipis,
            'realisasi' => $realisasi,
            'antreanPr' => PermintaanBarang::query()->visibleTo($user)->with(['departemen', 'pembuat', 'items'])->latest('id')->limit(5)->get(),
            'logGudang' => $logGudang,
            'produkLog' => $produkLog,
            'kpi' => [
                'pengeluaran' => (float) $poBulanIni->sum('grand_total'),
                'pr_menunggu' => (clone $menungguSemua)->count(),
                'pr_menunggu_nilai' => (float) (clone $menungguSemua)->sum('total_estimasi'),
                'po_aktif' => (clone $poAktif)->count(),
                'po_aktif_nilai' => (float) (clone $poAktif)->sum('grand_total'),
            ],
            'inbox' => $user->hasPermission('procurement.approval.approve') ? $approval->inbox($user)->take(5) : collect(),
            'perluRevisi' => (clone $saya)->where('status', PermintaanBarang::STATUS_REVISI)->latest('id')->get(),
            'draft' => (clone $saya)->where('status', PermintaanBarang::STATUS_DRAFT)->latest('id')->limit(5)->get(),
            'menunggu' => (clone $saya)->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%')->latest('id')->limit(5)->get(),
        ]);
    }
}
