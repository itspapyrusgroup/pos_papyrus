@extends('procurement.layouts.app')
@section('title', 'Laporan')
@section('content')
  <div class="pp-card">
    <h2>Laporan</h2>
    <div class="pp-muted mb-3">Semua laporan dapat difilter dan diekspor ke Excel atau CSV. Data dibatasi sesuai cabang yang Anda kelola.</div>
    <div class="pp-grid" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
      @foreach($daftar as $k => [$nama, $ket])
        <a class="pp-list-item" href="{{ route('procurement.laporan.show', $k) }}"><div class="pp-row"><span class="pp-no">{{ $nama }}</span><i class="bi bi-chevron-right"></i></div><div class="pp-muted">{{ $ket }}</div></a>
      @endforeach
    </div>
  </div>
  <div class="pp-card">
    <h2>Ekspor untuk Akuntansi</h2>
    <div class="pp-grid" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
      @foreach($akuntansi as $k => [$nama, $ket])
        <a class="pp-list-item" href="{{ route('procurement.laporan.show', $k) }}"><div class="pp-row"><span class="pp-no">{{ $nama }}</span><i class="bi bi-chevron-right"></i></div><div class="pp-muted">{{ $ket }}</div></a>
      @endforeach
    </div>
  </div>
@endsection
