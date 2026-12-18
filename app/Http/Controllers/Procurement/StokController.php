<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Cabang;
use App\Models\KartuStok;
use App\Models\KategoriProduk;
use App\Models\Produk;
use App\Models\StokBatas;
use App\Services\Procurement\StokMonitorService;
use Illuminate\Http\Request;

class StokController extends Controller
{
    public function __construct(private StokMonitorService $monitor)
    {
    }

    /** Stok Bahan / Inventory. */
    public function index(Request $request)
    {
        return $this->tampil($request, Produk::KELOMPOK_INVENTORY);
    }

    /** Stok Supplies (perlengkapan habis pakai). */
    public function supplies(Request $request)
    {
        return $this->tampil($request, Produk::KELOMPOK_SUPPLIES);
    }

    private function tampil(Request $request, string $kelompok)
    {
        $cabangList = $this->accessibleCabangQuery()->get(['id', 'nama']);
        $cabangId = (int) ($request->input('cabang_id') ?: ($cabangList->first()->id ?? 0));
        $this->ensureCabangAccessible($cabangId);
        $status = $request->input('status');

        $query = $this->monitor->query($cabangId, $kelompok)->orderBy('produk.nama');
        if ($request->filled('q')) {
            $cari = '%' . $request->input('q') . '%';
            $query->where(fn ($w) => $w->where('produk.nama', 'like', $cari)->orWhere('produk.kode', 'like', $cari));
        }
        if ($request->filled('kategori')) {
            $query->where('produk.kategori_produk_kode', $request->input('kategori'));
        }
        if ($status === 'HABIS') {
            $query->whereRaw('COALESCE((SELECT qty FROM stok_cabang WHERE produk_id = produk.id AND cabang_id = ? LIMIT 1),0) <= 0', [$cabangId]);
        } elseif ($status === 'MENIPIS') {
            $query->whereRaw('COALESCE((SELECT qty FROM stok_cabang WHERE produk_id = produk.id AND cabang_id = ? LIMIT 1),0) > 0', [$cabangId])
                ->whereRaw('COALESCE((SELECT stok_minimum FROM stok_batas WHERE produk_id = produk.id AND cabang_id = ? LIMIT 1),0) > 0', [$cabangId])
                ->whereRaw('COALESCE((SELECT qty FROM stok_cabang WHERE produk_id = produk.id AND cabang_id = ? LIMIT 1),0) <= (SELECT stok_minimum FROM stok_batas WHERE produk_id = produk.id AND cabang_id = ? LIMIT 1)', [$cabangId, $cabangId]);
        }

        $daftar = $query->paginate(20)->withQueryString();
        $daftar->getCollection()->transform(function ($p) {
            $p->status_stok = $this->monitor->status((float) $p->stok, (float) $p->stok_min);
            $p->saran = $this->monitor->saranQty((float) $p->stok, (float) $p->stok_min, (float) $p->stok_maks, (float) $p->dalam_pesanan);

            return $p;
        });

        return view('procurement.stok.index', [
            'daftar' => $daftar,
            'cabangList' => $cabangList,
            'cabangId' => $cabangId,
            'kategoriList' => KategoriProduk::query()->where('tipe', 'BARANG')->orderBy('nama')->get(['kode', 'nama']),
            'valuasi' => $this->valuasi($cabangId, $kelompok),
            'kelompok' => $kelompok,
            'judul' => $kelompok === Produk::KELOMPOK_SUPPLIES ? 'Stok Supplies' : 'Stok Bahan / Inventory',
            'ruteDaftar' => $kelompok === Produk::KELOMPOK_SUPPLIES ? 'procurement.stok.supplies' : 'procurement.stok.index',
            'monitor' => $this->monitor,
        ]);
    }

    public function simpanBatas(Request $request)
    {
        $data = $request->validate([
            'produk_id' => ['required', 'exists:produk,id'],
            'cabang_id' => ['required', 'exists:cabang,id'],
            'stok_minimum' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'stok_maksimum' => ['required', 'numeric', 'min:0', 'max:99999999', 'gte:stok_minimum'],
        ], ['stok_maksimum.gte' => 'Stok maksimum tidak boleh lebih kecil dari stok minimum.']);
        $this->ensureCabangAccessible((int) $data['cabang_id']);

        StokBatas::query()->updateOrCreate(
            ['produk_id' => $data['produk_id'], 'cabang_id' => $data['cabang_id']],
            ['stok_minimum' => $data['stok_minimum'], 'stok_maksimum' => $data['stok_maksimum']]
        );

        return back()->with('success', 'Batas stok disimpan.');
    }

    public function kartu(Request $request, Produk $produk)
    {
        $cabangList = $this->accessibleCabangQuery()->get(['id', 'nama']);
        $cabangId = (int) ($request->input('cabang_id') ?: ($cabangList->first()->id ?? 0));
        $this->ensureCabangAccessible($cabangId);

        return view('procurement.stok.kartu', [
            'produk' => $produk->load('satuan'),
            'cabang' => Cabang::query()->find($cabangId),
            'cabangList' => $cabangList,
            'cabangId' => $cabangId,
            'mutasi' => KartuStok::query()->where(['produk_id' => $produk->id, 'cabang_id' => $cabangId])->orderByDesc('tanggal_mutasi')->orderByDesc('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Valuasi stok = Σ stok × harga beli terakhir (perkiraan; belum ada harga rata-rata tertimbang). */
    private function valuasi(int $cabangId, string $kelompok): float
    {
        return (float) \Illuminate\Support\Facades\DB::table('stok_cabang as s')
            ->join('produk', 'produk.id', '=', 's.produk_id')
            ->where('s.cabang_id', $cabangId)->where('s.qty', '>', 0)->where('produk.kelompok', $kelompok)
            ->selectRaw('SUM(s.qty * COALESCE((SELECT h.harga FROM harga_supplier_history h WHERE h.produk_id = s.produk_id ORDER BY h.tanggal DESC, h.id DESC LIMIT 1),0)) as total')
            ->value('total');
    }
}
