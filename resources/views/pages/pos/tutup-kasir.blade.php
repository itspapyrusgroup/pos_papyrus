@extends('layouts.app')

@section('title', 'Tutup Kasir')

@php
    $canReadRiwayat = auth()->user()?->hasPermission('pos.tutup_kasir.read') ?? false;
@endphp

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">POS</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item active">Tutup Kasir</li>
            </ol>
        </nav>
    </div>
</div>

@if($openShift)
    @if($isStaleOpenShift ?? false)
        <div class="alert alert-warning">
            Shift ini dibuka pada {{ $openShift->dibuka_pada?->format('d-m-Y H:i') }} (hari sebelumnya) dan belum ditutup.
            Selesaikan proses tutup kasir terlebih dahulu sebelum lanjut transaksi hari ini.
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Shift Aktif</h5>
            <div class="row g-3">
                <div class="col-md-4"><strong>Dibuka:</strong><br>{{ $openShift->dibuka_pada?->format('d-m-Y H:i') }}</div>
                <div class="col-md-4"><strong>Modal Awal:</strong><br>Rp {{ number_format((float) $openShift->modal_awal, 0, ',', '.') }}</div>
                <div class="col-md-4"><strong>Status:</strong><br><span class="badge bg-success">OPEN</span></div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3 text-danger"><i class="bi bi-cash-stack me-2"></i>Input Total Uang Fisik Kasir</h5>
            <form method="POST" action="{{ route('pos.tutup-kasir.close') }}" id="form-tutup-kasir">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6 col-lg-5">
                        <label class="form-label fw-bold">Total Nominal Uang Fisik <span class="text-danger">*</span></label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text bg-light fw-bold text-dark">Rp</span>
                            <input type="text"
                                   id="input_kas_fisik_display"
                                   class="form-control form-control-lg fw-bold text-end"
                                   placeholder="0"
                                   autocomplete="off"
                                   autofocus
                                   required>
                            <input type="hidden" name="kas_fisik" id="input_kas_fisik" value="{{ old('kas_fisik', 0) }}">
                        </div>
                        <small class="text-muted mt-1 d-block">Masukkan total seluruh uang fisik tunai yang ada di kasir saat tutup shift.</small>
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-danger btn-lg px-4">
                        <i class="bi bi-lock-fill me-1"></i> Tutup Kasir
                    </button>
                </div>
            </form>
        </div>
    </div>
@else
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3">Belum Ada Shift Aktif</h5>
            <form method="POST" action="{{ route('pos.tutup-kasir.open') }}" class="row g-3">
                @csrf
                <div class="col-md-5 col-lg-4">
                    <label class="form-label">Modal Awal (Opsional)</label>
                    <div class="input-group">
                        <span class="input-group-text">Rp</span>
                        <input type="text" id="modal_awal_display" class="form-control text-end fw-bold" placeholder="0" autocomplete="off">
                        <input type="hidden" name="modal_awal" id="modal_awal_hidden" value="0">
                    </div>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-play-circle me-1"></i> Mulai Shift</button>
                </div>
            </form>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-body table-responsive">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h6 class="mb-0">Riwayat Shift Hari Ini</h6>
            @if(auth()->user()?->hasPermission('laporan.tutup_kasir.view'))
            <a href="{{ route('laporan-tutup-kasir') }}" class="btn btn-sm btn-outline-primary">Lihat Laporan Tutup Kasir</a>
            @endif
        </div>
        @if($canReadRiwayat)
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Cabang</th>
                    <th>Dibuka</th>
                    <th>Ditutup</th>
                    <th class="text-end">Kas Expected</th>
                    <th class="text-end">Kas Fisik</th>
                    <th class="text-end">Selisih</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($riwayatShift as $index => $shift)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $shift->cabang?->nama ?? '-' }}</td>
                        <td>{{ $shift->dibuka_pada?->format('d-m-Y H:i') }}</td>
                        <td>{{ $shift->ditutup_pada?->format('d-m-Y H:i') ?? '-' }}</td>
                        <td class="text-end">Rp {{ number_format((float) $shift->kas_expected, 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format((float) ($shift->kas_fisik ?? 0), 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format((float) ($shift->selisih ?? 0), 0, ',', '.') }}</td>
                        <td>
                            <span class="badge {{ $shift->status === 'OPEN' ? 'bg-success' : 'bg-secondary' }}">{{ $shift->status }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted">Belum ada data shift hari ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @else
        <div class="text-center text-muted py-4">
            <i class="bi bi-lock fs-1 d-block mb-2"></i>
            <p class="mb-0">Anda tidak memiliki izin untuk melihat riwayat shift.<br>Hubungi administrator untuk meminta akses.</p>
        </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        function formatNumberId(val) {
            if (!val) return '';
            const digits = val.toString().replace(/\D/g, '');
            if (!digits) return '';
            return new Intl.NumberFormat('id-ID').format(parseInt(digits, 10));
        }

        function setupCurrencyField(displayId, hiddenId) {
            const displayEl = document.getElementById(displayId);
            const hiddenEl = document.getElementById(hiddenId);
            if (!displayEl || !hiddenEl) return;

            // Inisialisasi awal
            const initVal = hiddenEl.value || '';
            if (initVal && parseInt(initVal, 10) > 0) {
                displayEl.value = formatNumberId(initVal);
            }

            displayEl.addEventListener('input', function () {
                const rawDigits = this.value.replace(/\D/g, '');
                hiddenEl.value = rawDigits || '0';
                this.value = rawDigits ? formatNumberId(rawDigits) : '';
            });

            displayEl.addEventListener('blur', function () {
                const rawDigits = this.value.replace(/\D/g, '');
                if (!rawDigits || parseInt(rawDigits, 10) === 0) {
                    this.value = '0';
                    hiddenEl.value = '0';
                } else {
                    this.value = formatNumberId(rawDigits);
                    hiddenEl.value = rawDigits;
                }
            });

            displayEl.addEventListener('focus', function () {
                if (this.value === '0') {
                    this.value = '';
                }
            });
        }

        setupCurrencyField('input_kas_fisik_display', 'input_kas_fisik');
        setupCurrencyField('modal_awal_display', 'modal_awal_hidden');
    })();
</script>
@endpush

