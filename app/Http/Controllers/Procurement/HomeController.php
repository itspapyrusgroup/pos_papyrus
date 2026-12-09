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

        return view('procurement.home', [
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
