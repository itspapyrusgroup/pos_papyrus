@extends('procurement.layouts.app')
@section('title', 'Purchase Order')
@php use App\Models\PesananPembelian as PO; $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp

@section('content')
  <div class="pp-title">Purchase Order
    @if(auth()->user()->hasPermission('procurement.po.manage'))
      <a href="{{ route('procurement.po.antrean') }}" class="pp-btn ms-auto"><i class="bi bi-cart-plus"></i> Buat PO dari PR
        @if($jumlahSiapPo > 0)<span class="pp-status pp-status-menunggu">{{ $jumlahSiapPo }}</span>@endif</a>
    @endif
  </div>

  <form method="GET" class="pp-card">
    <div class="row g-2">
      <div class="col-12 col-md-5"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari no. PO / vendor"></div>
      <div class="col-6 col-md-3"><select name="status" class="form-select"><option value="">Semua status</option>
        @foreach(PO::LABEL as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
      <div class="col-6 col-md-3 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="terlambat" value="1" id="tl" @checked(request()->boolean('terlambat'))><label class="form-check-label" for="tl">Hanya yang terlambat</label></div></div>
      <div class="col-12 col-md-1"><button class="pp-btn pp-block" type="submit"><i class="bi bi-funnel"></i></button></div>
    </div>
  </form>

  @forelse($daftar as $po)
    <a class="pp-list-item" href="{{ route('procurement.po.show', $po->id) }}">
      <div class="pp-row"><span class="pp-no">{{ $po->nomor_po }}</span><span class="pp-status {{ PO::kelasStatus($po->status) }}">{{ PO::labelStatus($po->status) }}</span></div>
      <div class="pp-row mt-1"><span class="pp-muted">{{ $po->pemasok?->nama }} · {{ $po->perusahaan?->nama ?? '-' }}</span><span class="pp-total">{{ $rp($po->grand_total) }}</span></div>
      <div class="pp-muted">{{ $po->tanggal_po?->format('d/m/Y') }} · tiba {{ $po->estimasi_tiba?->format('d/m/Y') ?? '-' }}
        @if($po->terlambat()) <span class="pp-status pp-status-gagal">Terlambat</span>@endif
        @if($po->tipe === 'MARKETPLACE') <span class="pp-status pp-status-sebagian">Marketplace</span>@endif</div>
    </a>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-bag"></i>Belum ada PO yang cocok.</div>
  @endforelse
  {{ $daftar->links() }}
@endsection
