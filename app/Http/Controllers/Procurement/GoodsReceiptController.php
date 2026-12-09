<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PenerimaanBarang;
use App\Models\PesananPembelian;
use App\Services\Procurement\GoodsReceiptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GoodsReceiptController extends Controller
{
    private const MIMES_FOTO = 'jpg,jpeg,png,webp,pdf';

    public function __construct(private GoodsReceiptService $gr)
    {
    }

    /** PO yang menunggu kedatangan (urut estimasi tiba) + riwayat GR terbaru. */
    public function index(Request $request)
    {
        $menunggu = $this->applyCabangScope(PesananPembelian::query()
            ->with(['pemasok:id,nama', 'items.produk:id,nama', 'cabang:id,nama'])
            ->whereIn('status', [PesananPembelian::DITERBITKAN, PesananPembelian::SEBAGIAN]))
            ->orderByRaw('estimasi_tiba IS NULL')->orderBy('estimasi_tiba')->orderBy('id')
            ->get();

        $riwayat = $this->applyCabangScope(PenerimaanBarang::query()->with(['pesananPembelian.pemasok:id,nama', 'cabang:id,nama'])->latest('id'))
            ->paginate(10)->withQueryString();

        return view('procurement.gr.index', ['menunggu' => $menunggu, 'riwayat' => $riwayat, 'service' => $this->gr]);
    }

    public function create(PesananPembelian $pesananPembelian)
    {
        $this->ensureCabangAccessible((int) $pesananPembelian->cabang_id);
        $po = $pesananPembelian->load(['pemasok', 'cabang', 'items.produk']);
        if (!in_array($po->status, [PesananPembelian::DITERBITKAN, PesananPembelian::SEBAGIAN], true)) {
            return redirect()->route('procurement.po.show', $po->id)->with('error', 'PO ini tidak sedang menunggu penerimaan barang.');
        }

        return view('procurement.gr.form', ['po' => $po, 'service' => $this->gr, 'toleransi' => (float) config('procurement.toleransi_terima_persen')]);
    }

    public function store(Request $request, PesananPembelian $pesananPembelian)
    {
        $this->ensureCabangAccessible((int) $pesananPembelian->cabang_id);
        $data = $request->validate([
            'tanggal_penerimaan' => ['required', 'date', 'before_or_equal:today'],
            'nomor_surat_jalan' => ['nullable', 'string', 'max:50'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'foto_surat_jalan' => ['nullable', 'file', 'mimes:' . self::MIMES_FOTO, 'max:8192'],
            'foto_barang' => ['nullable', 'file', 'mimes:' . self::MIMES_FOTO, 'max:8192'],
            'baris' => ['required', 'array'],
            'baris.*.qty' => ['nullable', 'numeric', 'min:0'],
            'baris.*.reject' => ['nullable', 'numeric', 'min:0'],
            'baris.*.alasan_reject' => ['nullable', 'string', 'max:255'],
            'baris.*.batch' => ['nullable', 'string', 'max:50'],
            'baris.*.expired_date' => ['nullable', 'date'],
            'baris.*.catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $header = collect($data)->only(['tanggal_penerimaan', 'nomor_surat_jalan', 'catatan'])->all();
        if ($request->hasFile('foto_surat_jalan')) {
            $header['foto_surat_jalan_path'] = $request->file('foto_surat_jalan')->store('procurement/gr', 'local');
        }
        if ($request->hasFile('foto_barang')) {
            $header['foto_barang_path'] = $request->file('foto_barang')->store('procurement/gr', 'local');
        }

        try {
            $gr = $this->gr->terima($pesananPembelian, $header, $data['baris'], $request->user());
        } catch (\Throwable $e) {
            foreach (['foto_surat_jalan_path', 'foto_barang_path'] as $k) {
                if (!empty($header[$k])) {
                    Storage::disk('local')->delete($header[$k]); // jangan tinggalkan berkas yatim bila posting gagal
                }
            }
            throw $e;
        }

        return redirect()->route('procurement.gr.show', $gr->id)->with('success', "GR {$gr->nomor_penerimaan} diposting. Stok bertambah.");
    }

    public function show(PenerimaanBarang $penerimaanBarang)
    {
        $this->ensureCabangAccessible((int) $penerimaanBarang->cabang_id);
        $gr = $penerimaanBarang->load(['pesananPembelian.pemasok', 'cabang', 'items.produk', 'items.pesananPembelianItem', 'pembuat']);

        return view('procurement.gr.show', [
            'gr' => $gr,
            'riwayat' => AuditLog::query()->with('user:id,name')->where('entitas', 'penerimaan_barang')->where('entitas_id', $gr->id)->orderBy('id')->get(),
        ]);
    }

    public function batalkan(Request $request, PenerimaanBarang $penerimaanBarang)
    {
        $this->ensureCabangAccessible((int) $penerimaanBarang->cabang_id);
        $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        $gr = $this->gr->batalkan($penerimaanBarang, $request->input('alasan'), $request->user());

        return redirect()->route('procurement.gr.show', $gr->id)->with('success', "GR {$gr->nomor_penerimaan} dibatalkan dan stok dikembalikan.");
    }

    public function foto(PenerimaanBarang $penerimaanBarang, string $jenis)
    {
        $this->ensureCabangAccessible((int) $penerimaanBarang->cabang_id);
        $path = $jenis === 'surat-jalan' ? $penerimaanBarang->foto_surat_jalan_path : $penerimaanBarang->foto_barang_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
