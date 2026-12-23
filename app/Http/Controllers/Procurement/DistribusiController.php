<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\PermintaanBarang;
use App\Services\Procurement\DistribusiService;
use Illuminate\Http\Request;

class DistribusiController extends Controller
{
    public function __construct(private DistribusiService $svc)
    {
    }

    /**
     * Inbox user: distribusi yang dikirim ke cabang/PR milik user dan menunggu konfirmasi.
     */
    public function terimaBarang(Request $request)
    {
        $user = $request->user();
        $cabangIds = $this->accessibleCabangIds();

        $base = Distribusi::query()->with(['permintaanBarang', 'gudang', 'tujuan', 'items.produk.satuan']);

        // Distribusi yang relevan untuk user: PR milik sendiri, ditambah cabang tujuan yang boleh diakses.
        $scope = fn ($q) => $q->where(function ($w) use ($user, $cabangIds) {
            $w->whereHas('permintaanBarang', fn ($p) => $p->where('dibuat_oleh', $user->id));
            if (!empty($cabangIds)) {
                $w->orWhereIn('cabang_tujuan_id', $cabangIds);
            }
        });

        $menunggu = (clone $base)->where('status', Distribusi::DIKIRIM)
            ->tap($scope)->orderBy('dikirim_at')->get();

        $sudahDiterima = (clone $base)->where('status', Distribusi::DITERIMA)
            ->tap($scope)->orderByDesc('dikonfirmasi_at')->limit(10)->get();

        return view('procurement.distribusi.terima', [
            'menunggu'     => $menunggu,
            'sudahDiterima' => $sudahDiterima,
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $kelola = $user->hasPermission('procurement.distribusi.manage');

        $siapPr = collect();
        if ($kelola) {
            $siapPr = PermintaanBarang::query()->with(['cabang:id,nama', 'items.produk:id,nama'])
                ->whereIn('status', [PermintaanBarang::STATUS_SEBAGIAN_PO, PermintaanBarang::STATUS_SELESAI_PO])
                ->latest('id')->get()
                ->filter(fn ($pr) => $pr->items->contains(fn ($i) => $this->svc->sisaDistribusi($i) > 0));
        }

        $daftar = $this->terlihat(Distribusi::query()->with(['permintaanBarang:id,nomor_permintaan,dibuat_oleh', 'gudang:id,nama', 'tujuan:id,nama', 'items.produk:id,nama'])->latest('id'), $user)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->paginate(12)->withQueryString();

        return view('procurement.distribusi.index', ['siapPr' => $siapPr, 'daftar' => $daftar, 'kelola' => $kelola]);
    }

    public function create(PermintaanBarang $permintaanBarang)
    {
        $pr = $permintaanBarang->load(['cabang', 'items.produk']);
        $items = $pr->items->filter(fn ($i) => $this->svc->sisaDistribusi($i) > 0);
        if ($items->isEmpty()) {
            return redirect()->route('procurement.distribusi.index')->with('error', 'Tidak ada barang PR ini yang siap didistribusikan (belum diterima di gudang atau sudah terdistribusi).');
        }

        // Gudang asal default: lokasi PO yang barangnya diterima untuk PR ini.
        $gudangDefault = \App\Models\PesananPembelian::query()->where('permintaan_barang_id', $pr->id)->value('cabang_id') ?: $pr->cabang_id;

        return view('procurement.distribusi.form', [
            'pr' => $pr, 'items' => $items, 'svc' => $this->svc,
            'cabangList' => $this->accessibleCabangQuery()->get(['id', 'nama']),
            'gudangDefault' => $gudangDefault,
        ]);
    }

    public function store(Request $request, PermintaanBarang $permintaanBarang)
    {
        $data = $request->validate([
            'gudang_id' => ['required', 'exists:cabang,id'],
            'cabang_tujuan_id' => ['required', 'exists:cabang,id'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->ensureCabangAccessible((int) $data['gudang_id']);
        if (!\App\Models\Cabang::query()->whereKey((int) $data['cabang_tujuan_id'])->where('status', true)->exists()) {
            return back()->withInput()->with('error', 'Cabang tujuan tidak aktif.');
        }

        $d = $this->svc->buat($permintaanBarang, (int) $data['gudang_id'], (int) $data['cabang_tujuan_id'], $data['qty'], $data['catatan'] ?? null, $request->user());

        return redirect()->route('procurement.distribusi.show', $d->id)->with('success', "Draft distribusi {$d->nomor} dibuat. Kirim saat barang berangkat.");
    }

    public function show(Request $request, Distribusi $distribusi)
    {
        abort_unless($this->terlihat(Distribusi::query()->whereKey($distribusi->id), $request->user())->exists(), 403);
        $d = $distribusi->load(['permintaanBarang', 'gudang', 'tujuan', 'departemen', 'items.produk', 'pembuat', 'pengonfirmasi']);

        return view('procurement.distribusi.show', [
            'd' => $d,
            'bolehKonfirmasi' => $this->bolehKonfirmasi($d, $request->user()),
            'riwayat' => AuditLog::query()->with('user:id,name')->where('entitas', 'distribusi')->where('entitas_id', $d->id)->orderBy('id')->get(),
        ]);
    }

    public function kirim(Request $request, Distribusi $distribusi)
    {
        $this->ensureCabangAccessible((int) $distribusi->gudang_id);
        $d = $this->svc->kirim($distribusi, $request->user());

        return redirect()->route('procurement.distribusi.show', $d->id)->with('success', "{$d->nomor} dikirim. Stok gudang berkurang.");
    }

    public function konfirmasi(Request $request, Distribusi $distribusi)
    {
        abort_unless($this->bolehKonfirmasi($distribusi->load('permintaanBarang'), $request->user()), 403);
        $data = $request->validate([
            'item' => ['required', 'array'],
            'item.*.qty_diterima' => ['required', 'numeric', 'min:0'],
            'item.*.catatan' => ['nullable', 'string', 'max:500'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $d = $this->svc->konfirmasi($distribusi, $data['item'], $data['catatan'] ?? null, $request->user());

        return redirect()->route('procurement.distribusi.show', $d->id)->with('success', 'Penerimaan dikonfirmasi. Stok cabang tujuan bertambah.');
    }

    public function batalkan(Request $request, Distribusi $distribusi)
    {
        $this->ensureCabangAccessible((int) $distribusi->gudang_id);
        $request->validate(['alasan' => ['required', 'string', 'max:500']]);
        $d = $this->svc->batalkan($distribusi, $request->input('alasan'), $request->user());

        return redirect()->route('procurement.distribusi.show', $d->id)->with('success', "{$d->nomor} dibatalkan.");
    }

    /** Pengelola melihat distribusi di cabang yang boleh diakses; pemohon hanya PR/cabang tujuan miliknya. */
    private function terlihat($query, $user)
    {
        if ($user->hasPermission('procurement.distribusi.manage')) {
            $ids = $this->accessibleCabangIds();

            return $ids === [] ? $query : $query->where(fn ($w) => $w->whereIn('gudang_id', $ids)->orWhereIn('cabang_tujuan_id', $ids));
        }

        $ids = $this->accessibleCabangIds();

        return $query->where(fn ($w) => $w
            ->whereHas('permintaanBarang', fn ($p) => $p->where('dibuat_oleh', $user->id))
            ->when($ids !== [], fn ($x) => $x->orWhereIn('cabang_tujuan_id', $ids)));
    }

    private function bolehKonfirmasi(Distribusi $d, $user): bool
    {
        if ($d->status !== Distribusi::DIKIRIM) {
            return false;
        }
        if (!$user->hasPermission('procurement.distribusi.confirm')) {
            return false;
        }
        $ids = $this->accessibleCabangIds();

        return (int) $d->permintaanBarang?->dibuat_oleh === (int) $user->id
            || $user->hasPermission('procurement.distribusi.manage')
            || ($ids !== [] && in_array($d->cabang_tujuan_id, $ids, true));
    }
}
