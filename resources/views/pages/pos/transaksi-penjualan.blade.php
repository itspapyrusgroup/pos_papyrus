@extends('layouts.app')

@section('title', 'Transaksi Penjualan')

@push('styles')
    <link href="{{ asset('assets/vendor/flatpickr/flatpickr.min.css') }}" rel="stylesheet">
    <style>
        .transaksi-penjualan-page {
            overflow-x: clip;
        }

        .transaksi-penjualan-page .row {
            margin-right: 0;
            margin-left: 0;
        }

        .transaksi-penjualan-page .row > [class*="col-"] {
            padding-right: calc(var(--bs-gutter-x) * .5);
            padding-left: calc(var(--bs-gutter-x) * .5);
        }

        .transaksi-penjualan-page .select2-container {
            max-width: 100% !important;
        }

        .transaksi-penjualan-page .select2-container--bootstrap4 .select2-selection--single {
            min-height: 38px;
            border-radius: .375rem;
        }

        .transaksi-penjualan-page .select2-container--bootstrap4 .select2-selection--single .select2-selection__rendered {
            line-height: 36px;
            padding-left: .75rem;
            padding-right: 2rem;
        }

        .transaksi-penjualan-page .select2-container--bootstrap4 .select2-selection--single .select2-selection__arrow {
            height: 36px;
            right: .4rem;
        }

        .transaksi-penjualan-page .select2-dropdown {
            z-index: 1060;
        }

        .transaksi-penjualan-page .required-mark {
            color: #dc3545;
            font-weight: 700;
            margin-left: .15rem;
        }

        .transaksi-penjualan-page #search-results-dropdown {
            max-width: 100%;
        }

        #paymentModal .modal-dialog {
            max-width: min(760px, calc(100vw - 2rem));
        }

        #paymentModal .modal-body {
            overflow-x: hidden;
        }

        #paymentModal .table-responsive {
            overflow-x: hidden;
        }

        #paymentModal #payment-list-body td,
        #paymentModal #payment-list-body th {
            word-break: break-word;
        }

        #paymentModal .select2-container {
            width: 100% !important;
        }

        #paymentModal .select2-container--bootstrap4 .select2-selection--single {
            min-height: 38px;
        }

        #paymentModal .select2-container--bootstrap4 .select2-selection--single .select2-selection__rendered {
            line-height: 36px;
            padding-left: .75rem;
            padding-right: 2rem;
        }

        #paymentModal .select2-container--bootstrap4 .select2-selection--single .select2-selection__arrow {
            height: 36px;
            right: .4rem;
        }

        #paymentModal .select2-dropdown {
            z-index: 2000;
        }
    </style>
@endpush

