@extends('layouts.app')

@section('title', 'Koreksi Transaksi')

@push('styles')
<style>
    .koreksi-summary-card {
        border: 1px solid var(--bs-border-color, #dee2e6);
        border-radius: .75rem;
        padding: 1rem;
        background: var(--bs-tertiary-bg, #f8f9fa);
    }

    .koreksi-readonly {
        background: var(--bs-secondary-bg, #f1f3f5);
    }

    .koreksi-item-locked {
        border-left: 4px solid #fd7e14;
    }

    .koreksi-row-deleted {
        background: #fff3cd;
    }

    .package-picker,
    .product-picker {
        position: relative;
    }

    .package-id-select {
        display: none;
    }

    .package-search-results {
        position: absolute;
        inset: auto 0 calc(100% + 2px);
        z-index: 1050;
        max-height: 240px;
        overflow-y: auto;
        background: var(--bs-body-bg, #fff);
        border: 1px solid var(--bs-border-color, #dee2e6);
        border-radius: .375rem;
        box-shadow: 0 .25rem .5rem rgba(0, 0, 0, .12);
    }

    .package-search-option {
        display: block;
        width: 100%;
        padding: .5rem .75rem;
        border: 0;
        background: transparent;
        text-align: left;
    }

    .package-search-option:hover,
    .package-search-option:focus {
        background: var(--bs-primary-bg-subtle, #cfe2ff);
    }

    .package-search-empty {
        padding: .5rem .75rem;
        color: var(--bs-secondary-color, #6c757d);
    }
</style>
@endpush

@section('content')
@php
    $user = auth()->user();
    $canUpdate = $user?->hasPermission('pos.koreksi_transaksi.update') ?? false;
    $fixedPaymentNet = (float) ($order?->pembayaran
        ->filter(fn ($payment) => (string) $payment->tipe === 'VOID' || (float) $payment->nominal < 0)
        ->sum('nominal') ?? 0);
    $currentPromoSource = strtoupper((string) ($order?->promo_sumber ?? ''));
    $currentPromoCode = (string) ($order?->promo_kode ?? '');
    $currentVoucherSelection = $currentPromoSource === 'VOUCHER' && $currentPromoCode !== ''
        ? $currentPromoCode
        : '__KEEP__';
    $selectedVoucher = old('voucher_kode', $currentVoucherSelection);
@endphp
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">POS</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item active" aria-current="page">Koreksi Transaksi</li>
            </ol>
        </nav>
    </div>
</div>

<div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center mb-3">
    <div>
        <strong>Cabang Aktif:</strong> {{ $activeCabang?->nama ?? '-' }}
    </div>
    @if(($cabangTersedia ?? collect())->count() > 1)
        <form method="POST" action="{{ route('active-cabang.update') }}" class="d-flex align-items-center gap-2">
            @csrf
            <label class="mb-0 small">Switch Cabang:</label>
            <select name="active_cabang_id" class="form-select form-select-sm">
                @foreach($cabangTersedia as $cabangOption)
                    <option value="{{ $cabangOption->id }}" @selected((int) $cabangOption->id === (int) ($cabangDefaultId ?? 0))>
                        {{ $cabangOption->nama }}
                    </option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-primary">Terapkan</button>
        </form>
    @endif
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">No KO</label>
                <input type="text" name="no_ko" class="form-control" value="{{ request('no_ko') }}" placeholder="Masukkan No KO">
            </div>
            <div class="col-md-3">
                <label class="form-label">Cabang Pencarian</label>
                <select name="cabang_id" class="form-select">
                    @foreach($cabangTersedia as $cabangOption)
                        <option value="{{ $cabangOption->id }}" @selected((int) $cabangOption->id === (int) ($cabangFilterId ?? $cabangDefaultId ?? 0))>
                            {{ $cabangOption->nama }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary">Ambil Data</button>
                <a href="{{ route('koreksi-transaksi-penjualan') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <div class="small text-muted">
                    Pilih cabang tempat KO tercatat. Cabang transaksi dapat dikoreksi di formulir berikutnya.
                </div>
            </div>
        </form>
    </div>
</div>

@if(request('no_ko') && !$order)
    <div class="alert alert-warning">No KO tidak ditemukan di cabang aktif.</div>
@endif

@if($order)
    <form method="POST" action="{{ route('koreksi-transaksi-penjualan.update', $order) }}" id="koreksiForm"
          data-produk-cari-url="{{ route('koreksi-transaksi-penjualan.produk-cari') }}"
          data-template-harga-id="{{ $order->template_harga_id }}">
        @csrf
        @method('PUT')

        <div class="row g-3">
            <div class="col-xl-8">
                <div class="card mb-3">
                    <div class="card-header"><strong>Data Transaksi</strong></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">No SO</label>
                                <input type="text" class="form-control koreksi-readonly" value="{{ $order->nomor_so }}" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">No KO</label>
                                <input type="text" name="no_ko" class="form-control" value="{{ old('no_ko', $order->kantongOrder?->nomor_ko ?? '') }}" maxlength="30" required @disabled(!$canUpdate)>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Status Bayar</label>
                                <input type="text" class="form-control koreksi-readonly" value="{{ $order->status_pembayaran }}" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Cabang Transaksi</label>
                                <select name="cabang_id" class="form-select" required>
                                    @foreach($cabangTersedia as $cabangOption)
                                        <option value="{{ $cabangOption->id }}" @selected((int) old('cabang_id', $order->cabang_id) === (int) $cabangOption->id)>
                                            {{ $cabangOption->nama }}
                                        </option>
                                    @endforeach
                                </select>
                                <div class="form-text">Mengubah cabang memperbarui transaksi, item, dan KO. Riwayat shift/stok serta lokasi booking tetap sesuai pencatatan awal.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Nama Customer</label>
                                <input type="text" name="customer_name" class="form-control" value="{{ old('customer_name', $order->customer_name) }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">No HP Customer</label>
                                <input type="text" name="customer_phone" class="form-control" value="{{ old('customer_phone', $order->customer_phone) }}" inputmode="numeric" maxlength="20" required>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Alamat Customer</label>
                                <input type="text" name="customer_address" class="form-control" value="{{ old('customer_address', $order->customer_address) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">CS 1</label>
                                <select name="cs1_user_id" class="form-select">
                                    <option value="">- Pilih CS 1 -</option>
                                    @foreach($userOptions as $userOption)
                                        <option value="{{ $userOption->id }}" @selected((string) old('cs1_user_id', $order->cs1_user_id) === (string) $userOption->id)>
                                            {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">CS 2</label>
                                <select name="cs2_user_id" class="form-select">
                                    <option value="">- Pilih CS 2 -</option>
                                    @foreach($userOptions as $userOption)
                                        <option value="{{ $userOption->id }}" @selected((string) old('cs2_user_id', $order->cs2_user_id) === (string) $userOption->id)>
                                            {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">SPV</label>
                                <select name="spv_user_id" class="form-select">
                                    <option value="">- Pilih SPV -</option>
                                    @foreach($userOptions as $userOption)
                                        <option value="{{ $userOption->id }}" @selected((string) old('spv_user_id', $order->spv_user_id) === (string) $userOption->id)>
                                            {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Kasir</label>
                                <select name="kasir_user_id" class="form-select">
                                    <option value="">- Pilih Kasir -</option>
                                    @foreach($userOptions as $userOption)
                                        <option value="{{ $userOption->id }}" @selected((string) old('kasir_user_id', $order->kasir_user_id) === (string) $userOption->id)>
                                            {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Fotografer</label>
                                <select name="fotografer_user_id" class="form-select">
                                    <option value="">- Pilih Fotografer -</option>
                                    @foreach($userOptions as $userOption)
                                        <option value="{{ $userOption->id }}" @selected((string) old('fotografer_user_id', $order->fotografer_user_id) === (string) $userOption->id)>
                                            {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Catatan Transaksi</label>
                                <textarea name="catatan" class="form-control" rows="3">{{ old('catatan', $order->catatan) }}</textarea>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Voucher</label>
                                <select name="voucher_kode" id="voucher_kode" class="form-select" @disabled(!$canUpdate)>
                                    <option value="__KEEP__" data-kind="keep" data-discount="{{ (float) ($order->diskon_otomatis ?? 0) }}" @selected($selectedVoucher === '__KEEP__')>
                                        Pertahankan promosi saat ini{{ $currentPromoCode !== '' ? ' (' . $currentPromoCode . ')' : ' (tanpa voucher)' }}
                                    </option>
                                    <option value="__REMOVE__" data-kind="remove" @selected($selectedVoucher === '__REMOVE__')>Hapus voucher/promosi</option>
                                    @foreach($voucherOptions as $voucherOption)
                                        @if($voucherOption['layak'] ?? false)
                                            <option value="{{ $voucherOption['kode'] }}" data-kind="voucher" data-tipe="{{ $voucherOption['tipe_diskon'] }}" data-nilai="{{ $voucherOption['nilai_diskon'] }}" data-maksimum="{{ $voucherOption['maksimum_diskon'] ?? '' }}" data-produk-ids="{{ implode(',', $voucherOption['produk_ids'] ?? []) }}" data-paket-ids="{{ implode(',', $voucherOption['paket_ids'] ?? []) }}" data-minimum="{{ $voucherOption['minimum_pembelian'] }}" @selected($selectedVoucher === $voucherOption['kode'])>
                                                {{ $voucherOption['kode'] }} — {{ $voucherOption['nama'] }} (diskon {{ $voucherOption['tipe_diskon'] === 'PERSEN' ? number_format((float) $voucherOption['nilai_diskon'], 0, ',', '.') . '%' : 'Rp ' . number_format((float) $voucherOption['nilai_diskon'], 0, ',', '.') }})
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                                <div class="form-text">Voucher baru hanya tersedia jika aktif dan memenuhi syarat cabang, minimum belanja, jadwal, serta kuota.</div>
                                <div class="small text-primary mt-1">Potongan voucher: <strong id="summary_voucher_discount">Rp 0</strong></div>
                            </div>
                            @if($booking)
                                <div class="col-md-6">
                                    <label class="form-label">Tanggal Booking</label>
                                    <input type="date" name="booking_date" class="form-control"
                                        value="{{ old('booking_date', $booking->tanggal_booking?->format('Y-m-d')) }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Jam Booking</label>
                                    <input type="time" name="booking_time" class="form-control"
                                        value="{{ old('booking_time', $booking->tanggal_booking?->format('H:i')) }}" required>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>Item Transaksi</strong>
                        @if($canUpdate)
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="addNewPackage">Tambah Paket</button>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="addNewProduct">Tambah Produk</button>
                            </div>
                        @endif
                    </div>
                    <div class="card-body table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Harga</th>
                                    <th>Diskon</th>
                                    <th>Subtotal</th>
                                    <th>Hapus</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($order->items->where('is_void', false)->values() as $index => $item)
                                    @php
                                        $itemOld = old("items.$index", []);
                                        $isLocked = (bool) ($item->workflow_locked ?? false);
                                        $isPackage = !empty($item->paket_id);
                                        $deleteValue = (bool) ($itemOld['delete'] ?? false);
                                        $hargaValue = $itemOld['harga'] ?? $item->harga;
                                        $diskonValue = $itemOld['diskon'] ?? $item->diskon;
                                        $selectedPaketId = (int) ($itemOld['paket_id'] ?? $item->paket_id);
                                        $selectedPaket = $paketOptions->firstWhere('id', $selectedPaketId) ?? $item->paket;
                                    @endphp
                                    <tr class="{{ $isLocked ? 'koreksi-item-locked' : '' }}" data-jenis-item="{{ $isPackage ? 'PAKET' : 'PRODUK' }}" data-produk-id="{{ $item->produk_id ?? '' }}" data-paket-id="{{ $item->paket_id ?? '' }}">
                                        <td style="min-width: 260px;">
                                            <input type="hidden" name="items[{{ $index }}][id]" value="{{ $item->id }}">
                                            @if($isPackage)
                                                @if(!$canUpdate)
                                                    <input type="hidden" name="items[{{ $index }}][paket_id]" value="{{ $selectedPaketId }}">
                                                @endif
                                                <div class="package-picker">
                                                    <input type="text" class="form-control package-search-input" value="{{ $selectedPaket ? $selectedPaket->nama . ' (' . $selectedPaket->kode . ')' : '' }}" placeholder="Ketik nama atau kode paket..." autocomplete="off" @disabled(!$canUpdate) @required($canUpdate)>
                                                    <div class="package-search-results" hidden></div>
                                                    <select name="items[{{ $index }}][paket_id]" class="package-id-select" tabindex="-1" aria-hidden="true" @disabled(!$canUpdate)>
                                                        @foreach($paketOptions as $paket)
                                                            <option value="{{ $paket->id }}" data-price="{{ (float) $paket->harga_default }}" @selected($selectedPaketId === (int) $paket->id)>
                                                                {{ $paket->nama }} ({{ $paket->kode }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            @else
                                                <input type="text" class="form-control koreksi-readonly" value="{{ $item->produk?->nama ?? '-' }}" readonly>
                                            @endif
                                            <div class="small text-muted mt-1">
                                                {{ $isPackage ? 'PAKET' : 'PRODUK' }}
                                                @if($isLocked)
                                                    | Jika paket diganti, checklist tracking akan direset dan harus diperiksa ulang.
                                                @endif
                                            </div>
                                        </td>
                                        <td style="width: 110px;">
                                            <input type="text" class="form-control koreksi-readonly text-end item-qty" value="{{ number_format((float) $item->qty, 2, '.', '') }}" readonly>
                                        </td>
                                        <td style="width: 170px;">
                                            <input type="number" name="items[{{ $index }}][harga]" class="form-control text-end item-harga" min="0" step="0.01" value="{{ $hargaValue }}" @disabled(!$canUpdate) required>
                                        </td>
                                        <td style="width: 170px;">
                                            <input type="number" name="items[{{ $index }}][diskon]" class="form-control text-end item-diskon" min="0" step="0.01" value="{{ $diskonValue }}" @disabled(!$canUpdate) required>
                                        </td>
                                        <td style="width: 170px;">
                                            <input type="text" class="form-control koreksi-readonly text-end item-subtotal" value="0" readonly>
                                        </td>
                                        <td style="width: 100px;" class="text-center">
                                            <input type="hidden" name="items[{{ $index }}][delete]" value="0">
                                            <input type="checkbox" name="items[{{ $index }}][delete]" value="1" class="form-check-input item-delete" @checked($deleteValue) @disabled(!$canUpdate)>
                                        </td>
                                    </tr>
                                @endforeach
                                <template id="newPackageRowTemplate">
                                    <tr class="new-package-row" data-jenis-item="PAKET">
                                        <td style="min-width: 260px;">
                                            <div class="package-picker">
                                                <input type="text" class="form-control package-search-input" placeholder="Ketik nama atau kode paket..." autocomplete="off" required>
                                                <div class="package-search-results" hidden></div>
                                                <select name="new_items[__INDEX__][paket_id]" class="package-id-select" tabindex="-1" aria-hidden="true">
                                                    <option value="">-- Pilih Paket --</option>
                                                    @foreach($paketOptions as $paket)
                                                        <option value="{{ $paket->id }}" data-price="{{ (float) $paket->harga_default }}">
                                                            {{ $paket->nama }} ({{ $paket->kode }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </td>
                                        <td style="width: 110px;"><input type="number" name="new_items[__INDEX__][qty]" class="form-control text-end item-qty" min="0.01" step="0.01" value="1" required></td>
                                        <td style="width: 170px;"><input type="number" name="new_items[__INDEX__][harga]" class="form-control text-end item-harga" min="0" step="0.01" value="0" required></td>
                                        <td style="width: 170px;"><input type="number" name="new_items[__INDEX__][diskon]" class="form-control text-end item-diskon" min="0" step="0.01" value="0" required></td>
                                        <td style="width: 170px;"><input type="text" class="form-control koreksi-readonly text-end item-subtotal" value="Rp 0" readonly></td>
                                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-new-row">Hapus</button></td>
                                    </tr>
                                </template>
                                <template id="newProductRowTemplate">
                                    <tr class="new-product-row" data-jenis-item="PRODUK">
                                        <td style="min-width: 260px;">
                                            <div class="product-picker">
                                                <input type="text" class="form-control product-search-input" placeholder="Ketik kode / nama produk..." autocomplete="off" required>
                                                <div class="package-search-results product-search-results" hidden></div>
                                                <input type="hidden" name="new_items[__INDEX__][produk_id]" class="product-id-input">
                                            </div>
                                        </td>
                                        <td style="width: 110px;"><input type="number" name="new_items[__INDEX__][qty]" class="form-control text-end item-qty" min="0.01" step="0.01" value="1" required></td>
                                        <td style="width: 170px;"><input type="number" name="new_items[__INDEX__][harga]" class="form-control text-end item-harga" min="0" step="0.01" value="0" required></td>
                                        <td style="width: 170px;"><input type="number" name="new_items[__INDEX__][diskon]" class="form-control text-end item-diskon" min="0" step="0.01" value="0" required></td>
                                        <td style="width: 170px;"><input type="text" class="form-control koreksi-readonly text-end item-subtotal" value="Rp 0" readonly></td>
                                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-new-row">Hapus</button></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><strong>Pembayaran Aktif</strong></div>
                    <div class="card-body table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Tipe</th>
                                    <th>Metode Pembayaran</th>
                                    <th>Nominal</th>
                                    <th>Hapus</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($order->pembayaran->filter(fn ($payment) => (float) $payment->nominal >= 0 && (string) $payment->tipe !== 'VOID')->values() as $index => $payment)
                                    @php($paymentOld = old("payments.$index", []))
                                    <tr>
                                        <td>{{ $payment->tanggal_bayar?->format('d-m-Y H:i') ?? '-' }}</td>
                                        <td>{{ $payment->tipe }}</td>
                                        <td style="min-width: 220px;">
                                            <input type="hidden" name="payments[{{ $index }}][id]" value="{{ $payment->id }}">
                                            <select name="payments[{{ $index }}][metode_pembayaran_id]" class="form-select" @disabled(!$canUpdate) required>
                                                @foreach($metodePembayaranOptions as $metode)
                                                    <option value="{{ $metode->id }}" @selected((string) ($paymentOld['metode_pembayaran_id'] ?? $payment->metode_pembayaran_id) === (string) $metode->id)>
                                                        {{ $metode->nama }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td style="width: 180px;">
                                            <input type="number" name="payments[{{ $index }}][nominal]" class="form-control text-end payment-nominal" min="0" step="0.01" value="{{ $paymentOld['nominal'] ?? $payment->nominal }}" @disabled(!$canUpdate) required>
                                        </td>
                                        <td style="width: 100px;" class="text-center">
                                            <input type="hidden" name="payments[{{ $index }}][delete]" value="0">
                                            <input type="checkbox" name="payments[{{ $index }}][delete]" value="1" class="form-check-input payment-delete" @checked((bool) ($paymentOld['delete'] ?? false)) @disabled(!$canUpdate)>
                                        </td>
                                    </tr>
                                @endforeach
                                <template id="newPaymentRowTemplate">
                                    <tr class="new-payment-row">
                                        <td>{{ now()->format('d-m-Y H:i') }}</td>
                                        <td>
                                            <select name="new_payments[__INDEX__][tipe]" class="form-select" required>
                                                <option value="DP">DP</option>
                                                <option value="FINAL">FINAL</option>
                                                <option value="ADDON">ADDON</option>
                                            </select>
                                        </td>
                                        <td style="min-width: 220px;">
                                            <select name="new_payments[__INDEX__][metode_pembayaran_id]" class="form-select" required>
                                                <option value="">-- Pilih Metode --</option>
                                                @foreach($metodePembayaranOptions as $metode)
                                                    <option value="{{ $metode->id }}">{{ $metode->nama }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td><input type="number" name="new_payments[__INDEX__][nominal]" class="form-control text-end payment-nominal" min="0.01" step="0.01" value="0" required></td>
                                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-new-row">Hapus</button></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>

                        @if($canUpdate)
                            <button type="button" class="btn btn-sm btn-outline-primary" id="addNewPayment">Tambah Pembayaran</button>
                        @endif

                        @if($order->pembayaran->contains(fn ($payment) => (string) $payment->tipe === 'VOID' || (float) $payment->nominal < 0))
                            <div class="alert alert-light border mb-0">
                                <strong>Pembayaran reversal/VOID tetap dipertahankan otomatis.</strong>
                                <div class="small text-muted">Baris pembayaran bernilai negatif tidak diedit dari halaman ini dan tetap ikut dihitung ke total terbayar bersih.</div>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><strong>Alasan Koreksi</strong></div>
                    <div class="card-body">
                        <textarea name="alasan_koreksi" class="form-control" rows="4" placeholder="Wajib isi alasan koreksi transaksi" @disabled(!$canUpdate) required>{{ old('alasan_koreksi') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="koreksi-summary-card mb-3" id="koreksiSummaryCard" data-fixed-paid-total="{{ $fixedPaymentNet }}">
                    <div class="d-flex justify-content-between mb-2">
                        <span>Total Item Aktif</span>
                        <strong id="summary_total_item">Rp 0</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Total Pembayaran Bersih</span>
                        <strong id="summary_paid_total">Rp 0</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2 text-danger" id="summary_cashback_row" style="display: none;">
                        <span>Cashback</span>
                        <strong id="summary_cashback">Rp 0</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span>Sisa Tagihan</span>
                        <strong id="summary_balance">Rp 0</strong>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><strong>Snapshot Saat Ini</strong></div>
                    <div class="card-body small">
                        <div class="mb-2"><strong>Tanggal:</strong> {{ $order->created_at?->format('d-m-Y H:i') ?? '-' }}</div>
                        <div class="mb-2"><strong>Kasir:</strong> {{ $order->kasir?->name ?? '-' }}</div>
                        <div class="mb-2"><strong>CS 1:</strong> {{ $order->cs1?->name ?? '-' }}</div>
                        <div class="mb-2"><strong>CS 2:</strong> {{ $order->cs2?->name ?? '-' }}</div>
                        <div class="mb-2"><strong>SPV:</strong> {{ $order->spv?->name ?? '-' }}</div>
                        <div class="mb-0"><strong>Fotografer:</strong> {{ $order->fotografer?->name ?? '-' }}</div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header"><strong>Log Koreksi</strong></div>
                    <div class="card-body">
                        @forelse($order->editLogs->sortByDesc('edited_at')->take(10) as $log)
                            <div class="border rounded p-2 mb-2">
                                <div class="small fw-semibold">{{ $log->edited_at?->format('d-m-Y H:i') ?? '-' }}</div>
                                <div class="small text-muted">oleh {{ $log->editedBy?->name ?? '-' }}</div>
                                <div class="small mt-1">{{ $log->alasan }}</div>
                            </div>
                        @empty
                            <div class="text-muted small">Belum ada log koreksi.</div>
                        @endforelse
                    </div>
                </div>

                <div class="d-grid gap-2">
                    @if($canUpdate)
                        <button type="submit" class="btn btn-primary">Simpan Koreksi</button>
                    @endif
                    <a href="{{ route('riwayat-penjualan.detail', $order) }}" class="btn btn-outline-secondary">Lihat Detail Transaksi</a>
                </div>
            </div>
        </div>
    </form>
@endif
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('koreksiForm');
        if (!form) return;

        const currency = new Intl.NumberFormat('id-ID');
        let newItemIndex = 0;
        let newPaymentIndex = 0;

        document.getElementById('addNewPackage')?.addEventListener('click', function () {
            const template = document.getElementById('newPackageRowTemplate');
            const rowHtml = template.innerHTML.replace(/__INDEX__/g, String(newItemIndex++));
            template.parentElement.insertAdjacentHTML('beforeend', rowHtml);
            initPackagePickers(template.parentElement);
            recalcSummary();
        });

        document.getElementById('addNewProduct')?.addEventListener('click', function () {
            const template = document.getElementById('newProductRowTemplate');
            const rowHtml = template.innerHTML.replace(/__INDEX__/g, String(newItemIndex++));
            template.parentElement.insertAdjacentHTML('beforeend', rowHtml);
            initProductPickers(template.parentElement);
            recalcSummary();
        });

        document.getElementById('addNewPayment')?.addEventListener('click', function () {
            const template = document.getElementById('newPaymentRowTemplate');
            const rowHtml = template.innerHTML.replace(/__INDEX__/g, String(newPaymentIndex++));
            template.parentElement.insertAdjacentHTML('beforeend', rowHtml);
            recalcSummary();
        });

        function toNumber(value) {
            const parsed = parseFloat(String(value || '').replace(',', '.'));
            return Number.isFinite(parsed) ? parsed : 0;
        }

        function formatRupiah(value) {
            return 'Rp ' + currency.format(Math.round(value || 0));
        }

        function initPackagePickers(root) {
            root.querySelectorAll('.package-picker:not([data-picker-ready])').forEach(function (picker) {
                picker.dataset.pickerReady = '1';
                const input = picker.querySelector('.package-search-input');
                const select = picker.querySelector('.package-id-select');
                const results = picker.querySelector('.package-search-results');
                if (!input || !select || !results) return;

                function renderResults() {
                    const query = input.value.trim().toLocaleLowerCase();
                    const options = Array.from(select.options).filter(function (option) {
                        return option.value && option.textContent.toLocaleLowerCase().includes(query);
                    });

                    results.replaceChildren();
                    if (options.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'package-search-empty';
                        empty.textContent = 'Paket tidak ditemukan';
                        results.appendChild(empty);
                    } else {
                        options.forEach(function (option) {
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'package-search-option';
                            button.textContent = option.textContent.trim();
                            button.addEventListener('mousedown', function (event) {
                                event.preventDefault();
                            });
                            button.addEventListener('click', function () {
                                select.value = option.value;
                                input.value = option.textContent.trim();
                                const priceInput = picker.closest('tr')?.querySelector('.item-harga');
                                if (priceInput && !priceInput.disabled) {
                                    priceInput.value = (parseFloat(option.dataset.price || '0') || 0).toFixed(2);
                                }
                                results.hidden = true;
                                recalcSummary();
                            });
                            results.appendChild(button);
                        });
                    }

                    results.hidden = false;
                }

                input.addEventListener('focus', renderResults);
                input.addEventListener('input', function () {
                    const selected = select.selectedOptions[0];
                    if (!selected || selected.textContent.trim() !== input.value.trim()) {
                        select.value = '';
                    }
                    renderResults();
                });
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' && !results.hidden) {
                        event.preventDefault();
                        results.querySelector('.package-search-option')?.click();
                    } else if (event.key === 'Escape') {
                        results.hidden = true;
                    }
                });
                input.addEventListener('blur', function () {
                    window.setTimeout(function () {
                        results.hidden = true;
                    }, 120);
                });
            });
        }

        initPackagePickers(form);

        function initProductPickers(root) {
            root.querySelectorAll('.product-picker:not([data-product-picker-ready])').forEach(function (picker) {
                picker.dataset.productPickerReady = '1';
                const input = picker.querySelector('.product-search-input');
                const hidden = picker.querySelector('.product-id-input');
                const results = picker.querySelector('.product-search-results');
                if (!input || !hidden || !results) return;
                let timer = null;
                let controller = null;
                let resultsData = [];

                function hideResults() {
                    results.hidden = true;
                    results.replaceChildren();
                }

                function renderResults(items, errorText) {
                    results.replaceChildren();
                    if (errorText) {
                        const empty = document.createElement('div');
                        empty.className = 'package-search-empty';
                        empty.textContent = errorText;
                        results.appendChild(empty);
                    } else if (!items.length) {
                        const empty = document.createElement('div');
                        empty.className = 'package-search-empty';
                        empty.textContent = 'Produk tidak ditemukan';
                        results.appendChild(empty);
                    } else {
                        items.forEach(function (item) {
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'package-search-option';
                            button.textContent = item.text;
                            button.addEventListener('mousedown', function (event) {
                                event.preventDefault();
                            });
                            button.addEventListener('click', function () {
                                hidden.value = String(item.id);
                                input.value = item.text;
                                const priceInput = picker.closest('tr')?.querySelector('.item-harga');
                                if (priceInput && !priceInput.disabled) {
                                    priceInput.value = (parseFloat(item.harga || 0) || 0).toFixed(2);
                                }
                                hideResults();
                                recalcSummary();
                            });
                            results.appendChild(button);
                        });
                    }
                    results.hidden = false;
                }

                function cariProduk() {
                    const q = input.value.trim();
                    if (controller) controller.abort();
                    controller = new AbortController();
                    const url = new URL(form.dataset.produkCariUrl, window.location.origin);
                    url.searchParams.set('q', q);
                    if (form.dataset.templateHargaId) {
                        url.searchParams.set('template_harga_id', form.dataset.templateHargaId);
                    }
                    fetch(url.toString(), {
                        headers: { 'Accept': 'application/json' },
                        signal: controller.signal,
                    })
                        .then(function (response) {
                            if (!response.ok) throw new Error('HTTP ' + response.status);
                            return response.json();
                        })
                        .then(function (data) {
                            resultsData = Array.isArray(data.results) ? data.results : [];
                            renderResults(resultsData);
                        })
                        .catch(function (error) {
                            if (error.name === 'AbortError') return;
                            resultsData = [];
                            renderResults([], 'Gagal memuat produk');
                        });
                }

                input.addEventListener('focus', function () {
                    if (resultsData.length && hidden.value === '') {
                        renderResults(resultsData);
                    } else {
                        cariProduk();
                    }
                });
                input.addEventListener('input', function () {
                    hidden.value = '';
                    window.clearTimeout(timer);
                    timer = window.setTimeout(cariProduk, 250);
                });
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' && !results.hidden) {
                        event.preventDefault();
                        results.querySelector('.package-search-option')?.click();
                    } else if (event.key === 'Escape') {
                        hideResults();
                    }
                });
                input.addEventListener('blur', function () {
                    window.setTimeout(hideResults, 150);
                });
            });
        }

        function recalcRow(row) {
            const qty = toNumber(row.querySelector('.item-qty')?.value);
            const harga = Math.max(0, toNumber(row.querySelector('.item-harga')?.value));
            const diskonInput = row.querySelector('.item-diskon');
            const deleteInput = row.querySelector('.item-delete');
            let diskon = Math.max(0, toNumber(diskonInput?.value));
            const subtotalTarget = row.querySelector('.item-subtotal');
            const maxDiskon = qty * harga;

            if (diskon > maxDiskon) {
                diskon = maxDiskon;
                if (diskonInput) diskonInput.value = diskon.toFixed(2);
            }

            const subtotal = deleteInput?.checked ? 0 : Math.max((qty * harga) - diskon, 0);
            if (subtotalTarget) {
                subtotalTarget.value = formatRupiah(subtotal);
            }

            return subtotal;
        }

        function recalcSummary() {
            let totalItem = 0;
            const produkSubtotals = {};
            const paketSubtotals = {};
            const summaryCard = document.getElementById('koreksiSummaryCard');
            let paidTotal = toNumber(summaryCard?.dataset.fixedPaidTotal);

            form.querySelectorAll('tbody tr').forEach(function (row) {
                if (row.querySelector('.item-subtotal')) {
                    const subtotal = recalcRow(row);
                    totalItem += subtotal;
                    const jenis = (row.dataset.jenisItem || '').toUpperCase();
                    if (jenis === 'PRODUK' && row.dataset.produkId) {
                        const key = String(row.dataset.produkId);
                        produkSubtotals[key] = (produkSubtotals[key] || 0) + subtotal;
                    } else if (jenis === 'PAKET') {
                        const paketId = String(row.querySelector('.package-id-select')?.value || row.dataset.paketId || '');
                        if (paketId) {
                            paketSubtotals[paketId] = (paketSubtotals[paketId] || 0) + subtotal;
                        }
                    }
                }
            });

            const voucherSelect = document.getElementById('voucher_kode');
            const voucherOption = voucherSelect?.selectedOptions?.[0];
            let voucherDiscount = 0;
            if (voucherOption?.dataset.kind === 'keep') {
                voucherDiscount = Math.min(totalItem, Math.max(0, toNumber(voucherOption.dataset.discount)));
            } else if (voucherOption?.dataset.kind === 'voucher') {
                const minimum = Math.max(0, toNumber(voucherOption.dataset.minimum));
                if (totalItem >= minimum) {
                    const produkIds = String(voucherOption.dataset.produkIds || '')
                        .split(',')
                        .map(id => id.trim())
                        .filter(Boolean);
                    const paketIds = String(voucherOption.dataset.paketIds || '')
                        .split(',')
                        .map(id => id.trim())
                        .filter(Boolean);
                    const discountBasis = (produkIds.length > 0 || paketIds.length > 0)
                        ? produkIds.reduce((sum, id) => sum + (produkSubtotals[id] || 0), 0)
                            + paketIds.reduce((sum, id) => sum + (paketSubtotals[id] || 0), 0)
                        : totalItem;
                    const value = Math.max(0, toNumber(voucherOption.dataset.nilai));
                    voucherDiscount = voucherOption.dataset.tipe === 'PERSEN'
                        ? discountBasis * value / 100
                        : value;
                    const maximum = Math.max(0, toNumber(voucherOption.dataset.maksimum));
                    if (maximum > 0) {
                        voucherDiscount = Math.min(voucherDiscount, maximum);
                    }
                    voucherDiscount = Math.min(voucherDiscount, discountBasis, totalItem);
                }
            }
            totalItem = Math.max(totalItem - voucherDiscount, 0);

            form.querySelectorAll('.payment-nominal').forEach(function (input) {
                const row = input.closest('tr');
                const deleteInput = row?.querySelector('.payment-delete');
                if (deleteInput?.checked) {
                    return;
                }

                paidTotal += Math.max(0, toNumber(input.value));
            });

            const balance = Math.max(totalItem - paidTotal, 0);
            const cashback = Math.max(paidTotal - totalItem, 0);
            const totalItemEl = document.getElementById('summary_total_item');
            const paidTotalEl = document.getElementById('summary_paid_total');
            const cashbackEl = document.getElementById('summary_cashback');
            const cashbackRow = document.getElementById('summary_cashback_row');
            const balanceEl = document.getElementById('summary_balance');
            const voucherDiscountEl = document.getElementById('summary_voucher_discount');

            if (totalItemEl) totalItemEl.textContent = formatRupiah(totalItem);
            if (voucherDiscountEl) voucherDiscountEl.textContent = formatRupiah(voucherDiscount);
            if (paidTotalEl) paidTotalEl.textContent = formatRupiah(paidTotal);
            if (cashbackEl) cashbackEl.textContent = formatRupiah(cashback);
            if (cashbackRow) cashbackRow.style.display = cashback > 0 ? 'flex' : 'none';
            if (balanceEl) balanceEl.textContent = formatRupiah(balance);
        }

        form.addEventListener('input', function (event) {
            if (event.target.matches('.item-qty, .item-harga, .item-diskon, .payment-nominal')) {
                recalcSummary();
            }
        });

        form.addEventListener('change', function (event) {
            if (event.target.matches('.item-delete, #voucher_kode')) {
                recalcSummary();
            }
            if (event.target.matches('.payment-delete')) {
                const row = event.target.closest('tr');
                if (row) {
                    row.classList.toggle('koreksi-row-deleted', event.target.checked);
                }
                recalcSummary();
            }
        });

        form.addEventListener('click', function (event) {
            const removeButton = event.target.closest('.remove-new-row');
            if (removeButton) {
                removeButton.closest('tr')?.remove();
                recalcSummary();
            }
        });

        form.querySelectorAll('.payment-delete').forEach(function (input) {
            const row = input.closest('tr');
            if (row) {
                row.classList.toggle('koreksi-row-deleted', input.checked);
            }
        });

        recalcSummary();
    })();
</script>
@endpush
