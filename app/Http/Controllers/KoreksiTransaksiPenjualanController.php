<?php

namespace App\Http\Controllers;

use App\Models\AntrianStudioTugas;
use App\Models\BookingStudio;
use App\Models\Cabang;
use App\Models\KartuStok;
use App\Models\KantongOrder;
use App\Models\KoTrackingItemCheck;
use App\Models\MetodePembayaran;
use App\Models\Paket;
use App\Models\PembayaranPenjualan;
use App\Models\PenjualanEditLog;
use App\Models\PenjualanPaymentMethodLog;
use App\Models\PenjualanVoidLog;
use App\Models\PesananPenjualan;
use App\Models\PesananPenjualanItem;
use App\Models\Produk;
use App\Models\StokCabang;
use App\Models\TemplateHargaItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KoreksiTransaksiPenjualanController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'no_ko' => ['nullable', 'string', 'max:30'],
            'cabang_id' => ['nullable', 'integer', Rule::exists('cabang', 'id')->where('status', true)],
        ]);

        $activeCabangId = (int) ($this->activeCabangId() ?? 0);
        $lookupCabangId = (int) ($validated['cabang_id'] ?? $activeCabangId);
        if ($lookupCabangId > 0) {
            $this->ensureCabangAccessible($lookupCabangId);
        }
        $order = null;

        if (!empty($validated['no_ko'])) {
            $order = $this->findOrderByKo($validated['no_ko'], $lookupCabangId);
        }
        $booking = $order
            ? BookingStudio::query()->where('pesanan_penjualan_id', $order->id)->latest('id')->first()
            : null;
        $activeOrderItems = $order ? $order->items->where('is_void', false)->values() : collect();
        $voucherOptions = $order
            ? app(\App\Services\PromoKetersediaan::class)->voucherEntries(
                (int) $order->cabang_id,
                (float) $activeOrderItems->sum('subtotal'),
                now(),
                $this->voucherItemPayload($activeOrderItems)
            )
            : [];

        return view('pages.pos.koreksi-transaksi-penjualan', [
            'activeCabang' => $activeCabangId > 0 ? Cabang::query()->find($activeCabangId) : null,
            'cabangTersedia' => $this->accessibleCabangQuery()->get(['id', 'nama']),
            'cabangDefaultId' => $activeCabangId,
            'cabangFilterId' => $lookupCabangId,
            'order' => $order,
            'booking' => $booking,
            'voucherOptions' => $voucherOptions,
            'paketOptions' => Paket::query()
                ->where('status', true)
                ->orderBy('nama')
                ->get(['id', 'kode', 'nama', 'harga_default']),
            'metodePembayaranOptions' => $this->paymentMethodsForCabang($lookupCabangId),
            'userOptions' => $this->activeUsersForCabang($lookupCabangId),
        ]);
    }

    public function produkCari(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $templateHargaId = (int) $request->query('template_harga_id', 0);

        $produk = Produk::query()
            ->where('status', true)
            ->when($q !== '', function ($builder) use ($q) {
                $builder->where(function ($inner) use ($q) {
                    $inner->where('nama', 'like', '%' . $q . '%')
                        ->orWhere('kode', 'like', '%' . $q . '%');
                });
            })
            ->orderBy('nama')
            ->limit(30)
            ->get(['id', 'kode', 'nama', 'harga_default']);

        $hargaMap = [];
        if ($templateHargaId > 0 && $produk->isNotEmpty()) {
            $hargaMap = TemplateHargaItem::query()
                ->where('template_harga_id', $templateHargaId)
                ->where('jenis_item', 'PRODUK')
                ->where('status', true)
                ->whereIn('item_id', $produk->pluck('id')->all())
                ->pluck('harga', 'item_id')
                ->all();
        }

        return response()->json([
            'results' => $produk->map(fn ($p) => [
                'id' => (int) $p->id,
                'text' => trim(($p->kode ? $p->kode . ' - ' : '') . $p->nama),
                'kode' => $p->kode,
                'nama' => $p->nama,
                'harga' => (float) ($hargaMap[$p->id] ?? $p->harga_default ?? 0),
            ])->values(),
        ]);
    }

    public function update(Request $request, PesananPenjualan $pesananPenjualan): RedirectResponse
    {
        $this->ensureCabangAccessible((int) $pesananPenjualan->cabang_id);
        $kantongOrderId = KantongOrder::query()
            ->where('pesanan_penjualan_id', (int) $pesananPenjualan->id)
            ->value('id');

        $data = $request->validate([
            'no_ko' => ['required', 'string', 'max:30', Rule::unique('kantong_order', 'nomor_ko')->ignore($kantongOrderId)],
            'voucher_kode' => ['nullable', 'string', 'max:40'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^\d+$/'],
            'customer_address' => ['nullable', 'string'],
            'catatan' => ['nullable', 'string'],
            'cs1_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'cs2_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'spv_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'kasir_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fotografer_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'cabang_id' => ['required', 'integer', Rule::exists('cabang', 'id')->where('status', true)],
            'alasan_koreksi' => ['required', 'string', 'min:5'],
            'booking_date' => ['nullable', 'date'],
            'booking_time' => ['nullable', 'date_format:H:i'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:pesanan_penjualan_item,id'],
            'items.*.paket_id' => ['nullable', 'integer', 'exists:paket,id'],
            'items.*.harga' => ['required', 'numeric', 'min:0'],
            'items.*.diskon' => ['nullable', 'numeric', 'min:0'],
            'items.*.delete' => ['nullable', 'boolean'],
            'new_items' => ['nullable', 'array'],
            'new_items.*.paket_id' => ['nullable', 'integer', Rule::exists('paket', 'id')->where('status', true)],
            'new_items.*.produk_id' => ['nullable', 'integer', Rule::exists('produk', 'id')->where('status', true)],
            'new_items.*.qty' => ['required', 'numeric', 'gt:0'],
            'new_items.*.harga' => ['required', 'numeric', 'min:0'],
            'new_items.*.diskon' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['nullable', 'array'],
            'payments.*.id' => ['required', 'integer', 'exists:pembayaran_penjualan,id'],
            'payments.*.metode_pembayaran_id' => ['required', 'integer', 'exists:metode_pembayaran,id'],
            'payments.*.nominal' => ['required', 'numeric', 'min:0'],
            'payments.*.delete' => ['nullable', 'boolean'],
            'new_payments' => ['nullable', 'array'],
            'new_payments.*.metode_pembayaran_id' => ['required', 'integer', 'exists:metode_pembayaran,id'],
            'new_payments.*.tipe' => ['required', 'in:DP,FINAL,ADDON'],
            'new_payments.*.nominal' => ['required', 'numeric', 'gt:0'],
        ]);

        $this->ensureCabangAccessible((int) $data['cabang_id']);
        foreach (($data['new_items'] ?? []) as $newItem) {
            $adaPaket = !empty($newItem['paket_id']);
            $adaProduk = !empty($newItem['produk_id']);
            if ($adaPaket === $adaProduk) {
                throw ValidationException::withMessages([
                    'new_items' => ['Setiap baris item baru harus memilih salah satu: Paket atau Produk.'],
                ]);
            }
        }

        DB::transaction(function () use ($data, $pesananPenjualan) {
            $editedAt = now();
            $order = PesananPenjualan::query()
                ->with([
                    'kantongOrder',
                    'items.paket',
                    'items.produk',
                    'pembayaran.metodePembayaran',
                    'editLogs.editedBy:id,name',
                    'fotografer:id,name',
                ])
                ->lockForUpdate()
                ->findOrFail($pesananPenjualan->id);

            $booking = BookingStudio::query()
                ->where('pesanan_penjualan_id', $order->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($booking && (empty($data['booking_date']) || empty($data['booking_time']))) {
                throw ValidationException::withMessages([
                    'booking_date' => ['Tanggal dan jam booking wajib diisi untuk transaksi ini.'],
                ]);
            }

            if (in_array((string) $order->status_pembayaran, ['VOID', 'CANCELLED'], true)) {
                throw ValidationException::withMessages([
                    'no_ko' => ['Transaksi dengan status VOID/CANCELLED tidak bisa dikoreksi dari halaman ini.'],
                ]);
            }

            $originalCabangId = (int) $order->cabang_id;
            $targetCabangId = (int) $data['cabang_id'];
            $branchChanged = $targetCabangId !== $originalCabangId;

            $allowedUserIds = $this->activeUsersForCabang($targetCabangId)->pluck('id')->map(fn ($id) => (int) $id)->all();
            foreach (['cs1_user_id', 'cs2_user_id', 'spv_user_id', 'kasir_user_id', 'fotografer_user_id'] as $field) {
                $userId = (int) ($data[$field] ?? 0);
                $existingUserId = (int) ($order->{$field} ?? 0);
                if ($userId > 0 && !in_array($userId, $allowedUserIds, true)
                    && (!$branchChanged || $userId !== $existingUserId)) {
                    throw ValidationException::withMessages([
                        $field => ['User yang dipilih tidak aktif di cabang transaksi tujuan.'],
                    ]);
                }
            }

            $activeItems = $order->items->where('is_void', false)->values();
            $submittedItems = collect($data['items'])
                ->keyBy(fn (array $row) => (int) $row['id']);

            if ($submittedItems->count() !== $activeItems->count()
                || $activeItems->pluck('id')->diff($submittedItems->keys())->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Daftar item transaksi berubah. Muat ulang halaman koreksi lalu coba lagi.'],
                ]);
            }

            $positivePayments = $order->pembayaran
                ->filter(fn ($payment) => (float) $payment->nominal >= 0 && (string) $payment->tipe !== 'VOID')
                ->values();
            $submittedPayments = collect($data['payments'] ?? [])
                ->keyBy(fn (array $row) => (int) $row['id']);

            if ($submittedPayments->count() !== $positivePayments->count()
                || $positivePayments->pluck('id')->diff($submittedPayments->keys())->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'payments' => ['Daftar pembayaran aktif berubah. Muat ulang halaman koreksi lalu coba lagi.'],
                ]);
            }

            $allowedMethodIds = $this->paymentMethodsForCabang($targetCabangId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $beforeSnapshot = $this->buildSnapshot($order->fresh([
                'kantongOrder',
                'kasir:id,name',
                'cs1:id,name',
                'cs2:id,name',
                'spv:id,name',
                'fotografer:id,name',
                'items.paket',
                'items.produk',
                'pembayaran.metodePembayaran',
            ]));
            if ($booking) {
                $beforeSnapshot['booking'] = ['tanggal_booking' => $booking->tanggal_booking?->format('Y-m-d H:i:s')];
            }

            // Use the corrected branch for newly added package lines and their stock reservation.
            $order->cabang_id = $targetCabangId;
            $kantongOrder = KantongOrder::query()
                ->where('pesanan_penjualan_id', (int) $order->id)
                ->lockForUpdate()
                ->first();
            if (!$kantongOrder) {
                throw ValidationException::withMessages([
                    'no_ko' => ['Data KO untuk transaksi ini tidak ditemukan.'],
                ]);
            }
            $kantongOrder->update([
                'nomor_ko' => trim((string) $data['no_ko']),
                'cabang_id' => $targetCabangId,
                'updated_at' => $editedAt,
            ]);

            $removeItemIds = [];
            foreach ($activeItems as $item) {
                $row = $submittedItems->get((int) $item->id);
                $isDelete = (bool) ($row['delete'] ?? false);
                $harga = round((float) ($row['harga'] ?? 0), 2);
                $diskon = round((float) ($row['diskon'] ?? 0), 2);
                $maxDiskon = round((float) $item->qty * $harga, 2);

                if ($diskon > $maxDiskon) {
                    throw ValidationException::withMessages([
                        'items' => ['Diskon item tidak boleh melebihi total harga item.'],
                    ]);
                }

                $isPackageItem = !empty($item->paket_id);
                $newPaketId = $isPackageItem ? (int) ($row['paket_id'] ?? 0) : 0;
                if ($isPackageItem && !$isDelete && $newPaketId <= 0) {
                    throw ValidationException::withMessages([
                        'items' => ['Paket pada item aktif wajib dipilih.'],
                    ]);
                }

                $packageChanged = $isPackageItem && !$isDelete && $newPaketId !== (int) $item->paket_id;
                if ($isDelete || $packageChanged) {
                    $this->syncPendingStudioTasks($item, $isDelete ? null : $newPaketId, $packageChanged);
                }

                if ($isDelete) {
                    $removeItemIds[] = (int) $item->id;
                    $item->update([
                        'is_void' => true,
                        'voided_at' => $editedAt,
                        'updated_at' => $editedAt,
                    ]);
                    continue;
                }

                $item->update([
                    'paket_id' => $isPackageItem ? $newPaketId : $item->paket_id,
                    'harga' => $harga,
                    'diskon' => $diskon,
                    'subtotal' => max(round(((float) $item->qty * $harga) - $diskon, 2), 0),
                    'updated_at' => $editedAt,
                ]);
            }

            $newItems = collect($data['new_items'] ?? [])->values();
            if (($activeItems->count() - count($removeItemIds) + $newItems->count()) < 1) {
                throw ValidationException::withMessages([
                    'items' => ['Minimal harus ada satu item aktif tersisa di transaksi.'],
                ]);
            }

            foreach ($newItems as $newItem) {
                $qty = (float) $newItem['qty'];
                $harga = round((float) $newItem['harga'], 2);
                $diskon = round((float) ($newItem['diskon'] ?? 0), 2);
                if ($diskon > $qty * $harga) {
                    throw ValidationException::withMessages([
                        'new_items' => ['Diskon item baru tidak boleh melebihi total harga item.'],
                    ]);
                }

                $paketId = (int) ($newItem['paket_id'] ?? 0);
                $produkId = (int) ($newItem['produk_id'] ?? 0);
                if ($paketId > 0) {
                    $paket = Paket::query()->findOrFail($paketId);
                    PesananPenjualanItem::query()->create([
                        'pesanan_penjualan_id' => (int) $order->id,
                        'cabang_id' => (int) $order->cabang_id,
                        'paket_id' => (int) $paket->id,
                        'produk_id' => null,
                        'shift_kasir_id' => $order->shift_kasir_id,
                        'kasir_user_id' => $order->kasir_user_id,
                        'qty' => $qty,
                        'harga' => $harga,
                        'diskon' => $diskon,
                        'subtotal' => max(round(($qty * $harga) - $diskon, 2), 0),
                        'created_at' => $editedAt,
                        'updated_at' => $editedAt,
                    ]);

                    $this->applyStockForAddedPackage($paket, $qty, $order, $editedAt);
                } else {
                    $produk = Produk::query()->findOrFail($produkId);
                    PesananPenjualanItem::query()->create([
                        'pesanan_penjualan_id' => (int) $order->id,
                        'cabang_id' => (int) $order->cabang_id,
                        'paket_id' => null,
                        'produk_id' => (int) $produk->id,
                        'shift_kasir_id' => $order->shift_kasir_id,
                        'kasir_user_id' => $order->kasir_user_id,
                        'qty' => $qty,
                        'harga' => $harga,
                        'diskon' => $diskon,
                        'subtotal' => max(round(($qty * $harga) - $diskon, 2), 0),
                        'created_at' => $editedAt,
                        'updated_at' => $editedAt,
                    ]);

                    $this->applyStockForAddedProduct($produk, $qty, $order, $editedAt);
                }
            }

            $removeLog = null;
            if (!empty($removeItemIds)) {
                $removeLog = PenjualanVoidLog::query()->create([
                    'pesanan_penjualan_id' => (int) $order->id,
                    'kantong_order_id' => (int) ($order->kantongOrder?->id ?? 0) ?: null,
                    'otp_id' => null,
                    'tipe_void' => 'REMOVE',
                    'tipe_transaksi' => 'CURRENT_DAY',
                    'alasan' => 'Koreksi transaksi: ' . trim((string) $data['alasan_koreksi']),
                    'nominal_void' => 0,
                    'void_effective_date' => $editedAt->toDateString(),
                    'voided_at' => $editedAt,
                    'voided_by_user_id' => (int) Auth::id(),
                    'authorized_by_user_id' => null,
                    'item_payload' => array_values($removeItemIds),
                    'created_at' => $editedAt,
                    'updated_at' => $editedAt,
                ]);

                PesananPenjualanItem::query()
                    ->whereIn('id', $removeItemIds)
                    ->update([
                        'void_log_id' => (int) $removeLog->id,
                        'updated_at' => $editedAt,
                    ]);
            }

            foreach ($positivePayments as $payment) {
                $row = $submittedPayments->get((int) $payment->id);
                $isDelete = (bool) ($row['delete'] ?? false);

                if ($isDelete) {
                    PenjualanPaymentMethodLog::query()
                        ->where('pembayaran_penjualan_id', (int) $payment->id)
                        ->delete();

                    $payment->delete();
                    continue;
                }

                $metodeId = (int) ($row['metode_pembayaran_id'] ?? 0);
                $nominal = round((float) ($row['nominal'] ?? 0), 2);

                $methodUnchangedFromOriginalBranch = $branchChanged
                    && $metodeId === (int) $payment->metode_pembayaran_id;
                if (!in_array($metodeId, $allowedMethodIds, true) && !$methodUnchangedFromOriginalBranch) {
                    throw ValidationException::withMessages([
                        'payments' => ['Ada metode pembayaran yang tidak aktif untuk cabang transaksi ini.'],
                    ]);
                }

                $payment->update([
                    'metode_pembayaran_id' => $metodeId,
                    'nominal' => $nominal,
                    'updated_at' => $editedAt,
                ]);
            }

            foreach (($data['new_payments'] ?? []) as $newPayment) {
                $metodeId = (int) $newPayment['metode_pembayaran_id'];
                if (!in_array($metodeId, $allowedMethodIds, true)) {
                    throw ValidationException::withMessages([
                        'new_payments' => ['Metode pembayaran baru tidak aktif untuk cabang transaksi ini.'],
                    ]);
                }

                PembayaranPenjualan::query()->create([
                    'pesanan_penjualan_id' => (int) $order->id,
                    'metode_pembayaran_id' => $metodeId,
                    'shift_kasir_id' => $order->shift_kasir_id,
                    'kasir_user_id' => $order->kasir_user_id,
                    'nominal' => round((float) $newPayment['nominal'], 2),
                    'tipe' => $newPayment['tipe'],
                    'tanggal_bayar' => $editedAt,
                    'created_at' => $editedAt,
                    'updated_at' => $editedAt,
                ]);
            }

            $activeItemsForPromo = PesananPenjualanItem::query()
                ->where('pesanan_penjualan_id', (int) $order->id)
                ->where('is_void', false)
                ->get(['produk_id', 'paket_id', 'subtotal']);
            $itemTotal = round((float) $activeItemsForPromo->sum('subtotal'), 2);
            $voucherItemPayload = $this->voucherItemPayload($activeItemsForPromo);

            $oldPromoCode = trim((string) $order->promo_kode);
            $oldPromoSource = strtoupper(trim((string) $order->promo_sumber));
            $oldVoucherCode = $oldPromoSource === 'VOUCHER' ? $oldPromoCode : '';
            $selection = trim((string) ($data['voucher_kode'] ?? '__KEEP__'));
            $newPromoCode = $oldPromoCode;
            $newPromoSource = $oldPromoSource;
            $promoDiscount = min(max((float) $order->diskon_otomatis, 0), $itemTotal);

            if ($selection === '__REMOVE__') {
                $newPromoCode = '';
                $newPromoSource = '';
                $promoDiscount = 0;
            } elseif ($selection !== '__KEEP__' && $selection !== '') {
                $voucherEntry = collect(app(\App\Services\PromoKetersediaan::class)->voucherEntries(
                    $targetCabangId,
                    $itemTotal,
                    now(),
                    $voucherItemPayload
                ))->first(fn (array $entry) => strtoupper((string) $entry['kode']) === strtoupper($selection));

                if (!$voucherEntry || empty($voucherEntry['layak'])) {
                    throw ValidationException::withMessages([
                        'voucher_kode' => ['Voucher tidak aktif atau tidak memenuhi syarat tanggal, cabang, minimum pembelian, jam/hari aktif, atau kuota.'],
                    ]);
                }

                $newPromoCode = (string) $voucherEntry['kode'];
                $newPromoSource = 'VOUCHER';
                $promoDiscount = min((float) $voucherEntry['diskon_hitung'], $itemTotal);
            }

            if ($oldVoucherCode !== '' && strtoupper($oldVoucherCode) !== strtoupper($newPromoSource === 'VOUCHER' ? $newPromoCode : '')) {
                $oldVoucher = \App\Models\VoucherPromosi::query()
                    ->where('kode', $oldVoucherCode)
                    ->lockForUpdate()
                    ->first();
                if ($oldVoucher && (int) $oldVoucher->terpakai > 0) {
                    $oldVoucher->decrement('terpakai');
                }
            }
            if ($newPromoSource === 'VOUCHER'
                && strtoupper($newPromoCode) !== strtoupper($oldVoucherCode)) {
                \App\Models\VoucherPromosi::query()
                    ->where('kode', $newPromoCode)
                    ->lockForUpdate()
                    ->increment('terpakai');
            }

            $noteLines = preg_split('/\\R/', trim((string) ($data['catatan'] ?? ''))) ?: [];
            $noteLines = array_values(array_filter($noteLines, fn (string $line) => !str_starts_with(trim($line), 'Promo dipakai:')));
            if ($newPromoCode !== '' && $promoDiscount > 0) {
                $noteLines[] = 'Promo dipakai: ' . $newPromoCode . ' (diskon Rp ' . number_format($promoDiscount, 0, ',', '.') . ')';
            }
            $updatedNote = trim(implode(PHP_EOL, $noteLines));
            $newTotal = max($itemTotal - $promoDiscount, 0);

            $paidTotal = (float) PembayaranPenjualan::query()
                ->where('pesanan_penjualan_id', (int) $order->id)
                ->sum('nominal');

            $order->update([
                'customer_name' => trim((string) $data['customer_name']),
                'customer_phone' => trim((string) $data['customer_phone']),
                'customer_address' => $data['customer_address'] ?? null,
                'catatan' => $updatedNote !== '' ? $updatedNote : null,
                'cs1_user_id' => $data['cs1_user_id'] ?? null,
                'cs2_user_id' => $data['cs2_user_id'] ?? null,
                'spv_user_id' => $data['spv_user_id'] ?? null,
                'kasir_user_id' => $data['kasir_user_id'] ?? null,
                'fotografer_user_id' => $data['fotografer_user_id'] ?? null,
                'cabang_id' => $targetCabangId,
                'total' => $newTotal,
                'diskon_otomatis' => $promoDiscount,
                'promo_kode' => $newPromoCode !== '' ? $newPromoCode : null,
                'promo_sumber' => $newPromoSource !== '' ? $newPromoSource : null,
                'paid_total' => $paidTotal,
                'balance' => max($newTotal - $paidTotal, 0),
                'status_pembayaran' => $this->resolvePaymentStatus($newTotal, $paidTotal),
                'updated_at' => $editedAt,
            ]);

            if ($branchChanged) {
                PesananPenjualanItem::query()
                    ->where('pesanan_penjualan_id', (int) $order->id)
                    ->update(['cabang_id' => $targetCabangId, 'updated_at' => $editedAt]);
                KantongOrder::query()
                    ->where('pesanan_penjualan_id', (int) $order->id)
                    ->update(['cabang_id' => $targetCabangId, 'updated_at' => $editedAt]);
            }

            if ($booking) {
                $booking->update([
                    'tanggal_booking' => $data['booking_date'] . ' ' . $data['booking_time'] . ':00',
                ]);
            }

            $afterSnapshot = $this->buildSnapshot($order->fresh([
                'kantongOrder',
                'kasir:id,name',
                'cs1:id,name',
                'cs2:id,name',
                'spv:id,name',
                'fotografer:id,name',
                'items.paket',
                'items.produk',
                'pembayaran.metodePembayaran',
            ]));
            if ($booking) {
                $afterSnapshot['booking'] = ['tanggal_booking' => $booking->fresh()->tanggal_booking?->format('Y-m-d H:i:s')];
            }

            PenjualanEditLog::query()->create([
                'pesanan_penjualan_id' => (int) $order->id,
                'kantong_order_id' => (int) ($order->kantongOrder?->id ?? 0) ?: null,
                'edited_by_user_id' => (int) Auth::id(),
                'alasan' => trim((string) $data['alasan_koreksi']),
                'before_snapshot' => $beforeSnapshot,
                'after_snapshot' => $afterSnapshot,
                'edited_at' => $editedAt,
                'created_at' => $editedAt,
                'updated_at' => $editedAt,
            ]);
        });

        return redirect()
            ->route('koreksi-transaksi-penjualan', ['no_ko' => trim((string) $data['no_ko']), 'cabang_id' => (int) $data['cabang_id']])
            ->with('success', 'Koreksi transaksi berhasil disimpan.');
    }

    private function voucherItemPayload($items): array
    {
        return collect($items)->map(fn ($item) => [
            'jenis_item' => $item->paket_id ? 'PAKET' : 'PRODUK',
            'produk_id' => $item->produk_id ? (int) $item->produk_id : null,
            'paket_id' => $item->paket_id ? (int) $item->paket_id : null,
            'subtotal' => (float) $item->subtotal,
        ])->values()->all();
    }

    private function findOrderByKo(string $noKo, int $cabangId): ?PesananPenjualan
    {
        $ko = KantongOrder::query()
            ->with([
                'pesananPenjualan.kasir:id,name',
                'pesananPenjualan.cs1:id,name',
                'pesananPenjualan.cs2:id,name',
                'pesananPenjualan.spv:id,name',
                'pesananPenjualan.fotografer:id,name',
                'pesananPenjualan.items.paket:id,kode,nama,harga_default',
                'pesananPenjualan.items.produk:id,nama',
                'pesananPenjualan.pembayaran.metodePembayaran:id,nama',
                'pesananPenjualan.editLogs.editedBy:id,name',
            ])
            ->where('nomor_ko', trim($noKo))
            ->when($cabangId > 0, fn ($query) => $query->where('cabang_id', $cabangId))
            ->first();

        if (!$ko?->pesananPenjualan) {
            return null;
        }

        $this->ensureCabangAccessible((int) $ko->pesananPenjualan->cabang_id);

        $order = $ko->pesananPenjualan;
        $workflowUsageMap = $this->itemWorkflowUsageMap(
            $order->items->pluck('id')->map(fn ($id) => (int) $id)->all()
        );

        $order->items->each(function ($item) use ($workflowUsageMap) {
            $item->setAttribute('workflow_locked', (bool) ($workflowUsageMap[(int) $item->id] ?? false));
        });

        return $order;
    }

    private function activeUsersForCabang(int $cabangId)
    {
        return User::query()
            ->with('role:id,nama')
            ->where('status', true)
            ->when($cabangId > 0, function ($query) use ($cabangId) {
                $query->whereHas('cabang', function ($inner) use ($cabangId) {
                    $inner->where('cabang.id', $cabangId);
                });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'role_id']);
    }

    private function paymentMethodsForCabang(int $cabangId)
    {
        return MetodePembayaran::query()
            ->where('status', true)
            ->when($cabangId > 0, function ($query) use ($cabangId) {
                $query->whereHas('cabang', function ($inner) use ($cabangId) {
                    $inner->where('cabang.id', $cabangId);
                });
            })
            ->orderBy('nama')
            ->get(['id', 'nama']);
    }

    private function resolvePaymentStatus(float $total, float $paid): string
    {
        if ($paid > 0 && max($total - $paid, 0) > 0) {
            return 'PARTIALLY_PAID';
        }

        if ($paid >= $total && $total > 0) {
            return 'PAID';
        }

        return 'DRAFT';
    }

    private function applyStockForAddedProduct(Produk $produk, float $qty, PesananPenjualan $order, $transactionAt): void
    {
        if (!$produk->track_stok) {
            return;
        }

        $isOnOrder = in_array((string) $order->status_pembayaran, ['DRAFT', 'PARTIALLY_PAID'], true);
        $allowMinusStock = (bool) Cabang::query()
            ->whereKey((int) $order->cabang_id)
            ->value('allow_minus_stock');

        $stok = StokCabang::query()->firstOrCreate(
            ['produk_id' => (int) $produk->id, 'cabang_id' => (int) $order->cabang_id],
            ['qty' => 0, 'qty_on_order' => 0]
        );

        if ($isOnOrder) {
            $tersedia = (float) $stok->qty - (float) $stok->qty_on_order;
            if (!$allowMinusStock && ($tersedia - $qty) < 0) {
                throw ValidationException::withMessages([
                    'new_items' => ['Stok tersedia tidak mencukupi untuk produk baru yang ditambahkan.'],
                ]);
            }
            $stok->update(['qty_on_order' => (float) $stok->qty_on_order + $qty]);
            $saldoAkhir = (float) $stok->qty;
        } else {
            $saldoAkhir = (float) $stok->qty - $qty;
            if (!$allowMinusStock && $saldoAkhir < 0) {
                throw ValidationException::withMessages([
                    'new_items' => ['Stok tidak mencukupi untuk produk baru yang ditambahkan.'],
                ]);
            }
            $stok->update(['qty' => $saldoAkhir]);
        }

        KartuStok::query()->create([
            'produk_id' => (int) $produk->id,
            'cabang_id' => (int) $order->cabang_id,
            'tipe_mutasi' => 'PENJUALAN',
            'referensi_tipe' => 'pesanan_penjualan',
            'referensi_id' => (int) $order->id,
            'qty_masuk' => 0,
            'qty_keluar' => $isOnOrder ? 0 : $qty,
            'saldo_akhir' => $saldoAkhir,
            'catatan' => $isOnOrder
                ? 'Reservasi stok On-Order dari koreksi transaksi (produk)'
                : 'Potong stok dari koreksi transaksi (produk)',
            'tanggal_mutasi' => $transactionAt,
            'created_at' => $transactionAt,
            'updated_at' => $transactionAt,
        ]);
    }

    private function applyStockForAddedPackage(Paket $paket, float $qtyPaket, PesananPenjualan $order, $transactionAt): void
    {
        $paket->loadMissing('items.produk');
        $isOnOrder = in_array((string) $order->status_pembayaran, ['DRAFT', 'PARTIALLY_PAID'], true);
        $allowMinusStock = (bool) Cabang::query()
            ->whereKey((int) $order->cabang_id)
            ->value('allow_minus_stock');

        foreach ($paket->items as $paketItem) {
            $produk = $paketItem->produk;
            if (!$produk || !$produk->track_stok) {
                continue;
            }

            $qtyKeluar = (float) $paketItem->qty * $qtyPaket;
            $stok = StokCabang::query()->firstOrCreate(
                ['produk_id' => (int) $produk->id, 'cabang_id' => (int) $order->cabang_id],
                ['qty' => 0, 'qty_on_order' => 0]
            );

            if ($isOnOrder) {
                $tersedia = (float) $stok->qty - (float) $stok->qty_on_order;
                if (!$allowMinusStock && ($tersedia - $qtyKeluar) < 0) {
                    throw ValidationException::withMessages([
                        'new_items' => ['Stok tersedia tidak mencukupi untuk salah satu produk dalam paket baru.'],
                    ]);
                }
                $stok->update(['qty_on_order' => (float) $stok->qty_on_order + $qtyKeluar]);
                $saldoAkhir = (float) $stok->qty;
            } else {
                $saldoAkhir = (float) $stok->qty - $qtyKeluar;
                if (!$allowMinusStock && $saldoAkhir < 0) {
                    throw ValidationException::withMessages([
                        'new_items' => ['Stok tidak mencukupi untuk salah satu produk dalam paket baru.'],
                    ]);
                }
                $stok->update(['qty' => $saldoAkhir]);
            }

            KartuStok::query()->create([
                'produk_id' => (int) $produk->id,
                'cabang_id' => (int) $order->cabang_id,
                'tipe_mutasi' => 'PENJUALAN',
                'referensi_tipe' => 'pesanan_penjualan',
                'referensi_id' => (int) $order->id,
                'qty_masuk' => 0,
                'qty_keluar' => $isOnOrder ? 0 : $qtyKeluar,
                'saldo_akhir' => $saldoAkhir,
                'catatan' => $isOnOrder
                    ? 'Reservasi stok On-Order dari koreksi transaksi'
                    : 'Potong stok dari koreksi transaksi',
                'tanggal_mutasi' => $transactionAt,
                'created_at' => $transactionAt,
                'updated_at' => $transactionAt,
            ]);
        }
    }

    /**
     * Refresh tasks in waiting studio queues and retain tasks from sessions
     * that have already started as workflow history.
     */
    private function syncPendingStudioTasks(PesananPenjualanItem $item, ?int $paketId, bool $resetTracking = false): void
    {
        $pendingTasks = AntrianStudioTugas::query()
            ->where('pesanan_penjualan_item_id', (int) $item->id)
            ->whereHas('antrianStudio', function ($queue) {
                $queue->whereNull('start_at')
                    ->whereNull('end_at')
                    ->whereNotIn('status', ['IN_STUDIO', 'DONE']);
            });

        $queueIds = (clone $pendingTasks)
            ->pluck('antrian_studio_id')
            ->unique()
            ->values();

        $pendingTasks->delete();

        // A package replacement changes its tracking requirements. Reset all
        // old checks so the new package must be checked from the beginning.
        $trackingChecks = KoTrackingItemCheck::query()
            ->where('pesanan_penjualan_item_id', (int) $item->id);
        if (!$resetTracking) {
            $trackingChecks->where('is_checked', false);
        }
        $trackingChecks->delete();

        if (!$paketId || $queueIds->isEmpty()) {
            return;
        }

        $paket = Paket::query()
            ->with(['items.produk.kategoriProduk'])
            ->find($paketId);
        if (!$paket) {
            return;
        }

        $jasaItems = collect($paket->items)->filter(function ($paketItem) {
            return strtoupper((string) ($paketItem->produk?->kategoriProduk?->tipe ?? '')) === 'JASA';
        });

        foreach ($queueIds as $queueId) {
            if ($jasaItems->isEmpty()) {
                AntrianStudioTugas::query()->create([
                    'antrian_studio_id' => (int) $queueId,
                    'pesanan_penjualan_item_id' => (int) $item->id,
                    'produk_id' => null,
                    'nama_tugas' => 'Sesi Foto Paket ' . ($paket->nama ?? '-'),
                    'qty' => (float) $item->qty,
                    'is_selesai' => false,
                ]);
                continue;
            }

            foreach ($jasaItems as $paketItem) {
                $namaProduk = $paketItem->produk?->nama ?? 'Jasa';
                AntrianStudioTugas::query()->create([
                    'antrian_studio_id' => (int) $queueId,
                    'pesanan_penjualan_item_id' => (int) $item->id,
                    'produk_id' => $paketItem->produk_id,
                    'nama_tugas' => $namaProduk . ' - Paket ' . ($paket->nama ?? '-'),
                    'qty' => (float) $paketItem->qty * (float) $item->qty,
                    'is_selesai' => false,
                ]);
            }
        }
    }

    private function itemWorkflowUsageMap(array $itemIds): array
    {
        $itemIds = collect($itemIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($itemIds->isEmpty()) {
            return [];
        }

        // Unchecked rows are retained by the tracker as state, so their mere
        // existence must not keep an item locked for correction.
        $trackingIds = KoTrackingItemCheck::query()
            ->whereIn('pesanan_penjualan_item_id', $itemIds->all())
            ->where('is_checked', true)
            ->pluck('pesanan_penjualan_item_id')
            ->map(fn ($id) => (int) $id);

        // Studio queue tasks are kept as workflow history. Their existence or
        // completion does not prevent a correction to the transaction item.
        return $trackingIds
            ->unique()
            ->mapWithKeys(fn ($id) => [$id => true])
            ->all();
    }

    private function buildSnapshot(PesananPenjualan $order): array
    {
        return [
            'order' => [
                'id' => (int) $order->id,
                'nomor_so' => (string) $order->nomor_so,
                'nomor_ko' => (string) ($order->kantongOrder?->nomor_ko ?? '-'),
                'cabang_id' => (int) $order->cabang_id,
                'customer_name' => (string) ($order->customer_name ?? ''),
                'customer_phone' => (string) ($order->customer_phone ?? ''),
                'customer_address' => (string) ($order->customer_address ?? ''),
                'kasir' => $order->kasir?->name,
                'cs1' => $order->cs1?->name,
                'cs2' => $order->cs2?->name,
                'spv' => $order->spv?->name,
                'fotografer' => $order->fotografer?->name,
                'catatan' => (string) ($order->catatan ?? ''),
                'status_pembayaran' => (string) $order->status_pembayaran,
                'total' => round((float) $order->total, 2),
                'paid_total' => round((float) $order->paid_total, 2),
                'balance' => round((float) $order->balance, 2),
            ],
            'items' => $order->items
                ->sortBy('id')
                ->map(function ($item) {
                    return [
                        'id' => (int) $item->id,
                        'nama' => $item->paket?->nama ?? $item->produk?->nama ?? '-',
                        'jenis' => $item->paket_id ? 'PAKET' : 'PRODUK',
                        'qty' => round((float) $item->qty, 2),
                        'harga' => round((float) $item->harga, 2),
                        'diskon' => round((float) $item->diskon, 2),
                        'subtotal' => round((float) $item->subtotal, 2),
                        'is_void' => (bool) $item->is_void,
                    ];
                })
                ->values()
                ->all(),
            'payments' => $order->pembayaran
                ->sortBy('id')
                ->map(function ($payment) {
                    return [
                        'id' => (int) $payment->id,
                        'metode' => $payment->metodePembayaran?->nama ?? '-',
                        'tipe' => (string) $payment->tipe,
                        'nominal' => round((float) $payment->nominal, 2),
                    ];
                })
                ->values()
                ->all(),
        ];
    }
}
