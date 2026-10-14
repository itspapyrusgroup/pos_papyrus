@extends('layouts.app')

@section('title', 'Rekap Barang/Jasa Terjual')

@include('components.date-range-picker-assets')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Laporan</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item active" aria-current="page">Rekap Barang/Jasa Terjual</li>
            </ol>
        </nav>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Tanggal Penjualan</label>
                <input type="text" id="rekap_bj_date_range" class="form-control date-range-picker-input" value="{{ \Carbon\Carbon::parse(request('date_from') ?? now()->toDateString())->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse(request('date_to') ?? request('date_from') ?? now()->toDateString())->format('d-m-Y') }}" data-date-range-picker data-date-from="#rekap_bj_date_from" data-date-to="#rekap_bj_date_to" readonly>
                <input type="hidden" id="rekap_bj_date_from" name="date_from" value="{{ request('date_from') ?? now()->toDateString() }}">
                <input type="hidden" id="rekap_bj_date_to" name="date_to" value="{{ request('date_to') ?? request('date_from') ?? now()->toDateString() }}">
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
            <div class="col-md-2">
                <label class="form-label">No KO</label>
                <input type="text" name="no_ko" class="form-control" value="{{ request('no_ko') }}" placeholder="KO-...">
            </div>
            <div class="col-md-2">
                <label class="form-label">Produk</label>
                <input type="text" name="produk" class="form-control" value="{{ request('produk') }}" placeholder="Nama/Kode">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-primary w-100">Tarik Rekap</button>
            </div>
            <div class="col-12">
                <a href="{{ route('laporan-rekap-barang-jasa') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Jenis Produk Terjual</small><h5 class="mb-0">{{ number_format((int) $summary['produk'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas Terjual</small><h5 class="mb-0">{{ rtrim(rtrim(number_format((float) $summary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format((float) $summary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
</div>

<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th>#</th><th>Kode Produk</th><th>Nama Barang/Jasa</th><th>Satuan</th><th class="text-end">Jumlah Terjual</th><th class="text-end">Jumlah Baris</th><th class="text-end">Total Penjualan</th></tr>
            </thead>
            <tbody>
                @forelse($rekapRows as $index => $rekap)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $rekap->produk?->kode ?? '-' }}</td>
                        <td>{{ $rekap->produk?->nama ?? 'Produk dihapus' }}</td>
                        <td>{{ $rekap->produk?->satuan?->nama ?? '-' }}</td>
                        <td class="text-end fw-semibold">{{ rtrim(rtrim(number_format((float) $rekap->total_qty, 2, ',', '.'), '0'), ',') }}</td>
                        <td class="text-end">{{ number_format((int) $rekap->jumlah_transaksi, 0, ',', '.') }}</td>
                        <td class="text-end">Rp {{ number_format((float) $rekap->total_subtotal, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted">Belum ada penjualan barang/jasa untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
