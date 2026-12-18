@extends('procurement.layouts.app')
@section('title', 'Catat Faktur Vendor')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp

@section('content')
  <div class="pp-card">
    <h2 class="mb-0">Pilih PO yang akan ditagih</h2>
    <div class="pp-muted mb-3">Hanya PO yang sudah ada barang diterima dan belum seluruhnya difakturkan.</div>
    @forelse($daftar as [$po, $sisa])
      <a class="pp-list-item" href="{{ route('procurement.tagihan.create', $po->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $po->nomor_po }}</span><span class="pp-status {{ $po::kelasStatus($po->status) }}">{{ $po::labelStatus($po->status) }}</span></div>
        <div class="pp-muted">{{ $po->pemasok?->nama }} • {{ $po->tanggal_po?->format('d/m/Y') ?? '' }} • belum difakturkan: <b>{{ $n($sisa) }}</b> unit</div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-check2-circle"></i>Semua barang yang diterima sudah difakturkan.</div>
    @endforelse
    <a class="pp-btn pp-ghost mt-3" href="{{ route('procurement.tagihan.index') }}">Kembali</a>
  </div>
@endsection
