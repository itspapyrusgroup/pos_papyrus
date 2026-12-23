@extends('procurement.layouts.app')
@section('title', 'Retur Pembelian')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); @endphp

@section('content')
  <div class="pp-title">Retur dari {{ $gr->nomor_penerimaan }}</div>
  <form method="POST" action="{{ route('procurement.retur.store', $gr->id) }}" data-konfirmasi="Posting retur? Stok gudang akan berkurang.">
    @csrf
    <div class="pp-card">
      <div class="pp-muted mb-2">Vendor <b class="text-dark">{{ $gr->pesananPembelian?->pemasok?->nama }}</b> • PO {{ $gr->pesananPembelian?->nomor_po }} • Gudang {{ $gr->cabang?->nama }}</div>
      <div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label" for="tanggalRetur">Tanggal retur *</label><input type="date" class="form-control" id="tanggalRetur" name="tanggal_retur" value="{{ old('tanggal_retur', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="col-12 col-md-9"><label class="form-label" for="catatanRetur">Catatan</label><input class="form-control" id="catatanRetur" name="catatan" maxlength="1000" value="{{ old('catatan') }}"></div>
      </div>
    </div>
    <div class="pp-card">
      <h2>Barang</h2>
      @foreach($gr->items as $i)
        @php $sisa = $service->sisaRetur($i); @endphp
        @continue($sisa <= 0)
        <div class="pp-item">
          <div class="d-flex justify-content-between flex-wrap gap-2"><b>{{ $i->produk?->nama }}</b><span class="pp-muted">Diterima {{ $n($i->qty_terima) }} • <b>bisa diretur {{ $n($sisa) }}</b></span></div>
          <div class="row g-2 mt-1">
            <div class="col-4"><label class="form-label" for="qtyRetur{{ $i->id }}">Qty retur</label><input class="form-control" id="qtyRetur{{ $i->id }}" type="number" step="any" min="0" max="{{ $sisa }}" inputmode="decimal" name="baris[{{ $i->id }}][qty]" value="{{ old("baris.{$i->id}.qty", 0) }}"></div>
            <div class="col-8"><label class="form-label" for="alasanRetur{{ $i->id }}">Alasan <span class="pp-muted">(wajib bila diretur)</span></label><input class="form-control" id="alasanRetur{{ $i->id }}" name="baris[{{ $i->id }}][alasan]" maxlength="150" value="{{ old("baris.{$i->id}.alasan") }}"></div>
          </div>
        </div>
      @endforeach
    </div>
    <div class="pp-sticky-actions">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.retur.index') }}">Batal</a>
      <button class="pp-btn" type="submit">Posting Retur</button>
    </div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection
