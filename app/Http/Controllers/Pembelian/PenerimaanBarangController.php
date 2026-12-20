<?php

namespace App\Http\Controllers\Pembelian;

use App\Http\Controllers\Controller;
use App\Models\KartuStok;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanBarangItem;
use App\Models\PesananPembelian;
use App\Models\StokCabang;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PenerimaanBarangController extends Controller
{
    public function index(Request $request)
    {
        $query = PenerimaanBarang::query()->with(['pesananPembelian.pemasok', 'cabang'])->latest('id');

        if ($request->filled('nomor_penerimaan')) {
            $query->where('nomor_penerimaan', 'like', '%' . $request->nomor_penerimaan . '%');
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return view('pages.master.pembelian.penerimaan.index', [
            'penerimaanList' => $query->paginate(10)->withQueryString(),
        ]);
    }

    public function create()
    {
        // Penerimaan barang kini lewat modul Purchasing (parsial, QC, foto, mutasi stok terpusat) — tidak ada dua alur paralel.
        if (auth()->user()?->hasPermission('procurement.gr.manage')) {
            return redirect()->route('procurement.gr.index');
        }

        return redirect()->route('pembelian.penerimaan')->with('error', 'Penerimaan barang kini lewat modul Purchasing. Hubungi admin untuk akses.');
    }

    public function store(Request $request)
    {
        return redirect()->route('pembelian.penerimaan')->with('error', 'Penerimaan barang dicatat lewat modul Purchasing (menu Penerimaan Barang).');
    }

    public function show(PenerimaanBarang $penerimaanBarang)
    {
        $penerimaanBarang->load([
            'cabang.perusahaan',
            'pesananPembelian.pemasok',
            'items.produk',
            'items.pesananPembelianItem',
            'pembuat',
        ]);

        $penerimaanBarang->loadSum('items', 'qty_terima');

        return view('pages.master.pembelian.penerimaan.show', [
            'penerimaan' => $penerimaanBarang,
        ]);
    }

    public function pdf(PenerimaanBarang $penerimaanBarang)
    {
        $penerimaanBarang->load([
            'cabang.perusahaan',
            'pesananPembelian.pemasok',
            'items.produk',
            'items.pesananPembelianItem',
            'pembuat',
        ]);

        $pdf = Pdf::loadView('pdf.pembelian.penerimaan', [
            'penerimaan' => $penerimaanBarang,
        ]);

        return $pdf->download($penerimaanBarang->nomor_penerimaan . '.pdf');
    }
}
