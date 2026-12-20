<?php

namespace App\Http\Controllers;

use App\Models\PermintaanBarang;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Menu "Permintaan Barang" lama kini menjadi Purchase Request di modul Purchasing.
 * Route lama dipertahankan (permission, bookmark, sidebar) tetapi diarahkan ke modul baru
 * supaya tidak ada dua alur permintaan paralel dan status tidak bisa diatur manual lagi.
 */
class PermintaanBarangController extends Controller
{
    public function index()
    {
        return redirect()->route('procurement.pr.index');
    }

    public function create()
    {
        return redirect()->route('procurement.pr.create');
    }

    public function show(PermintaanBarang $permintaanBarang)
    {
        return redirect()->route('procurement.pr.show', $permintaanBarang->id);
    }

    public function edit(PermintaanBarang $permintaanBarang)
    {
        return redirect()->route('procurement.pr.edit', $permintaanBarang->id);
    }

    public function store()
    {
        return $this->alihkan();
    }

    public function update(PermintaanBarang $permintaanBarang)
    {
        return $this->alihkan();
    }

    public function destroy(PermintaanBarang $permintaanBarang)
    {
        return $this->alihkan();
    }

    public function pdf(PermintaanBarang $permintaanBarang)
    {
        $this->ensureCabangAccessible((int) $permintaanBarang->cabang_id);
        $permintaanBarang->load(['cabang.perusahaan', 'items.produk', 'pesananPembelian', 'pembuat']);
        $pdf = Pdf::loadView('pdf.pembelian.permintaan', [
            'permintaan' => $permintaanBarang,
        ]);

        return $pdf->download($permintaanBarang->nomor_permintaan . '.pdf');
    }

    private function alihkan()
    {
        return redirect()->route('procurement.pr.index')
            ->with('error', 'Permintaan Barang kini dikelola sebagai Purchase Request di modul Purchasing.');
    }
}
