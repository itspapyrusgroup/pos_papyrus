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

      @if($d->catatan)
        <div class="pp-muted mb-2"><i class="bi bi-chat-left-text"></i> {{ $d->catatan }}</div>
      @endif

      <form method="POST" action="{{ route('procurement.distribusi.konfirmasi', $d->id) }}"
            data-konfirmasi="Konfirmasi penerimaan barang ini?">
        @csrf
        <div class="mb-3">
          @foreach($d->items as $i)
            <div class="d-flex align-items-center gap-2 py-2 border-bottom">
              <span class="flex-grow-1">{{ $i->produk?->nama ?? '-' }}</span>
              <div style="width:110px">
                <input type="number" name="item[{{ $i->id }}][qty_diterima]" class="form-control form-control-sm text-end"
                       step="any" min="0" max="{{ $n($i->qty_kirim) }}" inputmode="decimal"
                       aria-label="Qty diterima {{ $i->produk?->nama ?? 'barang' }}"
                       value="{{ $n($i->qty_kirim) }}" placeholder="Qty">
              </div>
              <span class="pp-muted small text-nowrap">/ {{ $n($i->qty_kirim) }} {{ $i->produk?->satuan?->nama }}</span>
            </div>
          @endforeach
        </div>
        <div class="mb-3">
          <input type="text" name="catatan" class="form-control form-control-sm" aria-label="Catatan penerimaan"
                 placeholder="Catatan (opsional, isi jika ada barang kurang/rusak)" maxlength="500">
        </div>
        <button type="submit" class="pp-btn pp-ok w-100">
          <i class="bi bi-check2-circle"></i> Konfirmasi Diterima
        </button>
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
