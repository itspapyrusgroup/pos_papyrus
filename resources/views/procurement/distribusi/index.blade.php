@extends('procurement.layouts.app')
@section('title', 'Distribusi Barang')
@php use App\Models\Distribusi as D; $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp

@section('content')
  @if($kelola)
    <div class="pp-card">
      <h2 class="mb-0">PR Siap Didistribusikan</h2>
      <div class="pp-muted mb-3">Barang dari PR ini sudah diterima di gudang dan belum seluruhnya sampai ke pemohon.</div>
      @forelse($siapPr as $pr)
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap py-2 border-top">
          <div><a href="{{ route('procurement.pr.show', $pr->id) }}" class="fw-bold">{{ $pr->nomor_permintaan }}</a>
            <div class="pp-muted">{{ $pr->cabang?->nama }} • {{ $pr->items->take(2)->map(fn ($i) => $i->namaTampil())->implode(', ') }}</div></div>
          <a class="pp-btn" href="{{ route('procurement.distribusi.create', $pr->id) }}"><i class="bi bi-truck"></i> Buat Distribusi</a>
        </div>
      @empty
        <div class="pp-empty"><i class="bi bi-check2-circle"></i>Tidak ada PR yang menunggu distribusi.</div>
      @endforelse
    </div>
  @endif

  <div class="pp-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2"><h2 class="mb-0">Daftar Distribusi</h2>
      <div class="pp-chips">
        <a class="pp-chip {{ !request('status') ? 'active' : '' }}" href="{{ route('procurement.distribusi.index') }}">Semua</a>
        @foreach(D::LABEL as $k => $l)<a class="pp-chip {{ request('status') === $k ? 'active' : '' }}" href="{{ route('procurement.distribusi.index', ['status' => $k]) }}">{{ $l }}</a>@endforeach
      </div></div>
    @forelse($daftar as $d)
      <a class="pp-list-item" href="{{ route('procurement.distribusi.show', $d->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $d->nomor }}</span><span class="pp-status {{ D::kelasStatus($d->status) }}">{{ D::labelStatus($d->status) }}</span></div>
        <div class="pp-muted">{{ $d->gudang?->nama }} → <b class="text-dark">{{ $d->tujuan?->nama }}</b> • {{ $d->permintaanBarang?->nomor_permintaan }} • {{ $d->tanggal?->format('d/m/Y') }}</div>
        <div class="mt-1">@foreach($d->items->take(3) as $i)<span class="pp-itemchip">{{ $i->produk?->nama }} <b>({{ $n($i->qty_kirim) }})</b></span>@endforeach</div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-truck"></i>Belum ada distribusi.</div>
    @endforelse
    {{ $daftar->links() }}
  </div>
@endsection
