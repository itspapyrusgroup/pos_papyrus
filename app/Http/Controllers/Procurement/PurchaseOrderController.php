<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\HargaSupplierHistory;
use App\Models\Pemasok;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\PesananPembelian;
use App\Models\Produk;
use App\Services\Procurement\PurchaseOrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $po)
    {
    }

    public function index(Request $request)
    {
        $query = $this->applyCabangScope(PesananPembelian::query()
            ->with(['pemasok:id,nama,top_kode', 'perusahaan:id,nama', 'cabang:id,nama', 'items.produk:id,nama'])
            ->latest('id'));

        if ($request->filled('q')) {
            $cari = '%' . $request->input('q') . '%';
            $query->where(fn ($w) => $w->where('nomor_po', 'like', $cari)
                ->orWhereHas('pemasok', fn ($p) => $p->where('nama', 'like', $cari)));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->boolean('terlambat')) {
            $query->whereIn('status', [PesananPembelian::DITERBITKAN, PesananPembelian::SEBAGIAN])->whereDate('estimasi_tiba', '<', today());
        }

        $daftar = $query->paginate(15)->withQueryString();
        $diterima = \Illuminate\Support\Facades\DB::table('penerimaan_barang_item as pi')
            ->join('pesanan_pembelian_item as i', 'i.id', '=', 'pi.pesanan_pembelian_item_id')
            ->whereIn('i.pesanan_pembelian_id', $daftar->getCollection()->pluck('id'))
            ->groupBy('i.pesanan_pembelian_id')
            ->selectRaw('i.pesanan_pembelian_id as po_id, SUM(pi.qty_terima) as total')
            ->pluck('total', 'po_id');

        return view('procurement.po.index', [
            'daftar' => $daftar,
            'diterima' => $diterima,
            'jumlahSiapPo' => $this->antreanQuery()->count(),
        ]);
    }

    /** Baris PR yang sudah disetujui dan masih punya sisa qty untuk di-PO (lintas PR, untuk konsolidasi). */
    public function antrean(Request $request)
    {
        $items = $this->antreanQuery()
            ->with(['permintaanBarang.cabang:id,nama', 'permintaanBarang.pembuat:id,name', 'produk:id,kode,nama'])
            ->when($request->filled('pr_id'), fn ($q) => $q->where('permintaan_barang_id', (int) $request->input('pr_id')))
            ->orderBy('permintaan_barang_id')->orderBy('id')
            ->get();

        return view('procurement.po.antrean', [
            'perPr' => $items->groupBy('permintaan_barang_id'),
            'service' => $this->po,
            'prDipilih' => $request->input('pr_id'),
        ]);
    }

    public function bandingkan(Request $request)
    {
        $ids = collect($request->input('item', []))->map(fn ($v) => (int) $v)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return redirect()->route('procurement.po.antrean')->with('error', 'Pilih minimal satu baris PR.');
        }

        $items = $this->antreanQuery()
            ->with(['permintaanBarang.cabang:id,nama', 'produk.satuan'])
            ->whereIn('id', $ids)->get();
        if ($items->isEmpty()) {
            return redirect()->route('procurement.po.antrean')->with('error', 'Baris yang dipilih sudah tidak tersedia untuk di-PO.');
        }

        $vendors = Pemasok::query()->where('status', true)->orderBy('nama')->get();

        $baris = $items->map(function (PermintaanBarangItem $item) use ($vendors) {
            $opsi = $vendors->map(function (Pemasok $v) use ($item) {
                $riwayat = $this->po->hargaTerakhir($item->produk_id, 3, $v->id);

                return [
                    'vendor' => $v,
                    'harga' => $riwayat->pluck('harga')->map(fn ($h) => (float) $h)->all(),
                    'terakhir' => $riwayat->first()?->harga !== null ? (float) $riwayat->first()->harga : null,
                    'tanggal' => $riwayat->first()?->tanggal,
                ];
            })->filter(fn ($o) => $o['terakhir'] !== null)->values();

            $termurah = $opsi->sortBy('terakhir')->first()['vendor']->id ?? null;
            $tercepat = $opsi->sortBy(fn ($o) => $o['vendor']->lead_time_hari)->first()['vendor']->id ?? null;

            $default = $item->pemasok_usulan_id ?: $termurah;
            $hargaDefault = $opsi->firstWhere('vendor.id', $default)['terakhir'] ?? (float) $item->harga_estimasi;

            return compact('item', 'opsi', 'termurah', 'tercepat', 'default', 'hargaDefault');
        });

        return view('procurement.po.bandingkan', [
            'baris' => $baris,
            'vendors' => $vendors,
            'cabangList' => $this->accessibleCabangQuery()->get(['id', 'nama']),
            'cabangDefault' => $items->first()->permintaanBarang->cabang_id,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'cabang_id' => ['required', 'integer', 'exists:cabang,id'],
            'baris' => ['required', 'array', 'min:1'],
            'baris.*.item_id' => ['required', 'integer'],
            'baris.*.pilih' => ['nullable'],
            'baris.*.qty' => ['required', 'numeric', 'min:0'],
            'baris.*.pemasok_id' => ['nullable', 'integer'],
            'baris.*.harga' => ['nullable', 'numeric', 'min:0'],
            'baris.*.diskon' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->ensureCabangAccessible((int) $data['cabang_id']);

        $dipilih = collect($data['baris'])->filter(fn ($b) => !empty($b['pilih']) && (float) $b['qty'] > 0)->values()->all();
        foreach ($dipilih as $b) {
            if (empty($b['pemasok_id'])) {
                return back()->withInput()->with('error', 'Pilih vendor untuk setiap baris yang dicentang.');
            }
        }

        $daftarPo = $this->po->buatDraft($dipilih, (int) $data['cabang_id'], $request->user());

        if ($daftarPo->count() === 1) {
            return redirect()->route('procurement.po.show', $daftarPo->first()->id)->with('success', 'Draft PO dibuat. Periksa lalu terbitkan.');
        }

        return redirect()->route('procurement.po.index')
            ->with('success', $daftarPo->count() . ' draft PO dibuat (' . $daftarPo->pluck('nomor_po')->implode(', ') . ').');
    }

    public function show(PesananPembelian $pesananPembelian)
    {
        $po = $this->muat($pesananPembelian);
        $wa = null;
        if ($po->status !== PesananPembelian::DRAFT && $po->pemasok->whatsapp) {
            $tautan = URL::temporarySignedRoute('po.pdf-publik', now()->addDays((int) config('procurement.tautan_po_hari')), ['pesananPembelian' => $po->id]);
            $nomor = preg_replace('/\D/', '', $po->pemasok->whatsapp);
            $nomor = str_starts_with($nomor, '0') ? '62' . substr($nomor, 1) : $nomor;
            $pesan = "Halo {$po->pemasok->nama}, berikut Purchase Order {$po->nomor_po} dari {$po->perusahaan?->nama}.\nTotal Rp "
                . number_format($po->grand_total, 0, ',', '.') . ". Estimasi tiba " . ($po->estimasi_tiba?->format('d/m/Y') ?? '-') . ".\nPDF: {$tautan}";
            $wa = 'https://wa.me/' . $nomor . '?text=' . rawurlencode($pesan);
        }

        return view('procurement.po.show', [
            'po' => $po,
            'wa' => $wa,
            'riwayat' => \App\Models\AuditLog::query()->with('user:id,name')
                ->where('entitas', 'pesanan_pembelian')->where('entitas_id', $po->id)->orderBy('id')->get(),
        ]);
    }

    public function edit(PesananPembelian $pesananPembelian)
    {
        $po = $this->muat($pesananPembelian);
        if (!$po->bisaDiedit()) {
            return redirect()->route('procurement.po.show', $po->id)->with('error', 'PO yang sudah diterbitkan tidak bisa diedit.');
        }

        return view('procurement.po.edit', [
            'po' => $po,
            'service' => $this->po,
            'cabangList' => $this->accessibleCabangQuery()->get(['id', 'nama']),
        ]);
    }

    public function update(Request $request, PesananPembelian $pesananPembelian)
    {
        $this->muat($pesananPembelian);
        $data = $request->validate([
            'cabang_id' => ['required', 'integer', 'exists:cabang,id'],
            'tanggal_po' => ['required', 'date'],
            'estimasi_tiba' => ['nullable', 'date', 'after_or_equal:tanggal_po'],
            'top_kode' => ['required', Rule::in(array_keys(config('procurement.top')))],
            'catatan_supplier' => ['nullable', 'string'],
            'catatan' => ['nullable', 'string'],
            'diskon' => ['nullable', 'numeric', 'min:0'],
            'ongkir' => ['nullable', 'numeric', 'min:0'],
            'biaya_lain' => ['nullable', 'numeric', 'min:0'],
            'nama_toko' => ['nullable', 'string', 'max:150'],
            'nomor_pesanan_marketplace' => ['nullable', 'string', 'max:100'],
            'link_pesanan' => ['nullable', 'url', 'max:500'],
            'bukti_bayar' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'baris' => ['required', 'array'],
            'baris.*.qty' => ['required', 'numeric', 'min:0'],
            'baris.*.harga' => ['required', 'numeric', 'min:0'],
            'baris.*.diskon' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->ensureCabangAccessible((int) $data['cabang_id']);

        $header = collect($data)->except(['baris', 'bukti_bayar'])->all();
        $header['ppn_aktif'] = $request->boolean('ppn_aktif');
        foreach (['diskon', 'ongkir', 'biaya_lain'] as $k) {
            $header[$k] = (float) ($header[$k] ?? 0);
        }

        if ($request->hasFile('bukti_bayar')) {
            $file = $request->file('bukti_bayar');
            $header['bukti_bayar_path'] = $file->store('procurement/bukti-bayar', 'local');
            $header['bukti_bayar_nama'] = $file->getClientOriginalName();
        }

        $this->po->simpanDraft($pesananPembelian, $header, $data['baris'], $request->user());

        return redirect()->route('procurement.po.show', $pesananPembelian->id)->with('success', 'Draft PO disimpan.');
    }

    public function terbitkan(Request $request, PesananPembelian $pesananPembelian)
    {
        $this->muat($pesananPembelian);
        $po = $this->po->terbitkan($pesananPembelian, $request->user());

        return redirect()->route('procurement.po.show', $po->id)->with('success', "PO {$po->nomor_po} diterbitkan.");
    }

    public function batalkan(Request $request, PesananPembelian $pesananPembelian)
    {
        $this->muat($pesananPembelian);
        $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        $po = $this->po->batalkan($pesananPembelian, $request->input('alasan'), $request->user());

        return redirect()->route('procurement.po.show', $po->id)->with('success', "PO {$po->nomor_po} dibatalkan.");
    }

    public function revisi(Request $request, PesananPembelian $pesananPembelian)
    {
        $this->muat($pesananPembelian);
        $baru = $this->po->revisi($pesananPembelian, $request->user());

        return redirect()->route('procurement.po.edit', $baru->id)->with('success', "Draft revisi {$baru->nomor_po} dibuat. Ubah lalu terbitkan.");
    }

    public function pdf(PesananPembelian $pesananPembelian)
    {
        $po = $this->muat($pesananPembelian);

        return $this->renderPdf($po)->download($this->namaBerkas($po));
    }

    /** Tautan bertanda tangan (signed URL) yang dibagikan ke vendor lewat WhatsApp; tanpa login, kedaluwarsa otomatis. */
    public function pdfPublik(PesananPembelian $pesananPembelian)
    {
        abort_if(in_array($pesananPembelian->status, [PesananPembelian::DRAFT, PesananPembelian::DIBATALKAN], true), 404);
        $po = $pesananPembelian->load(['pemasok', 'perusahaan', 'cabang', 'items.produk']);

        return $this->renderPdf($po)->stream($this->namaBerkas($po));
    }

    public function bukti(PesananPembelian $pesananPembelian)
    {
        $po = $this->muat($pesananPembelian);
        abort_unless($po->bukti_bayar_path && Storage::disk('local')->exists($po->bukti_bayar_path), 404);

        return Storage::disk('local')->download($po->bukti_bayar_path, $po->bukti_bayar_nama);
    }

    /** Menautkan baris PR "item belum ada di master" ke produk master POS. */
    public function tautkan(Request $request)
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer', 'exists:permintaan_barang_item,id'],
            'produk_id' => ['required', 'integer', 'exists:produk,id'],
        ]);

        $item = PermintaanBarangItem::query()->with('permintaanBarang')->findOrFail($data['item_id']);
        $pr = $item->permintaanBarang;
        if (!$pr) {
            throw ValidationException::withMessages(['item_id' => ['Baris PR tidak ditemukan.']]);
        }
        $this->ensureCabangAccessible((int) $pr->cabang_id);
        if (!in_array($pr->status, [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO], true)) {
            throw ValidationException::withMessages(['item_id' => ['PR tidak sedang menunggu pembuatan PO.']]);
        }
        $produk = Produk::query()->with('kategoriProduk')->find((int) $data['produk_id']);
        if (!$produk || !$produk->status || $produk->kategoriProduk?->tipe !== 'BARANG') {
            throw ValidationException::withMessages(['produk_id' => ['Barang master tidak aktif atau bukan barang persediaan.']]);
        }
        if ((string) ($produk->kelompok ?: 'INVENTORY') !== (string) ($pr->jenis_barang ?: 'INVENTORY')) {
            throw ValidationException::withMessages(['produk_id' => ['Kelompok barang tidak sesuai dengan jenis PR.']]);
        }
        $item->update(['produk_id' => $data['produk_id']]);
        \App\Models\AuditLog::catat($item->permintaanBarang, 'tautkan_item', ['item' => $item->id, 'nama_bebas' => $item->nama_bebas], ['produk_id' => $data['produk_id']]);

        return back()->with('success', 'Item ditautkan ke master barang.');
    }

    public function produkCari(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $produk = Produk::query()
            ->where('status', true)
            ->whereHas('kategoriProduk', fn ($k) => $k->where('tipe', 'BARANG'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%{$q}%")->orWhere('kode', 'like', "%{$q}%")))
            ->orderBy('nama')->limit(20)->get(['id', 'kode', 'nama']);

        return response()->json(['results' => $produk->map(fn ($p) => ['id' => $p->id, 'text' => $p->kode . ' - ' . $p->nama])]);
    }

    private function antreanQuery()
    {
        return PermintaanBarangItem::query()
            ->whereHas('permintaanBarang', fn ($q) => $q
                ->whereIn('status', [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO])
                ->tap(fn ($w) => $this->applyCabangScope($w)))
            ->whereRaw('COALESCE(qty_disetujui, qty) - qty_po > 0');
    }

    private function muat(PesananPembelian $po): PesananPembelian
    {
        $this->ensureCabangAccessible((int) $po->cabang_id);

        return $po->load(['pemasok', 'perusahaan', 'cabang', 'pembuat', 'items.produk', 'items.itemPr.permintaanBarang', 'poSebelumnya']);
    }

    private function renderPdf(PesananPembelian $po)
    {
        return Pdf::loadView('pdf.procurement.po', ['po' => $po->loadMissing(['pemasok', 'perusahaan', 'cabang', 'items.produk'])]);
    }

    private function namaBerkas(PesananPembelian $po): string
    {
        return 'PO-' . str_replace('/', '-', $po->nomor_po) . '.pdf';
    }
}
