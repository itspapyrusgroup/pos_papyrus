@extends('procurement.layouts.app')
@section('title', $faktur->nomor_faktur)
@php
  $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
  $kelola = auth()->user()->hasPermission('procurement.tagihan.manage');
  $aktifBayar = $faktur->pembayaran->whereNull('dibatalkan_at');
@endphp

@section('content')
  <div class="pp-card">
    <div class="pp-row"><div class="pp-title mb-0">{{ $faktur->nomor_faktur }}</div><span class="pp-status {{ $faktur->kelasStatus() }}">{{ $faktur->labelStatus() }}</span></div>
    <div class="pp-muted">{{ $faktur->pemasok?->nama }} • PO <a href="{{ route('procurement.po.show', $faktur->pesanan_pembelian_id) }}">{{ $faktur->pesananPembelian?->nomor_po }}</a> • {{ $faktur->cabang?->nama }}</div>
    <div class="pp-muted">Tanggal {{ $faktur->tanggal_faktur?->format('d/m/Y') }} • Jatuh tempo {{ $faktur->jatuh_tempo?->format('d/m/Y') ?? '-' }}@if($faktur->lewatTempo()) <b class="text-danger">(terlambat)</b>@endif
      @if($faktur->nomor_faktur_supplier) • Faktur vendor <b>{{ $faktur->nomor_faktur_supplier }}</b>@endif</div>
    @if($faktur->alasan_selisih)<div class="alert alert-warning py-2 mt-2 mb-0"><b>Selisih harga dari PO:</b> {{ $faktur->alasan_selisih }}</div>@endif
    @if($faktur->dibatalkan())<div class="alert alert-danger py-2 mt-2 mb-0"><b>Dibatalkan</b> {{ $faktur->dibatalkan_at->format('d/m/Y H:i') }} — {{ $faktur->alasan_batal }}</div>@endif
    <div class="pp-grid pp-3 mt-3">
      <div class="pp-kpi"><div><div class="judul">Total</div><div class="nilai">{{ $rp($faktur->total) }}</div></div></div>
      <div class="pp-kpi"><div><div class="judul">Dibayar</div><div class="nilai">{{ $rp($faktur->dibayar) }}</div></div></div>
      <div class="pp-kpi"><div><div class="judul">Sisa</div><div class="nilai {{ $faktur->sisa() > 0 ? 'text-danger' : '' }}">{{ $rp($faktur->sisa()) }}</div></div></div>
    </div>
    <a class="pp-btn pp-ghost mt-3" href="{{ route('procurement.tagihan.pdf', $faktur->id) }}"><i class="bi bi-file-earmark-pdf"></i> Unduh PDF</a>
  </div>

  <div class="pp-card">
    <h2>Barang</h2>
    @foreach($faktur->items as $i)
      <div class="d-flex justify-content-between border-bottom py-1"><span>{{ $i->produk?->nama }} <span class="pp-muted">{{ $n($i->qty) }} × {{ $rp($i->harga) }}</span></span><b>{{ $rp($i->subtotal) }}</b></div>
    @endforeach
  </div>

  <div class="pp-card">
    <h2>Pembayaran</h2>
    @forelse($faktur->pembayaran as $b)
      <div class="pp-item" @if($b->dibatalkan()) style="opacity:.6" @endif>
        <div class="pp-row"><b>{{ $b->nomor_pembayaran }}</b><b class="{{ $b->dibatalkan() ? 'text-decoration-line-through' : '' }}">{{ $rp($b->nominal) }}</b></div>
        <div class="pp-muted">{{ $b->tanggal_bayar?->format('d/m/Y') }} • {{ $b->metodePembayaran?->nama ?? '-' }}@if($b->referensi) • ref {{ $b->referensi }}@endif • oleh {{ $b->pembuat?->name }}</div>
        @if($b->dibatalkan())<div class="text-danger small">Dibatalkan: {{ $b->alasan_batal }}</div>
        @elseif($kelola && !$faktur->dibatalkan())
          <form method="POST" action="{{ route('procurement.tagihan.batal-bayar', $b->id) }}" class="d-flex flex-wrap gap-2 mt-1" data-konfirmasi="Batalkan pembayaran ini?">
            @csrf<input class="form-control form-control-sm" style="flex:1 1 180px" name="alasan" placeholder="Alasan pembatalan" aria-label="Alasan pembatalan pembayaran {{ $b->nomor_pembayaran }}" required maxlength="500"><button class="pp-btn pp-danger" type="submit">Batalkan</button></form>
        @endif
      </div>
    @empty
      <div class="pp-muted">Belum ada pembayaran.</div>
    @endforelse

    @if($kelola && !$faktur->dibatalkan() && $faktur->sisa() > 0)
      <hr>
      <form method="POST" action="{{ route('procurement.tagihan.bayar', $faktur->id) }}" data-konfirmasi="Catat pembayaran ini?">
        @csrf
        <div class="row g-2">
          <div class="col-6 col-md-3"><label class="form-label" for="tanggalBayar">Tanggal bayar</label><input type="date" class="form-control" id="tanggalBayar" name="tanggal_bayar" value="{{ old('tanggal_bayar', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
          <div class="col-6 col-md-3"><label class="form-label" for="nominalBayar">Nominal (maks {{ $rp($faktur->sisa()) }})</label><input class="form-control" id="nominalBayar" type="number" step="any" min="0.01" max="{{ $faktur->sisa() }}" inputmode="decimal" name="nominal" value="{{ old('nominal', $faktur->sisa()) }}" required></div>
          <div class="col-6 col-md-3"><label class="form-label" for="metodeBayar">Metode</label><select class="form-select" id="metodeBayar" name="metode_pembayaran_id"><option value="">-</option>@foreach($metode as $m)<option value="{{ $m->id }}" @selected(old('metode_pembayaran_id') == $m->id)>{{ $m->nama }}</option>@endforeach</select></div>
          <div class="col-6 col-md-3"><label class="form-label" for="referensiBayar">No. referensi</label><input class="form-control" id="referensiBayar" name="referensi" maxlength="80" value="{{ old('referensi') }}" placeholder="No. transfer / cek"></div>
          <div class="col-12"><button class="pp-btn" type="submit"><i class="bi bi-cash-coin"></i> Catat Pembayaran</button></div>
        </div>
      </form>
    @endif
  </div>

  @if($kelola && !$faktur->dibatalkan() && $aktifBayar->isEmpty())
    <div class="pp-card">
      <form method="POST" action="{{ route('procurement.tagihan.batalkan', $faktur->id) }}" class="d-flex flex-wrap gap-2" data-konfirmasi="Batalkan faktur ini? Qty-nya bisa difakturkan ulang.">
        @csrf<input class="form-control" style="flex:1 1 200px" name="alasan" placeholder="Alasan membatalkan faktur" aria-label="Alasan membatalkan faktur" required maxlength="500"><button class="pp-btn pp-danger" type="submit">Batalkan Faktur</button></form>
    </div>
  @endif

  @if($riwayat->isNotEmpty())
    <div class="pp-card"><h2>Riwayat</h2>
      <ul class="pp-timeline mb-0">
        @foreach($riwayat as $r)
          <li class="ok"><b>{{ $r->aksi }}</b>
            <span class="pp-muted">· {{ $r->user?->name ?? 'Sistem' }} · {{ $r->created_at->format('d/m/Y H:i') }}</span>
            @if($r->komentar)<div>{{ $r->komentar }}</div>@endif</li>
        @endforeach
      </ul>
    </div>
  @endif
@endsection
