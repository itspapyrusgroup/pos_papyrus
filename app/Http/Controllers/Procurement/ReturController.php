<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PenerimaanBarang;
use App\Models\ReturPembelian;
use App\Services\Procurement\ReturService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReturController extends Controller
{
    public function __construct(private ReturService $retur)
    {
    }

    public function index(Request $request)
    {
        $q = $this->applyCabangScope(ReturPembelian::query()->with(['pemasok:id,nama', 'penerimaanBarang:id,nomor_penerimaan', 'items.produk:id,nama'])->latest('id'));
        if ($request->filled('q')) {
            $kata = '%' . $request->query('q') . '%';
            $q->where(fn ($w) => $w->where('nomor_retur', 'like', $kata)->orWhereHas('pemasok', fn ($p) => $p->where('nama', 'like', $kata)));
        }

        // GR yang masih punya barang bisa diretur
        $gr = $this->applyCabangScope(PenerimaanBarang::query()->with(['pesananPembelian.pemasok:id,nama', 'items'])
            ->where('status', 'POSTED')->latest('id')->limit(30))->get()
            ->filter(fn ($g) => $g->items->contains(fn ($i) => $this->retur->sisaRetur($i) > 0))->values();

        return view('procurement.retur.index', ['retur' => $q->paginate(15)->withQueryString(), 'grBisaRetur' => $gr]);
    }

    public function create(PenerimaanBarang $penerimaanBarang)
    {
        $this->ensureCabangAccessible((int) $penerimaanBarang->cabang_id);
        if ($penerimaanBarang->status !== 'POSTED') {
            return redirect()->route('procurement.retur.index')->with('error', 'GR ini sudah dibatalkan, tidak bisa diretur.');
        }

        return view('procurement.retur.form', ['gr' => $penerimaanBarang->load(['pesananPembelian.pemasok', 'items.produk', 'cabang']), 'service' => $this->retur]);
    }

    public function store(Request $request, PenerimaanBarang $penerimaanBarang)
    {
        $this->ensureCabangAccessible((int) $penerimaanBarang->cabang_id);
        $data = $request->validate([
            'tanggal_retur' => ['required', 'date', 'before_or_equal:today'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'baris' => ['required', 'array'],
            'baris.*.qty' => ['nullable', 'numeric', 'min:0'],
            'baris.*.alasan' => ['nullable', 'string', 'max:150'],
        ]);
        $r = $this->retur->buat($penerimaanBarang, $data['tanggal_retur'], $data['baris'], $data['catatan'] ?? null, $request->user());

        return redirect()->route('procurement.retur.show', $r->id)->with('success', "Retur {$r->nomor_retur} diposting. Stok berkurang.");
    }

    public function show(ReturPembelian $returPembelian)
    {
        $this->ensureCabangAccessible((int) $returPembelian->cabang_id);

        return view('procurement.retur.show', [
            'retur' => $returPembelian->load(['pemasok', 'cabang', 'penerimaanBarang', 'pesananPembelian', 'items.produk', 'pembuat']),
            'riwayat' => AuditLog::query()->with('user:id,name')->where('entitas', 'retur_pembelian')->where('entitas_id', $returPembelian->id)->orderBy('id')->get(),
        ]);
    }

    public function pdf(ReturPembelian $returPembelian)
    {
        $this->ensureCabangAccessible((int) $returPembelian->cabang_id);
        $returPembelian->load(['cabang.perusahaan', 'pemasok', 'pesananPembelian', 'penerimaanBarang', 'items.produk', 'items.penerimaanBarangItem', 'pembuat']);

        return Pdf::loadView('pdf.pembelian.retur', ['retur' => $returPembelian])->download($returPembelian->nomor_retur . '.pdf');
    }

    public function batal(Request $request, ReturPembelian $returPembelian)
    {
        $this->ensureCabangAccessible((int) $returPembelian->cabang_id);
        $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        $this->retur->batal($returPembelian, $request->input('alasan'), $request->user());

        return redirect()->route('procurement.retur.show', $returPembelian->id)->with('success', 'Retur dibatalkan dan stok dikembalikan.');
    }
}
