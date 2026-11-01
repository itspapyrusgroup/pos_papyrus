@extends('layouts.app')

@section('title', 'Rekap Penjualan Paket')

@include('components.date-range-picker-assets')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Laporan</div>
    <div class="ps-3"><nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 p-0"><li class="breadcrumb-item active" aria-current="page">Rekap Penjualan Paket</li></ol></nav></div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Tanggal Penjualan</label>
                <input type="text" id="rekap_paket_date_range" class="form-control date-range-picker-input" value="{{ \Carbon\Carbon::parse(request('date_from') ?? now()->toDateString())->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse(request('date_to') ?? request('date_from') ?? now()->toDateString())->format('d-m-Y') }}" data-date-range-picker data-date-from="#rekap_paket_date_from" data-date-to="#rekap_paket_date_to" readonly>
                <input type="hidden" id="rekap_paket_date_from" name="date_from" value="{{ request('date_from') ?? now()->toDateString() }}">
                <input type="hidden" id="rekap_paket_date_to" name="date_to" value="{{ request('date_to') ?? request('date_from') ?? now()->toDateString() }}">
            </div>
            <div class="col-md-2">
                <label class="form-label">Cabang</label>
                <select name="cabang_id" class="form-select">
                    <option value="">Semua Cabang</option>
                    @foreach($cabangs as $cabang)
                        <option value="{{ $cabang->id }}" @selected((string) request('cabang_id') === (string) $cabang->id)>{{ $cabang->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><label class="form-label">No KO</label><input type="text" name="no_ko" class="form-control" value="{{ request('no_ko') }}" placeholder="KO-..."></div>
            <div class="col-md-2"><label class="form-label">Paket</label><input type="text" name="paket" class="form-control" value="{{ request('paket') }}" placeholder="Nama/Kode"></div>
            <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary w-100">Tarik Rekap</button></div>
            <div class="col-md-2 d-flex align-items-end"><button type="submit" name="export_xlsx" value="1" class="btn btn-success w-100">Export Excel</button></div>
            <div class="col-12"><a href="{{ route('laporan-rekap-penjualan-paket') }}" class="btn btn-outline-secondary">Reset</a></div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Paket Terjual</small><h5 class="mb-0">{{ number_format((int) $summary['paket'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas</small><h5 class="mb-0">{{ rtrim(rtrim(number_format((float) $summary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Transaksi</small><h5 class="mb-0">{{ number_format((int) $summary['transaksi'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format((float) $summary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
</div>

<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>#</th><th>Kode Paket</th><th>Nama Paket</th><th class="text-end">Qty Terjual</th><th class="text-end">Jumlah Baris</th><th class="text-end">Jumlah Transaksi</th><th class="text-end">Total Diskon</th><th class="text-end">Total Penjualan</th></tr></thead>
            <tbody>
                @forelse($rekapRows as $index => $rekap)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $rekap->paket?->kode ?? '-' }}</td>
                        <td>{{ $rekap->paket?->nama ?? 'Paket dihapus' }}</td>
                        <td class="text-end fw-semibold">{{ rtrim(rtrim(number_format((float) $rekap->total_qty, 2, ',', '.'), '0'), ',') }}</td>
                        <td class="text-end">{{ number_format((int) $rekap->jumlah_baris, 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format((int) $rekap->jumlah_transaksi, 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format((float) $rekap->total_diskon, 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format((float) $rekap->total_subtotal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted">Belum ada penjualan paket untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
