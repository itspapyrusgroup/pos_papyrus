<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FakturPembelian;
use App\Models\MetodePembayaran;
use App\Models\PembayaranPembelian;
use App\Models\Pemasok;
use App\Models\PesananPembelian;
use App\Services\Procurement\TagihanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class TagihanController extends Controller
{
    public function __construct(private TagihanService $tagihan)
    {
    }

    /** Ringkasan hutang per vendor (umur hutang) + daftar faktur. */
    public function index(Request $request)
    {
        $q = $this->applyCabangScope(FakturPembelian::query()->with(['pemasok:id,nama', 'pesananPembelian:id,nomor_po'])->latest('id'));
        if ($request->filled('q')) {
            $kata = '%' . $request->query('q') . '%';
            $q->where(fn ($w) => $w->where('nomor_faktur', 'like', $kata)->orWhere('nomor_faktur_supplier', 'like', $kata)
                ->orWhereHas('pemasok', fn ($p) => $p->where('nama', 'like', $kata)));
        }
        match ($request->query('status')) {
            'belum' => $q->whereNull('dibatalkan_at')->whereColumn('total', '>', 'dibayar'),
            'jatuh_tempo' => $q->whereNull('dibatalkan_at')->whereColumn('total', '>', 'dibayar')->whereDate('jatuh_tempo', '<', today()),
            'lunas' => $q->whereNull('dibatalkan_at')->whereColumn('total', '<=', 'dibayar'),
            'batal' => $q->whereNotNull('dibatalkan_at'),
            default => null,
        };

        $ids = $this->accessibleCabangIds();

        return view('procurement.tagihan.index', [
            'hutang' => $this->tagihan->hutang(count($ids) === 1 ? $ids[0] : null),
            'faktur' => $q->paginate(15)->withQueryString(),
        ]);
    }

    /** Pilih PO yang masih punya barang diterima belum ditagih. */
    public function pilihPo()
    {
        $po = $this->applyCabangScope(PesananPembelian::query()->with('pemasok:id,nama')
            ->whereIn('status', [PesananPembelian::DITERBITKAN, PesananPembelian::SEBAGIAN, PesananPembelian::DITERIMA, PesananPembelian::DITUTUP])
            ->latest('id')->limit(200))->get()
            ->map(fn ($p) => [$p, $this->tagihan->sisaTagih($p)->sum('sisa')])
            ->filter(fn ($x) => $x[1] > 0)->values();

        return view('procurement.tagihan.pilih-po', ['daftar' => $po]);
    }

    public function create(PesananPembelian $pesananPembelian)
    {
        $this->ensureCabangAccessible((int) $pesananPembelian->cabang_id);
        $po = $pesananPembelian->load('pemasok');

        return view('procurement.tagihan.form', [
            'po' => $po,
            'baris' => $this->tagihan->sisaTagih($po),
            'toleransi' => (float) config('procurement.toleransi_selisih_harga_persen', 2),
        ]);
    }

    public function store(Request $request, PesananPembelian $pesananPembelian)
    {
        $this->ensureCabangAccessible((int) $pesananPembelian->cabang_id);
        $data = $request->validate([
            'tanggal_faktur' => ['required', 'date', 'before_or_equal:today'],
            'jatuh_tempo' => ['nullable', 'date', 'after_or_equal:tanggal_faktur'],
            'nomor_faktur_supplier' => ['nullable', 'string', 'max:60'],
            'alasan_selisih' => ['nullable', 'string', 'max:500'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'baris' => ['required', 'array'],
            'baris.*.qty' => ['nullable', 'numeric', 'min:0'],
            'baris.*.harga' => ['nullable', 'numeric', 'min:0'],
        ]);
        $faktur = $this->tagihan->buatFaktur($pesananPembelian, $data, $data['baris'], $request->user());

        return redirect()->route('procurement.tagihan.show', $faktur->id)->with('success', "Faktur {$faktur->nomor_faktur} dicatat.");
    }

    public function show(FakturPembelian $fakturPembelian)
    {
        $this->ensureCabangAccessible((int) $fakturPembelian->cabang_id);

        return view('procurement.tagihan.show', [
            'faktur' => $fakturPembelian->load(['pemasok', 'cabang', 'pesananPembelian', 'items.produk', 'pembayaran.metodePembayaran', 'pembayaran.pembuat', 'pembuat']),
            'metode' => MetodePembayaran::query()->where('status', true)->orderBy('nama')->get(),
            'riwayat' => AuditLog::query()->with('user:id,name')->where('entitas', 'faktur_pembelian')->where('entitas_id', $fakturPembelian->id)->orderBy('id')->get(),
        ]);
    }

    public function pdf(FakturPembelian $fakturPembelian)
    {
        $this->ensureCabangAccessible((int) $fakturPembelian->cabang_id);
        $fakturPembelian->load(['pemasok', 'cabang.perusahaan', 'pesananPembelian', 'items.produk', 'pembayaran.metodePembayaran', 'pembuat']);

        return Pdf::loadView('pdf.pembelian.faktur', ['faktur' => $fakturPembelian])->download($fakturPembelian->nomor_faktur . '.pdf');
    }

    public function bayar(Request $request, FakturPembelian $fakturPembelian)
    {
        $this->ensureCabangAccessible((int) $fakturPembelian->cabang_id);
        $data = $request->validate([
            'tanggal_bayar' => ['required', 'date', 'before_or_equal:today'],
            'nominal' => ['required', 'numeric', 'min:0.01'],
            'metode_pembayaran_id' => ['nullable', 'exists:metode_pembayaran,id'],
            'referensi' => ['nullable', 'string', 'max:80'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);
        $b = $this->tagihan->bayar($fakturPembelian, $data, $request->user());

        return redirect()->route('procurement.tagihan.show', $fakturPembelian->id)->with('success', "Pembayaran {$b->nomor_pembayaran} dicatat.");
    }

    public function batalBayar(Request $request, PembayaranPembelian $pembayaranPembelian)
    {
        $faktur = $pembayaranPembelian->fakturPembelian;
        $this->ensureCabangAccessible((int) $faktur->cabang_id);
        $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        $this->tagihan->batalBayar($pembayaranPembelian, $request->input('alasan'), $request->user());

        return redirect()->route('procurement.tagihan.show', $faktur->id)->with('success', 'Pembayaran dibatalkan.');
    }

    public function batalFaktur(Request $request, FakturPembelian $fakturPembelian)
    {
        $this->ensureCabangAccessible((int) $fakturPembelian->cabang_id);
        $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        $this->tagihan->batalFaktur($fakturPembelian, $request->input('alasan'), $request->user());

        return redirect()->route('procurement.tagihan.show', $fakturPembelian->id)->with('success', 'Faktur dibatalkan.');
    }
}
