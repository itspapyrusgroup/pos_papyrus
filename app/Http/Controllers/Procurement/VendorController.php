<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\HargaSupplierHistory;
use App\Models\Pemasok;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VendorController extends Controller
{
    public function index(Request $request)
    {
        $query = Pemasok::query()->withCount('pesananPembelian')->orderBy('nama');

        if ($request->filled('q')) {
            $cari = '%' . $request->input('q') . '%';
            $query->where(fn ($w) => $w->where('nama', 'like', $cari)->orWhere('kategori', 'like', $cari)
                ->orWhere('kontak', 'like', $cari)->orWhere('kode', 'like', $cari));
        }
        if ($request->filled('tipe')) {
            $query->where('tipe', $request->input('tipe'));
        }
        if ($request->input('aktif', '1') !== 'semua') {
            $query->where('status', $request->input('aktif', '1') === '1');
        }

        return view('procurement.vendor.index', [
            'daftar' => $query->paginate(18)->withQueryString(),
            'kategoriList' => Pemasok::query()->whereNotNull('kategori')->distinct()->orderBy('kategori')->pluck('kategori'),
        ]);
    }

    public function show(Pemasok $pemasok)
    {
        $riwayatHarga = HargaSupplierHistory::query()->with('produk:id,kode,nama')
            ->where('pemasok_id', $pemasok->id)->orderByDesc('tanggal')->orderByDesc('id')->limit(50)->get();

        return view('procurement.vendor.show', [
            'vendor' => $pemasok,
            'poList' => $pemasok->pesananPembelian()->with('perusahaan')->latest('id')->limit(20)->get(),
            'itemDibeli' => $riwayatHarga->groupBy('produk_id'),
            'riwayatHarga' => $riwayatHarga,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);
        $pemasok = Pemasok::query()->create($data + ['kode' => $this->kodeBaru()]);
        AuditLog::catat($pemasok, 'buat', null, $pemasok->only(['nama', 'tipe']));

        return redirect()->route('procurement.vendor.show', $pemasok->id)->with('success', 'Vendor ditambahkan.');
    }

    public function update(Request $request, Pemasok $pemasok)
    {
        $lama = $pemasok->only(['nama', 'tipe', 'top_kode', 'lead_time_hari', 'status']);
        $pemasok->update($this->validasi($request));
        AuditLog::catat($pemasok, 'ubah', $lama, $pemasok->only(array_keys($lama)));

        return redirect()->route('procurement.vendor.show', $pemasok->id)->with('success', 'Vendor diperbarui.');
    }

    private function validasi(Request $request): array
    {
        $v = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'tipe' => ['required', Rule::in(array_keys(config('procurement.tipe_vendor')))],
            'kategori' => ['nullable', 'string', 'max:50'],
            'kontak' => ['nullable', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s\-]*$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'alamat' => ['nullable', 'string'],
            'top_kode' => ['required', Rule::in(array_keys(config('procurement.top')))],
            'lead_time_hari' => ['nullable', 'integer', 'min:0', 'max:365'],
            'rekening_bank' => ['nullable', 'string', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'rating_manual' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'catatan' => ['nullable', 'string'],
        ]);

        return $v + [
            'status' => $request->boolean('status'),
            'lead_time_hari' => (int) ($v['lead_time_hari'] ?? 0),
            'kategori' => $v['kategori'] ?? 'Default',
            'credit_terms_hari' => (int) (config('procurement.top.' . $v['top_kode'] . '.1') ?? 0),
        ];
    }

    private function kodeBaru(): string
    {
        $angka = (int) Pemasok::query()->where('kode', 'like', 'SUP-%')->get(['kode'])
            ->map(fn ($p) => (int) substr($p->kode, 4))->max();

        return 'SUP-' . str_pad((string) ($angka + 1), 4, '0', STR_PAD_LEFT);
    }
}
