@extends('layouts.app')

@section('title', 'Rekap Penjualan Barang, Jasa & Paket')

@include('components.date-range-picker-assets')

@push('styles')
<style>
    #rekapPenjualanAccordion .accordion-button::after { margin-left: 1rem; }
</style>
@endpush

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Laporan</div>
    <div class="ps-3"><nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 p-0"><li class="breadcrumb-item active">Rekap Penjualan Barang, Jasa & Paket</li></ol></nav></div>
</div>

<div class="card mb-3"><div class="card-body">
    <form method="GET" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Tanggal Penjualan</label>
            <input type="text" id="rekap_gabungan_date_range" class="form-control date-range-picker-input" value="{{ \Carbon\Carbon::parse(request('date_from') ?? now()->toDateString())->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse(request('date_to') ?? request('date_from') ?? now()->toDateString())->format('d-m-Y') }}" data-date-range-picker data-date-from="#rekap_gabungan_date_from" data-date-to="#rekap_gabungan_date_to" readonly>
            <input type="hidden" id="rekap_gabungan_date_from" name="date_from" value="{{ request('date_from') ?? now()->toDateString() }}">
            <input type="hidden" id="rekap_gabungan_date_to" name="date_to" value="{{ request('date_to') ?? request('date_from') ?? now()->toDateString() }}">
        </div>
        <div class="col-md-2"><label class="form-label">Cabang</label><select name="cabang_id" class="form-select"><option value="">Semua Cabang</option>@foreach($cabangs as $cabang)<option value="{{ $cabang->id }}" @selected((string) request('cabang_id') === (string) $cabang->id)>{{ $cabang->nama }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">No KO</label><input type="text" name="no_ko" class="form-control" value="{{ request('no_ko') }}" placeholder="KO-..."></div>
        <div class="col-md-2"><label class="form-label">Barang/Jasa</label><input type="text" name="produk" class="form-control" value="{{ request('produk') }}" placeholder="Nama/Kode"></div>
        <div class="col-md-2"><label class="form-label">Paket</label><input type="text" name="paket" class="form-control" value="{{ request('paket') }}" placeholder="Nama/Kode"></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Tarik Rekap</button><a href="{{ route('laporan-rekap-penjualan') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form>
</div></div>

<div class="accordion" id="rekapPenjualanAccordion">
<div class="accordion-item">
    <h2 class="accordion-header" id="headingBarangJasa">
        <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#collapseBarangJasa" aria-expanded="true" aria-controls="collapseBarangJasa">
            <span class="fw-semibold">Rekap Barang/Jasa</span>
            <span class="ms-auto me-3 small text-muted">{{ number_format((int) $barangJasaSummary['produk'], 0, ',', '.') }} produk · {{ rtrim(rtrim(number_format((float) $barangJasaSummary['qty'], 2, ',', '.'), '0'), ',') }} terjual · Rp {{ number_format((float) $barangJasaSummary['subtotal'], 0, ',', '.') }}</span>
        </button>
    </h2>
    <div id="collapseBarangJasa" class="accordion-collapse collapse show" aria-labelledby="headingBarangJasa" data-bs-parent="#rekapPenjualanAccordion">
        <div class="accordion-body">
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Jenis Produk Terjual</small><h5 class="mb-0">{{ number_format((int) $barangJasaSummary['produk'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas Terjual</small><h5 class="mb-0">{{ rtrim(rtrim(number_format((float) $barangJasaSummary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format((float) $barangJasaSummary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
</div>
<div class="card mb-4"><div class="card-body table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>#</th><th>Kode Produk</th><th>Nama Barang/Jasa</th><th>Satuan</th><th class="text-end">Jumlah Terjual</th><th class="text-end">Jumlah Baris</th><th class="text-end">Total Penjualan</th></tr></thead>
    <tbody>@forelse($barangJasaRows as $index => $rekap)<tr><td>{{ $index + 1 }}</td><td>{{ $rekap->produk?->kode ?? '-' }}</td><td>{{ $rekap->produk?->nama ?? 'Produk dihapus' }}</td><td>{{ $rekap->produk?->satuan?->nama ?? '-' }}</td><td class="text-end fw-semibold">{{ rtrim(rtrim(number_format((float) $rekap->total_qty, 2, ',', '.'), '0'), ',') }}</td><td class="text-end">{{ number_format((int) $rekap->jumlah_transaksi, 0, ',', '.') }}</td><td class="text-end">Rp {{ number_format((float) $rekap->total_subtotal, 0, ',', '.') }}</td></tr>@empty<tr><td colspan="7" class="text-center text-muted">Belum ada penjualan barang/jasa untuk filter ini.</td></tr>@endforelse</tbody>
</table></div></div>
</div></div>
</div>
<div class="accordion-item">
    <h2 class="accordion-header" id="headingPaket">
        <button class="accordion-button collapsed " type="button" data-bs-toggle="collapse" data-bs-target="#collapsePaket" aria-expanded="false" aria-controls="collapsePaket">
            <span class="fw-semibold">Rekap Penjualan Paket</span>
            <span class="ms-auto me-3 small text-muted">{{ number_format((int) $paketSummary['paket'], 0, ',', '.') }} paket · {{ rtrim(rtrim(number_format((float) $paketSummary['qty'], 2, ',', '.'), '0'), ',') }} terjual · Rp {{ number_format((float) $paketSummary['subtotal'], 0, ',', '.') }}</span>
        </button>
    </h2>
    <div id="collapsePaket" class="accordion-collapse collapse" aria-labelledby="headingPaket" data-bs-parent="#rekapPenjualanAccordion">
        <div class="accordion-body">
<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Paket Terjual</small><h5 class="mb-0">{{ number_format((int) $paketSummary['paket'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas</small><h5 class="mb-0">{{ rtrim(rtrim(number_format((float) $paketSummary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Transaksi</small><h5 class="mb-0">{{ number_format((int) $paketSummary['transaksi'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format((float) $paketSummary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
</div>
<div class="card"><div class="card-body table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th>#</th><th>Kode Paket</th><th>Nama Paket</th><th class="text-end">Qty Terjual</th><th class="text-end">Jumlah Baris</th><th class="text-end">Jumlah Transaksi</th><th class="text-end">Total Diskon</th><th class="text-end">Total Penjualan</th></tr></thead>
    <tbody>@forelse($paketRows as $index => $rekap)<tr><td>{{ $index + 1 }}</td><td>{{ $rekap->paket?->kode ?? '-' }}</td><td>{{ $rekap->paket?->nama ?? 'Paket dihapus' }}</td><td class="text-end fw-semibold">{{ rtrim(rtrim(number_format((float) $rekap->total_qty, 2, ',', '.'), '0'), ',') }}</td><td class="text-end">{{ number_format((int) $rekap->jumlah_baris, 0, ',', '.') }}</td><td class="text-end">{{ number_format((int) $rekap->jumlah_transaksi, 0, ',', '.') }}</td><td class="text-end">Rp {{ number_format((float) $rekap->total_diskon, 0, ',', '.') }}</td><td class="text-end">Rp {{ number_format((float) $rekap->total_subtotal, 0, ',', '.') }}</td></tr>@empty<tr><td colspan="8" class="text-center text-muted">Belum ada penjualan paket untuk filter ini.</td></tr>@endforelse</tbody>
</table></div></div>
</div></div>
</div>
</div>
@endsection
