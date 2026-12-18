@extends('procurement.layouts.app')
@section('title', 'Tagihan & Hutang')
@php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); $t = $hutang['total']; $bolehKelola = auth()->user()->hasPermission('procurement.tagihan.manage'); @endphp

@section('content')
  <div class="pp-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <h2 class="mb-0">Hutang ke Vendor</h2>
      @if($bolehKelola)<a class="pp-btn" href="{{ route('procurement.tagihan.pilih-po') }}"><i class="bi bi-plus-lg"></i> Catat Faktur Vendor</a>@endif
    </div>
    <div class="pp-grid pp-3 my-3">
      <div class="pp-kpi"><b>{{ $rp($t['total']) }}</b><span>Total hutang</span></div>
      <div class="pp-kpi"><b>{{ $rp($t['belum']) }}</b><span>Belum jatuh tempo</span></div>
      <div class="pp-kpi"><b class="text-danger">{{ $rp($t['d30'] + $t['d60'] + $t['d60plus']) }}</b><span>Lewat jatuh tempo</span></div>
    </div>
    @if($hutang['baris']->isNotEmpty())
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Vendor</th><th class="text-end">Belum JT</th><th class="text-end">1–30 hr</th><th class="text-end">31–60 hr</th><th class="text-end">&gt; 60 hr</th><th class="text-end">Total</th></tr></thead>
        <tbody>
        @foreach($hutang['baris'] as $r)
          <tr><td>{{ $r['pemasok'] }} <span class="pp-muted">({{ $r['jumlah'] }} faktur)</span></td>
            <td class="text-end">{{ $rp($r['belum']) }}</td><td class="text-end">{{ $rp($r['d30']) }}</td><td class="text-end">{{ $rp($r['d60']) }}</td>
            <td class="text-end {{ $r['d60plus'] > 0 ? 'text-danger fw-bold' : '' }}">{{ $rp($r['d60plus']) }}</td><td class="text-end fw-bold">{{ $rp($r['total']) }}</td></tr>
        @endforeach
        </tbody></table></div>
    @else
      <div class="pp-empty"><i class="bi bi-check2-circle"></i>Tidak ada hutang berjalan.</div>
    @endif
  </div>

  <div class="pp-card">
    <h2>Daftar Faktur</h2>
    <form class="row g-2 mb-3" method="GET">
      <div class="col-12 col-md-6"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Cari no. faktur / no. faktur vendor / nama vendor"></div>
      <div class="col-8 col-md-4"><select class="form-select" name="status">
        @foreach(['' => 'Semua status', 'belum' => 'Belum lunas', 'jatuh_tempo' => 'Lewat jatuh tempo', 'lunas' => 'Lunas', 'batal' => 'Dibatalkan'] as $k => $v)
          <option value="{{ $k }}" @selected(request('status', '') === $k)>{{ $v }}</option>@endforeach</select></div>
      <div class="col-4 col-md-2"><button class="pp-btn pp-block" type="submit">Cari</button></div>
    </form>
    @forelse($faktur as $f)
      <a class="pp-list-item" href="{{ route('procurement.tagihan.show', $f->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $f->nomor_faktur }}</span><span class="pp-status {{ $f->kelasStatus() }}">{{ $f->labelStatus() }}</span></div>
        <div class="pp-muted">{{ $f->pemasok?->nama }} • PO {{ $f->pesananPembelian?->nomor_po }} • {{ $f->tanggal_faktur?->format('d/m/Y') }}
          @if($f->jatuh_tempo) • JT {{ $f->jatuh_tempo->format('d/m/Y') }}@endif @if($f->lewatTempo())<b class="text-danger"> • terlambat</b>@endif</div>
        <div class="pp-row"><span>{{ $f->nomor_faktur_supplier ? 'Faktur vendor ' . $f->nomor_faktur_supplier : '' }}</span><b>{{ $rp($f->total) }} <span class="pp-muted fw-normal">(sisa {{ $rp($f->sisa()) }})</span></b></div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-receipt"></i>Belum ada faktur.</div>
    @endforelse
    {{ $faktur->links() }}
  </div>
@endsection
