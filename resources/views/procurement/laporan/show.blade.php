@extends('procurement.layouts.app')
@section('title', $hasil['judul'])
@php
  $rp = fn ($v) => $v === null ? '-' : 'Rp ' . number_format((float) $v, 0, ',', '.');
  $angka = fn ($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $fmt = fn ($v, $tipe) => match ($tipe) { 'rp' => $rp($v), 'angka' => $angka($v), 'persen' => $v === null ? '-' : $angka($v) . '%', default => $v };
  $query = request()->query();
  $tampil = array_slice($hasil['baris'], 0, $batas);
@endphp

@section('content')
  <div class="pp-title">{{ $hasil['judul'] }} <small>{{ count($hasil['baris']) }} baris</small>
    <span class="ms-auto d-flex gap-2">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.laporan.export', [$kode, 'xlsx']) }}{{ $query ? '?' . http_build_query($query) : '' }}"><i class="bi bi-file-earmark-excel"></i> Excel</a>
      <a class="pp-btn pp-ghost" href="{{ route('procurement.laporan.export', [$kode, 'csv']) }}{{ $query ? '?' . http_build_query($query) : '' }}"><i class="bi bi-filetype-csv"></i> CSV</a>
    </span></div>

  <form method="GET" class="pp-card">
    <div class="row g-2 align-items-end">
      @if($perlu['tanggal'])
        <div class="col-6 col-md-2"><label class="form-label" for="lapDari">Dari</label><input type="date" id="lapDari" name="dari" class="form-control" value="{{ $f['dari'] ?? '' }}"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="lapSampai">Sampai</label><input type="date" id="lapSampai" name="sampai" class="form-control" value="{{ $f['sampai'] ?? '' }}"></div>
      @endif
      @if($perlu['periode'])<div class="col-6 col-md-2"><label class="form-label" for="lapPeriode">Periode</label><input type="month" id="lapPeriode" name="periode" class="form-control" value="{{ $f['periode'] ?? now()->format('Y-m') }}"></div>@endif
      <div class="col-6 col-md-2"><label class="form-label" for="lapPerusahaan">Badan usaha</label><select id="lapPerusahaan" name="perusahaan_id" class="form-select"><option value="">Semua</option>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected(($f['perusahaan_id'] ?? null) == $p->id)>{{ $p->kode }}</option>@endforeach</select></div>
      <div class="col-6 col-md-2"><label class="form-label" for="lapCabang">Cabang</label><select id="lapCabang" name="cabang_id" class="form-select"><option value="">Semua</option>@foreach($cabang as $c)<option value="{{ $c->id }}" @selected(($f['cabang_id'] ?? null) == $c->id)>{{ $c->nama }}</option>@endforeach</select></div>
      @if($perlu['dimensi'])<div class="col-6 col-md-2"><label class="form-label" for="lapDimensi">Kelompokkan per</label><select id="lapDimensi" name="dimensi" class="form-select">@foreach($dimensi as $k => $l)<option value="{{ $k }}" @selected(($hasil['dimensi'] ?? 'supplier') === $k)>{{ $l }}</option>@endforeach</select></div>@endif
      @if($perlu['barang'])<div class="col-6 col-md-2"><label class="form-label" for="lapQ">Kode / nama barang</label><input id="lapQ" name="q" class="form-control" value="{{ $f['q'] ?? '' }}"></div>@endif
      @if($perlu['pemasok'])<div class="col-6 col-md-2"><label class="form-label" for="lapPemasok">Supplier</label><select id="lapPemasok" name="pemasok_id" class="form-select"><option value="">Semua</option>@foreach($pemasok as $s)<option value="{{ $s->id }}" @selected(($f['pemasok_id'] ?? null) == $s->id)>{{ $s->nama }}</option>@endforeach</select></div>@endif
      <div class="col-6 col-md-2"><button class="pp-btn pp-block" type="submit"><i class="bi bi-funnel"></i> Terapkan</button></div>
    </div>
  </form>

  @if(!empty($hasil['grafik']) && count($hasil['grafik']['nilai']) > 1)
    @php
      $n = $hasil['grafik']['nilai']; $lab = $hasil['grafik']['label'];
      $min = min($n); $max = max($n); $rentang = max($max - $min, 1);
      $pts = collect($n)->map(fn ($v, $i) => round(30 + $i * (540 / (count($n) - 1)), 1) . ',' . round(130 - (($v - $min) / $rentang) * 100, 1))->implode(' ');
    @endphp
    <div class="pp-card"><h2>{{ $hasil['grafik']['judul'] }}</h2>
      <svg viewBox="0 0 600 160" role="img" aria-label="Tren harga" style="width:100%;height:auto"><polyline fill="none" stroke="#059669" stroke-width="2.5" points="{{ $pts }}"/>
        @foreach($n as $i => $v)@php $x = 30 + $i * (540 / (count($n) - 1)); $y = 130 - (($v - $min) / $rentang) * 100; @endphp
          <circle cx="{{ $x }}" cy="{{ $y }}" r="4" fill="#059669"><title>{{ $lab[$i] }}: {{ $rp($v) }}</title></circle>
          <text x="{{ $x }}" y="152" font-size="10" text-anchor="middle" fill="#64748b">{{ $lab[$i] }}</text>@endforeach
      </svg></div>
  @endif

  @if(!empty($hasil['rata']))
    <div class="pp-card d-flex flex-wrap gap-4"><b>Rata-rata (hari):</b>@foreach($hasil['rata'] as $i => $v)<span>{{ $hasil['kolom'][$i][0] }}: <b>{{ $v ?? '-' }}</b></span>@endforeach</div>
  @endif

  <div class="pp-card p-0 table-responsive d-none d-md-block">
    <table class="table align-middle mb-0">
      <thead><tr>@foreach($hasil['kolom'] as [$nama, $tipe])<th class="{{ in_array($tipe, ['rp', 'angka', 'persen']) ? 'text-end' : '' }}">{{ $nama }}</th>@endforeach</tr></thead>
      <tbody>
      @forelse($tampil as $baris)
        <tr>@foreach($baris as $i => $v)@php $tipe = $hasil['kolom'][$i][1]; @endphp<td class="{{ in_array($tipe, ['rp', 'angka', 'persen']) ? 'text-end' : '' }}">{{ $fmt($v, $tipe) }}</td>@endforeach</tr>
      @empty
        <tr><td colspan="{{ count($hasil['kolom']) }}"><div class="pp-empty"><i class="bi bi-file-earmark-bar-graph"></i>Tidak ada data untuk filter ini.</div></td></tr>
      @endforelse
      </tbody>
      @if(!empty($hasil['total']))
        <tfoot><tr class="fw-bold">@foreach($hasil['kolom'] as $i => [$nama, $tipe])<td class="{{ in_array($tipe, ['rp', 'angka', 'persen']) ? 'text-end' : '' }}">@if($i === 0)Total @elseif(isset($hasil['total'][$i])){{ $fmt($hasil['total'][$i], $tipe) }}@endif</td>@endforeach</tr></tfoot>
      @endif
    </table>
  </div>

  <div class="d-md-none">
    @forelse($tampil as $baris)
      <div class="pp-card">
        @foreach($baris as $i => $v)
          @php [$nama, $tipe] = $hasil['kolom'][$i]; @endphp
          <div class="d-flex justify-content-between align-items-start gap-2 py-1 border-bottom">
            <span class="pp-muted">{{ $nama }}</span><b class="text-end">{{ $fmt($v, $tipe) }}</b>
          </div>
        @endforeach
      </div>
    @empty
      <div class="pp-card pp-empty"><i class="bi bi-file-earmark-bar-graph"></i>Tidak ada data untuk filter ini.</div>
    @endforelse
    @if(!empty($hasil['total']))
      <div class="pp-card">
        <div class="fw-bold mb-1">Total</div>
        @foreach($hasil['kolom'] as $i => [$nama, $tipe])
          @if($i === 0 || !isset($hasil['total'][$i])) @continue @endif
          <div class="d-flex justify-content-between align-items-start gap-2 py-1 border-bottom">
            <span class="pp-muted">{{ $nama }}</span><b class="text-end">{{ $fmt($hasil['total'][$i], $tipe) }}</b>
          </div>
        @endforeach
      </div>
    @endif
  </div>
  @if(count($hasil['baris']) > $batas)<div class="pp-muted mb-4">Menampilkan {{ $batas }} baris pertama. Ekspor Excel/CSV memuat seluruh {{ count($hasil['baris']) }} baris.</div>@endif
@endsection
