<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiKlien;
use App\Models\PesananPenjualan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Baca transaksi penjualan POS untuk aplikasi eksternal. Hanya GET; tidak menyentuh modul Purchasing. */
class PenjualanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
            'cabang_id' => ['nullable', 'integer'],
            'status_pembayaran' => ['nullable', Rule::in(['DRAFT', 'PARTIALLY_PAID', 'PAID', 'CANCELLED'])],
            'updated_since' => ['nullable', 'date'],
            'termasuk_void' => ['nullable', 'boolean'],
            'no_ko' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $noKo = trim((string) ($data['no_ko'] ?? ''));

        $q = $this->kueri($request)
            ->when($data['dari'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v . ' 00:00:00'))
            ->when($data['sampai'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v . ' 23:59:59'))
            ->when($data['cabang_id'] ?? null, fn ($q, $v) => $q->where('cabang_id', $v))
            ->when($data['status_pembayaran'] ?? null, fn ($q, $v) => $q->where('status_pembayaran', $v))
            ->when($noKo !== '', fn ($q) => $q->whereHas('kantongOrder', fn ($k) => $k->where('nomor_ko', $noKo)))
            ->when($data['updated_since'] ?? null, fn ($q, $v) => $q->where('updated_at', '>=', $v))
            ->when(!$request->boolean('termasuk_void'), fn ($q) => $q->whereNull('voided_at'))
            ->orderBy('updated_at')->orderBy('id');

        $hal = $q->paginate((int) ($data['per_page'] ?? 50))->withQueryString();

        return response()->json([
            'data' => $hal->getCollection()->map(fn ($p) => $this->bentuk($p))->values(),
            'meta' => ['halaman' => $hal->currentPage(), 'per_halaman' => $hal->perPage(), 'total' => $hal->total(), 'halaman_terakhir' => $hal->lastPage()],
            'links' => ['berikutnya' => $hal->nextPageUrl()],
        ]);
    }

    public function show(Request $request, string $nomorSo): JsonResponse
    {
        $p = $this->kueri($request)->where('nomor_so', $nomorSo)->first();
        abort_unless($p, 404, 'Transaksi tidak ditemukan.');

        return response()->json(['data' => $this->bentuk($p)]);
    }

    public function showKo(Request $request, string $nomorKo): JsonResponse
    {
        $nomorKo = trim($nomorKo);
        $p = $this->kueri($request)
            ->whereHas('kantongOrder', fn ($k) => $k->where('nomor_ko', $nomorKo))
            ->latest('id')
            ->first();
        abort_unless($p, 404, 'Transaksi dengan No. KO tersebut tidak ditemukan.');

        return response()->json(['data' => $this->bentuk($p)]);
    }

    private function kueri(Request $request)
    {
        /** @var ApiKlien $klien */
        $klien = $request->attributes->get('api_klien');
        $cabang = $klien->cabangDiizinkan();

        return PesananPenjualan::query()
            ->with(['cabang:id,kode,nama', 'pelanggan:id,nama,no_hp', 'kantongOrder:id,pesanan_penjualan_id,nomor_ko', 'items.produk:id,kode,nama', 'items.paket:id,kode,nama', 'pembayaran.metodePembayaran:id,kode,nama'])
            ->when($cabang !== null, fn ($q) => $q->whereIn('cabang_id', $cabang));
    }

    private function bentuk(PesananPenjualan $p): array
    {
        return [
            'nomor_so' => $p->nomor_so,
            'nomor_ko' => $p->kantongOrder?->nomor_ko,
            'tanggal' => $p->created_at?->toIso8601String(),
            'diubah_pada' => $p->updated_at?->toIso8601String(),
            'cabang' => $p->cabang ? ['id' => $p->cabang->id, 'kode' => $p->cabang->kode, 'nama' => $p->cabang->nama] : null,
            'pelanggan' => ['nama' => $p->pelanggan?->nama ?? $p->customer_name, 'no_hp' => $p->pelanggan?->no_hp ?? $p->customer_phone],
            'total' => (float) $p->total,
            'diskon_otomatis' => (float) $p->diskon_otomatis,
            'dibayar' => (float) $p->paid_total,
            'sisa' => (float) $p->balance,
            'status_pembayaran' => $p->status_pembayaran,
            'promo_kode' => $p->promo_kode,
            'void' => $p->voided_at !== null,
            'void_pada' => $p->voided_at?->toIso8601String(),
            'catatan' => $p->catatan,
            'item' => $p->items->map(fn ($i) => [
                'kode' => $i->produk?->kode ?? $i->paket?->kode,
                'nama' => $i->produk?->nama ?? $i->paket?->nama,
                'jenis' => $i->paket_id ? 'paket' : 'produk',
                'qty' => (float) $i->qty, 'harga' => (float) $i->harga, 'diskon' => (float) $i->diskon, 'subtotal' => (float) $i->subtotal,
                'void' => (bool) $i->is_void,
            ])->values(),
            'pembayaran' => $p->pembayaran->map(fn ($b) => [
                'metode' => $b->metodePembayaran?->nama, 'kode_metode' => $b->metodePembayaran?->kode,
                'tipe' => $b->tipe, 'nominal' => (float) $b->nominal, 'tanggal' => $b->tanggal_bayar?->toIso8601String(),
            ])->values(),
        ];
    }
}
