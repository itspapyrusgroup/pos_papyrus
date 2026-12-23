@extends('procurement.layouts.app')
@section('title', 'Budget')
@php
  $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
  $tglPeriode = \Carbon\Carbon::createFromFormat('Y-m-d', $periode . '-01');
  $prev = $tglPeriode->copy()->subMonth()->format('Y-m');
  $prevLabel = $tglPeriode->copy()->subMonth()->translatedFormat('F Y');
  $periodeLabel = $tglPeriode->translatedFormat('F Y');
@endphp

@section('content')
  <form method="GET" class="pp-card">
    <div class="d-flex flex-wrap gap-2 align-items-end justify-content-between">
      <div class="d-flex flex-wrap gap-2 align-items-end">
        <div><label class="form-label" for="filterPeriode">Periode</label><input type="month" id="filterPeriode" name="periode" class="form-control" value="{{ $periode }}" onchange="this.form.submit()"></div>
        <div><label class="form-label" for="filterPerusahaan">Badan usaha</label><select id="filterPerusahaan" name="perusahaan_id" class="form-select" onchange="this.form.submit()"><option value="">Semua</option>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected($perusahaanId === $p->id)>{{ $p->kode }} — {{ $p->nama }}</option>@endforeach</select></div>
      </div>
      <div class="pp-muted">Jika melewati pagu: <b class="text-dark">{{ $mode === 'block' ? 'pembuatan PR diblokir (kecuali ada izin override)' : 'hanya peringatan, PR tetap bisa diajukan' }}</b></div>
    </div>
  </form>

  <div class="pp-card">
    <h2>Realisasi vs Pagu — {{ $tglPeriode->translatedFormat('F Y') }}</h2>
    <div class="pp-muted mb-3">Komitmen = PO yang sudah diterbitkan. Aktual = barang yang sudah diterima (GR).</div>
    @forelse($ringkasan as $r)
      @php $pct = $r['persen']; $warna = $pct === null ? '#94a3b8' : ($pct > 100 ? '#dc2626' : ($pct >= 80 ? '#f59e0b' : '#059669')); @endphp
      <div class="mb-3">
        <div class="d-flex justify-content-between flex-wrap gap-1"><b>{{ $r['nama'] }}</b>
          <span>{{ $rp($r['komitmen']) }} <span class="pp-muted">/ {{ $r['pagu'] === null ? 'tanpa pagu' : $rp($r['pagu']) }}</span> @if($pct !== null)<b style="color:{{ $warna }}">{{ $pct }}%</b>@endif</span></div>
        <div class="pp-progress mt-1"><span style="width:{{ min($pct ?? 0, 100) }}%;background:{{ $warna }}"></span></div>
        <div class="pp-muted small">Aktual diterima: {{ $rp($r['aktual']) }} @if($r['sisa'] !== null)• Sisa: <b style="color:{{ $r['sisa'] < 0 ? '#dc2626' : '#059669' }}">{{ $rp($r['sisa']) }}</b>@endif</div>
      </div>
    @empty
      <div class="pp-empty"><i class="bi bi-wallet2"></i>Belum ada pagu atau transaksi pada periode ini.</div>
    @endforelse
  </div>

  <div class="pp-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="mb-0">Pagu Periode Ini</h2>
      @if($bolehKelola)
        <div class="d-flex flex-wrap gap-2">
          <form method="POST" action="{{ route('procurement.budget.salin') }}" data-konfirmasi="Salin semua pagu dari {{ $prevLabel }} ke {{ $periodeLabel }}? Baris yang sudah ada dilewati.">@csrf
            <input type="hidden" name="dari" value="{{ $prev }}"><input type="hidden" name="ke" value="{{ $periode }}">
            <button class="pp-btn pp-ghost" type="submit"><i class="bi bi-files"></i> Salin dari {{ $prevLabel }}</button></form>
          <button class="pp-btn" type="button" data-bs-toggle="modal" data-bs-target="#modalPagu"><i class="bi bi-plus-lg"></i> Tambah Pagu</button>
        </div>
      @endif
    </div>

    @if($baris->isEmpty())
      <div class="pp-empty"><i class="bi bi-wallet2"></i>Belum ada pagu pada periode ini.</div>
    @else
      <div class="pp-grid pp-2">
        @foreach($baris as $b)
          <div class="pp-item mb-0">
            <div><b>{{ $b->kategori?->nama }}</b><div class="pp-muted">{{ $b->perusahaan?->kode }} • {{ $b->cabang?->nama ?? 'Semua cabang' }}</div></div>
            @if($bolehKelola)
              <div class="row g-2 mt-1">
                <div class="col-6"><label class="form-label" for="nominalPagu{{ $b->id }}">Pagu (Rp)</label>
                  <input form="u{{ $b->id }}" id="nominalPagu{{ $b->id }}" type="number" name="nominal" step="1" min="0" inputmode="numeric" class="form-control text-end" value="{{ (int) $b->nominal }}"></div>
                <div class="col-6"><label class="form-label" for="catatanPagu{{ $b->id }}">Catatan</label>
                  <input form="u{{ $b->id }}" id="catatanPagu{{ $b->id }}" name="catatan" class="form-control" value="{{ $b->catatan }}" maxlength="255"></div>
              </div>
              <div class="d-flex flex-wrap gap-2 mt-3">
                <button form="u{{ $b->id }}" class="pp-btn pp-ok" type="submit" aria-label="Simpan pagu {{ $b->kategori?->nama }}"><i class="bi bi-check2"></i> Simpan</button>
                <button form="d{{ $b->id }}" class="pp-btn pp-danger" type="submit" aria-label="Hapus pagu {{ $b->kategori?->nama }}"><i class="bi bi-trash"></i> Hapus</button>
              </div>
            @else
              <div class="fw-bold fs-5 mt-2">{{ $rp($b->nominal) }}</div>
              @if($b->catatan)<div class="pp-muted">{{ $b->catatan }}</div>@endif
            @endif
          </div>
        @endforeach
      </div>
    @endif
  </div>

  @if($bolehKelola)
    @foreach($baris as $b)
      <form id="u{{ $b->id }}" method="POST" action="{{ route('procurement.budget.update', $b->id) }}">@csrf @method('PUT')</form>
      <form id="d{{ $b->id }}" method="POST" action="{{ route('procurement.budget.destroy', $b->id) }}" data-konfirmasi="Hapus pagu ini?">@csrf @method('DELETE')</form>
    @endforeach
    <div class="modal fade" id="modalPagu" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('procurement.budget.store') }}">@csrf
      <input type="hidden" name="periode" value="{{ $periode }}">
      <div class="modal-header"><h5 class="modal-title">Tambah Pagu — {{ $periodeLabel }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body row g-2">
        <div class="col-12"><label class="form-label" for="modalPerusahaan">Badan usaha *</label><select id="modalPerusahaan" name="perusahaan_id" class="form-select" required>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected($perusahaanId === $p->id)>{{ $p->kode }} — {{ $p->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="modalKategori">Kategori budget *</label><select id="modalKategori" name="kategori_budget_id" class="form-select" required>@foreach($kategori as $k)<option value="{{ $k->id }}">{{ $k->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="modalCabang">Cabang <span class="pp-muted">(kosong = berlaku semua cabang)</span></label><select id="modalCabang" name="cabang_id" class="form-select"><option value="">Semua cabang</option>@foreach($cabang as $c)<option value="{{ $c->id }}">{{ $c->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="modalNominal">Nominal pagu (Rp) *</label><input id="modalNominal" type="number" inputmode="numeric" name="nominal" class="form-control" min="0" step="1" required></div>
        <div class="col-12"><label class="form-label" for="modalCatatan">Catatan</label><input id="modalCatatan" name="catatan" class="form-control" maxlength="255"></div>
      </div>
      <div class="modal-footer"><button class="pp-btn" type="submit">Simpan</button></div></form></div></div>
  @endif
@endsection
