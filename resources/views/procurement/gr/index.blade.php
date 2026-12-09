@extends('procurement.layouts.app')
@section('title', 'Penerimaan Barang (GR)')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); $bolehTerima = auth()->user()->hasPermission('procurement.gr.manage'); @endphp

@section('content')
  <div class="pp-card">
    <h2 class="mb-0">PO Menunggu Kedatangan Barang</h2>
    <div class="pp-muted mb-3">Pilih PO aktif untuk mencatat penerimaan barang (parsial atau penuh) dan inspeksi QC.</div>
    @forelse($menunggu as $po)
      <div class="pp-item" style="background:#f8fafc">
        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
          <a href="{{ route('procurement.po.show', $po->id) }}" class="fs-5 fw-bold" style="color:var(--pp-ink)">{{ $po->nomor_po }}</a>
          <div>@if($po->terlambat())<span class="pp-status pp-status-gagal">Terlambat</span>@endif
            <span class="pp-status {{ $po::kelasStatus($po->status) }}">{{ $po::labelStatus($po->status) }}</span></div>
        </div>
        <div class="fw-semibold">{{ $po->pemasok?->nama }}</div>
        <div class="pp-muted">Estimasi Tiba: {{ $po->estimasi_tiba?->format('d/m/Y') ?? '-' }} • Tujuan: {{ $po->cabang?->nama }}</div>
        @foreach($po->items as $b)
          @php $sisa = $service->sisa($b); @endphp
          @if($sisa > 0)
            <div class="d-flex justify-content-between mt-1"><span>{{ $b->produk?->nama }}</span><span class="fw-semibold">Sisa: {{ $n($sisa) }} {{ $b->satuan }}</span></div>
          @endif
        @endforeach
        @if($bolehTerima)<a class="pp-btn pp-block mt-3" href="{{ route('procurement.gr.create', $po->id) }}"><i class="bi bi-box-seam"></i> Input Penerimaan Barang (GR)</a>@endif
      </div>
    @empty
      <div class="pp-empty"><i class="bi bi-check2-circle"></i>Tidak ada PO yang menunggu kedatangan barang.</div>
    @endforelse
  </div>

  <div class="pp-card">
    <h2>Riwayat Penerimaan</h2>
    @forelse($riwayat as $gr)
      <a class="pp-list-item" href="{{ route('procurement.gr.show', $gr->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $gr->nomor_penerimaan }}</span>
          <span class="pp-status {{ $gr->dibatalkan() ? 'pp-status-gagal' : 'pp-status-sukses' }}">{{ $gr->dibatalkan() ? 'Dibatalkan' : 'Diposting' }}</span></div>
        <div class="pp-muted">PO {{ $gr->pesananPembelian?->nomor_po }} • {{ $gr->pesananPembelian?->pemasok?->nama }} • {{ $gr->tanggal_penerimaan?->format('d/m/Y') }}</div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-inbox"></i>Belum ada penerimaan.</div>
    @endforelse
    {{ $riwayat->links() }}
  </div>
@endsection
