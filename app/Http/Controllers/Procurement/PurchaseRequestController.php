<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Cabang;
use App\Models\Departemen;
use App\Models\KategoriBudget;
use App\Models\Lampiran;
use App\Models\Pemasok;
use App\Models\PermintaanBarang;
use App\Models\PesananPembelian;
use App\Models\Perusahaan;
use App\Models\Produk;
use App\Services\Procurement\ApprovalService;
use App\Services\Procurement\BudgetService;
use App\Services\Procurement\NomorDokumenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PurchaseRequestController extends Controller
{
    private const MIMES_LAMPIRAN = 'jpg,jpeg,png,pdf,doc,docx,xls,xlsx';

    public function __construct(private ApprovalService $approval, private NomorDokumenService $nomor, private BudgetService $budget)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = PermintaanBarang::query()
            ->visibleTo($user)
            ->with(['cabang', 'pembuat', 'perusahaan', 'departemen', 'kategoriBudget', 'items.produk', 'approvals'])
            ->latest('id');

        if ($request->filled('q')) {
            $cari = '%' . $request->input('q') . '%';
            $query->where(fn ($w) => $w->where('nomor_permintaan', 'like', $cari)->orWhere('catatan', 'like', $cari));
        }
        if ($request->filled('status')) {
            $status = $request->input('status');
            $status === 'MENUNGGU'
                ? $query->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%')
                : $query->where('status', $status);
        }
        if ($request->filled('cabang_id')) {
            $query->where('cabang_id', (int) $request->input('cabang_id'));
        }
        if (in_array($request->input('jenis'), array_keys(PermintaanBarang::JENIS_BARANG), true)) {
            $query->where('jenis_barang', $request->input('jenis'));
        }
        if ($request->boolean('milik_saya')) {
            $query->where('dibuat_oleh', $user->id);
        }

        $daftar = $query->paginate(15)->withQueryString();
        $tugas = $daftar->getCollection()->mapWithKeys(fn ($pr) => [$pr->id => $this->approval->tugasUntuk($pr, $user)]);

        return view('procurement.pr.index', [
            'daftar' => $daftar,
            'tugas' => $tugas,
            'cabangList' => $this->accessibleCabangQuery()->get(['id', 'nama']),
        ]);
    }

    public function tracking(Request $request)
    {
        $user = $request->user();
        $tahap = (string) $request->query('tahap', 'semua');
        $chips = [
            'semua' => 'Semua',
            'perlu_tindakan' => 'Perlu Tindakan',
            'menunggu' => 'Menunggu Approval',
            'siap_po' => 'Siap PO',
            'sebagian_po' => 'Sebagian PO',
            'selesai_po' => 'Selesai PO',
            'terlambat' => 'Terlambat',
            'selesai' => 'Selesai',
        ];
        if (!array_key_exists($tahap, $chips)) {
            $tahap = 'semua';
        }

        $query = PermintaanBarang::query()
            ->visibleTo($user)
            ->with([
                'cabang:id,nama',
                'pembuat:id,name',
                'departemen:id,nama',
                'kategoriBudget:id,nama',
                'items',
                'approvals' => fn ($q) => $q->with(['role:id,nama', 'penugasan:id,name', 'approver:id,name'])->orderBy('level'),
            ])
            ->latest('id');

        if ($request->filled('q')) {
            $cari = '%' . trim((string) $request->input('q')) . '%';
            $query->where(fn ($w) => $w->where('nomor_permintaan', 'like', $cari)
                ->orWhere('catatan', 'like', $cari)
                ->orWhereHas('pembuat', fn ($p) => $p->where('name', 'like', $cari))
                ->orWhereHas('departemen', fn ($d) => $d->where('nama', 'like', $cari)));
        }
        if ($request->filled('cabang_id')) {
            $query->where('cabang_id', (int) $request->input('cabang_id'));
        }

        if ($tahap === 'menunggu') {
            $query->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%');
        } elseif ($tahap === 'siap_po') {
            $query->where('status', PermintaanBarang::STATUS_DISETUJUI);
        } elseif ($tahap === 'sebagian_po') {
            $query->where('status', PermintaanBarang::STATUS_SEBAGIAN_PO);
        } elseif ($tahap === 'selesai_po') {
            $query->where('status', PermintaanBarang::STATUS_SELESAI_PO);
        } elseif ($tahap === 'selesai') {
            $query->where('status', PermintaanBarang::STATUS_SELESAI);
        } elseif ($tahap === 'terlambat') {
            $query->whereNotNull('tanggal_dibutuhkan')
                ->whereDate('tanggal_dibutuhkan', '<', today())
                ->whereNotIn('status', [PermintaanBarang::STATUS_SELESAI, PermintaanBarang::STATUS_DITOLAK, PermintaanBarang::STATUS_DIBATALKAN]);
        } elseif ($tahap === 'perlu_tindakan') {
            $inboxIds = $user->hasPermission('procurement.approval.approve')
                ? $this->approval->inbox($user)->pluck('id')->all()
                : [];
            $query->where(function ($w) use ($user, $inboxIds) {
                $w->where(fn ($x) => $x->where('dibuat_oleh', $user->id)
                    ->whereIn('status', [PermintaanBarang::STATUS_DRAFT, PermintaanBarang::STATUS_REVISI]));
                if (!empty($inboxIds)) {
                    $w->orWhereIn('id', $inboxIds);
                }
                if ($user->hasPermission('procurement.po.manage')) {
                    $w->orWhereIn('status', [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO]);
                }
            });
        }

        $daftar = $query->paginate(15)->withQueryString();
        $prs = $daftar->getCollection();
        $prIds = $prs->pluck('id')->all();

        $poByPr = collect();
        if (!empty($prIds)) {
            $rows = DB::table('pesanan_pembelian_item as i')
                ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
                ->join('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
                ->leftJoin('pemasok as s', 's.id', '=', 'p.pemasok_id')
                ->whereIn('pi.permintaan_barang_id', $prIds)
                ->orderBy('p.id')
                ->get(['pi.permintaan_barang_id as pr_id', 'p.id as po_id', 'p.nomor_po', 'p.status', 'p.tanggal_po', 'p.estimasi_tiba', 's.nama as vendor']);

            $poByPr = $rows->groupBy('pr_id')->map(function ($group) {
                return $group->unique('po_id')->values()->map(fn ($r) => [
                    'id' => (int) $r->po_id,
                    'nomor_po' => $r->nomor_po,
                    'status' => $r->status,
                    'label' => PesananPembelian::labelStatus($r->status),
                    'kelas' => PesananPembelian::kelasStatus($r->status),
                    'vendor' => $r->vendor,
                    'estimasi_tiba' => $r->estimasi_tiba ? \Carbon\Carbon::parse($r->estimasi_tiba)->format('d/m/Y') : null,
                ])->all();
            });
        }

        $tugasMap = $prs->mapWithKeys(fn ($pr) => [$pr->id => $this->approval->tugasUntuk($pr, $user)]);
        $tracking = [];
        foreach ($prs as $pr) {
            $items = $pr->items->filter(fn ($i) => $i->qtyEfektif() > 0);
            $total = (float) $items->sum(fn ($i) => $i->qtyEfektif());
            $sumMin = function (string $kolom) use ($items) {
                return (float) $items->sum(fn ($i) => min(max((float) $i->{$kolom}, 0), $i->qtyEfektif()));
            };
            $pct = fn (float $qty) => $total > 0 ? min(100, (int) round($qty / $total * 100)) : 0;

            $approvals = $pr->approvals->where('siklus', (int) $pr->siklus_approval)->sortBy('level');
            $aktif = $approvals->firstWhere('status', Approval::MENUNGGU);
            $tugas = $tugasMap[$pr->id] ?? null;
            $terlambat = $pr->tanggal_dibutuhkan
                && $pr->tanggal_dibutuhkan->lt(today())
                && !in_array($pr->status, [PermintaanBarang::STATUS_SELESAI, PermintaanBarang::STATUS_DITOLAK, PermintaanBarang::STATUS_DIBATALKAN], true);
            $hari = $pr->tanggal_dibutuhkan
                ? (int) floor((strtotime($pr->tanggal_dibutuhkan->toDateString()) - strtotime(today()->toDateString())) / 86400)
                : null;
            $perluTindakan = $tugas !== null
                || ((int) $pr->dibuat_oleh === (int) $user->id && in_array($pr->status, [PermintaanBarang::STATUS_DRAFT, PermintaanBarang::STATUS_REVISI], true))
                || ($user->hasPermission('procurement.po.manage') && in_array($pr->status, [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO], true));

            $tracking[$pr->id] = [
                'total' => $total,
                'po_persen' => $pct($sumMin('qty_po')),
                'gr_persen' => $pct($sumMin('qty_diterima')),
                'dist_persen' => $pct($sumMin('qty_didistribusi')),
                'po_list' => $poByPr->get($pr->id, []),
                'aktif_approval' => $aktif,
                'tugas' => $tugas,
                'perlu_tindakan' => $perluTindakan,
                'terlambat' => $terlambat,
                'hari' => $hari,
            ];
        }

        return view('procurement.pr.tracking', [
            'daftar' => $daftar,
            'tracking' => $tracking,
            'tahap' => $tahap,
            'chips' => $chips,
            'cabangList' => $this->accessibleCabangQuery()->get(['id', 'nama']),
        ]);
    }

    /** Hanya role pengaju (SPV Front, SPV Produksi, Manager Area) dan Super Admin yang boleh membuat/mengubah/mengajukan PR. */
    private function pastikanPengaju(Request $request): void
    {
        abort_unless($request->user()->bolehMengajukanPr(), 403, 'Hanya SPV Front, SPV Produksi, dan Manager Area yang dapat membuat atau mengajukan PR.');
    }

    public function create(Request $request)
    {
        $this->pastikanPengaju($request);
        $pr = new PermintaanBarang(['tanggal_permintaan' => now(), 'prioritas' => 'NORMAL', 'jenis_barang' => $this->jenisDariRequest($request)]);

        // Prefill dari saran reorder stok: ?cabang_id=..&isi[produk_id]=qty
        if ($request->filled('cabang_id')) {
            $pr->cabang_id = (int) $request->input('cabang_id');
        }
        $isi = collect($request->input('isi', []))->filter(fn ($q) => (float) $q > 0);
        if ($isi->isNotEmpty()) {
            $produk = Produk::query()->with('satuan')->whereIn('id', $isi->keys())->get()->keyBy('id');
            if (!$request->filled('jenis') && $produk->isNotEmpty()) {
                $pr->jenis_barang = $produk->first()->kelompok ?: 'INVENTORY'; // saran reorder dari halaman stok
            }
            $harga = $this->hargaTerakhir($produk->keys()->all());
            $pr->setRelation('items', $isi->map(function ($qty, $produkId) use ($produk, $harga) {
                $p = $produk[$produkId] ?? null;

                return $p ? new \App\Models\PermintaanBarangItem([
                    'produk_id' => $p->id, 'qty' => (float) $qty, 'satuan' => $p->satuan?->nama,
                    'harga_estimasi' => (float) ($harga[$p->id] ?? $p->harga_default ?? 0),
                ]) : null;
            })->filter()->values()->each(fn ($i) => $i->setRelation('produk', $produk[$i->produk_id])));
        }

        return view('procurement.pr.form', $this->dataForm($pr));
    }

    private function jenisDariRequest(Request $request): string
    {
        $j = strtoupper((string) $request->input('jenis', 'INVENTORY'));

        return array_key_exists($j, PermintaanBarang::JENIS_BARANG) ? $j : 'INVENTORY';
    }

    public function store(Request $request)
    {
        $this->pastikanPengaju($request);
        $data = $this->validasi($request);

        $pr = DB::transaction(function () use ($data, $request) {
            $pr = PermintaanBarang::query()->create([
                'nomor_permintaan' => $this->nomor->nomorPr(),
                'tanggal_permintaan' => now()->toDateString(),
                'status' => PermintaanBarang::STATUS_DRAFT,
                'dibuat_oleh' => $request->user()->id,
            ] + $this->kolomHeader($data));

            $this->simpanItem($pr, $data);
            $this->simpanLampiran($pr, $request);
            AuditLog::catat($pr, 'buat', null, ['status' => $pr->status, 'total' => (float) $pr->total_estimasi]);

            return $pr;
        });

        return $this->lanjutSetelahSimpan($request, $pr, 'PR berhasil dibuat.');
    }

    public function show(Request $request, PermintaanBarang $permintaanBarang)
    {
        $pr = $this->muatLihat($permintaanBarang);
        $pr->load(['items.produk', 'items.pemasokUsulan', 'cabang', 'perusahaan', 'departemen', 'kategoriBudget', 'pembuat', 'lampiran']);

        $riwayat = $pr->approvals()->with(['role', 'penugasan', 'approver'])->orderBy('siklus')->orderBy('level')->get();
        $audit = $pr->auditLog()->with('user')->orderBy('id')->get();

        return view('procurement.pr.show', [
            'pr' => $pr,
            'riwayat' => $riwayat,
            'hargaTerakhir' => $this->hargaTerakhir($pr->items->pluck('produk_id')->filter()->all()),
            'audit' => $audit,
            'tugas' => $this->approval->tugasUntuk($pr, $request->user()),
            'milikSendiri' => $this->boleh($request, $pr),
            'jalur' => $this->approval->jalur($pr->totalEfektif(), $pr->perusahaan_id, $pr->kategori_budget_id, $pr->pembuat),
            'budget' => app(\App\Services\Procurement\BudgetService::class)->cekPr($pr),
        ]);
    }

    public function edit(Request $request, PermintaanBarang $permintaanBarang)
    {
        $this->pastikanPengaju($request);
        $pr = $this->muatLihat($permintaanBarang);
        $this->pastikanBisaDiedit($request, $pr);
        $pr->load(['items.produk', 'lampiran']);

        return view('procurement.pr.form', $this->dataForm($pr));
    }

    public function update(Request $request, PermintaanBarang $permintaanBarang)
    {
        $this->pastikanPengaju($request);
        $pr = $this->muatLihat($permintaanBarang);
        $this->pastikanBisaDiedit($request, $pr);
        $data = $this->validasi($request, $pr);

        DB::transaction(function () use ($pr, $data, $request) {
            $sebelum = ['total' => (float) $pr->total_estimasi, 'item' => $pr->items()->count()];
            $pr->update($this->kolomHeader($data));
            $pr->items()->delete();
            $this->simpanItem($pr, $data);

            foreach (Lampiran::query()->whereIn('id', (array) $request->input('hapus_lampiran', []))
                         ->where('lampiranable_type', $pr->getTable())->where('lampiranable_id', $pr->id)->get() as $l) {
                Storage::disk('local')->delete($l->path);
                $l->delete();
            }
            $this->simpanLampiran($pr, $request);

            AuditLog::catat($pr, 'ubah', $sebelum, ['total' => (float) $pr->fresh()->total_estimasi, 'item' => $pr->items()->count()]);
        });

        return $this->lanjutSetelahSimpan($request, $pr, 'PR berhasil diperbarui.');
    }

    public function ajukan(Request $request, PermintaanBarang $permintaanBarang)
    {
        $this->pastikanPengaju($request);
        $pr = $this->muatLihat($permintaanBarang);
        abort_unless($this->boleh($request, $pr), 403, 'Hanya pemohon yang dapat mengajukan PR ini.');

        $pr = $this->approval->ajukan($pr, $request->user());

        return redirect()->route('procurement.pr.show', $pr->id)->with('success',
            $pr->status === PermintaanBarang::STATUS_DISETUJUI
                ? 'PR diajukan dan disetujui otomatis.'
                : 'PR diajukan dan menunggu persetujuan.');
    }

    public function batalkan(Request $request, PermintaanBarang $permintaanBarang)
    {
        $pr = $this->muatLihat($permintaanBarang);
        abort_unless($this->boleh($request, $pr), 403, 'Hanya pemohon yang dapat membatalkan PR ini.');

        $this->approval->batalkan($pr, $request->user(), $request->input('alasan'));

        return redirect()->route('procurement.pr.index')->with('success', 'PR dibatalkan.');
    }

    public function tutup(Request $request, PermintaanBarang $permintaanBarang)
    {
        $pr = $this->muatLihat($permintaanBarang);
        $request->validate(['alasan' => ['required', 'string', 'max:500']], ['alasan.required' => 'Alasan penutupan wajib diisi.']);

        $this->approval->tutup($pr, $request->user(), $request->input('alasan'));

        return redirect()->route('procurement.pr.show', $pr->id)->with('success', 'PR ditutup. Sisa qty yang belum di-PO tidak akan diproses lagi.');
    }

    public function duplikat(Request $request, PermintaanBarang $permintaanBarang)
    {
        $this->pastikanPengaju($request);
        $asal = $this->muatLihat($permintaanBarang)->load('items');

        $baru = DB::transaction(function () use ($asal, $request) {
            $baru = PermintaanBarang::query()->create([
                'nomor_permintaan' => $this->nomor->nomorPr(),
                'cabang_id' => $asal->cabang_id,
                'perusahaan_id' => $asal->perusahaan_id,
                'departemen_id' => $asal->departemen_id,
                'kategori_budget_id' => $asal->kategori_budget_id,
                'jenis_barang' => $asal->jenis_barang,
                'tanggal_permintaan' => now()->toDateString(),
                'prioritas' => $asal->prioritas,
                'catatan' => $asal->catatan,
                'status' => PermintaanBarang::STATUS_DRAFT,
                'dibuat_oleh' => $request->user()->id,
            ]);

            foreach ($asal->items as $item) {
                $baru->items()->create($item->only([
                    'produk_id', 'is_item_baru', 'nama_bebas', 'satuan', 'qty', 'harga_estimasi', 'subtotal', 'catatan', 'pemasok_usulan_id',
                ]));
            }
            $baru->update(['total_estimasi' => $baru->load('items')->hitungTotalEstimasi()]);
            AuditLog::catat($baru, 'duplikat', null, ['dari' => $asal->nomor_permintaan]);

            return $baru;
        });

        return redirect()->route('procurement.pr.edit', $baru->id)->with('success', 'PR diduplikat sebagai draft baru. Periksa lalu ajukan.');
    }

    public function unduhLampiran(Request $request, Lampiran $lampiran)
    {
        abort_unless($lampiran->lampiranable_type === 'permintaan_barang', 404);
        $this->muatLihat(PermintaanBarang::query()->findOrFail($lampiran->lampiranable_id));
        abort_unless(Storage::disk('local')->exists($lampiran->path), 404);

        return Storage::disk('local')->download($lampiran->path, $lampiran->nama_asli);
    }

    /** Daftar produk yang pernah dibeli dari supplier tertentu (dari riwayat PO). */
    public function produkDariSupplier(Request $request): JsonResponse
    {
        $pemasokId = (int) $request->query('pemasok_id');
        $kelompok  = strtoupper((string) $request->query('kelompok', 'INVENTORY'));
        if (!$pemasokId) {
            return response()->json(['results' => []]);
        }

        // Ambil produk dari riwayat harga supplier, unik per produk, harga terakhir.
        $riwayat = DB::table('harga_supplier_history as h')
            ->join('produk as p', 'p.id', '=', 'h.produk_id')
            ->leftJoin('satuan as s', 's.id', '=', 'p.satuan_id')
            ->where('h.pemasok_id', $pemasokId)
            ->where('p.status', true)
            ->when(
                array_key_exists($kelompok, \App\Models\PermintaanBarang::JENIS_BARANG),
                fn ($q) => $q->where('p.kelompok', $kelompok)
            )
            ->orderByDesc('h.tanggal')->orderByDesc('h.id')
            ->get(['h.produk_id', 'p.kode', 'p.nama', 's.nama as satuan', 'h.harga', 'h.tanggal'])
            ->unique('produk_id')
            ->values();

        return response()->json([
            'results' => $riwayat->map(fn ($r) => [
                'id'     => $r->produk_id,
                'kode'   => $r->kode,
                'nama'   => $r->nama,
                'satuan' => $r->satuan,
                'harga'  => (float) $r->harga,
                'tanggal'=> $r->tanggal,
            ])->values(),
        ]);
    }

    /** Pencarian barang untuk dropdown (kode, nama, satuan, harga beli terakhir). */
    public function produkCari(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $produk = Produk::query()
            ->with('satuan')
            ->where('status', true)
            ->whereHas('kategoriProduk', fn ($k) => $k->where('tipe', 'BARANG'))
            ->when(in_array($request->query('kelompok'), array_keys(PermintaanBarang::JENIS_BARANG), true), fn ($w) => $w->where('kelompok', $request->query('kelompok')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%{$q}%")->orWhere('kode', 'like', "%{$q}%")))
            ->orderBy('nama')
            ->limit(20)
            ->get();

        $harga = $this->hargaTerakhir($produk->pluck('id')->all());

        return response()->json(['results' => $produk->map(fn (Produk $p) => [
            'id' => $p->id,
            'text' => $p->kode . ' - ' . $p->nama,
            'satuan' => $p->satuan?->nama,
            'harga' => (float) ($harga[$p->id] ?? $p->harga_default ?? 0),
        ])->values()]);
    }

    /** Jalur approval real-time untuk form PR. */
    public function jalur(Request $request): JsonResponse
    {
        $total = (float) $request->query('total', 0);
        $jalur = $this->approval->jalur(
            $total,
            $request->filled('perusahaan_id') ? (int) $request->query('perusahaan_id') : null,
            $request->filled('kategori_budget_id') ? (int) $request->query('kategori_budget_id') : null,
            $request->user(),
        );

        $cek = $this->budget->cekRencana(
            $request->filled('perusahaan_id') ? (int) $request->query('perusahaan_id') : null,
            (int) $request->query('kategori_budget_id', 0),
            $request->filled('cabang_id') ? (int) $request->query('cabang_id') : null,
            $total,
            null,
            $request->filled('pr_id') ? (int) $request->query('pr_id') : null,
        );

        return response()->json([
            'budget' => $cek['ada_pagu'] ? [
                'periode' => $cek['periode'], 'pagu' => $cek['pagu'], 'terpakai' => $cek['terpakai'],
                'sisa' => $cek['sisa'], 'lewat' => $cek['lewat'], 'mode' => $this->budget->mode(),
            ] : null,
            'ringkas' => $this->approval->ringkasJalur($jalur),
            'level' => $jalur->map(fn ($a) => ['level' => $a->level, 'approver' => $a->labelApprover()])->values(),
        ]);
    }

    // ------------------------------------------------------------------

    private function dataForm(PermintaanBarang $pr): array
    {
        $cabang = $this->accessibleCabangQuery()->get(['id', 'nama', 'perusahaan_id']);

        return [
            'pr' => $pr,
            'cabangList' => $cabang,
            'perusahaanList' => Perusahaan::query()->where('status', true)->orderBy('nama')->get(['id', 'kode', 'nama']),
            'departemenList' => Departemen::query()->where('status', true)->orderBy('nama')->get(),
            'kategoriList' => KategoriBudget::query()->where('status', true)->orderBy('nama')->get(),
            'pemasokList' => Pemasok::query()->where('status', true)->orderBy('nama')->get(['id', 'nama']),
        ];
    }

    private function validasi(Request $request, ?PermintaanBarang $pr = null): array
    {
        // Draft lama boleh mempertahankan tanggal kebutuhan yang sudah lewat;
        // tanggal baru tetap harus hari ini atau sesudahnya.
        $minTanggal = $pr && $pr->tanggal_dibutuhkan && $pr->tanggal_dibutuhkan->lt(today())
            ? $pr->tanggal_dibutuhkan->toDateString()
            : today()->toDateString();

        $data = $request->validate([
            'cabang_id' => ['required', 'exists:cabang,id'],
            'perusahaan_id' => ['required', 'exists:perusahaan,id'],
            'departemen_id' => ['required', 'exists:departemen,id'],
            'kategori_budget_id' => ['required', 'exists:kategori_budget,id'],
            'jenis_barang' => ['required', 'in:' . implode(',', array_keys(PermintaanBarang::JENIS_BARANG))],
            'tanggal_dibutuhkan' => ['nullable', 'date', 'after_or_equal:' . $minTanggal],
            'prioritas' => ['required', 'in:NORMAL,URGENT,KRITIS'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'produk_id' => ['required', 'array', 'min:1'],
            'produk_id.*' => ['nullable', 'exists:produk,id'],
            'nama_bebas' => ['nullable', 'array'],
            'nama_bebas.*' => ['nullable', 'string', 'max:150'],
            'satuan' => ['nullable', 'array'],
            'satuan.*' => ['nullable', 'string', 'max:30'],
            'qty' => ['required', 'array', 'min:1'],
            'qty.*' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'harga_estimasi' => ['nullable', 'array'],
            'harga_estimasi.*' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'pemasok_usulan_id' => ['nullable', 'array'],
            'pemasok_usulan_id.*' => ['nullable', 'exists:pemasok,id'],
            'catatan_item' => ['nullable', 'array'],
            'catatan_item.*' => ['nullable', 'string', 'max:500'],
            'lampiran' => ['nullable', 'array', 'max:5'],
            'lampiran.*' => ['file', 'mimes:' . self::MIMES_LAMPIRAN, 'max:5120'],
        ], [
            'produk_id.required' => 'Tambahkan minimal satu barang.',
            'jenis_barang.required' => 'Pilih jenis permintaan: Supplies atau Stok Bahan / Inventory.',
            'lampiran.*.mimes' => 'Lampiran harus berupa gambar, PDF, Word, atau Excel.',
            'lampiran.*.max' => 'Ukuran tiap lampiran maksimal 5 MB.',
        ]);

        $this->ensureCabangAccessible((int) $data['cabang_id']);
        $cabang = Cabang::query()->find((int) $data['cabang_id']);
        if (!$cabang || !$cabang->status) {
            throw ValidationException::withMessages(['cabang_id' => ['Cabang yang dipilih tidak aktif.']]);
        }
        if ($cabang->perusahaan_id && (int) $data['perusahaan_id'] !== (int) $cabang->perusahaan_id) {
            throw ValidationException::withMessages(['perusahaan_id' => ['Badan usaha harus sesuai dengan cabang yang dipilih.']]);
        }

        // Barang master harus sesuai jenis PR (Supplies vs Stok Bahan / Inventory).
        $idMaster = array_values(array_filter($data['produk_id']));
        if ($idMaster) {
            $salah = Produk::query()->whereIn('id', $idMaster)->where('kelompok', '!=', $data['jenis_barang'])->pluck('nama');
            if ($salah->isNotEmpty()) {
                throw ValidationException::withMessages(['jenis_barang' => ['Barang berikut bukan kelompok ' . PermintaanBarang::JENIS_BARANG[$data['jenis_barang']] . ': ' . $salah->take(5)->implode(', ') . '.']]);
            }
        }

        foreach ($data['qty'] as $i => $qty) {
            $punyaMaster = !empty($data['produk_id'][$i] ?? null);
            $nama = trim((string) ($data['nama_bebas'][$i] ?? ''));
            if (!$punyaMaster && $nama === '') {
                throw ValidationException::withMessages(['produk_id' => ['Baris ' . ($i + 1) . ': pilih barang dari master atau isi nama barang baru.']]);
            }
            if (!$punyaMaster && trim((string) ($data['satuan'][$i] ?? '')) === '') {
                throw ValidationException::withMessages(['satuan' => ['Baris ' . ($i + 1) . ': satuan wajib diisi untuk barang baru.']]);
            }
        }

        return $data;
    }

    private function kolomHeader(array $data): array
    {
        return [
            'cabang_id' => $data['cabang_id'],
            'perusahaan_id' => $data['perusahaan_id'],
            'departemen_id' => $data['departemen_id'],
            'kategori_budget_id' => $data['kategori_budget_id'],
            'jenis_barang' => $data['jenis_barang'],
            'tanggal_dibutuhkan' => $data['tanggal_dibutuhkan'] ?? null,
            'prioritas' => $data['prioritas'],
            'catatan' => $data['catatan'] ?? null,
        ];
    }

    private function simpanItem(PermintaanBarang $pr, array $data): void
    {
        $produkIds = array_filter($data['produk_id']);
        $produk = Produk::query()->with('satuan')->whereIn('id', $produkIds)->get()->keyBy('id');
        $total = 0;

        foreach ($data['qty'] as $i => $qty) {
            $produkId = $data['produk_id'][$i] ?? null;
            $harga = (float) ($data['harga_estimasi'][$i] ?? 0);
            $subtotal = round((float) $qty * $harga, 2);
            $total += $subtotal;

            $pr->items()->create([
                'produk_id' => $produkId ?: null,
                'is_item_baru' => !$produkId,
                'nama_bebas' => $produkId ? null : trim($data['nama_bebas'][$i]),
                'satuan' => $produkId ? ($produk[$produkId]->satuan?->nama) : trim($data['satuan'][$i]),
                'qty' => $qty,
                'harga_estimasi' => $harga,
                'subtotal' => $subtotal,
                'pemasok_usulan_id' => ($data['pemasok_usulan_id'][$i] ?? null) ?: null,
                'catatan' => $data['catatan_item'][$i] ?? null,
            ]);
        }

        $pr->update(['total_estimasi' => $total]);
    }

    private function simpanLampiran(PermintaanBarang $pr, Request $request): void
    {
        foreach ((array) $request->file('lampiran', []) as $file) {
            $path = $file->store("procurement/pr/{$pr->id}", 'local');
            $pr->lampiran()->create([
                'lampiranable_type' => $pr->getTable(),
                'jenis' => 'pr',
                'nama_asli' => $file->getClientOriginalName(),
                'path' => $path,
                'mime' => $file->getClientMimeType(),
                'ukuran' => $file->getSize(),
                'diunggah_oleh' => $request->user()->id,
            ]);
        }
    }

    private function lanjutSetelahSimpan(Request $request, PermintaanBarang $pr, string $pesan)
    {
        if ($request->input('aksi') !== 'ajukan') {
            return redirect()->route('procurement.pr.show', $pr->id)->with('success', $pesan);
        }

        try {
            $pr = $this->approval->ajukan($pr, $request->user());
        } catch (ValidationException $e) {
            // Draft sudah tersimpan; tampilkan alasan gagal ajukan di halaman ubah.
            return redirect()->route('procurement.pr.edit', $pr->id)
                ->with('success', 'PR tersimpan sebagai draft.')
                ->withErrors($e->errors());
        }

        return redirect()->route('procurement.pr.show', $pr->id)->with('success',
            $pr->status === PermintaanBarang::STATUS_DISETUJUI
                ? 'PR diajukan dan disetujui otomatis.'
                : 'PR diajukan dan menunggu persetujuan.');
    }

    private function muatLihat(PermintaanBarang $pr): PermintaanBarang
    {
        abort_unless(
            PermintaanBarang::query()->visibleTo(auth()->user())->whereKey($pr->id)->exists(),
            403,
            'Anda tidak memiliki akses ke PR ini.'
        );

        return $pr;
    }

    /** Pemohon (atau Super Admin) pemilik PR. */
    private function boleh(Request $request, PermintaanBarang $pr): bool
    {
        $user = $request->user();

        return $user->isSuperAdmin() || (int) $pr->dibuat_oleh === (int) $user->id;
    }

    private function pastikanBisaDiedit(Request $request, PermintaanBarang $pr): void
    {
        abort_unless($this->boleh($request, $pr), 403, 'Hanya pemohon yang dapat mengubah PR ini.');
        abort_unless($pr->bisaDiedit(), 403, 'PR dengan status ini tidak dapat diubah.');
    }

    /** @return array<int,float> produk_id => harga beli terakhir dari PO */
    private function hargaTerakhir(array $produkIds): array
    {
        if (empty($produkIds)) {
            return [];
        }

        return DB::table('pesanan_pembelian_item as i')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->whereIn('i.produk_id', $produkIds)
            ->where('i.harga', '>', 0)
            ->orderByDesc('p.tanggal_po')->orderByDesc('i.id')
            ->get(['i.produk_id', 'i.harga'])
            ->unique('produk_id')
            ->pluck('harga', 'produk_id')
            ->map(fn ($h) => (float) $h)
            ->all();
    }
}
