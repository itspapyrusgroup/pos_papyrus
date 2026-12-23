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

  @php
    $chips = ['' => 'Semua PO', 'DRAFT' => 'Draft', 'ORDERED' => 'Diterbitkan', 'PARTIAL_RECEIVED' => 'Sebagian Diterima', 'RECEIVED' => 'Selesai', 'CANCELLED' => 'Dibatalkan'];
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  @endphp
  <form method="GET" class="pp-card">
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
      <div class="pp-chips">
        @foreach($chips as $k => $l)<a class="pp-chip {{ (string) request('status') === (string) $k ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['status' => $k ?: null, 'page' => null]) }}">{{ $l }}</a>@endforeach
        <a class="pp-chip {{ request()->boolean('terlambat') ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['terlambat' => request()->boolean('terlambat') ? null : 1, 'page' => null]) }}">Terlambat</a>
      </div>
      <div class="d-flex gap-2"><input type="search" name="q" value="{{ request('q') }}" class="form-control" style="border-radius:12px;min-width:220px" placeholder="Cari no. PO / vendor" aria-label="Cari no. PO atau vendor">
        @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif<button class="pp-btn" type="submit" aria-label="Cari PO"><i class="bi bi-search"></i></button></div>
    </div>
    <div class="pp-muted mt-2">Tip: PO dibuat dari PR yang berstatus <b>Disetujui</b>.</div>
  </form>

  @forelse($daftar as $po)
    @php
      $dipesan = (float) $po->items->sum('qty');
      $terima = (float) ($diterima[$po->id] ?? 0);
      $persen = $dipesan > 0 ? min(100, round($terima / $dipesan * 100)) : 0;
    @endphp
    <div class="pp-card">
      <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div><a href="{{ route('procurement.po.show', $po->id) }}" class="fs-5 fw-bold" style="color:var(--pp-ink)">{{ $po->nomor_po }}</a>
          <div class="pp-muted">Tgl: {{ $po->tanggal_po?->format('d/m/Y') }} • Tiba: {{ $po->estimasi_tiba?->format('d/m/Y') ?? '-' }} • {{ $po->cabang?->nama }}</div></div>
        <div>
          @if($po->terlambat())<span class="pp-status pp-status-gagal">Terlambat</span>@endif
          @if($po->tipe === 'MARKETPLACE')<span class="pp-status pp-status-sebagian">Marketplace</span>@endif
          <span class="pp-status {{ PO::kelasStatus($po->status) }}">{{ PO::labelStatus($po->status) }}</span>
        </div>
      </div>
      <div class="row g-3 mt-1 align-items-center">
        <div class="col-12 col-md-4"><div class="fw-bold">{{ $po->pemasok?->nama }}</div><span class="pp-tag">ToP: {{ $po->pemasok?->labelTop() }}</span></div>
        <div class="col-12 col-md-4">
          <div class="small">{{ $po->items->take(1)->map(fn ($i) => $i->produk?->nama)->implode('') }}@if($po->items->count() > 1) <span class="pp-muted">+{{ $po->items->count() - 1 }} item</span>@endif</div>
          <div class="pp-progress mt-1"><span style="width:{{ $persen }}%"></span></div>
          <div class="pp-muted">Diterima {{ $n($terima) }} / {{ $n($dipesan) }} ({{ $persen }}%)</div>
        </div>
        <div class="col-6 col-md-2"><div class="pp-muted">Total</div><b>Rp {{ number_format($po->grand_total, 0, ',', '.') }}</b></div>
        <div class="col-6 col-md-2 text-end"><a class="pp-btn pp-ghost" href="{{ route('procurement.po.show', $po->id) }}">Detail</a></div>
      </div>
    </div>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-bag"></i>Belum ada PO yang cocok.</div>
  @endforelse
  {{ $daftar->links() }}
@endsection
