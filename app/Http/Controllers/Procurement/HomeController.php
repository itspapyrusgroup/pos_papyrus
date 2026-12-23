<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PermintaanBarang;
use App\Services\Procurement\ApprovalService;
use App\Services\Procurement\BudgetService;

class HomeController extends Controller
{
    public function index(ApprovalService $approval, BudgetService $budget)
    {
        $user = auth()->user();
        $saya = PermintaanBarang::query()->where('dibuat_oleh', $user->id)->with('items');

        $periode = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) request('periode')) ? request('periode') : BudgetService::periode();
        $perusahaanId = request()->integer('perusahaan_id') ?: null;
        $cabangId = request()->integer('cabang_id') ?: null;
        $diizinkan = $this->accessibleCabangIds();
        $batas = $this->hasCabangRestriction();
        if ($cabangId && $batas && !in_array($cabangId, $diizinkan, true)) {
            $cabangId = null;
        }
        $cabangIds = $cabangId ? [$cabangId] : ($batas ? $diizinkan : null); // null = semua cabang

        $menungguSemua = PermintaanBarang::query()->visibleTo($user)->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%')
            ->when($perusahaanId, fn ($q) => $q->where('perusahaan_id', $perusahaanId))
            ->when($cabangId, fn ($q) => $q->where('cabang_id', $cabangId));
        $poFilter = fn ($q) => $q->when($perusahaanId, fn ($w) => $w->where('perusahaan_id', $perusahaanId))
            ->when($cabangIds !== null, fn ($w) => $w->whereIn('cabang_id', $cabangIds));
        $poAktif = $poFilter(\App\Models\PesananPembelian::query()->whereIn('status', ['ORDERED', 'PARTIAL_RECEIVED']));

        // Realisasi vs pagu per kategori (komitmen = PO terbit; aktual = GR).
        $ringkasan = collect($budget->ringkasan($periode, $perusahaanId, $cabangIds));
        $totalPagu = (float) $ringkasan->whereNotNull('pagu')->sum('pagu');
        $komitmenBerpagu = (float) $ringkasan->whereNotNull('pagu')->sum('komitmen');
        $pengeluaran = (float) $ringkasan->sum('komitmen');

        // Tugas saya, sesuai izin.
        $tugas = [];
        if ($user->hasPermission('procurement.approval.approve')) {
            $tugas[] = ['ikon' => 'bi-check2-square', 'warna' => '#d97706', 'judul' => 'PR menunggu persetujuan saya', 'jumlah' => $approval->inboxCount($user), 'url' => route('procurement.approval.index')];
        }
        if ($user->hasPermission('procurement.po.manage')) {
            $tugas[] = ['ikon' => 'bi-file-earmark-text', 'warna' => '#2563eb', 'judul' => 'PO draft yang perlu diterbitkan', 'jumlah' => $poFilter(\App\Models\PesananPembelian::query()->where('status', 'DRAFT'))->count(), 'url' => route('procurement.po.index', ['status' => 'DRAFT'])];
            $tugas[] = ['ikon' => 'bi-cart-plus', 'warna' => '#7c3aed', 'judul' => 'PR disetujui siap dibuat PO', 'jumlah' => PermintaanBarang::query()->whereIn('status', [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO])->count(), 'url' => route('procurement.po.antrean')];
        }
        if ($user->hasPermission('procurement.gr.manage')) {
            $tugas[] = ['ikon' => 'bi-box-seam', 'warna' => '#059669', 'judul' => 'PO menunggu barang diterima', 'jumlah' => (clone $poAktif)->count(), 'url' => route('procurement.gr.index')];
        }
        if ($user->hasPermission('procurement.distribusi.confirm')) {
            $tugas[] = ['ikon' => 'bi-truck', 'warna' => '#0891b2', 'judul' => 'Distribusi menunggu konfirmasi',
                'jumlah' => \App\Models\Distribusi::query()->where('status', \App\Models\Distribusi::DIKIRIM)
                    ->when($batas, fn ($q) => $q->whereIn('cabang_tujuan_id', $diizinkan))->count(),
                'url' => route('procurement.distribusi.index', ['status' => \App\Models\Distribusi::DIKIRIM])];
        }

        // Semua user: barang yang dikirim ke PR milik sendiri atau cabang yang bisa diakses.
        $jumlahTerima = \App\Models\Distribusi::query()->where('status', \App\Models\Distribusi::DIKIRIM)
            ->where(function ($q) use ($user, $diizinkan) {
                $q->whereHas('permintaanBarang', fn ($p) => $p->where('dibuat_oleh', $user->id));
                if (!empty($diizinkan)) { $q->orWhereIn('cabang_tujuan_id', $diizinkan); }
            })->count();
        if ($jumlahTerima > 0) {
            $tugas[] = ['ikon' => 'bi-box-arrow-in-down', 'warna' => '#0891b2', 'judul' => 'Barang menunggu konfirmasi saya',
                'jumlah' => $jumlahTerima, 'url' => route('procurement.distribusi.terima')];
        }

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
            'ringkasan' => $ringkasan,
            'periode' => $periode,
            'perusahaanId' => $perusahaanId,
            'cabangId' => $cabangId,
            'perusahaanList' => \App\Models\Perusahaan::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'cabangList' => \App\Models\Cabang::query()->when($batas, fn ($q) => $q->whereIn('id', $diizinkan))->where('status', true)->orderBy('nama')->get(['id', 'nama']),
            'tugas' => $tugas,
            'antreanPr' => PermintaanBarang::query()->visibleTo($user)->with(['departemen', 'pembuat', 'items'])->latest('id')->limit(5)->get(),
            'logGudang' => $logGudang,
            'produkLog' => $produkLog,
            'kpi' => [
                'pengeluaran' => $pengeluaran,
                'pagu' => $totalPagu,
                'sisa_pagu' => $totalPagu - $komitmenBerpagu,
                'pct_pagu' => $totalPagu > 0 ? round($komitmenBerpagu / $totalPagu * 100, 1) : null,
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