@section('content')
    <div class="transaksi-penjualan-page">
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">POS</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item active" aria-current="page">Transaksi Penjualan</li>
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

    @if(!empty($staleOpenShiftDate))
        <div class="alert alert-danger">
            Tanggal {{ $staleOpenShiftDate }} belum tutup kasir. Tutup kasir sebelum melanjutkan transaksi hari ini.
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="small text-muted mb-3">
                        <span class="required-mark">*</span> Wajib diisi
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">No KO</label>
                            <div class="input-group">
                                <input type="text" id="no_ko" class="form-control"
                                    placeholder="Kosongkan untuk transaksi baru">
                                <button type="button" id="btn-check-ko" class="btn btn-outline-primary">Cek</button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sales Mode <span class="required-mark">*</span></label>
                            <select id="sales_mode_id" class="form-select single-select w-100" data-placeholder="Pilih Sales Mode">
                                <option value="">Pilih Sales Mode</option>
                                @foreach($salesModesCabang as $mode)
                                    <option value="{{ $mode['sales_mode_id'] }}">{{ $mode['nama'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nama Customer <span class="required-mark">*</span></label>
                            <input type="text" id="customer_name" class="form-control" placeholder="Nama customer">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">No HP <span class="required-mark">*</span></label>
                            <input type="text" id="phone" class="form-control" placeholder="No HP" inputmode="numeric" autocomplete="tel" maxlength="20">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kode Referral Member</label>
                            <input type="text" id="referral_code" class="form-control text-uppercase" placeholder="REF-00000001" maxlength="20" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Alamat</label>
                            <input type="text" id="address" class="form-control" placeholder="Alamat">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Keterangan</label>
                            <input type="text" id="order_note" class="form-control" placeholder="Catatan order">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">CS 1</label>
                            <select id="cs1_user_id" class="form-select single-select w-100" data-placeholder="Cari CS 1">
                                <option value="">- Pilih CS 1 -</option>
                                @foreach($csCandidates as $userOption)
                                    <option value="{{ $userOption->id }}">
                                        {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">CS 2</label>
                            <select id="cs2_user_id" class="form-select single-select w-100" data-placeholder="Cari CS 2">
                                <option value="">- Pilih CS 2 -</option>
                                @foreach($csCandidates as $userOption)
                                    <option value="{{ $userOption->id }}">
                                        {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Fotografer</label>
                            <select id="fotografer_user_id" class="form-select single-select w-100" data-placeholder="Cari Fotografer">
                                <option value="">- Pilih Fotografer -</option>
                                @foreach($fotograferCandidates as $userOption)
                                    <option value="{{ $userOption->id }}">
                                        {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">SPV <span class="required-mark">*</span></label>
                            <select id="spv_user_id" class="form-select single-select w-100" data-placeholder="Cari SPV"
                                required>
                                <option value="">- Pilih SPV -</option>
                                @foreach($spvCandidates as $userOption)
                                    <option value="{{ $userOption->id }}">
                                        {{ $userOption->name }}{{ $userOption->role?->nama ? ' (' . $userOption->role->nama . ')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4 d-none" id="kasir-name-wrap">
                            <label class="form-label">Kasir</label>
                            <input type="text" id="kasir_name" class="form-control" placeholder="Kasir akan tampil saat KO existing dipanggil" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Tanggal Transaksi <span class="required-mark">*</span></label>
                            <input type="text" id="transaction_date" class="form-control bg-white"
                                value="{{ now()->format('Y-m-d') }}" readonly>
                            @if(!($canTransaksiBackdate ?? false))
                                <small class="text-muted">Tanggal transaksi hanya bisa hari ini.</small>
                            @endif
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Tanggal Selesai (Deadline KO) <span class="required-mark">*</span></label>
                            <input type="text" id="tanggal_selesai" class="form-control bg-white" required placeholder="DD/MM/YYYY">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="is_booking">
                                <label class="form-check-label" for="is_booking">Booking Studio</label>
                            </div>
                        </div>
                        <div class="col-md-4 d-none" id="booking-date-wrap">
                            <label class="form-label">Tanggal Booking <span class="required-mark">*</span></label>
                            <input type="text" id="booking_date" class="form-control bg-white" placeholder="DD/MM/YYYY">
                        </div>
                        <div class="col-md-4 d-none" id="booking-time-wrap">
                            <label class="form-label">Jam Booking <span class="required-mark">*</span></label>
                            <input type="text" id="booking_time" class="form-control bg-white" placeholder="HH:MM">
                        </div>
                    </div>

                    <div id="ko-banner" class="mt-3 d-none"></div>
                    <div id="ko-existing-items" class="small text-muted mt-1"></div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="position-relative mb-3">
                        <div class="input-group">
                            <input type="text" id="product-search" class="form-control"
                                placeholder="Cari paket / barang / jasa...">
                            <button class="btn btn-primary" id="add-product-btn" type="button">Tambah Item</button>
                        </div>
                        <div id="search-results-dropdown"
                            class="border rounded bg-white shadow-sm position-absolute w-100 mt-1"
                            style="display:none; z-index:1050; max-height:260px; overflow:auto;">
                            <div class="list-group list-group-flush" id="search-results"></div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle table-hover mb-0" id="product-table" style="width: 120%; overflow-x: scroll;">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 170px;">Item</th>
                                    <th style="width: 140px;">Branch</th>
                                    <th style="width: 115px;">Harga</th>
                                    <th style="width: 10rem;">Qty</th>
                                    <th style="width: 10rem;">Diskon</th>
                                    <th style="width: 120px;">Subtotal</th>
                                    <th style="width: 150px;">Catatan</th>
                                    <th style="width: 55px;" class="text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="product-table-body">
                                <tr class="cart-empty-placeholder">
                                    <td colspan="8" class="text-center text-muted py-3">Belum ada item.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <h6 class="mb-3">Ringkasan</h6>
                    <div class="d-flex justify-content-between"><span>Subtotal Item</span><strong id="subtotal">Rp
                            0</strong></div>
                    <div class="d-flex justify-content-between"><span>Diskon Item</span><strong id="discount-item">Rp
                            0</strong></div>
                    <div class="d-flex justify-content-between"><span>Diskon Promo</span><strong id="discount-promo">Rp
                            0</strong></div>
                    <hr>
                    <div class="d-flex justify-content-between"><span>Total Tambahan</span><strong id="grand-total">Rp
                            0</strong></div>
                    <div class="d-flex justify-content-between text-muted"><span>Paid Existing</span><span
                            id="existing-paid">Rp 0</span></div>
                    <div class="d-flex justify-content-between text-muted"><span>Sisa Existing</span><span
                            id="existing-balance">Rp 0</span></div>
                    <div class="d-flex justify-content-between"><strong>Estimasi Sisa Baru</strong><strong
                            id="estimated-balance">Rp 0</strong></div>
                    <div class="mt-2">
                        <span id="payment-status-badge" class="badge bg-secondary">BELUM BAYAR</span>
                        <small id="payment-status-note" class="d-block text-muted mt-1">Tambahkan pembayaran untuk melihat
                            status akhir transaksi.</small>
                    </div>

                    <hr>
                    <label class="form-label">Promosi</label>
                    <div class="d-grid gap-2 mb-2">
                        <button type="button" id="btn-promo-modal" class="btn btn-outline-primary">Pilih Promosi /
                            Voucher</button>
                    </div>
                    <small id="promo-selected-text" class="text-muted d-block mb-3">Belum ada promosi dipilih.</small>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-muted">Pembayaran Ditambahkan</span>
                            <strong id="payment-total">Rp 0</strong>
                        </div>
                        <small id="payment-list-summary" class="text-muted d-block">Belum ada pembayaran
                            ditambahkan.</small>
                    </div>
                    @if(($metodePembayaran ?? collect())->isEmpty())
                        <small class="text-danger d-block mb-2">Cabang aktif belum punya metode pembayaran. Atur dulu di menu
                            Cabang.</small>
                    @endif

                    <button type="button" id="pay-btn" class="btn btn-primary w-100">Bayar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="promoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Pilih Promosi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 mb-3">
                        <div class="col-md-8">
                            <input type="text" id="voucher-code-input" class="form-control"
                                placeholder="Masukkan kode voucher">
                        </div>
                        <div class="col-md-4 d-grid">
                            <button type="button" class="btn btn-outline-success" id="btn-apply-voucher-code">Apply Kode
                                Voucher</button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama</th>
                                    <th>Sumber</th>
                                    <th>Diskon</th>
                                    <th width="100">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="promo-table-body">
                                <tr>
                                    <td colspan="5" class="text-center text-muted">Memuat promosi...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="btn-remove-promo" class="btn btn-outline-danger">Hapus Promo</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Pembayaran Transaksi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="lampiran-wrap" class="alert alert-warning d-none">
                        <label class="form-label fw-semibold mb-1"><i class="bi bi-paperclip me-1"></i> Lampiran Wajib (Word / PDF / Excel)</label>
                        <input type="file" id="lampiran-file" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.xls,.xlsx">
                        <small id="lampiran-status" class="d-block mt-1 text-muted">Wajib diunggah karena ada produk yang mewajibkan lampiran. Maks 10 MB.</small>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Metode Pembayaran</label>
                            <select id="payment-modal-method" class="form-select single-select w-100"
                                data-placeholder="Cari metode pembayaran" {{ ($metodePembayaran ?? collect())->isEmpty() ? 'disabled' : '' }}>
                                <option value="">Pilih metode pembayaran</option>
                                @foreach($metodePembayaran as $metode)
                                    <option value="{{ $metode->id }}" data-kode="{{ strtoupper((string) ($metode->kode ?? '')) }}">{{ $metode->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Nominal</label>
                            <input type="text" id="payment-modal-amount" inputmode="decimal" class="form-control" value="0">
                        </div>
                        <div class="col-md-2 d-grid">
                            <label class="form-label">&nbsp;</label>
                            <button type="button" id="btn-add-payment" class="btn btn-outline-primary">Tambah</button>
                        </div>
                        <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <button type="button" id="btn-fill-billing" class="btn btn-sm btn-outline-secondary">Salin Tagihan/Sisa</button>
                            <small id="payment-modal-copy-note" class="text-muted">Sisa tagihan saat ini Rp 0.</small>
                        </div>
                        <div class="col-12">
                            <div id="payment-modal-cash-info" class="small text-success d-none"></div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead>
                                <tr>
                                    <th>Metode</th>
                                    <th class="text-end" width="180">Nominal</th>
                                    <th width="80">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="payment-list-body">
                                <tr>
                                    <td colspan="3" class="text-center text-muted">Belum ada pembayaran.</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th class="text-end">Total</th>
                                    <th class="text-end" id="payment-modal-total">Rp 0</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" id="btn-submit-payment" class="btn btn-primary">Lanjut <i class="bi bi-arrow-right-circle ms-1"></i></button>
                </div>
            </div>
        </div>
    </div>


    {{-- Modal Konfirmasi Transaksi --}}
    <div class="modal fade" id="confirmTransactionModal" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-primary text-white py-3">
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-clipboard2-check me-2"></i>Konfirmasi Transaksi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        Periksa detail transaksi berikut sebelum menyimpan.
                    </div>
                    <div class="card mb-3 border-0 bg-light">
                        <div class="card-body py-3">
                            <h6 class="fw-bold text-primary mb-2"><i class="bi bi-person-fill me-1"></i>Data Customer</h6>
                            <div class="row g-2 small">
                                <div class="col-sm-6">
                                    <span class="text-muted">Nama:</span>
                                    <span id="conf-customer-name" class="fw-semibold ms-1">-</span>
                                </div>
                                <div class="col-sm-6">
                                    <span class="text-muted">No HP:</span>
                                    <span id="conf-customer-phone" class="fw-semibold ms-1">-</span>
                                </div>
                                <div class="col-sm-6">
                                    <span class="text-muted">Sales Mode:</span>
                                    <span id="conf-sales-mode" class="fw-semibold ms-1">-</span>
                                </div>
                                <div class="col-sm-6">
                                    <span class="text-muted">Tanggal Transaksi:</span>
                                    <span id="conf-trx-date" class="fw-semibold ms-1">-</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-3 border-0 bg-light">
                        <div class="card-body py-3">
                            <h6 class="fw-bold text-primary mb-2"><i class="bi bi-bag-fill me-1"></i>Item Transaksi</h6>
                            <div class="table-responsive" style="max-height:200px;overflow-y:auto;">
                                <table class="table table-sm table-bordered mb-0 small">
                                    <thead class="table-primary">
                                        <tr>
                                            <th>Item</th>
                                            <th class="text-center">Branch</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-end">Harga</th>
                                            <th class="text-end">Diskon</th>
                                            <th class="text-end">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody id="conf-items-body">
                                        <tr><td colspan="6" class="text-center text-muted">Memuat...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="card border-0 bg-light h-100">
                                <div class="card-body py-3">
                                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-cash-coin me-1"></i>Pembayaran</h6>
                                    <table class="table table-sm mb-0 small">
                                        <tbody id="conf-payments-body"></tbody>
                                        <tfoot>
                                            <tr class="fw-bold border-top">
                                                <td>Total Bayar</td>
                                                <td class="text-end" id="conf-total-payment">Rp 0</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card border-0 bg-light h-100">
                                <div class="card-body py-3">
                                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-receipt me-1"></i>Ringkasan Nilai</h6>
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span class="text-muted">Subtotal Item</span>
                                        <span id="conf-subtotal">Rp 0</span>
                                    </div>
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span class="text-muted">Diskon Item</span>
                                        <span id="conf-diskon-item" class="text-danger">Rp 0</span>
                                    </div>
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span class="text-muted">Diskon Promo</span>
                                        <span id="conf-diskon-promo" class="text-danger">Rp 0</span>
                                    </div>
                                    <hr class="my-1">
                                    <div class="d-flex justify-content-between fw-bold">
                                        <span>Total Tagihan</span>
                                        <span id="conf-grand-total" class="text-primary fs-6">Rp 0</span>
                                    </div>
                                    <div class="mt-2">
                                        <span id="conf-payment-status" class="badge bg-secondary">-</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-primary py-2 mt-3 mb-0 small">
                        <i class="bi bi-building me-1"></i>
                        <strong>Branch Aktif (Transaksi Masuk ke):</strong>
                        <span id="conf-branch-info" class="fw-bold ms-1">-</span>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kembali &amp; Edit</button>
                    <button type="button" id="btn-confirm-and-submit" class="btn btn-success fw-bold">
                        <i class="bi bi-check2-circle me-1"></i>Lanjut &amp; Simpan Transaksi
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalPriceOverrideAuth" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark py-2">
                    <h6 class="modal-title fw-bold mb-0"><i class="bi bi-shield-lock me-1"></i> Otorisasi Perubahan Harga</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning py-2 small mb-3">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        Terdapat perbedaan harga dari master/template harga. Diperlukan otorisasi Supervisor / Manager untuk melanjutkan transaksi.
                    </div>
                    <div class="table-responsive mb-3" style="max-height: 180px; overflow-y: auto;">
                        <table class="table table-sm table-bordered mb-0 small" id="override-price-items-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Item</th>
                                    <th class="text-end">Harga Master</th>
                                    <th class="text-end">Harga Baru</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Username / Email Otorisator <span class="text-danger">*</span></label>
                        <input type="text" id="auth_override_username" class="form-control form-control-sm" placeholder="Username / Email SPV / Manager" autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Password Otorisator <span class="text-danger">*</span></label>
                        <input type="password" id="auth_override_password" class="form-control form-control-sm" placeholder="Password" autocomplete="off">
                    </div>
                    <div id="auth_override_error" class="alert alert-danger py-1 small d-none"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="button" id="btn-submit-price-override" class="btn btn-primary btn-sm">
                        <i class="bi bi-check2-circle me-1"></i> Setujui & Lanjutkan
                    </button>
                </div>
            </div>
        </div>
    </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/vendor/flatpickr/flatpickr.min.js') }}"></script>
    <script>
        const CABANG_DEFAULT_ID = {{ (int) ($cabangDefaultId ?? 0) }};
        const CABANG_LIST = @json(($semuaCabang ?? $cabangTersedia ?? collect())->map(fn($c) => ['id' => $c->id, 'nama' => $c->nama, 'kode' => $c->kode ?? '']));

        const ACTIVE_CABANG_NAMA = @json($activeCabang?->nama ?? '');

        // Rule item branch:
        // - Jika branch aktif = Papyrus Bengawan Jasa atau Papyrus Bengawan Barang -> item bisa pilih antara 2 branch tersebut.
        // - Jika branch aktif selain itu (misal Papyrus Photo Margo City) -> item branch tetap sesuai branch yang di-apply (terkunci).
        const BENGAWAN_BRANCH_NAMES = ['Papyrus Bengawan Jasa', 'Papyrus Bengawan Barang'];
        function isBengawanBranch(name) {
            if (!name) return false;
            const lower = name.toLowerCase().trim();
            return BENGAWAN_BRANCH_NAMES.some(b => lower.includes(b.toLowerCase()) || b.toLowerCase().includes(lower));
        }

        const currentActiveCabangObj = CABANG_LIST.find(c => parseInt(c.id, 10) === parseInt(CABANG_DEFAULT_ID, 10));
        const effectiveActiveBranchName = currentActiveCabangObj ? currentActiveCabangObj.nama : ACTIVE_CABANG_NAMA;
        const isActiveBranchBengawan = isBengawanBranch(effectiveActiveBranchName);

        const BENGAWAN_CABANG_LIST = CABANG_LIST.filter(c => isBengawanBranch(c.nama));

        function getCabangItemOptions() {
            if (isActiveBranchBengawan) {
                return BENGAWAN_CABANG_LIST.length > 0 ? BENGAWAN_CABANG_LIST : CABANG_LIST;
            }
            if (currentActiveCabangObj) {
                return [currentActiveCabangObj];
            }
            return [{ id: CABANG_DEFAULT_ID, nama: effectiveActiveBranchName || 'Cabang Aktif' }];
        }

        function cabangOptionsHtml(selectedId) {
            const options = getCabangItemOptions();
            const sel = parseInt(selectedId || CABANG_DEFAULT_ID, 10);
            const hasSelected = options.some(c => parseInt(c.id, 10) === sel);
            return options.map(function (c) {
                const isSel = hasSelected ? (parseInt(c.id, 10) === sel) : (parseInt(c.id, 10) === parseInt(CABANG_DEFAULT_ID, 10));
                return `<option value="${c.id}" ${isSel ? 'selected' : ''}>${c.nama}</option>`;
            }).join('');
        }
        const URL_CARI_PRODUK = "{{ route('transaksi-penjualan.produk-cari') }}";
        const URL_CEK_KO = "{{ route('transaksi-penjualan.cek-ko') }}";
        const URL_PROMO = "{{ route('transaksi-penjualan.promosi-tersedia') }}";
        const URL_SIMPAN = "{{ route('transaksi-penjualan.simpan') }}";
        const URL_STRUK_BASE = "{{ url('/transaksi-penjualan/struk') }}";
        const URL_AUTHORIZE_PRICE_OVERRIDE = "{{ route('pos.authorize-price-override') }}";
        const CSRF_TOKEN = "{{ csrf_token() }}";
        const STALE_SHIFT_DATE = @json($staleOpenShiftDate ?? null);
        const CAN_TRANSAKSI_BACKDATE = @json((bool) ($canTransaksiBackdate ?? false));
        const CAN_OVERRIDE_PRICE = @json((bool) auth()->user()?->hasPermission('pos.transaksi.override_price'));

        let searchResultsData = [];
        let koState = { exists: false, canAdd: false, canEditExistingItems: false, order: null };
        let koAutofilled = false;
        let selectedPromo = null;
        let cachedPromosi = [];
        let searchTimer = null;
        let searchRequest = null;
        let pendingPayments = [];
        let activeClientRequestId = null;
        let submitInFlight = false;
        let priceOverrideAuthorizerId = null;
        let fpTrxDate = null;
        let fpTanggalSelesai = null;
        let fpBookingDate = null;
        let fpBookingTime = null;
        const searchCache = new Map();
        function normalizeRowDiscountFromPromo() {
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length) return;
                const $row = $(this);
                if (isExistingRow(this)) {
                    const metrics = calculateExistingRowMetrics(this);
                    $row.find('.item-diskon').val(formatCurrencyInput(metrics.diskonBaru));
                    $row.find('.item-subtotal').text(formatRupiah(metrics.subtotalBaru));
                    $row.attr('data-promo-discount', '0');
                    return;
                }
                const promoD = Math.max(parseFloat($row.attr('data-promo-discount') || '0') || 0, 0);
                if (promoD > 0 && $row.attr('data-promo-in-input') === '1') {
                    const currentDisplay = Math.max(parseCurrencyInput($row.find('.item-diskon').val()), 0);
                    $row.find('.item-diskon').val(formatCurrencyInput(Math.max(currentDisplay - promoD, 0)));
                }
                $row.attr('data-promo-discount', '0');
                $row.removeAttr('data-promo-in-input');
                updateRowSubtotal($row);
            });
        }
        function applyPromoDiscountToRows() {
            normalizeRowDiscountFromPromo();
            if (!selectedPromo) return;
            const sumber = String(selectedPromo.sumber || '').toUpperCase();
            const allowedProduk = Array.isArray(selectedPromo.produk_ids) ? selectedPromo.produk_ids.map(id => String(id)) : [];
            const allowedPaket = Array.isArray(selectedPromo.paket_ids) ? selectedPromo.paket_ids.map(id => String(id)) : [];
            const punyaBatasan = allowedProduk.length > 0 || allowedPaket.length > 0;
            // Voucher tanpa batasan tetap order-level; voucher dengan produk/paket didistribusikan ke baris.
            if (sumber === 'VOUCHER' && !punyaBatasan) return;
            if (sumber === 'OTOMATIS' && allowedPaket.length === 0) return;
            if (sumber !== 'VOUCHER' && sumber !== 'OTOMATIS') return;

            const promoTotal = getPromoDiscount(getPromoBasisTotal());
            if (promoTotal <= 0) return;

            const eligibleRows = [];
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length) return;
                const $row = $(this);
                const existing = isExistingRow(this);
                if (existing && sumber !== 'VOUCHER') return;

                let jenis = '';
                let itemId = '';
                let rowNet = 0;
                let manualDiscount = 0;
                if (existing) {
                    const existingId = parseInt($row.data('existing-id') || 0, 10);
                    const saved = (koState.order?.items || []).find(item => parseInt(item.id, 10) === existingId);
                    if (!saved) return;
                    jenis = String(saved.jenis_item || '').toUpperCase();
                    itemId = jenis === 'PAKET' ? String(saved.paket_id || '') : String(saved.produk_id || '');
                    const metrics = calculateExistingRowMetrics(this);
                    rowNet = Math.max(metrics.subtotalBaru, 0);
                    manualDiscount = Math.max(metrics.diskonBaru, 0);
                } else {
                    jenis = String($row.data('item-type') || '').toUpperCase();
                    itemId = String($row.data('item-id') || '');
                    const harga = parseCurrencyInput($row.find('.item-harga').val());
                    const qty = parseFloat($row.find('.item-qty').val()) || 0;
                    manualDiscount = getManualRowDiscount($row);
                    rowNet = Math.max((harga * qty) - manualDiscount, 0);
                }
                if (rowNet <= 0) return;
                const cocok = (jenis === 'PRODUK' && allowedProduk.includes(itemId))
                    || (jenis === 'PAKET' && allowedPaket.includes(itemId));
                if (!cocok) return;
                eligibleRows.push({ row: $row, existing, rowNet, manualDiscount, jenis });
            });
            if (!eligibleRows.length) return;

            const totalEligible = eligibleRows.reduce((sum, item) => sum + item.rowNet, 0);
            let remaining = roundMoney(Math.min(promoTotal, totalEligible));
            eligibleRows.forEach((item, idx) => {
                let allocation = 0;
                if (idx === eligibleRows.length - 1) {
                    allocation = remaining;
                } else if (totalEligible > 0) {
                    allocation = roundMoney(promoTotal * (item.rowNet / totalEligible));
                }
                allocation = roundMoney(Math.min(Math.max(allocation, 0), item.rowNet, remaining));
                remaining = roundMoney(Math.max(remaining - allocation, 0));
                if (allocation <= 0) return;

                item.row.attr('data-promo-discount', String(allocation));
                if (item.existing) {
                    const metrics = calculateExistingRowMetrics(item.row);
                    item.row.find('.item-diskon').val(formatCurrencyInput(roundMoney(metrics.diskonBaru + allocation)));
                    item.row.find('.item-subtotal').text(formatRupiah(Math.max(metrics.subtotalBaru - allocation, 0)));
                } else {
                    if (String(item.row.find('.item-diskon-type').val() || '') === 'NOMINAL') {
                        item.row.attr('data-promo-in-input', '1');
                        item.row.find('.item-diskon').val(formatCurrencyInput(roundMoney(item.manualDiscount + allocation)));
                    }
                    updateRowSubtotal(item.row);
                }
            });
        }

        function roundMoney(v) {
            const n = parseFloat(v || 0);
            if (!Number.isFinite(n)) return 0;
            return Math.round((n + Number.EPSILON) * 100) / 100;
        }
        function formatRupiah(v) {
            const n = roundMoney(v);
            const isInteger = Math.abs(n - Math.round(n)) < 0.0000001;
            return 'Rp ' + new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: isInteger ? 0 : 2,
                maximumFractionDigits: 2
            }).format(n);
        }
        function getManualRowDiscount(row) {
            const $row = $(row);
            const rawValue = Math.max(parseCurrencyInput($row.find('.item-diskon').val()), 0);
            const promoInInput = $row.attr('data-promo-in-input') === '1'
                ? Math.max(parseFloat($row.attr('data-promo-discount') || '0') || 0, 0)
                : 0;
            const value = Math.max(rawValue - promoInInput, 0);
            const gross = Math.max(parseCurrencyInput($row.find('.item-harga').val()) * (parseFloat($row.find('.item-qty').val()) || 0), 0);
            return Math.min($row.find('.item-diskon-type').val() === 'PERSEN' ? gross * value / 100 : value, gross);
        }
        function getRowDiscount(row) {
            const $row = $(row);
            const gross = Math.max(parseCurrencyInput($row.find('.item-harga').val()) * (parseFloat($row.find('.item-qty').val()) || 0), 0);
            return Math.min(getManualRowDiscount($row) + Math.max(parseFloat($row.attr('data-promo-discount') || '0') || 0, 0), gross);
        }
        function parseCurrencyInput(value) {
            if (typeof value === 'number') return Number.isFinite(value) ? value : 0;
            const raw = String(value ?? '').trim().replace(/[^\d,.\-]/g, '');
            if (!raw || raw === '-' || raw === ',' || raw === '.') return 0;
            const negative = raw.startsWith('-');
            const unsigned = raw.replace(/-/g, '');

            const lastComma = unsigned.lastIndexOf(',');
            const lastDot = unsigned.lastIndexOf('.');

            // Case 1: Both comma and dot exist
            if (lastComma !== -1 && lastDot !== -1) {
                if (lastComma > lastDot) {
                    const intPart = unsigned.slice(0, lastComma).replace(/\./g, '');
                    const decPart = unsigned.slice(lastComma + 1);
                    const res = parseFloat((negative ? '-' : '') + intPart + '.' + decPart);
                    return Number.isFinite(res) ? res : 0;
                } else {
                    const intPart = unsigned.slice(0, lastDot).replace(/,/g, '');
                    const decPart = unsigned.slice(lastDot + 1);
                    const res = parseFloat((negative ? '-' : '') + intPart + '.' + decPart);
                    return Number.isFinite(res) ? res : 0;
                }
            }

            // Case 2: Only comma exists
            if (lastComma !== -1) {
                const parts = unsigned.split(',');
                if (parts.length > 2) {
                    const res = parseFloat((negative ? '-' : '') + unsigned.replace(/,/g, ''));
                    return Number.isFinite(res) ? res : 0;
                }
                if (parts[1].length !== 3 || parts[0].length > 3) {
                    const res = parseFloat((negative ? '-' : '') + parts[0] + '.' + parts[1]);
                    return Number.isFinite(res) ? res : 0;
                } else {
                    const res = parseFloat((negative ? '-' : '') + parts[0] + parts[1]);
                    return Number.isFinite(res) ? res : 0;
                }
            }

            // Case 3: Only dot exists
            if (lastDot !== -1) {
                const parts = unsigned.split('.');
                if (parts.length > 2) {
                    const res = parseFloat((negative ? '-' : '') + unsigned.replace(/\./g, ''));
                    return Number.isFinite(res) ? res : 0;
                }
                // Single dot: if 4+ digits before dot (e.g. '35000.00') or not 3 digits after dot (e.g. '35.5') -> decimal point
                if (parts[0].length >= 4 || parts[1].length !== 3) {
                    const res = parseFloat((negative ? '-' : '') + unsigned);
                    return Number.isFinite(res) ? res : 0;
                }
                // 1-3 digits before dot and exactly 3 digits after dot (e.g. '35.000', '350.000') -> thousands separator
                const res = parseFloat((negative ? '-' : '') + parts[0] + parts[1]);
                return Number.isFinite(res) ? res : 0;
            }

            // Case 4: Plain integer string
            const res = parseFloat((negative ? '-' : '') + unsigned);
            return Number.isFinite(res) ? res : 0;
        }
        function toPlainCurrencyString(value) {
            const num = parseCurrencyInput(value);
            if (Math.abs(num - Math.round(num)) < 0.0000001) {
                return String(Math.round(num));
            }
            return num.toFixed(2).replace(/\.?0+$/, '');
        }
        function formatCurrencyInput(value) {
            const num = parseCurrencyInput(value);
            const isInteger = Math.abs(num - Math.round(num)) < 0.0000001;
            return new Intl.NumberFormat('id-ID', {
                minimumFractionDigits: isInteger ? 0 : 2,
                maximumFractionDigits: 2
            }).format(num);
        }
        function formatPaymentCurrencyLive(el) {
            if (!el) return;
            const raw = String(el.value || '').replace(/[^\d,]/g, '');
            if (!raw) {
                el.value = '';
                return;
            }
            const hasDecimal = raw.includes(',');
            const parts = raw.split(',');
            let intDigits = (parts[0] || '').replace(/\D/g, '');
            const decDigits = hasDecimal ? (parts.slice(1).join('') || '').replace(/\D/g, '').slice(0, 2) : '';
            if (intDigits === '' && hasDecimal) intDigits = '0';
            const formattedInt = intDigits === '' ? '' : new Intl.NumberFormat('id-ID').format(parseInt(intDigits, 10));
            el.value = hasDecimal ? `${formattedInt || '0'},${decDigits}` : formattedInt;
        }
        function formatRupiahLive(el) {
            if (!el) return;
            const raw = String(el.value || '');
            const cursor = el.selectionStart || 0;
            const digitsBeforeCursor = (raw.slice(0, cursor).match(/\d/g) || []).length;

            const digits = raw.replace(/\D/g, '');
            if (!digits) {
                el.value = '';
                return;
            }
            const num = parseInt(digits, 10);
            const formatted = new Intl.NumberFormat('id-ID').format(num);
            el.value = formatted;

            let newPos = formatted.length;
            let count = 0;
            for (let i = 0; i < formatted.length; i++) {
                if (/\d/.test(formatted[i])) {
                    count++;
                }
                if (count === digitsBeforeCursor) {
                    newPos = i + 1;
                    break;
                }
            }
            if (el.setSelectionRange) {
                el.setSelectionRange(newPos, newPos);
            }
        }
        function applyCurrencyFormat(el) {
            if (!el) return;
            el.value = formatCurrencyInput(el.value);
        }
        function sanitizeIntegerInput(value, minValue = 0) {
            const cleaned = String(value ?? '').replace(/[^\d]/g, '');
            if (cleaned === '') return String(minValue);
            return String(Math.max(parseInt(cleaned, 10) || 0, minValue));
        }
        function generateClientRequestId() {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                return window.crypto.randomUUID();
            }

            return 'trx-' + Date.now() + '-' + Math.random().toString(16).slice(2, 10);
        }
        function setSubmitState(isSubmitting) {
            submitInFlight = isSubmitting;
            $('#btn-submit-payment').prop('disabled', isSubmitting);
            $('#btn-confirm-and-submit').prop('disabled', isSubmitting);
            $('#pay-btn').prop('disabled', isSubmitting || !!STALE_SHIFT_DATE);
            if (isSubmitting) {
                $('#btn-confirm-and-submit').html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
            } else {
                $('#btn-confirm-and-submit').html('<i class="bi bi-check2-circle me-1"></i>Lanjut & Simpan Transaksi');
            }
        }

        function getCabangNamaById(cabangId) {
            const found = CABANG_LIST.find(c => parseInt(c.id, 10) === parseInt(cabangId, 10));
            return found ? found.nama : ('-');
        }

        function showConfirmTransactionModal(proceedCallback) {
            // Isi data customer
            const customerName = $('#customer_name').val() || '-';
            const customerPhone = $('#phone').val() || '-';
            const salesModeText = $('#sales_mode_id option:selected').text() || '-';
            const trxDate = $('#transaction_date').val() || '-';
            $('#conf-customer-name').text(customerName);
            $('#conf-customer-phone').text(customerPhone);
            $('#conf-sales-mode').text(salesModeText);
            $('#conf-trx-date').text(trxDate);

            // Isi item transaksi
            const $tbody = $('#conf-items-body').empty();
            let hasItems = false;
            $('#product-table-body tr').each(function() {
                if ($(this).find('td[colspan]').length || $(this).hasClass('paket-items-row')) return;
                const isExist = isExistingRow(this);
                const $row = $(this);
                const nama = $row.find('.fw-semibold').first().text() || '-';
                const harga = parseCurrencyInput($row.find('.item-harga').val());
                const qty = parseFloat($row.find('.item-qty').val()) || 0;
                const diskon = getRowDiscount($row);
                const subtotal = Math.max((harga * qty) - diskon, 0);

                let branchText = '-';
                if (isExist) {
                    branchText = $row.find('.badge.bg-light.text-dark.border').text() || '-';
                } else {
                    const cabangId = $row.find('.item-cabang').val();
                    branchText = getCabangNamaById(cabangId);
                }

                const existingBadge = isExist ? ' <span class="badge bg-secondary" style="font-size:10px">Existing</span>' : '';

                $tbody.append(`
                    <tr>
                        <td>${nama}${existingBadge}</td>
                        <td class="text-center"><span class="badge bg-primary-subtle text-primary border border-primary" style="font-size:11px">${branchText}</span></td>
                        <td class="text-center">${qty}</td>
                        <td class="text-end">${formatRupiah(harga)}</td>
                        <td class="text-end text-danger">${diskon > 0 ? formatRupiah(diskon) : '-'}</td>
                        <td class="text-end fw-semibold">${formatRupiah(subtotal)}</td>
                    </tr>
                `);
                hasItems = true;
            });
            if (!hasItems) {
                $tbody.html('<tr><td colspan="6" class="text-center text-muted">Tidak ada item baru.</td></tr>');
            }

            // Isi pembayaran
            const $payBody = $('#conf-payments-body').empty();
            if (pendingPayments.length > 0) {
                pendingPayments.forEach(function(p) {
                    $payBody.append(`<tr><td>${p.metode_nama}</td><td class="text-end fw-semibold">${formatRupiah(p.nominal)}</td></tr>`);
                });
            } else {
                $payBody.html('<tr><td colspan="2" class="text-muted small">Belum ada pembayaran</td></tr>');
            }

            // Ringkasan nilai
            const projection = getKoPaymentProjection();
            const statusMeta = getPaymentStatusMeta(projection);
            const calc = getSubtotals();
            const existAdj = getExistingItemAdjustments();
            const subtotalLive = calc.subtotal + existAdj.grossDelta;
            const discountLive = calc.diskonItem + existAdj.discountDelta;
            const promoDisc = getPromoDiscount(getPromoBasisTotal());
            const existingDiskonOtomatis = Math.max(parseFloat(koState.order?.diskon_otomatis || 0), 0);
            const displayedPromoDisc = selectedPromo
                ? (isPromoDistribusiKeBaris() ? 0 : promoDisc)
                : existingDiskonOtomatis;

            $('#conf-subtotal').text(formatRupiah(subtotalLive));
            $('#conf-diskon-item').text('- ' + formatRupiah(discountLive));
            $('#conf-diskon-promo').text('- ' + formatRupiah(displayedPromoDisc));
            $('#conf-grand-total').text(formatRupiah(projection.totalTagihan));
            $('#conf-total-payment').text(formatRupiah(projection.totalPayments));
            $('#conf-payment-status')
                .removeClass('bg-secondary bg-success bg-danger')
                .addClass(statusMeta.badgeClass)
                .text(statusMeta.label);

            // Info branch aktif
            const activeBranchName = getCabangNamaById(CABANG_DEFAULT_ID);
            $('#conf-branch-info').text(activeBranchName);

            // Tampilkan modal konfirmasi
            const confirmModal = new bootstrap.Modal(document.getElementById('confirmTransactionModal'));
            confirmModal.show();

            // Bind tombol lanjut
            $('#btn-confirm-and-submit').off('click').on('click', function() {
                confirmModal.hide();
                // Tunggu modal tutup baru proceed
                document.getElementById('confirmTransactionModal').addEventListener('hidden.bs.modal', function handler() {
                    document.getElementById('confirmTransactionModal').removeEventListener('hidden.bs.modal', handler);
                    proceedCallback();
                }, { once: true });
            });
        }
        function sanitizePhoneInput(value) {
            return String(value ?? '').replace(/[^\d]/g, '');
        }
        function normalizeIntegerFields(scope) {
            const $scope = $(scope || document);
            $scope.find('input.item-qty').each(function () {
                this.value = sanitizeIntegerInput(this.value, 1);
            });
            $scope.find('input.item-diskon').each(function () {
                this.value = sanitizeIntegerInput(this.value, 0);
            });
        }
        function isExistingRow(rowEl) {
            return String($(rowEl).data('existing') || '0') === '1';
        }
        function getSubtotals() {
            let subtotal = 0, diskonItem = 0;
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length) return;
                if (isExistingRow(this)) return;
                const h = parseCurrencyInput($(this).find('.item-harga').val());
                const q = parseFloat($(this).find('.item-qty').val()) || 0;
                const d = getRowDiscount(this);
                const promoD = parseFloat($(this).attr('data-promo-discount') || '0') || 0;
                subtotal += (h * q);
                diskonItem += Math.max(d - promoD, 0);
                const line = (h * q) - d;
                $(this).find('.item-subtotal').text(formatRupiah(line));
            });
            subtotal = roundMoney(subtotal);
            diskonItem = roundMoney(diskonItem);
            return { subtotal, diskonItem, netItem: roundMoney(Math.max(subtotal - diskonItem, 0)) };
        }
        function calculateExistingRowMetrics(rowEl) {
            const $row = $(rowEl);
            const harga = parseCurrencyInput($row.find('.item-harga').val());
            const qtyBaru = Math.max(parseFloat($row.find('.item-qty').val()) || 0, 0);
            const qtyLama = Math.max(parseFloat($row.data('original-qty') || 0), 0);
            const diskonLama = parseFloat($row.data('original-diskon') || 0);
            const subtotalLama = parseFloat($row.data('original-subtotal') || 0);
            const grossLama = parseFloat($row.data('original-gross') || (harga * qtyLama));
            const diskonPerUnit = qtyLama > 0 ? (diskonLama / qtyLama) : 0;
            const diskonBaru = qtyBaru > 0 ? (diskonPerUnit * qtyBaru) : 0;
            const grossBaru = harga * qtyBaru;
            const subtotalBaru = Math.max(grossBaru - diskonBaru, 0);

            return {
                qtyLama,
                qtyBaru,
                grossLama,
                grossBaru,
                diskonLama,
                diskonBaru,
                subtotalLama,
                subtotalBaru,
                grossDelta: grossBaru - grossLama,
                discountDelta: diskonBaru - diskonLama,
                netDelta: subtotalBaru - subtotalLama
            };
        }
        function getExistingItemAdjustments() {
            let grossDelta = 0, discountDelta = 0, netDelta = 0;
            $('#product-table-body tr').each(function () {
                if (!isExistingRow(this)) return;
                const metrics = calculateExistingRowMetrics(this);
                grossDelta += metrics.grossDelta;
                discountDelta += metrics.discountDelta;
                netDelta += metrics.netDelta;
            });

            return { grossDelta: roundMoney(grossDelta), discountDelta: roundMoney(discountDelta), netDelta: roundMoney(netDelta) };
        }
        function updateRowSubtotal(rowEl) {
            const tr = $(rowEl);
            if (!tr.length) return;

            if (isExistingRow(tr)) {
                const metrics = calculateExistingRowMetrics(tr);
                tr.find('.item-subtotal').text(formatRupiah(metrics.subtotalBaru));
                return;
            }

            const hText = tr.find('.item-harga').val() || '0';
            const qText = tr.find('.item-qty').val() || '0';
            const dText = tr.find('.item-diskon').val() || '0';
            const harga = parseCurrencyInput(hText);
            const qty = parseFloat(qText.replace(/\./g, '').replace(/,/g, '.')) || 0;
            const diskon = getRowDiscount(tr);
            const newSub = Math.max((harga * qty) - diskon, 0);
            tr.find('.item-subtotal').text(formatRupiah(newSub));
        }
        function getVoucherEligibleSubtotal(produkIds, paketIds) {
            const allowedProduk = new Set((produkIds || []).map(id => String(id)));
            const allowedPaket = new Set((paketIds || []).map(id => String(id)));
            if (!allowedProduk.size && !allowedPaket.size) return 0;
            let total = 0;
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length) return;
                if (isExistingRow(this)) {
                    const existingId = parseInt($(this).data('existing-id') || 0, 10);
                    const saved = (koState.order?.items || []).find(item => parseInt(item.id, 10) === existingId);
                    if (!saved) return;
                    const jenis = String(saved.jenis_item || '').toUpperCase();
                    const cocok = (jenis === 'PRODUK' && allowedProduk.has(String(saved.produk_id || '')))
                        || (jenis === 'PAKET' && allowedPaket.has(String(saved.paket_id || '')));
                    if (!cocok) return;
                    total += Math.max(calculateExistingRowMetrics(this).subtotalBaru, 0);
                    return;
                }
                const jenis = String($(this).data('item-type') || '').toUpperCase();
                const itemId = String($(this).data('item-id') || '');
                const cocok = (jenis === 'PRODUK' && allowedProduk.has(itemId))
                    || (jenis === 'PAKET' && allowedPaket.has(itemId));
                if (!cocok) return;
                const harga = parseCurrencyInput($(this).find('.item-harga').val());
                const qty = parseFloat($(this).find('.item-qty').val()) || 0;
                total += Math.max((harga * qty) - getManualRowDiscount(this), 0);
            });
            return roundMoney(total);
        }
        function computePromoDiscountFromMeta(promo, basis, discountBasis) {
            if (!promo) return 0;
            const net = Math.max(roundMoney(basis), 0);
            const eligible = Math.max(roundMoney(discountBasis === undefined ? basis : discountBasis), 0);
            const minimum = Math.max(parseFloat(promo.minimum_pembelian || 0), 0);
            if (net < minimum) return 0;
            const tipe = String(promo.tipe_diskon || '').toUpperCase();
            const nilai = Math.max(parseFloat(promo.nilai_diskon || 0), 0);
            let discount = tipe === 'PERSEN' ? eligible * nilai / 100 : nilai;
            const maximum = promo.maksimum_diskon !== null && promo.maksimum_diskon !== undefined && promo.maksimum_diskon !== ''
                ? Math.max(parseFloat(promo.maksimum_diskon), 0)
                : 0;
            if (maximum > 0) {
                discount = Math.min(discount, maximum);
            }
            return roundMoney(Math.min(Math.max(discount, 0), eligible, net));
        }
        function getPromoDiscount(netItem) {
            if (!selectedPromo) return 0;
            const basis = Math.max(roundMoney(netItem), 0);
            // Promo otomatis per paket punya basis khusus paket; gunakan hasil server
            // sampai daftar promo di-refresh untuk item terbaru.
            if (String(selectedPromo.sumber || '').toUpperCase() === 'OTOMATIS'
                && Array.isArray(selectedPromo.paket_ids)
                && selectedPromo.paket_ids.length > 0) {
                return roundMoney(Math.min(Math.max(parseFloat(selectedPromo.diskon_hitung || 0), 0), basis));
            }
            let discountBasis = basis;
            if (String(selectedPromo.sumber || '').toUpperCase() === 'VOUCHER') {
                const produkIds = Array.isArray(selectedPromo.produk_ids) ? selectedPromo.produk_ids : [];
                const paketIds = Array.isArray(selectedPromo.paket_ids) ? selectedPromo.paket_ids : [];
                if (produkIds.length > 0 || paketIds.length > 0) {
                    discountBasis = getVoucherEligibleSubtotal(produkIds, paketIds);
                }
            }
            return computePromoDiscountFromMeta(selectedPromo, basis, discountBasis);
        }
        // Promo distribusi-per-paket (OTOMATIS dengan paket_ids) mengurangi subtotal baris.
        function isPromoDistribusiKeBaris() {
            return !!selectedPromo
                && selectedPromo.sumber === 'OTOMATIS'
                && Array.isArray(selectedPromo.paket_ids)
                && selectedPromo.paket_ids.length > 0;
        }
        function getPromoBasisTotal() {
            const calc = getSubtotals();
            const adjustments = getExistingItemAdjustments();
            const savedItemsNet = (koState.order?.items || []).reduce((sum, item) => sum + Math.max(parseFloat(item.subtotal || 0), 0), 0);
            const savedNet = Math.max(roundMoney(savedItemsNet + adjustments.netDelta), 0);
            return roundMoney(koState.canAdd ? savedNet + calc.netItem : calc.netItem);
        }
        function getTotalPaymentAmount() {
            return roundMoney(pendingPayments.reduce((sum, row) => sum + Math.max(parseFloat(row.nominal || 0), 0), 0));
        }
        function getPaymentMethodName(metodeId) {
            return ($('#payment-modal-method option[value="' + metodeId + '"]').text() || '-').trim();
        }
        function getSelectedPaymentMethodMeta() {
            const $selected = $('#payment-modal-method option:selected');
            const kode = String($selected.data('kode') || '').trim().toUpperCase();
            const nama = String($selected.text() || '').trim().toUpperCase();
            const isCash = kode === 'CASH' || nama === 'CASH' || nama.includes('TUNAI');
            return { kode, nama, isCash };
        }
        function getRemainingBillAmount() {
            const projection = getKoPaymentProjection();
            return roundMoney(Math.max(parseFloat(projection.totalTagihan || 0) - parseFloat(projection.totalPayments || 0), 0));
        }
        function refreshPaymentModalMeta() {
            const remaining = getRemainingBillAmount();
            const typedAmount = roundMoney(Math.max(parseCurrencyInput($('#payment-modal-amount').val()), 0));
            const methodMeta = getSelectedPaymentMethodMeta();
            const amountPaid = roundMoney(Math.min(typedAmount, remaining));
            const amountChange = roundMoney(Math.max(typedAmount - remaining, 0));

            $('#btn-fill-billing').prop('disabled', remaining <= 0);
            $('#payment-modal-copy-note').text(
                remaining > 0
                    ? `Sisa tagihan saat ini ${formatRupiah(remaining)}.`
                    : 'Tagihan sudah lunas.'
            );

            if (methodMeta.isCash && typedAmount > 0) {
                $('#payment-modal-cash-info')
                    .removeClass('d-none')
                    .text(`Uang diterima ${formatRupiah(typedAmount)} | Terbayar ${formatRupiah(amountPaid)} | Kembalian ${formatRupiah(amountChange)}`);
            } else {
                $('#payment-modal-cash-info').addClass('d-none').text('');
            }
        }
        function renderPayments() {
            const $tbody = $('#payment-list-body');
            if (!pendingPayments.length) {
                $tbody.html('<tr><td colspan="3" class="text-center text-muted">Belum ada pembayaran.</td></tr>');
            } else {
                const rows = pendingPayments.map((row, idx) => `
                        <tr>
                            <td>${row.metode_nama}</td>
                            <td class="text-end">${formatRupiah(row.nominal)}</td>
                            <td><button type="button" class="btn btn-sm btn-outline-danger btn-remove-payment" data-idx="${idx}">Hapus</button></td>
                        </tr>
                    `).join('');
                $tbody.html(rows);
            }
            const total = getTotalPaymentAmount();
            $('#payment-modal-total').text(formatRupiah(total));
            $('#payment-total').text(formatRupiah(total));
            if (!pendingPayments.length) {
                $('#payment-list-summary').text('Belum ada pembayaran ditambahkan.');
            } else {
                $('#payment-list-summary').text(`${pendingPayments.length} metode, total ${formatRupiah(total)}.`);
            }
            refreshPaymentModalMeta();
        }
        function getKoPaymentProjection() {
            const calc = getSubtotals();
            const existingAdjustments = getExistingItemAdjustments();
            const promoDisc = getPromoDiscount(getPromoBasisTotal());
            const savedPromo = roundMoney(Math.max(parseFloat(koState.order?.diskon_otomatis || 0), 0));
            // Promo baru menggantikan diskon order-level lama. Promo yang
            // didistribusikan ke baris juga sudah dikeluarkan dari calc.netItem,
            // jadi potong sekali di sini agar total tagihan tidak double-count.
            const promoTarget = selectedPromo ? promoDisc : savedPromo;
            const totalTambahan = roundMoney((calc.netItem + existingAdjustments.netDelta) - (promoTarget - savedPromo));
            const existingBalance = roundMoney(Math.max(parseFloat(koState.order?.balance || 0), 0));
            const totalPayments = roundMoney(Math.max(getTotalPaymentAmount(), 0));
            const totalTagihan = roundMoney(koState.canAdd
                ? Math.max(existingBalance + totalTambahan, 0)
                : Math.max(totalTambahan, 0));
            const estimated = roundMoney(Math.max(totalTagihan - totalPayments, 0));

            return { calc, existingAdjustments, promoDisc, totalTambahan, existingBalance, totalPayments, totalTagihan, estimated };
        }
        function getPaymentStatusMeta(projection) {
            if (projection.totalTagihan <= 0) {
                return {
                    label: 'TIDAK ADA TAGIHAN',
                    badgeClass: 'bg-secondary',
                    note: 'Belum ada nilai tagihan pada transaksi ini.',
                    isSettled: true
                };
            }
            if (projection.totalPayments <= 0) {
                return {
                    label: 'BELUM BAYAR',
                    badgeClass: 'bg-secondary',
                    note: 'Belum ada pembayaran ditambahkan.',
                    isSettled: false
                };
            }
            if (projection.estimated <= 0) {
                return {
                    label: 'LUNAS',
                    badgeClass: 'bg-success',
                    note: 'Pembayaran saat ini menutup seluruh tagihan.',
                    isSettled: true
                };
            }
            return {
                label: 'KURANG BAYAR',
                badgeClass: 'bg-danger',
                note: `Masih kurang ${formatRupiah(projection.estimated)}.`,
                isSettled: false
            };
        }
        function refreshKoBannerInfo(projection, statusMeta) {
            if (!(koState.exists && koState.canAdd)) return;
            const noKoLabel = koState.order?.nomor_ko || ($('#no_ko').val() || '-');
            const deadlineLabel = koState.order?.tanggal_selesai || '-';
            let infoSisa = `Sisa sebelumnya: ${formatRupiah(projection.existingBalance)}.`;
            if (projection.totalTagihan > 0 && projection.totalPayments > 0) {
                infoSisa += statusMeta.isSettled
                    ? ' Pembayaran saat ini menutup seluruh tagihan (pelunasan).'
                    : ` Estimasi sisa setelah bayar sekarang: ${formatRupiah(projection.estimated)}.`;
            } else if (projection.existingBalance <= 0) {
                infoSisa += ' Order sebelumnya sudah lunas.';
            }
            renderKoBanner('success', `KO ditemukan (${noKoLabel}). Deadline: ${deadlineLabel}. ${infoSisa}`);
        }
        function refreshSummary() {
            const projection = getKoPaymentProjection();
            const { calc, existingAdjustments, promoDisc, totalTambahan, existingBalance, estimated } = projection;
            const existingPaid = Math.max(parseFloat(koState.order?.paid_total || 0), 0);
            const existingDiskonOtomatis = Math.max(parseFloat(koState.order?.diskon_otomatis || 0), 0);
            const statusMeta = getPaymentStatusMeta(projection);
            const subtotalLive = calc.subtotal + existingAdjustments.grossDelta;
            const discountLive = calc.diskonItem + existingAdjustments.discountDelta;
            // Tampilkan diskon promo: promo yang sedang dipilih (distribusi-per-baris sudah
            // ikut di diskon item), atau diskon_otomatis dari order existing
            const displayedPromoDisc = selectedPromo
                ? (isPromoDistribusiKeBaris() ? 0 : promoDisc)
                : existingDiskonOtomatis;

            $('#subtotal').text(formatRupiah(subtotalLive));
            $('#discount-item').text(formatRupiah(discountLive));
            $('#discount-promo').text(formatRupiah(displayedPromoDisc));
            $('#grand-total').text(formatRupiah(totalTambahan));
            $('#existing-paid').text(formatRupiah(existingPaid));
            $('#existing-balance').text(formatRupiah(existingBalance));
            $('#estimated-balance').text(formatRupiah(estimated));
            $('#payment-status-badge')
                .removeClass('bg-secondary bg-success bg-danger')
                .addClass(statusMeta.badgeClass)
                .text(statusMeta.label);
            $('#payment-status-note').text(statusMeta.note);
            if (selectedPromo) {
                $('#promo-selected-text').text(`${selectedPromo.kode} - ${selectedPromo.nama} (${formatRupiah(getPromoDiscount(getPromoBasisTotal()))})`);
            } else if (koState.order?.promo_kode) {
                $('#promo-selected-text').text(`Promo KO: ${koState.order.promo_kode} (${formatRupiah(existingDiskonOtomatis)})`);
            } else {
                $('#promo-selected-text').text('Belum ada promosi dipilih.');
            }
            refreshKoBannerInfo(projection, statusMeta);
            refreshPaymentModalMeta();
        }
        function resetTableIfEmpty() {
            const hasItems = $('#product-table-body tr').filter(function () {
                return !$(this).hasClass('paket-items-row') && !$(this).hasClass('cart-empty-placeholder') && !$(this).find('td[colspan]').length;
            }).length > 0;
            if (!hasItems) {
                $('#product-table-body').html('<tr class="cart-empty-placeholder"><td colspan="8" class="text-center text-muted py-3">Belum ada item.</td></tr>');
            }
        }
        function clearPlaceholder() {
            $('#product-table-body tr.cart-empty-placeholder').remove();
            $('#product-table-body tr').filter(function () {
                const td = $(this).children('td').first();
                return td.length && parseInt(td.attr('colspan') || 0, 10) >= 8 && !$(this).hasClass('paket-items-row') && !isExistingRow(this);
            }).remove();
        }
        function formatItemMeta(item) {
            if (item.tipe === 'PRODUK') {
                return `${item.kode || '-'} | ${item.tipe}`;
            }
            return item.tipe;
        }
        function formatExistingItemMeta(item) {
            const tipe = item.jenis_item || '-';
            if (tipe === 'PRODUK') {
                return `${item.kode || '-'} | ${tipe}`;
            }
            return tipe;
        }
        function removeExistingRows() {
            $('#product-table-body tr').filter(function () {
                return isExistingRow(this);
            }).remove();
            resetTableIfEmpty();
        }
        function collectExistingQtyDrafts() {
            const drafts = {};
            $('#product-table-body tr').each(function () {
                if (!isExistingRow(this)) return;
                const id = parseInt($(this).data('existing-id') || 0, 10);
                if (!id) return;
                const qty = parseFloat($(this).find('.item-qty').val()) || 0;
                drafts[id] = qty;
            });
            return drafts;
        }
        function renderExistingOrderItems(items) {
            removeExistingRows();
            if (!Array.isArray(items) || !items.length) return;
            clearPlaceholder();

            const allowEdit = !!koState.canEditExistingItems;

            const htmlRows = items.map(function (item) {
                const harga = parseFloat(item.harga || 0);
                const qty = parseFloat(item.qty || 0);
                const diskon = parseFloat(item.diskon || 0);
                const subtotal = parseFloat(item.subtotal || Math.max((harga * qty) - diskon, 0));
                const nama = item.nama || '-';
                const meta = formatExistingItemMeta(item);
                const id = item.id;
                const allowItemEdit = allowEdit || item.jenis_item === 'PAKET';

                return `
                        <tr data-existing="1" data-existing-id="${id}" data-original-qty="${qty}" data-original-diskon="${diskon}" data-original-subtotal="${subtotal}" data-original-gross="${harga * qty}">
                            <td>
                                <div class="fw-semibold">${nama}</div>
                                <small class="text-muted">${meta}</small>
                                <span class="badge bg-light text-dark ms-1">Existing</span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">${item.cabang_nama || '-'}</span>
                            </td>
                            <td><input class="form-control form-control-sm text-end item-harga" type="text" value="${formatCurrencyInput(harga)}" readonly disabled></td>
                            <td><input class="form-control form-control-sm text-center item-qty ${allowItemEdit ? '' : 'disabled'}" type="number" min="0" step="1" inputmode="numeric" value="${qty}" ${allowItemEdit ? '' : 'readonly disabled'}></td>
                            <td><input class="form-control form-control-sm text-end item-diskon" type="text" value="${formatCurrencyInput(diskon)}" readonly disabled></td>
                            <td class="item-subtotal text-end fw-bold">${formatRupiah(subtotal)}</td>
                            <td>
                                <input class="form-control form-control-sm item-catatan" type="text" value="${item.catatan || ''}" readonly disabled placeholder="-">
                            </td>
                            <td class="text-center">
                                ${allowItemEdit
                                    ? '<button type="button" class="btn btn-sm btn-outline-danger btn-remove-existing-item" title="Hapus"><i class="bi bi-trash"></i></button>'
                                    : '<span class="text-muted small">Terkunci</span>'}
                            </td>
                        </tr>
                    `;
            }).join('');

            $('#product-table-body').append(htmlRows);
        }
        let searchActiveIndex = -1;
        function renderSearchResults(items) {
            searchActiveIndex = -1;
            const t = $('#search-results').empty();
            if (!items.length) {
                t.html('<div class="list-group-item">Tidak ditemukan</div>');
                return;
            }
            items.forEach((item, idx) => {
                t.append(`<div class="list-group-item search-result-item" data-id="${item.id}" data-tipe="${item.tipe}" data-idx="${idx}" style="cursor:pointer">
                        <div class="d-flex justify-content-between">
                            <div><strong>${item.nama}</strong> <small class="text-muted">(${formatItemMeta(item)})</small></div>
                            <div>${formatRupiah(item.harga_default)}</div>
                        </div>
                    </div>`);
            });
        }

        function renderSubitemRows(items, parentId) {
            if (!items || !items.length) {
                return `<tr class="subitem-empty-row"><td colspan="3" class="text-center text-muted py-2 small">Paket tidak memiliki item produk. Klik "Tambah Produk" di atas.</td></tr>`;
            }
            return items.map(function (sub, sIdx) {
                return `
                    <tr data-sub-index="${sIdx}">
                        <td>
                            <span class="fw-semibold">${sub.nama || 'Produk'}</span>
                            ${sub.kode ? `<small class="text-muted ms-1">(${sub.kode})</small>` : ''}
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm text-center subitem-qty" min="0.01" step="any" value="${sub.qty}" data-parent="${parentId}" data-sub-index="${sIdx}">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-subitem" data-parent="${parentId}" data-sub-index="${sIdx}" title="Hapus Produk dari Paket">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function addProduct(item) {
            // Check if non-PAKET item already exists in table
            if (item.tipe !== 'PAKET') {
                const existingRow = $('#product-table-body tr').filter(function () {
                    return !isExistingRow(this) &&
                           !$(this).hasClass('paket-items-row') &&
                           String($(this).data('item-id')) === String(item.id) &&
                           String($(this).data('item-type')) === String(item.tipe);
                });
                if (existingRow.length) {
                    const qtyInput = existingRow.find('.item-qty');
                    const currentQty = parseInt(qtyInput.val(), 10) || 0;
                    qtyInput.val(currentQty + 1).trigger('input');
                    return;
                }
            }

            clearPlaceholder();
            const isPaket = item.tipe === 'PAKET';
            const defaultItems = Array.isArray(item.items) ? JSON.parse(JSON.stringify(item.items)) : [];
            const rowId = 'row-' + Date.now() + '-' + Math.floor(Math.random() * 1000);

            let paketButtonHtml = '';
            if (isPaket) {
                paketButtonHtml = `
                    <div class="mt-1">
                        <button type="button" class="btn btn-sm btn-outline-info btn-toggle-paket" data-target="#collapse-${rowId}">
                            <i class="bi bi-box-seam me-1"></i> Rincian Paket (<span class="paket-count">${defaultItems.length}</span>) <i class="bi bi-chevron-down ms-1"></i>
                        </button>
                        <span class="badge bg-secondary badge-customized d-none ms-1">Customized</span>
                    </div>
                `;
            }

            const mainRow = `
                <tr id="${rowId}" data-item-id="${item.id}" data-item-type="${item.tipe}" data-existing="0" data-original-price="${item.harga_default}" data-wajib-lampiran="${item.wajib_lampiran ? 1 : 0}" data-custom-items='${JSON.stringify(defaultItems)}'>
                    <td>
                        <div class="fw-semibold">${item.nama}</div>
                        <small class="text-muted">${formatItemMeta(item)}</small>
                        <span class="badge bg-warning text-dark badge-override-price d-none ms-1"><i class="bi bi-pencil-square"></i> Harga Diubah</span>
                        ${paketButtonHtml}
                    </td>
                    <td>
                        <select class="form-select form-select-sm item-cabang" title="Pilih Branch" ${!isActiveBranchBengawan ? 'disabled style="background-color: #e9ecef; cursor: not-allowed;"' : ''}>
                            ${cabangOptionsHtml(CABANG_DEFAULT_ID)}
                        </select>
                    </td>
                    <td><input class="form-control form-control-sm text-end item-harga" type="text" inputmode="decimal" value="${formatCurrencyInput(item.harga_default)}"></td>
                    <td><input class="form-control form-control-sm text-center item-qty" type="number" min="1" step="1" inputmode="numeric" value="1"></td>
                    <td><div class="input-group input-group-sm"><input class="form-control text-end item-diskon" type="text" inputmode="decimal" value="0"><select class="form-select item-diskon-type" style="padding-right: 1rem;"><option value="NOMINAL">Rp</option><option value="PERSEN">%</option></select></div></td>
                    <td class="item-subtotal text-end fw-bold">${formatRupiah(item.harga_default)}</td>
                    <td><input class="form-control form-control-sm item-catatan" type="text" placeholder="Catatan item..." maxlength="255"></td>
                    <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-item" title="Hapus"><i class="bi bi-trash"></i></button></td>
                </tr>
            `;

            let collapseRow = '';
            if (isPaket) {
                collapseRow = `
                    <tr id="collapse-${rowId}" class="paket-items-row bg-light d-none" data-parent="${rowId}">
                        <td colspan="8" class="p-3">
                            <div class="card card-body border-0 shadow-none p-2 mb-0 bg-white rounded">
                                <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                    <strong class="small text-primary"><i class="bi bi-boxes me-1"></i> Rincian Item Paket "${item.nama}"</strong>
                                    <div class="subitem-search-wrap position-relative" style="width:min(100%, 320px)">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                                            <input type="search" class="form-control subitem-search-input" data-parent="${rowId}" placeholder="Cari produk untuk paket..." autocomplete="off">
                                        </div>
                                        <div class="list-group subitem-search-dropdown d-none position-absolute w-100 shadow" style="top:100%; z-index:1050; max-height:240px; overflow-y:auto"></div>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered mb-0 align-middle subitem-table">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Nama Produk</th>
                                                <th width="100" class="text-center">Qty / Paket</th>
                                                <th width="70" class="text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            ${renderSubitemRows(defaultItems, rowId)}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </td>
                    </tr>
                `;
            }

            $('#product-table-body').append(mainRow + collapseRow);
            normalizeIntegerFields('#' + rowId);
            refreshSummary();
        }
        function renderKoBanner(type, text) {
            const el = $('#ko-banner');
            el.removeClass('d-none alert alert-success alert-danger alert-warning');
            el.addClass(`alert alert-${type}`);
            el.text(text);
        }
        function clearKoBanner() {
            $('#ko-banner').addClass('d-none').text('');
            $('#ko-existing-items').text('');
        }
        function toggleKasirField(show, value = '') {
            const $wrap = $('#kasir-name-wrap');
            $('#kasir_name').val(value || '');
            $wrap.toggleClass('d-none', !show);
        }
        function collectAutofillDrafts() {
            return {
                customer_name: $('#customer_name').val() || '',
                phone: $('#phone').val() || '',
                address: $('#address').val() || '',
                referral_code: $('#referral_code').val() || '',
                tanggal_selesai: $('#tanggal_selesai').val() || '',
                is_booking: $('#is_booking').is(':checked'),
                booking_date: $('#booking_date').val() || '',
                booking_time: $('#booking_time').val() || '',
                sales_mode_id: $('#sales_mode_id').val() || '',
                cs_user_id: $('#cs_user_id').val() || '',
                cs1_user_id: $('#cs1_user_id').val() || '',
                cs2_user_id: $('#cs2_user_id').val() || '',
                fotografer_user_id: $('#fotografer_user_id').val() || '',
                spv_user_id: $('#spv_user_id').val() || '',
            };
        }
        function ensureSelectOption($select, user) {
            if (!$select || !$select.length) return;

            const userId = user?.id ? String(user.id) : '';
            if (!userId) {
                $select.val(null).trigger('change');
                return;
            }

            let $option = $select.find(`option[value="${userId}"]`);
            if (!$option.length) {
                $option = $('<option></option>')
                    .val(userId)
                    .text(user?.name || `User #${userId}`);
                $select.append($option);
            } else if (user?.name) {
                $option.text(user.name);
            }

            $select.val(userId).trigger('change');
        }
        function resetKoAutofillFields() {
            if (!koAutofilled) {
                $('#ko-existing-items').text('');
                return;
            }
            $('#customer_name').val('');
            $('#phone').val('');
            $('#address').val('');
            $('#referral_code').val('');
            $('#tanggal_selesai').val('');
            if (fpTanggalSelesai) fpTanggalSelesai.clear();
            $('#is_booking').prop('checked', false).trigger('change');
            $('#booking_date').val('');
            $('#booking_time').val('{{ now()->format('H:i') }}');
            if (fpBookingDate) fpBookingDate.clear();
            if (fpBookingTime) fpBookingTime.setDate('{{ now()->format('H:i') }}', false);
            ensureSelectOption($('#cs_user_id'), null);
            ensureSelectOption($('#cs1_user_id'), null);
            ensureSelectOption($('#cs2_user_id'), null);
            ensureSelectOption($('#fotografer_user_id'), null);
            ensureSelectOption($('#spv_user_id'), null);
            toggleKasirField(false, '');
            $('#ko-existing-items').text('');
            koAutofilled = false;
        }
        function renderPromoTable(list) {
            const body = $('#promo-table-body').empty();
            if (!list.length) {
                body.html('<tr><td colspan="5" class="text-center text-muted">Tidak ada promosi yang cocok.</td></tr>');
                return;
            }
            list.forEach((p, idx) => {
                const isActive = selectedPromo && String(selectedPromo.kode || '') === String(p.kode || '');
                const layak = p.layak !== false;
                const alasanHtml = layak ? '' : `<div class="small text-warning">${p.alasan || 'Tidak memenuhi syarat'}</div>`;
                const aksiHtml = layak
                    ? `<button class="btn btn-sm ${isActive ? 'btn-outline-danger' : 'btn-primary'} btn-apply-promo" data-idx="${idx}">${isActive ? 'Cancel' : 'Apply'}</button>`
                    : `<button class="btn btn-sm btn-outline-secondary" disabled title="${String(p.alasan || 'Tidak memenuhi syarat').replace(/"/g, '&quot;')}">Tidak Layak</button>`;
                body.append(`
                        <tr class="${layak ? '' : 'text-muted'}">
                            <td>${p.kode}</td>
                            <td>
                                ${p.nama}
                                ${isActive ? '<span class="badge bg-success ms-1">Sedang Dipakai</span>' : ''}
                                ${alasanHtml}
                            </td>
                            <td>${p.sumber}</td>
                            <td>${layak ? formatRupiah(p.diskon_hitung) : '-'}</td>
                            <td>${aksiHtml}</td>
                        </tr>
                    `);
            });
        }
        function fetchPromosi(callback = null) {
            const calc = getSubtotals();
            const netItem = Math.max(getPromoBasisTotal(), 0);
            const currentPromoCode = selectedPromo ? String(selectedPromo.kode || '') : '';
            const payloadItems = [];
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length) return;
                if (isExistingRow(this)) {
                    const $row = $(this);
                    const qty = Math.max(parseFloat($row.find('.item-qty').val()) || 0, 0);
                    const existingId = parseInt($row.data('existing-id') || 0, 10);
                    const savedItem = (koState.order?.items || []).find(item => parseInt(item.id, 10) === existingId);
                    const itemId = parseInt(savedItem?.paket_id || savedItem?.produk_id || 0, 10);
                    const itemType = savedItem?.jenis_item || '';
                    const harga = parseCurrencyInput($row.find('.item-harga').val());
                    const diskon = Math.max(parseFloat($row.data('original-diskon') || 0) * (qty / Math.max(parseFloat($row.data('original-qty') || 1), 1)), 0);
                    if (itemId && qty > 0) payloadItems.push({
                        jenis_item: itemType === 'PAKET' ? 'PAKET' : 'PRODUK',
                        paket_id: itemType === 'PAKET' ? itemId : null,
                        produk_id: itemType === 'PRODUK' ? itemId : null,
                        qty, harga, diskon
                    });
                    return;
                }
                const itemId = $(this).data('item-id');
                const itemType = $(this).data('item-type');
                const harga = parseCurrencyInput($(this).find('.item-harga').val());
                const qty = parseFloat($(this).find('.item-qty').val()) || 0;
                const diskon = getManualRowDiscount(this);
                if (!itemId || qty <= 0) return;
                payloadItems.push({
                    jenis_item: itemType === 'PAKET' ? 'PAKET' : 'PRODUK',
                    paket_id: itemType === 'PAKET' ? itemId : null,
                    produk_id: itemType === 'PRODUK' ? itemId : null,
                    qty: qty,
                    harga: harga,
                    diskon: diskon
                });
            });
            // Keranjang kosong pun tetap fetch: semua kode voucher aktif tetap tampil
            // dengan alasan kenapa belum bisa dipakai (mis. minimum pembelian).
            $.get(URL_PROMO, {
                cabang_id: CABANG_DEFAULT_ID,
                subtotal: netItem,
                tanggal: $('#transaction_date').val(),
                items: payloadItems
            }).done(function (list) {
                cachedPromosi = list || [];
                const stillExists = currentPromoCode !== ''
                    ? cachedPromosi.find(x => String(x.kode || '') === currentPromoCode)
                    : null;
                if (stillExists && stillExists.layak !== false) {
                    selectedPromo = stillExists;
                    applyPromoDiscountToRows();
                } else if (currentPromoCode !== '') {
                    selectedPromo = null;
                    normalizeRowDiscountFromPromo();
                }
                renderPromoTable(cachedPromosi);
                refreshSummary();
                if (callback) callback(cachedPromosi);
            }).fail(function (xhr) {
                cachedPromosi = [];
                selectedPromo = null;
                normalizeRowDiscountFromPromo();
                const errMsgServer = xhr?.responseJSON?.message || ('HTTP ' + (xhr?.status || 'ERR'));
                $('#promo-table-body').html(`<tr><td colspan="5" class="text-center text-danger">Gagal memuat promosi (${errMsgServer}). Coba buka kembali.</td></tr>`);
                refreshSummary();
                if (callback) callback([]);
            });
        }
        function checkKo(callbackAfter = null, options = {}) {
            const preserveExistingEdits = !!options.preserveExistingEdits;
            const existingQtyDrafts = preserveExistingEdits ? collectExistingQtyDrafts() : {};
            const autofillDrafts = preserveExistingEdits ? collectAutofillDrafts() : null;
            const noKo = ($('#no_ko').val() || '').trim();
            if (!noKo) {
                koState = { exists: false, canAdd: false, canEditExistingItems: false, order: null };
                resetKoAutofillFields();
                removeExistingRows();
                clearKoBanner();
                refreshSummary();
                if (callbackAfter) callbackAfter();
                return;
            }
            $.get(URL_CEK_KO, { no_ko: noKo })
                .done(function (res) {
                    koState = {
                        exists: !!res.exists,
                        canAdd: !!res.can_add,
                        canEditExistingItems: !!res.can_edit_existing_items,
                        order: res.order || null
                    };

                    if (!koState.exists) {
                        resetKoAutofillFields();
                        removeExistingRows();
                        renderKoBanner(res.reusable ? 'info' : 'warning', res.message || 'KO tidak ditemukan. Transaksi baru akan dibuat.');
                    } else if (koState.canAdd) {
                        renderExistingOrderItems(koState.order?.items || []);
                        if (preserveExistingEdits) {
                            $('#product-table-body tr').each(function () {
                                if (!isExistingRow(this)) return;
                                const id = parseInt($(this).data('existing-id') || 0, 10);
                                const qtyDraft = existingQtyDrafts[id];
                                if (typeof qtyDraft === 'number' && qtyDraft >= 0) {
                                    $(this).find('.item-qty').val(qtyDraft);
                                }
                            });
                        }
                        $('#ko-existing-items').text('Item existing: ' + (koState.order.items || []).map(x => `${x.nama} x${x.qty}`).slice(0, 6).join(', '));
                        $('#customer_name').val(koState.order.pelanggan?.nama || '');
                        $('#phone').val(koState.order.pelanggan?.no_hp || '');
                        $('#address').val(koState.order.pelanggan?.alamat || '');
                        $('#tanggal_selesai').val(koState.order.tanggal_selesai || '');
                        if (fpTanggalSelesai && koState.order.tanggal_selesai) fpTanggalSelesai.setDate(koState.order.tanggal_selesai, false);
                        const bookingDateTime = koState.order.booking?.tanggal_booking || '';
                        if (bookingDateTime) {
                            const bookingDate = bookingDateTime.substring(0, 10);
                            const bookingTime = bookingDateTime.substring(11, 16);
                            $('#is_booking').prop('checked', true).trigger('change');
                            $('#booking_date').val(bookingDate);
                            $('#booking_time').val(bookingTime);
                            if (fpBookingDate) fpBookingDate.setDate(bookingDate, false);
                            if (fpBookingTime) fpBookingTime.setDate(bookingTime, false);
                        } else {
                            $('#is_booking').prop('checked', false).trigger('change');
                        }
                        // Set CS fields
                        ensureSelectOption($('#cs_user_id'), koState.order.cs || null);
                        ensureSelectOption($('#cs1_user_id'), koState.order.cs1 || null);
                        ensureSelectOption($('#cs2_user_id'), koState.order.cs2 || null);
                        // Set Fotografer
                        ensureSelectOption($('#fotografer_user_id'), koState.order.fotografer || null);
                        ensureSelectOption($('#spv_user_id'), koState.order.spv || null);
                        toggleKasirField(true, koState.order.kasir?.name || '');
                        koAutofilled = true;
                        if (koState.order.sales_mode_id) $('#sales_mode_id').val(String(koState.order.sales_mode_id));
                        if (preserveExistingEdits && autofillDrafts) {
                            if (autofillDrafts.customer_name !== '') $('#customer_name').val(autofillDrafts.customer_name);
                            if (autofillDrafts.phone !== '') $('#phone').val(autofillDrafts.phone);
                            if (autofillDrafts.address !== '') $('#address').val(autofillDrafts.address);
                            if (autofillDrafts.referral_code !== '') $('#referral_code').val(autofillDrafts.referral_code);
                            if (autofillDrafts.tanggal_selesai !== '') {
                                $('#tanggal_selesai').val(autofillDrafts.tanggal_selesai);
                                if (fpTanggalSelesai) fpTanggalSelesai.setDate(autofillDrafts.tanggal_selesai, false);
                            }
                            $('#is_booking').prop('checked', autofillDrafts.is_booking).trigger('change');
                            if (autofillDrafts.booking_date !== '') {
                                $('#booking_date').val(autofillDrafts.booking_date);
                                if (fpBookingDate) fpBookingDate.setDate(autofillDrafts.booking_date, false);
                            }
                            if (autofillDrafts.booking_time !== '') {
                                $('#booking_time').val(autofillDrafts.booking_time);
                                if (fpBookingTime) fpBookingTime.setDate(autofillDrafts.booking_time, false);
                            }
                            if (autofillDrafts.sales_mode_id !== '') $('#sales_mode_id').val(String(autofillDrafts.sales_mode_id));
                            if (autofillDrafts.cs_user_id !== '') ensureSelectOption($('#cs_user_id'), { id: autofillDrafts.cs_user_id });
                            if (autofillDrafts.cs1_user_id !== '') ensureSelectOption($('#cs1_user_id'), { id: autofillDrafts.cs1_user_id });
                            if (autofillDrafts.cs2_user_id !== '') ensureSelectOption($('#cs2_user_id'), { id: autofillDrafts.cs2_user_id });
                            if (autofillDrafts.fotografer_user_id !== '') ensureSelectOption($('#fotografer_user_id'), { id: autofillDrafts.fotografer_user_id });
                            if (autofillDrafts.spv_user_id !== '') ensureSelectOption($('#spv_user_id'), { id: autofillDrafts.spv_user_id });
                        }
                    } else {
                        removeExistingRows();
                        toggleKasirField(false, '');
                        renderKoBanner('danger', `KO tidak bisa diproses. Status: ${koState.order?.status_pembayaran || '-'}, sisa: ${formatRupiah(koState.order?.balance || 0)}.`);
                    }
                    refreshSummary();
                    if (callbackAfter) callbackAfter();
                })
                .fail(function (xhr) {
                    koState = { exists: false, canAdd: false, canEditExistingItems: false, order: null };
                    resetKoAutofillFields();
                    removeExistingRows();
                    // Jika 422 (validasi), tampilkan pesan validasi
                    if (xhr.status === 422) {
                        const errMsg = xhr.responseJSON?.errors?.no_ko?.[0] || 'Nomor KO tidak valid.';
                        renderKoBanner('danger', errMsg);
                    } else {
                        const serverMsg = xhr.responseJSON?.message || '';
                        renderKoBanner('danger', 'Gagal mengecek nomor KO.' + (serverMsg ? ' ' + serverMsg : ''));
                    }
                    if (callbackAfter) callbackAfter();
                });
        }

        let lampiranState = { path: null, nama: null };
        function cartNeedsLampiran() {
            return $('#product-table-body tr[data-wajib-lampiran="1"][data-existing="0"]').length > 0;
        }
        $(document).on('change', '#lampiran-file', function () {
            const file = this.files && this.files[0];
            const $st = $('#lampiran-status');
            lampiranState = { path: null, nama: null };
            if (!file) return;
            if (!/\.(pdf|docx?|xlsx?)$/i.test(file.name)) {
                this.value = '';
                $st.removeClass('text-muted text-success').addClass('text-danger').text('File harus berupa Word, PDF, atau Excel.');
                return;
            }
            const fd = new FormData();
            fd.append('file', file);
            $st.removeClass('text-danger text-success').addClass('text-muted').text('Mengunggah...');
            $.ajax({
                url: "{{ route('transaksi-penjualan.lampiran') }}",
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
                data: fd,
                processData: false,
                contentType: false
            }).done(function (res) {
                lampiranState = { path: res.path, nama: res.nama };
                $st.removeClass('text-muted text-danger').addClass('text-success').text('Terunggah: ' + res.nama);
            }).fail(function (xhr) {
                const msg = xhr.responseJSON?.errors?.file?.[0] || xhr.responseJSON?.message || 'Gagal mengunggah lampiran (butuh koneksi internet).';
                $('#lampiran-file').val('');
                $st.removeClass('text-muted text-success').addClass('text-danger').text(msg);
            });
        });

        function buildPayload(allowMinusStock = false) {
            const existingItems = [];
            $('#product-table-body tr').each(function () {
                if (!isExistingRow(this)) return;
                const id = parseInt($(this).data('existing-id') || 0, 10);
                const originalQty = parseFloat($(this).data('original-qty') || 0);
                const qty = parseFloat($(this).find('.item-qty').val()) || 0;
                if (!id || qty < 0) return;
                if (Math.abs(qty - originalQty) < 0.00001) return;
                existingItems.push({
                    id: id,
                    qty: qty
                });
            });

            const items = [];
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length) return;
                if (isExistingRow(this)) return;
                if ($(this).hasClass('paket-items-row')) return;
                const itemId = $(this).data('item-id');
                const itemType = $(this).data('item-type');
                const harga = parseCurrencyInput($(this).find('.item-harga').val());
                const qty = parseFloat($(this).find('.item-qty').val()) || 0;
                const diskon = getManualRowDiscount(this);
                if (!itemId || qty <= 0) return;

                let customItems = null;
                const customAttr = $(this).attr('data-custom-items');
                if (customAttr) {
                    try {
                        customItems = JSON.parse(customAttr);
                    } catch (e) {}
                }

                const itemCabangId = parseInt($(this).find('.item-cabang').val() || CABANG_DEFAULT_ID, 10);
                const itemCatatan = ($(this).find('.item-catatan').val() || '').trim() || null;

                if (itemType === 'PAKET') {
                    items.push({
                        jenis_item: 'PAKET',
                        paket_id: itemId,
                        qty,
                        harga,
                        diskon,
                        cabang_id: itemCabangId,
                        catatan: itemCatatan,
                        custom_paket_items: customItems
                    });
                } else {
                    items.push({
                        jenis_item: 'PRODUK',
                        produk_id: itemId,
                        qty,
                        harga,
                        diskon,
                        cabang_id: itemCabangId,
                        catatan: itemCatatan
                    });
                }
            });

            const totalPayments = getTotalPaymentAmount();
            const projection = getKoPaymentProjection();
            const totalTambahan = Math.max(projection.totalTambahan || 0, 0);
            const hasItem = items.length > 0;
            let tipeBayar = 'DP';
            if (koState.canAdd) {
                if (hasItem || (Array.isArray(existingItems) && existingItems.length > 0)) {
                    tipeBayar = 'ADDON';
                } else {
                    const totalTagihan = Math.max(parseFloat(projection.totalTagihan || 0), 0);
                    tipeBayar = totalPayments >= totalTagihan ? 'FINAL' : 'DP';
                }
            } else if (totalPayments >= totalTambahan && totalTambahan > 0) {
                tipeBayar = 'FINAL';
            }

            let hasOverride = false;
            $('#product-table-body tr').each(function () {
                if ($(this).find('td[colspan]').length || isExistingRow(this) || $(this).hasClass('paket-items-row')) return;
                const orig = parseFloat($(this).attr('data-original-price') || 0);
                const cur = parseCurrencyInput($(this).find('.item-harga').val());
                if (Math.abs(cur - orig) > 0.0001) {
                    hasOverride = true;
                }
            });

            return {
                client_request_id: activeClientRequestId || generateClientRequestId(),
                cabang_id: CABANG_DEFAULT_ID,
                sales_mode_id: $('#sales_mode_id').val(),
                tanggal: $('#transaction_date').val(),
                no_ko: ($('#no_ko').val() || '').trim(),
                lampiran_path: cartNeedsLampiran() ? lampiranState.path : null,
                lampiran_nama: cartNeedsLampiran() ? lampiranState.nama : null,
                customer_name: $('#customer_name').val(),
                phone: sanitizePhoneInput($('#phone').val()),
                address: $('#address').val(),
                referral_code: ($('#referral_code').val() || '').trim().toUpperCase(),
                order_note: $('#order_note').val(),
                tanggal_selesai: $('#tanggal_selesai').val() || null,
                cs_user_id: null,
                cs1_user_id: $('#cs1_user_id').val() || null,
                cs2_user_id: $('#cs2_user_id').val() || null,
                fotografer_user_id: $('#fotografer_user_id').val() || null,
                spv_user_id: $('#spv_user_id').val() || null,
                is_booking: $('#is_booking').is(':checked') ? 1 : 0,
                booking_date: $('#is_booking').is(':checked') ? $('#booking_date').val() : null,
                booking_time: $('#is_booking').is(':checked') ? $('#booking_time').val() : null,
                promo_kode: selectedPromo?.kode || null,
                promo_sumber: selectedPromo?.sumber || null,
                promo_diskon: getPromoDiscount(getPromoBasisTotal()),
                allow_minus_stock: allowMinusStock ? 1 : 0,
                has_price_override: hasOverride ? 1 : 0,
                authorizer_user_id: priceOverrideAuthorizerId || null,
                items: items,
                existing_items: existingItems.length > 0 ? existingItems : null,
                remove_otp: null,
                remove_reason: null,
                payments: totalPayments > 0 ? pendingPayments.map(function (row) {
                    return {
                        metode_pembayaran_id: row.metode_pembayaran_id,
                        nominal: row.nominal,
                        tipe: tipeBayar
                    };
                }) : []
            };
        }

        function hasRemoveExistingItems(payload) {
            if (!Array.isArray(payload?.existing_items)) return false;
            return payload.existing_items.some(function (row) {
                return parseFloat(row?.qty || 0) <= 0;
            });
        }
        function shouldRequireRemoveOtp(payload, projection) {
            if (!(koState.exists && koState.canAdd && hasRemoveExistingItems(payload))) {
                return false;
            }

            // OTP hanya diperlukan jika order sudah LUNAS (PAID)
            // Untuk order DRAFT atau PARTIALLY_PAID, tidak perlu OTP
            const orderStatus = koState.order?.status_pembayaran;
            return orderStatus === 'PAID';
        }

        async function promptRemoveAuthorization() {
            const paymentModalEl = document.getElementById('paymentModal');
            const modalResult = await Swal.fire({
                title: 'OTP Remove Item',
                target: paymentModalEl || document.body,
                backdrop: false,
                html: `
                    <input id="remove-auth-otp" class="swal2-input" placeholder="Masukkan OTP Remove" autocomplete="off">
                    <textarea id="remove-auth-reason" class="swal2-textarea" placeholder="Alasan remove item/paket" rows="3"></textarea>
                `,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Lanjutkan',
                cancelButtonText: 'Batal',
                focusConfirm: false,
                didOpen: () => {
                    const otpEl = document.getElementById('remove-auth-otp');
                    if (otpEl) {
                        otpEl.focus();
                    }
                },
                preConfirm: () => {
                    const otp = ($('#remove-auth-otp').val() || '').trim();
                    const reason = ($('#remove-auth-reason').val() || '').trim();
                    if (!otp || !reason) {
                        Swal.showValidationMessage('OTP remove dan alasan wajib diisi.');
                        return false;
                    }
                    return { otp, reason };
                }
            });

            if (!modalResult.isConfirmed) {
                return null;
            }

            return modalResult.value || null;
        }

        function promptPriceOverrideModal(items) {
            return new Promise((resolve) => {
                const $tableBody = $('#override-price-items-table tbody').empty();
                items.forEach(it => {
                    $tableBody.append(`
                        <tr>
                            <td>${it.nama}</td>
                            <td class="text-end">${formatRupiah(it.original_price)}</td>
                            <td class="text-end fw-bold text-primary">${formatRupiah(it.current_price)}</td>
                        </tr>
                    `);
                });

                $('#auth_override_username').val('');
                $('#auth_override_password').val('');
                $('#auth_override_error').addClass('d-none').text('');

                const modal = new bootstrap.Modal(document.getElementById('modalPriceOverrideAuth'));
                modal.show();

                $('#btn-submit-price-override').off('click').on('click', function () {
                    const username = $('#auth_override_username').val().trim();
                    const password = $('#auth_override_password').val();
                    if (!username || !password) {
                        $('#auth_override_error').removeClass('d-none').text('Username dan password wajib diisi.');
                        return;
                    }

                    const $btn = $(this);
                    $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Memverifikasi...');
                    $('#auth_override_error').addClass('d-none').text('');

                    $.ajax({
                        url: URL_AUTHORIZE_PRICE_OVERRIDE,
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
                        data: { username: username, password: password },
                        success: function (res) {
                            $btn.prop('disabled', false).html('<i class="bi bi-check2-circle me-1"></i> Setujui & Lanjutkan');
                            if (res.success) {
                                priceOverrideAuthorizerId = res.authorizer_user_id;
                                modal.hide();
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Otorisasi Berhasil',
                                    text: res.message,
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                                resolve(true);
                            } else {
                                $('#auth_override_error').removeClass('d-none').text(res.message || 'Otorisasi gagal.');
                            }
                        },
                        error: function (xhr) {
                            $btn.prop('disabled', false).html('<i class="bi bi-check2-circle me-1"></i> Setujui & Lanjutkan');
                            let msg = xhr.responseJSON?.message || '';
                            if (!msg) {
                                if (xhr.status === 403) {
                                    msg = 'Akses ditolak. Anda atau otorisator tidak memiliki izin untuk tindakan ini.';
                                } else if (xhr.status === 419) {
                                    msg = 'Sesi telah kedaluwarsa (CSRF token expired). Silakan refresh halaman.';
                                } else if (xhr.status === 500) {
                                    msg = 'Terjadi kesalahan pada server (500). Silakan periksa log server.';
                                } else {
                                    msg = 'Gagal memverifikasi otorisasi (Status: ' + (xhr.status || 'Network Error') + ').';
                                }
                            }
                            $('#auth_override_error').removeClass('d-none').text(msg);
                        }
                    });
                });

                $('#modalPriceOverrideAuth').off('hidden.bs.modal').on('hidden.bs.modal', function () {
                    if (!priceOverrideAuthorizerId) {
                        resolve(false);
                    }
                });
            });
        }

        async function submitData(allowMinusStock = false) {
            if (submitInFlight) {
                return;
            }

            activeClientRequestId = activeClientRequestId || generateClientRequestId();
            const payload = buildPayload(allowMinusStock);
            const projection = getKoPaymentProjection();
            const totalPayments = getTotalPaymentAmount();
            const totalItemBaru = Math.max(projection.calc.netItem - projection.promoDisc, 0);
            const hasItem = payload.items.length > 0;
            if (!payload.sales_mode_id) {
                Swal.fire('Validasi', 'Pilih sales mode dulu.', 'warning');
                return;
            }
            if (!payload.customer_name || !payload.phone) {
                Swal.fire('Validasi', 'Nama customer dan No HP wajib diisi.', 'warning');
                return;
            }
            if (!/^\d+$/.test(payload.phone)) {
                Swal.fire('Validasi', 'No HP hanya boleh berisi angka.', 'warning');
                return;
            }
            const hasExistingItemChanges = Array.isArray(payload.existing_items) && payload.existing_items.length > 0;
            // Voucher KO existing dihitung ulang oleh server dari item yang sudah tersimpan,
            // jadi promo_diskon di client bisa nol ketika tidak ada item baru di form.
            const hasApplicablePromo = payload.promo_sumber === 'VOUCHER' && Boolean(payload.promo_kode);
            const allowExistingKoNoNewItems = koState.exists && koState.canAdd && ((payload.payments?.length || 0) > 0 || hasExistingItemChanges || hasApplicablePromo);
            if (!payload.items.length && !allowExistingKoNoNewItems) {
                Swal.fire('Validasi', 'Tambahkan minimal satu item, atau untuk KO existing ubah/remove qty item existing / isi pembayaran pelunasan.', 'warning');
                return;
            }
            if (cartNeedsLampiran() && !payload.lampiran_path) {
                Swal.fire('Validasi', 'Produk yang dipilih wajib melampirkan file Word/PDF/Excel. Upload di jendela pembayaran.', 'warning');
                return;
            }
            const isExistingKoAppend = koState.exists && koState.canAdd;
            if (hasItem && !payload.is_booking && !isExistingKoAppend && totalPayments < (totalItemBaru * 0.5)) {
                Swal.fire('Validasi', 'Harus bayar minimal 50% dari nilai penjualan.', 'warning');
                return;
            }
            const pakaiVoucher = !!(selectedPromo && selectedPromo.sumber === 'VOUCHER');
            if (hasItem && payload.is_booking && !pakaiVoucher && totalPayments < 50000) {
                Swal.fire('Validasi', 'Untuk booking, DP minimal Rp 50.000.', 'warning');
                return;
            }
            if (payload.is_booking && !payload.booking_date) {
                Swal.fire('Validasi', 'Tanggal booking wajib diisi.', 'warning');
                return;
            }
            if (payload.is_booking && !payload.booking_time) {
                Swal.fire('Validasi', 'Jam booking wajib diisi.', 'warning');
                return;
            }
            if (totalPayments > 0 && payload.payments.some(p => !p.metode_pembayaran_id)) {
                Swal.fire('Validasi', 'Metode pembayaran harus dipilih untuk setiap pembayaran.', 'warning');
                return;
            }
            const maxPayNow = Math.max(projection.totalTagihan, 0);
            if (totalPayments > (maxPayNow + 0.00001)) {
                Swal.fire('Validasi', `Nominal bayar melebihi tagihan. Maksimal saat ini ${formatRupiah(maxPayNow)}.`, 'warning');
                return;
            }

            // Pengecekan Otorisasi Perubahan Harga
            const overriddenItems = [];
            $('#product-table-body tr').each(function () {
                if (isExistingRow(this) || $(this).find('td[colspan]').length || $(this).hasClass('paket-items-row')) return;
                const $r = $(this);
                const originalPrice = parseFloat($r.attr('data-original-price') || 0);
                const currentPrice = parseCurrencyInput($r.find('.item-harga').val());
                if (Math.abs(currentPrice - originalPrice) > 0.0001) {
                    overriddenItems.push({
                        nama: $r.find('.fw-semibold').text(),
                        original_price: originalPrice,
                        current_price: currentPrice
                    });
                }
            });

            if (overriddenItems.length > 0 && !CAN_OVERRIDE_PRICE && !priceOverrideAuthorizerId) {
                const authSuccess = await promptPriceOverrideModal(overriddenItems);
                if (!authSuccess) {
                    return;
                }
                payload.has_price_override = 1;
                payload.authorizer_user_id = priceOverrideAuthorizerId;
            }

            // Warning: jika remove item menyebabkan tagihan lebih kecil dari pembayaran yang sudah masuk
            if (hasRemoveExistingItems(payload) && koState.canAdd) {
                const paidTotal = Math.max(parseFloat(koState.order?.paid_total || 0), 0);
                const newBalance = Math.max(projection.totalTagihan - paidTotal, 0);
                if (paidTotal > projection.totalTagihan) {
                    const selisih = paidTotal - projection.totalTagihan;
                    await Swal.fire({
                        title: 'Perhatian',
                        html: `Pengurangan item menyebabkan tagihan menjadi lebih kecil dari pembayaran yang sudah masuk.<br><br>Pembayaran sudah masuk: <b>${formatRupiah(paidTotal)}</b><br>Tagihan baru: <b>${formatRupiah(projection.totalTagihan)}</b><br>Selisih kelebihan bayar: <b>${formatRupiah(selisih)}</b><br><br>Sisa tagihan setelah penyesuaian: <b>${formatRupiah(newBalance)}</b>`,
                        icon: 'info',
                        confirmButtonText: 'Mengerti, Lanjutkan'
                    });
                }
            }

            const needRemoveAuthorization = shouldRequireRemoveOtp(payload, projection);
            if (needRemoveAuthorization) {
                const authPayload = await promptRemoveAuthorization();
                if (!authPayload) {
                    return;
                }
                payload.remove_otp = authPayload.otp;
                payload.remove_reason = authPayload.reason;
            }

            setSubmitState(true);
            const ajaxFn = (window.PosOfflineSync && typeof window.PosOfflineSync.offlineAjax === 'function')
                ? window.PosOfflineSync.offlineAjax
                : $.ajax;

            ajaxFn({
                url: URL_SIMPAN,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
                data: payload,
                offlineType: 'pos_sale',
                offlineLabel: 'Penjualan POS (' + (payload.customer_name || 'Umum') + ')'
            }).done(function (res) {
                if (res && res._offline) {
                    $('#paymentModal').modal('hide');
                    setSubmitState(false);
                    Swal.fire({
                        title: 'Tersimpan Offline (Lokal)',
                        html: `
                            <div class="text-center">
                                <div class="mb-3 text-warning">
                                    <i class="bi bi-cloud-arrow-down-fill" style="font-size: 3.5rem;"></i>
                                </div>
                                <h6 class="fw-bold mb-2">Internet Sedang Terputus / Gangguan</h6>
                                <p class="text-muted small mb-2">Transaksi berhasil disimpan ke <b>penyimpanan lokal browser (IndexedDB)</b> dan diberi nomor antrian sinkronisasi.</p>
                                <div class="alert alert-warning py-2 small mb-0 text-start">
                                    <i class="bi bi-info-circle-fill me-1"></i> Transaksi akan otomatis terkirim dan tersinkronisasi ke database pusat begitu internet kembali online.
                                </div>
                            </div>
                        `,
                        icon: 'warning',
                        confirmButtonText: '<i class="bi bi-check-lg me-1"></i> OK, Lanjut Transaksi Berikutnya'
                    }).then(() => {
                        window.location.reload();
                    });
                    return;
                }

                const orderId = res?.data?.id;
                if (orderId) {
                    window.open(`${URL_STRUK_BASE}/${orderId}`, '_blank');
                }
                Swal.fire('Berhasil', res.message || 'Transaksi tersimpan.', 'success').then(() => window.location.reload());
            }).fail(function (xhr) {
                setSubmitState(false);
                if ((xhr?.status || 0) > 0) {
                    activeClientRequestId = null;
                }
                const res = xhr.responseJSON;
                if (res && res.status === 'INSUFFICIENT_STOCK' && Array.isArray(res.insufficient_items)) {
                    let itemsHtml = `
                        <div class="table-responsive text-start my-2" style="max-height: 220px; overflow-y: auto;">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="table-danger small">
                                    <tr>
                                        <th>Produk</th>
                                        <th class="text-center">Stok Ada</th>
                                        <th class="text-center">Diminta</th>
                                        <th class="text-center">Kurang</th>
                                    </tr>
                                </thead>
                                <tbody>
                    `;
                    res.insufficient_items.forEach(function (it) {
                        itemsHtml += `
                            <tr class="small">
                                <td><b>${it.nama}</b> ${it.kode ? `<small class="text-muted">(${it.kode})</small>` : ''}</td>
                                <td class="text-center text-danger fw-bold">${it.stok_tersedia}</td>
                                <td class="text-center">${it.qty_diminta}</td>
                                <td class="text-center text-danger fw-bold">-${it.defisit}</td>
                            </tr>
                        `;
                    });
                    itemsHtml += `
                                </tbody>
                            </table>
                        </div>
                        <p class="mb-1 fw-bold mt-2">Stok barang di atas tidak mencukupi / kosong.</p>
                        <p class="small text-muted mb-0">Apakah Anda ingin tetap melanjutkan transaksi ini? (Stok akan tetap dipotong hingga minus)</p>
                    `;

                    Swal.fire({
                        title: 'Stok Tidak Mencukupi',
                        html: itemsHtml,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#6c757d',
                        confirmButtonText: '<i class="bi bi-check-lg me-1"></i> Ya, Lanjutkan Transaksi (Minus)',
                        cancelButtonText: 'Batal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            submitData(true);
                        }
                    });
                    return;
                }

                const e = xhr.responseJSON?.errors;
                if (e) {
                    const k = Object.keys(e)[0];
                    if (e.promo_kode || e.promo_sumber) {
                        selectedPromo = null;
                        normalizeRowDiscountFromPromo();
                        renderPromoTable(cachedPromosi);
                        refreshSummary();
                        fetchPromosi();
                    }
                    Swal.fire('Gagal', e[k][0], 'error');
                    return;
                }
                Swal.fire('Gagal', xhr.responseJSON?.message || 'Terjadi kesalahan.', 'error');
            });
        }

        $(function () {
            function initUserRoleSelect2() {
                // Initialize Sales Mode, CS 1, CS 2, Fotografer, and SPV single-selects
                const singleSelectors = ['#sales_mode_id', '#cs1_user_id', '#cs2_user_id', '#fotografer_user_id', '#spv_user_id'];
                singleSelectors.forEach(function (selector) {
                    const $select = $(selector);
                    if (!$select.length || typeof $.fn.select2 !== 'function') {
                        return;
                    }
                    if ($select.hasClass('select2-hidden-accessible')) {
                        $select.select2('destroy');
                    }
                    $select.select2({
                        theme: 'bootstrap4',
                        width: '100%',
                        placeholder: $select.data('placeholder') || 'Pilih user',
                        allowClear: true
                    });
                });
            }

            function initPaymentMethodSelect2() {
                const $modal = $('#paymentModal');
                const $select = $('#payment-modal-method');
                if (!$select.length || typeof $.fn.select2 !== 'function') {
                    return;
                }
                if ($select.hasClass('select2-hidden-accessible')) {
                    $select.select2('destroy');
                }
                $select.select2({
                    theme: 'bootstrap4',
                    width: '100%',
                    dropdownParent: $modal,
                    placeholder: 'Cari metode pembayaran',
                    allowClear: true
                });
            }

            if (typeof flatpickr === 'function') {
                fpTrxDate = flatpickr('#transaction_date', {
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    altInputClass: 'form-control bg-white',
                    defaultDate: '{{ now()->format('Y-m-d') }}',
                    @if(!($canTransaksiBackdate ?? false))
                    minDate: 'today',
                    maxDate: 'today',
                    @endif
                    onChange: function (selectedDates, dateStr) {
                        $('#transaction_date').val(dateStr).trigger('change');
                    }
                });

                fpTanggalSelesai = flatpickr('#tanggal_selesai', {
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    altInputClass: 'form-control bg-white',
                });

                fpBookingDate = flatpickr('#booking_date', {
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    altInputClass: 'form-control bg-white',
                });

                fpBookingTime = flatpickr('#booking_time', {
                    enableTime: true,
                    noCalendar: true,
                    dateFormat: 'H:i',
                    time_24hr: true,
                    defaultDate: '{{ now()->format('H:i') }}',
                });
            }

            if (!CAN_TRANSAKSI_BACKDATE) {
                const today = '{{ now()->format('Y-m-d') }}';
                $('#transaction_date').val(today);
                if (fpTrxDate) fpTrxDate.setDate(today, false);
            }

            if (STALE_SHIFT_DATE) {
                $('#pay-btn').prop('disabled', true);
            }

            if (!$('#booking_time').val()) {
                $('#booking_time').val('{{ now()->format('H:i') }}');
                if (fpBookingTime) fpBookingTime.setDate('{{ now()->format('H:i') }}', false);
            }

            $('#is_booking').on('change', function () {
                $('#booking-date-wrap').toggleClass('d-none', !this.checked);
                $('#booking-time-wrap').toggleClass('d-none', !this.checked);
            });

            $('#btn-check-ko').on('click', () => checkKo());
            $('#no_ko').on('blur', () => checkKo());

            $('#product-search').on('input', function () {
                const q = $(this).val().trim();
                if (q.length < 2) { $('#search-results-dropdown').hide(); return; }
                if (!$('#sales_mode_id').val()) {
                    $('#search-results-dropdown').hide();
                    Swal.fire('Pilih Sales Mode', 'Silakan pilih sales mode dulu sebelum mencari item.', 'warning');
                    return;
                }
                if (searchTimer) {
                    clearTimeout(searchTimer);
                }

                const salesModeId = $('#sales_mode_id').val() || 0;
                const cacheKey = `${CABANG_DEFAULT_ID}|${salesModeId}|${q.toLowerCase()}`;
                if (searchCache.has(cacheKey)) {
                    searchResultsData = searchCache.get(cacheKey) || [];
                    renderSearchResults(searchResultsData);
                    $('#search-results-dropdown').show();
                    return;
                }

                searchTimer = setTimeout(function () {
                    if (searchRequest && searchRequest.readyState !== 4) {
                        searchRequest.abort();
                    }
                    searchRequest = $.get(URL_CARI_PRODUK, { q, cabang_id: CABANG_DEFAULT_ID, sales_mode_id: salesModeId })
                        .done(function (res) {
                            searchResultsData = res || [];
                            searchCache.set(cacheKey, searchResultsData);
                            renderSearchResults(searchResultsData);
                            $('#search-results-dropdown').show();
                        })
                        .fail(function (xhr) {
                            if (xhr?.statusText === 'abort') return;
                            searchResultsData = [];
                            $('#search-results').html('<div class="list-group-item text-danger">Gagal memuat data item</div>');
                            $('#search-results-dropdown').show();
                        });
                }, 250);
            });

            function highlightSearchResult(index) {
                const items = $('#search-results .search-result-item');
                items.removeClass('active bg-primary text-white');
                items.find('.text-muted').removeClass('text-white-50');
                if (index >= 0 && index < items.length) {
                    searchActiveIndex = index;
                    const activeItem = items.eq(index);
                    activeItem.addClass('active bg-primary text-white');
                    activeItem.find('.text-muted').addClass('text-white-50');
                    const container = $('#search-results-dropdown');
                    const itemOffset = activeItem.position().top;
                    container.scrollTop(container.scrollTop() + itemOffset);
                } else {
                    searchActiveIndex = -1;
                }
            }

            $('#product-search').on('keydown', function (e) {
                const isDropdownVisible = $('#search-results-dropdown').is(':visible');
                const items = $('#search-results .search-result-item');

                if (e.key === 'ArrowDown') {
                    if (isDropdownVisible && items.length > 0) {
                        e.preventDefault();
                        const nextIdx = searchActiveIndex + 1 < items.length ? searchActiveIndex + 1 : 0;
                        highlightSearchResult(nextIdx);
                    }
                } else if (e.key === 'ArrowUp') {
                    if (isDropdownVisible && items.length > 0) {
                        e.preventDefault();
                        const prevIdx = searchActiveIndex - 1 >= 0 ? searchActiveIndex - 1 : items.length - 1;
                        highlightSearchResult(prevIdx);
                    }
                } else if (e.key === 'Enter') {
                    if (isDropdownVisible && items.length > 0) {
                        e.preventDefault();
                        const targetIdx = searchActiveIndex >= 0 ? searchActiveIndex : 0;
                        items.eq(targetIdx).trigger('click');
                        searchActiveIndex = -1;
                    }
                }
            });

            $(document).on('click', '.search-result-item', function () {
                const id = $(this).data('id');
                const item = searchResultsData.find(x => x.id == id);
                if (item) addProduct(item);
                $('#product-search').val('');
                $('#search-results-dropdown').hide();
                searchActiveIndex = -1;
                fetchPromosi();
            });
            $('#add-product-btn').on('click', function () {
                if (!$('#sales_mode_id').val()) {
                    Swal.fire('Pilih Sales Mode', 'Silakan pilih sales mode dulu sebelum menambah item.', 'warning');
                    return;
                }
                if (searchResultsData.length) {
                    addProduct(searchResultsData[0]);
                    fetchPromosi();
                }
            });
            $(document).on('click', function (e) {
                if (!$(e.target).closest('#product-search, #search-results-dropdown, #add-product-btn').length) {
                    $('#search-results-dropdown').hide();
                    searchActiveIndex = -1;
                }
            });
            $(document).on('input', '.item-harga, .item-qty, .item-diskon', function () {
                if ($(this).hasClass('item-qty')) {
                    const tr = $(this).closest('tr');
                    const minQty = isExistingRow(tr) ? 0 : 1;
                    this.value = sanitizeIntegerInput(this.value, minQty);
                } else if ($(this).hasClass('item-harga') || $(this).hasClass('item-diskon')) {
                    if (!$(this).hasClass('item-diskon') || $(this).closest('tr').find('.item-diskon-type').val() !== 'PERSEN') formatRupiahLive(this);
                }

                if ($(this).hasClass('item-harga')) {
                    const tr = $(this).closest('tr');
                    if (!isExistingRow(tr)) {
                        const originalPrice = parseFloat(tr.attr('data-original-price') || 0);
                        const currentPrice = parseCurrencyInput($(this).val());
                        const hasOverride = Math.abs(currentPrice - originalPrice) > 0.0001;
                        tr.find('.badge-override-price').toggleClass('d-none', !hasOverride);
                        priceOverrideAuthorizerId = null;
                    }
                }

                // Recalculate subtotal for the row actively
                const tr = $(this).closest('tr');
                if (tr.length) {
                    updateRowSubtotal(tr);
                }

                refreshSummary();
                fetchPromosi();
            });
            $(document).on('change', '.item-diskon-type', function () {
                const row = $(this).closest('tr');
                const input = row.find('.item-diskon');
                const value = parseCurrencyInput(input.val());
                input.val($(this).val() === 'PERSEN' ? String(value) : formatCurrencyInput(value));
                updateRowSubtotal(row);
                refreshSummary();
                fetchPromosi();
            });
            $('#phone').on('input', function () {
                this.value = sanitizePhoneInput(this.value);
            });
            $(document).on('focus', '.item-harga, .item-diskon, #payment-modal-amount', function () {
                const el = this;
                setTimeout(function () {
                    if (el.select && typeof el.select === 'function') {
                        el.select();
                    }
                }, 50);
            });
            $(document).on('mouseup', '.item-harga, .item-diskon, #payment-modal-amount', function (e) {
                if ($(this).is(':focus') && !$(this).data('selected-on-focus')) {
                    $(this).data('selected-on-focus', true);
                    this.select();
                    e.preventDefault();
                }
            });
            $(document).on('blur', '.item-qty', function () {
                const tr = $(this).closest('tr');
                if (tr.data('existing') === 1) {
                    // Existing booking item can be set to zero to mark as removed.
                    if (parseInt(this.value) < 0 || isNaN(parseInt(this.value))) {
                        this.value = 0;
                        $(this).trigger('input');
                    }
                }
            });
            $(document).on('click', '.btn-remove-existing-item', function () {
                const tr = $(this).closest('tr');
                tr.find('.item-qty').val('0').trigger('input');
            });
            $(document).on('blur', '.item-harga, .item-diskon, #payment-modal-amount', function () {
                $(this).removeData('selected-on-focus');
                applyCurrencyFormat(this);
                refreshSummary();
            });
            $('#payment-modal-amount').on('input', function () {
                formatPaymentCurrencyLive(this);
                refreshPaymentModalMeta();
            });
            $('#payment-modal-amount').on('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    $('#btn-add-payment').trigger('click');
                }
            });
            $('#payment-modal-method').on('change', function () {
                refreshPaymentModalMeta();
            });
            $('#btn-fill-billing').on('click', function () {
                const remaining = getRemainingBillAmount();
                if (remaining <= 0) {
                    refreshPaymentModalMeta();
                    return;
                }
                $('#payment-modal-amount').val(formatCurrencyInput(remaining));
                refreshPaymentModalMeta();
            });
            // Toggle Paket Collapse
            $(document).on('click', '.btn-toggle-paket', function () {
                const targetId = $(this).data('target');
                const $collapseRow = $(targetId);
                $collapseRow.toggleClass('d-none');
                const isVisible = !$collapseRow.hasClass('d-none');
                $(this).find('i.bi-chevron-down, i.bi-chevron-up')
                    .toggleClass('bi-chevron-down', !isVisible)
                    .toggleClass('bi-chevron-up', isVisible);
            });

            // Subitem Qty Change
            $(document).on('change input', '.subitem-qty', function () {
                const parentId = $(this).data('parent');
                const subIdx = parseInt($(this).data('sub-index'), 10);
                const newQty = parseFloat($(this).val()) || 0;
                const $parent = $('#' + parentId);
                let customItems = JSON.parse($parent.attr('data-custom-items') || '[]');
                if (customItems[subIdx]) {
                    customItems[subIdx].qty = newQty;
                    $parent.attr('data-custom-items', JSON.stringify(customItems));
                    $parent.find('.badge-customized').removeClass('d-none');
                }
            });

            // Remove Subitem from Package
            $(document).on('click', '.btn-remove-subitem', function () {
                const parentId = $(this).data('parent');
                const subIdx = parseInt($(this).data('sub-index'), 10);
                const $parent = $('#' + parentId);
                let customItems = JSON.parse($parent.attr('data-custom-items') || '[]');
                customItems.splice(subIdx, 1);
                $parent.attr('data-custom-items', JSON.stringify(customItems));
                $parent.find('.paket-count').text(customItems.length);
                $parent.find('.badge-customized').removeClass('d-none');
                const $tbody = $('#collapse-' + parentId).find('.subitem-table tbody');
                $tbody.html(renderSubitemRows(customItems, parentId));
            });

            $(document).on('input', '.subitem-search-input', function () {
                const $input = $(this);
                const $wrap = $input.closest('.subitem-search-wrap');
                const $dropdown = $wrap.find('.subitem-search-dropdown');
                const q = $input.val().trim();
                clearTimeout($input.data('timer'));
                const previousRequest = $input.data('request');
                if (previousRequest && previousRequest.readyState !== 4) previousRequest.abort();
                if (q.length < 2) {
                    $dropdown.addClass('d-none').empty();
                    return;
                }
                if (!$('#sales_mode_id').val()) {
                    $dropdown.removeClass('d-none').html('<div class="list-group-item small text-muted">Pilih sales mode terlebih dahulu.</div>');
                    return;
                }
                $dropdown.removeClass('d-none').html('<div class="list-group-item small text-muted">Mencari produk...</div>');
                const timer = setTimeout(function () {
                    const request = $.get(URL_CARI_PRODUK, {
                        q,
                        cabang_id: CABANG_DEFAULT_ID,
                        sales_mode_id: $('#sales_mode_id').val()
                    }).done(function (results) {
                        if ($input.val().trim() !== q) return;
                        const products = (results || []).filter(item => item.tipe === 'PRODUK');
                        $wrap.data('products', products);
                        if (!products.length) {
                            $dropdown.html('<div class="list-group-item small text-muted">Produk tidak ditemukan.</div>');
                            return;
                        }
                        $dropdown.html(products.map((product, index) => `
                            <button type="button" class="list-group-item list-group-item-action subitem-search-result" data-index="${index}">
                                <span class="fw-semibold">${product.nama}</span>
                                <small class="text-muted d-block">${product.kode || '-'} · ${formatRupiah(product.harga_default)}</small>
                            </button>
                        `).join(''));
                    }).fail(function (xhr) {
                        if (xhr.statusText !== 'abort') $dropdown.html('<div class="list-group-item small text-danger">Gagal mencari produk.</div>');
                    });
                    $input.data('request', request);
                }, 250);
                $input.data('timer', timer);
            });

            $(document).on('click', '.subitem-search-result', function () {
                const $wrap = $(this).closest('.subitem-search-wrap');
                const product = ($wrap.data('products') || [])[parseInt($(this).data('index'), 10)];
                const parentId = String($wrap.find('.subitem-search-input').data('parent') || '');
                const $parent = $('#' + parentId);
                if (!product || !$parent.length) return;
                const customItems = JSON.parse($parent.attr('data-custom-items') || '[]');
                const productId = parseInt(product.id, 10);
                const existing = customItems.find(item => parseInt(item.produk_id, 10) === productId);
                if (existing) existing.qty += 1;
                else customItems.push({ produk_id: productId, nama: product.nama, kode: product.kode || '', qty: 1 });
                $parent.attr('data-custom-items', JSON.stringify(customItems));
                $parent.find('.paket-count').text(customItems.length);
                $parent.find('.badge-customized').removeClass('d-none');
                $('#collapse-' + parentId).find('.subitem-table tbody').html(renderSubitemRows(customItems, parentId));
                $wrap.find('.subitem-search-input').val('').trigger('focus');
                $wrap.find('.subitem-search-dropdown').addClass('d-none').empty();
            });

            $(document).on('click', '.remove-item', function () {
                const $row = $(this).closest('tr');
                const rowId = $row.attr('id');
                if (rowId) {
                    $('#collapse-' + rowId).remove();
                }
                $row.remove();
                resetTableIfEmpty();
                refreshSummary();
                fetchPromosi();
            });
            $('#btn-promo-modal').on('click', function () {
                fetchPromosi(function () {
                    const modal = new bootstrap.Modal(document.getElementById('promoModal'));
                    modal.show();
                });
            });
            $(document).on('click', '.btn-apply-promo', function () {
                const idx = parseInt($(this).data('idx'));
                const promo = cachedPromosi[idx] || null;
                if (!promo) {
                    selectedPromo = null;
                    normalizeRowDiscountFromPromo();
                    renderPromoTable(cachedPromosi);
                    refreshSummary();
                    Swal.fire('Promo tidak valid', 'Promo tidak ditemukan.', 'warning');
                    return;
                }

                if (selectedPromo && String(selectedPromo.kode || '') === String(promo.kode || '')) {
                    selectedPromo = null;
                    normalizeRowDiscountFromPromo();
                    renderPromoTable(cachedPromosi);
                    refreshSummary();
                    Swal.fire('Promo Dibatalkan', 'Promo berhasil dilepas dari transaksi.', 'info');
                    return;
                }

                if (promo.layak === false) {
                    Swal.fire('Voucher tidak bisa dipakai', `${promo.kode} — ${promo.alasan || 'tidak memenuhi syarat'}.`, 'warning');
                    return;
                }

                selectedPromo = promo;
                applyPromoDiscountToRows();
                renderPromoTable(cachedPromosi);
                refreshSummary();
                Swal.fire('Promo Diterapkan', `${promo.kode} - ${promo.nama}`, 'success');
            });
            $('#btn-apply-voucher-code').on('click', function () {
                const code = ($('#voucher-code-input').val() || '').trim().toUpperCase();
                if (!code) {
                    Swal.fire('Kode kosong', 'Masukkan kode voucher.', 'warning');
                    return;
                }
                const found = cachedPromosi.find(x => (x.kode || '').toUpperCase() === code);
                if (!found) {
                    Swal.fire('Voucher tidak ditemukan', 'Kode voucher tidak tersedia di modul Promosi atau tidak aktif.', 'error');
                    return;
                }
                if (found.layak === false) {
                    Swal.fire('Voucher tidak bisa dipakai', `${found.kode} — ${found.alasan || 'tidak memenuhi syarat'}.`, 'warning');
                    return;
                }
                selectedPromo = found;
                applyPromoDiscountToRows();
                renderPromoTable(cachedPromosi);
                refreshSummary();
                Swal.fire('Voucher Diterapkan', `${found.kode} - ${found.nama}`, 'success');
            });
            $('#btn-remove-promo').on('click', function () {
                selectedPromo = null;
                normalizeRowDiscountFromPromo();
                renderPromoTable(cachedPromosi);
                refreshSummary();
                Swal.fire('Promo Dihapus', 'Transaksi kembali tanpa promosi.', 'info');
            });
            $('#btn-add-payment').on('click', function () {
                const metodeId = parseInt($('#payment-modal-method').val() || 0, 10);
                const nominalInput = roundMoney(Math.max(parseCurrencyInput($('#payment-modal-amount').val()), 0));
                const remaining = getRemainingBillAmount();
                const methodMeta = getSelectedPaymentMethodMeta();
                if (!metodeId) {
                    Swal.fire('Validasi', 'Pilih metode pembayaran dulu.', 'warning');
                    return;
                }
                if (nominalInput <= 0) {
                    Swal.fire('Validasi', 'Nominal pembayaran harus lebih dari 0.', 'warning');
                    return;
                }
                if (remaining <= 0) {
                    Swal.fire('Validasi', 'Tagihan sudah lunas.', 'warning');
                    return;
                }
                if (!methodMeta.isCash && nominalInput > (remaining + 0.00001)) {
                    Swal.fire('Validasi', `Nominal bayar melebihi sisa tagihan. Maksimal saat ini ${formatRupiah(remaining)}.`, 'warning');
                    return;
                }
                const nominalApplied = roundMoney(methodMeta.isCash
                    ? Math.min(nominalInput, remaining)
                    : nominalInput);
                pendingPayments.push({
                    metode_pembayaran_id: metodeId,
                    metode_nama: getPaymentMethodName(metodeId),
                    nominal: nominalApplied
                });
                $('#payment-modal-amount').val('0');
                applyCurrencyFormat(document.getElementById('payment-modal-amount'));
                renderPayments();
                refreshSummary();
                if (getRemainingBillAmount() <= 0) {
                    $('#btn-submit-payment').focus();
                } else {
                    $('#payment-modal-amount').focus().select();
                }
            });
            $(document).on('click', '.btn-remove-payment', function () {
                const idx = parseInt($(this).data('idx'), 10);
                if (!Number.isNaN(idx) && pendingPayments[idx]) {
                    pendingPayments.splice(idx, 1);
                    renderPayments();
                    refreshSummary();
                }
            });
            $('#transaction_date').on('change', fetchPromosi);
            $('#transaction_date').on('change', function () {
                if (!CAN_TRANSAKSI_BACKDATE) {
                    const today = '{{ now()->format('Y-m-d') }}';
                    if ($(this).val() !== today) {
                        $(this).val(today);
                        Swal.fire('Akses Ditolak', 'Anda tidak memiliki akses input transaksi backdate.', 'warning');
                    }
                }
            });

            $('#pay-btn').on('click', function () {
                if (STALE_SHIFT_DATE) {
                    Swal.fire(
                        'Shift Belum Ditutup',
                        `Tanggal ${STALE_SHIFT_DATE} belum tutup kasir. Tutup kasir sebelum melanjutkan transaksi hari ini.`,
                        'warning'
                    );
                    return;
                }
                checkKo(function () {
                    if (koState.exists && !koState.canAdd) {
                        Swal.fire('Ditolak', `KO tidak bisa diproses.\nStatus: ${koState.order?.status_pembayaran || '-'}\nSisa: ${formatRupiah(koState.order?.balance || 0)}`, 'error');
                        return;
                    }
                    const modal = new bootstrap.Modal(document.getElementById('paymentModal'));
                    modal.show();
                }, { preserveExistingEdits: true });
            });
            $('#paymentModal').on('shown.bs.modal', function () {
                $('#lampiran-wrap').toggleClass('d-none', !cartNeedsLampiran());
                initPaymentMethodSelect2();
                const remaining = getRemainingBillAmount();
                if (pendingPayments.length === 0 && remaining > 0) {
                    $('#payment-modal-amount').val(formatCurrencyInput(remaining));
                }
                applyCurrencyFormat(document.getElementById('payment-modal-amount'));
                refreshPaymentModalMeta();
                $('#payment-modal-amount').trigger('focus').select();
            });

            $('#btn-submit-payment').on('click', function () {
                // Tutup paymentModal dulu, lalu tampilkan konfirmasi
                const $paymentModalEl = document.getElementById('paymentModal');
                const paymentModalInstance = bootstrap.Modal.getInstance($paymentModalEl);

                const doKoCheckAndShowConfirm = () => {
                    checkKo(function () {
                        if (koState.exists && !koState.canAdd) {
                            Swal.fire('Ditolak', `KO tidak bisa diproses.\nStatus: ${koState.order?.status_pembayaran || '-'}\nSisa: ${formatRupiah(koState.order?.balance || 0)}`, 'error');
                            return;
                        }

                        const proceed = () => {
                            if (koState.exists && koState.canAdd) {
                                const projection = getKoPaymentProjection();
                                const statusMeta = getPaymentStatusMeta(projection);
                                const noKoLabel = koState.order?.nomor_ko || ($('#no_ko').val() || '-');
                                const noSoLabel = koState.order?.nomor_so || '-';
                                const statusInfo = statusMeta.isSettled
                                    ? 'Status setelah bayar sekarang: <span class="badge bg-success">LUNAS</span>.'
                                    : (statusMeta.label === 'KURANG BAYAR'
                                        ? `Status setelah bayar sekarang: <span class="badge bg-danger">KURANG BAYAR ${formatRupiah(projection.estimated)}</span>.`
                                        : `Status setelah bayar sekarang: <span class="badge bg-secondary">${statusMeta.label}</span>.`);
                                const detail = `
                                        KO <b>${noKoLabel}</b> ditemukan.<br>
                                        Referensi SO: <b>${noSoLabel}</b><br>
                                        Sisa tagihan sebelumnya: <b>${formatRupiah(projection.existingBalance)}</b><br>
                                        Perubahan transaksi saat ini: <b>${formatRupiah(projection.totalTambahan)}</b><br>
                                        Total pembayaran saat ini: <b>${formatRupiah(projection.totalPayments)}</b><br>
                                        ${statusInfo}<br>
                                        Lanjut simpan transaksi?
                                    `;
                                Swal.fire({
                                    title: 'KO Existing Ditemukan',
                                    html: detail,
                                    icon: 'warning',
                                    showCancelButton: true,
                                    confirmButtonText: 'Lanjutkan',
                                    cancelButtonText: 'Batal'
                                }).then(r => { if (r.isConfirmed) submitData(); });
                            } else {
                                submitData();
                            }
                        };

                        // Tampilkan modal konfirmasi preview sebelum submit
                        showConfirmTransactionModal(proceed);

                    }, { preserveExistingEdits: true });
                };

                if (paymentModalInstance) {
                    $paymentModalEl.addEventListener('hidden.bs.modal', function handler() {
                        $paymentModalEl.removeEventListener('hidden.bs.modal', handler);
                        doKoCheckAndShowConfirm();
                    }, { once: true });
                    paymentModalInstance.hide();
                } else {
                    doKoCheckAndShowConfirm();
                }
            });

            applyCurrencyFormat(document.getElementById('payment-modal-amount'));
            initUserRoleSelect2();
            initPaymentMethodSelect2();
            renderPayments();
            refreshSummary();
            refreshPaymentModalMeta();
        });
    </script>
@endpush
