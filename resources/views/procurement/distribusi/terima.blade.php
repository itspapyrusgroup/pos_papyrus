@extends('procurement.layouts.app')
@section('title', 'Terima Barang')
@php
  use App\Models\Distribusi as D;
  $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
@endphp

@section('content')
  <div class="pp-title">Terima Barang <span class="pp-muted" style="font-size:1rem">— barang yang dikirim untuk saya</span></div>

  @forelse($menunggu as $d)
    <div class="pp-card" style="border-left:4px solid #0891b2">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
        <div>
          <div class="fw-bold">{{ $d->nomor }} <span class="pp-status pp-status-menunggu">Dikirim</span></div>
          <div class="pp-muted">
            Dari <b>{{ $d->gudang?->nama }}</b> → <b>{{ $d->tujuan?->nama }}</b>
            • {{ $d->tanggal?->format('d/m/Y') }}
            @if($d->permintaanBarang)
              • Ref: <a href="{{ route('procurement.pr.show', $d->permintaan_barang_id) }}">{{ $d->permintaanBarang->nomor_permintaan }}</a>
            @endif
          </div>
        </div>
        <a href="{{ route('procurement.distribusi.show', $d->id) }}" class="pp-btn pp-ghost">Detail</a>
      </div>

      <div class="mb-3">
        @foreach($d->items as $i)
          <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
            <span>{{ $i->produk?->nama ?? '-' }}</span>
            <span class="fw-bold">{{ $n($i->qty_kirim) }} {{ $i->produk?->satuan?->nama }}</span>
          </div>
        @endforeach
      </div>

      @if($d->catatan)
        <div class="pp-muted mb-3"><i class="bi bi-chat-left-text"></i> {{ $d->catatan }}</div>
      @endif

      <form method="POST" action="{{ route('procurement.distribusi.konfirmasi', $d->id) }}"
            data-konfirmasi="Konfirmasi semua barang sudah diterima?">
        @csrf
        @foreach($d->items as $i)
          <input type="hidden" name="item[{{ $i->id }}][qty_diterima]" value="{{ $n($i->qty_kirim) }}">
        @endforeach
        <input type="hidden" name="catatan" value="">

        <div class="d-flex gap-2 flex-wrap">
          <button type="submit" class="pp-btn pp-ok flex-grow-1">
            <i class="bi bi-check2-circle"></i> Konfirmasi Semua Diterima
          </button>
          <a href="{{ route('procurement.distribusi.show', $d->id) }}" class="pp-btn pp-ghost">
            <i class="bi bi-pencil"></i> Isi Manual
          </a>
        </div>
        <div class="pp-muted small mt-1">Klik "Isi Manual" jika ada barang yang kurang atau rusak.</div>
      </form>
    </div>
  @empty
    <div class="pp-card">
      <div class="pp-empty">
        <i class="bi bi-check2-circle" style="font-size:2.5rem;color:#059669"></i>
        <div class="mt-2 fw-semibold">Tidak ada barang yang menunggu konfirmasi.</div>
        <div class="pp-muted">Semua kiriman sudah dikonfirmasi atau belum ada distribusi aktif.</div>
      </div>
    </div>
  @endforelse

  @if($sudahDiterima->isNotEmpty())
    <div class="pp-card">
      <h2 class="mb-2">Riwayat Penerimaan Saya</h2>
      @foreach($sudahDiterima as $d)
        <a class="pp-list-item" href="{{ route('procurement.distribusi.show', $d->id) }}">
          <div class="pp-row">
            <span class="pp-no">{{ $d->nomor }}</span>
            <span class="pp-status pp-status-sukses">Diterima</span>
          </div>
          <div class="pp-muted">
            {{ $d->gudang?->nama }} → {{ $d->tujuan?->nama }}
            • {{ $d->dikonfirmasi_at?->format('d/m/Y') }}
          </div>
          <div class="mt-1">
            @foreach($d->items->take(3) as $i)
              <span class="pp-itemchip">{{ $i->produk?->nama }} <b>({{ $n($i->qty_diterima ?? $i->qty_kirim) }})</b></span>
            @endforeach
          </div>
        </a>
      @endforeach
    </div>
  @endif
@endsection
