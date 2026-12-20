<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PermintaanBarang;
use App\Services\Procurement\ApprovalService;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approval)
    {
    }

    public function index()
    {
        return view('procurement.approval.index', [
            'daftar' => $this->approval->inbox(auth()->user()),
        ]);
    }

    public function setujui(Request $request, PermintaanBarang $permintaanBarang)
    {
        $data = $request->validate([
            'komentar' => ['nullable', 'string', 'max:1000'],
            'qty_disetujui' => ['nullable', 'array'],
            'qty_disetujui.*' => ['nullable', 'numeric', 'min:0'],
            'catatan_item' => ['nullable', 'array'],
            'catatan_item.*' => ['nullable', 'string', 'max:500'],
        ]);

        $pr = $this->approval->setujui(
            $permintaanBarang,
            $request->user(),
            $data['komentar'] ?? null,
            $data['qty_disetujui'] ?? [],
            $data['catatan_item'] ?? [],
        );

        return redirect()->route('procurement.approval.index')
            ->with('success', $pr->status === PermintaanBarang::STATUS_DISETUJUI
                ? "{$pr->nomor_permintaan} disetujui sepenuhnya."
                : "{$pr->nomor_permintaan} disetujui dan diteruskan ke level berikutnya.");
    }

    public function tolak(Request $request, PermintaanBarang $permintaanBarang)
    {
        $data = $request->validate(['komentar' => ['required', 'string', 'max:1000']], [
            'komentar.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $pr = $this->approval->tolak($permintaanBarang, $request->user(), $data['komentar']);

        return redirect()->route('procurement.approval.index')->with('success', "{$pr->nomor_permintaan} ditolak.");
    }

    public function revisi(Request $request, PermintaanBarang $permintaanBarang)
    {
        $data = $request->validate(['komentar' => ['required', 'string', 'max:1000']], [
            'komentar.required' => 'Komentar revisi wajib diisi.',
        ]);

        $pr = $this->approval->mintaRevisi($permintaanBarang, $request->user(), $data['komentar']);

        return redirect()->route('procurement.approval.index')->with('success', "{$pr->nomor_permintaan} dikembalikan ke pemohon untuk direvisi.");
    }
}
