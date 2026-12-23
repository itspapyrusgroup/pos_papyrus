@extends('procurement.layouts.app')
@section('title', 'Retur Pembelian')
@php $bolehKelola = auth()->user()->hasPermission('procurement.retur.manage'); @endphp

@section('content')
  @if($bolehKelola)
  <div class="pp-card">
    <h2 class="mb-0">Buat Retur dari Penerimaan (GR)</h2>
    <div class="pp-muted mb-3">GR terbaru yang masih punya barang bisa diretur ke vendor.</div>
    @forelse($grBisaRetur as $g)
      <a class="pp-list-item" href="{{ route('procurement.retur.create', $g->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $g->nomor_penerimaan }}</span><span class="pp-muted">{{ $g->tanggal_penerimaan?->format('d/m/Y') }}</span></div>
        <div class="pp-muted">PO {{ $g->pesananPembelian?->nomor_po }} • {{ $g->pesananPembelian?->pemasok?->nama }}</div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-inbox"></i>Tidak ada GR yang bisa diretur.</div>
    @endforelse
  </div>
  @endif

  <div class="pp-card">
    <h2>Riwayat Retur</h2>
    <form class="row g-2 mb-3" method="GET"><div class="col-9"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Cari no. retur / vendor" aria-label="Cari no. retur atau vendor"></div><div class="col-3"><button class="pp-btn pp-block" type="submit">Cari</button></div></form>
    @forelse($retur as $r)
      <a class="pp-list-item" href="{{ route('procurement.retur.show', $r->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $r->nomor_retur }}</span><span class="pp-status {{ $r->dibatalkan() ? 'pp-status-gagal' : 'pp-status-sukses' }}">{{ $r->dibatalkan() ? 'Dibatalkan' : 'Diposting' }}</span></div>
        <div class="pp-muted">{{ $r->pemasok?->nama }} • GR {{ $r->penerimaanBarang?->nomor_penerimaan }} • {{ $r->tanggal_retur?->format('d/m/Y') }} • {{ $r->items->count() }} barang</div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-inbox"></i>Belum ada retur.</div>
    @endforelse
    {{ $retur->links() }}
  </div>
@endsection
