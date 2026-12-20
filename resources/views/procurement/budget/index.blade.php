@extends('procurement.layouts.app')
@section('title', 'Budget')
@php
  $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
  $prev = \Carbon\Carbon::createFromFormat('Y-m-d', $periode . '-01')->subMonth()->format('Y-m');
@endphp

@section('content')
  <form method="GET" class="pp-card">
    <div class="d-flex flex-wrap gap-2 align-items-end justify-content-between">
      <div class="d-flex flex-wrap gap-2 align-items-end">
        <div><label class="form-label">Periode</label><input type="month" name="periode" class="form-control" value="{{ $periode }}" onchange="this.form.submit()"></div>
        <div><label class="form-label">Badan usaha</label><select name="perusahaan_id" class="form-select" onchange="this.form.submit()"><option value="">Semua</option>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected($perusahaanId === $p->id)>{{ $p->kode }} — {{ $p->nama }}</option>@endforeach</select></div>
      </div>
      <div class="pp-muted">Mode saat melewati pagu: <b class="text-dark">{{ $mode === 'block' ? 'Blokir (kecuali izin override)' : 'Peringatan saja' }}</b> <span class="small">(env PROCUREMENT_BUDGET_MODE)</span></div>
    </div>
  </form>

  <div class="pp-card">
    <h2>Realisasi vs Pagu — {{ \Carbon\Carbon::createFromFormat('Y-m-d', $periode . '-01')->translatedFormat('F Y') }}</h2>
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

  <div class="pp-card p-0 table-responsive">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3"><h2 class="mb-0">Pagu Periode Ini</h2>
      @if($bolehKelola)
        <div class="d-flex gap-2">
          <form method="POST" action="{{ route('procurement.budget.salin') }}" data-konfirmasi="Salin semua pagu dari {{ $prev }} ke {{ $periode }}? Baris yang sudah ada dilewati.">@csrf<input type="hidden" name="dari" value="{{ $prev }}"><input type="hidden" name="ke" value="{{ $periode }}"><button class="pp-btn pp-ghost" type="submit"><i class="bi bi-files"></i> Salin dari {{ $prev }}</button></form>
          <button class="pp-btn" type="button" data-bs-toggle="modal" data-bs-target="#modalPagu"><i class="bi bi-plus-lg"></i> Tambah Pagu</button>
        </div>
      @endif
    </div>
    <table class="table align-middle mb-0">
      <thead><tr><th>Badan Usaha</th><th>Kategori</th><th>Cabang</th><th class="text-end">Pagu</th><th>Catatan</th>@if($bolehKelola)<th></th>@endif</tr></thead>
      <tbody>
      @forelse($baris as $b)
        <tr>
          <td>{{ $b->perusahaan?->kode }}</td><td>{{ $b->kategori?->nama }}</td><td>{{ $b->cabang?->nama ?? 'Semua cabang' }}</td>
          @if($bolehKelola)
            <td class="text-end" style="width:200px"><input form="u{{ $b->id }}" type="number" name="nominal" step="1" min="0" class="form-control text-end" value="{{ (int) $b->nominal }}"></td>
            <td><input form="u{{ $b->id }}" name="catatan" class="form-control" value="{{ $b->catatan }}" maxlength="255"></td>
            <td class="text-end text-nowrap"><button form="u{{ $b->id }}" class="pp-btn pp-ghost py-0 px-2" style="min-height:34px" title="Simpan"><i class="bi bi-check2"></i></button>
              <button form="d{{ $b->id }}" class="pp-btn pp-ghost py-0 px-2" style="min-height:34px;color:#dc2626" title="Hapus"><i class="bi bi-trash"></i></button></td>
          @else
            <td class="text-end">{{ $rp($b->nominal) }}</td><td class="pp-muted">{{ $b->catatan }}</td>
          @endif
        </tr>
      @empty
        <tr><td colspan="6"><div class="pp-empty"><i class="bi bi-wallet2"></i>Belum ada pagu pada periode ini.</div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>

  @if($bolehKelola)
    @foreach($baris as $b)
      <form id="u{{ $b->id }}" method="POST" action="{{ route('procurement.budget.update', $b->id) }}">@csrf @method('PUT')</form>
      <form id="d{{ $b->id }}" method="POST" action="{{ route('procurement.budget.destroy', $b->id) }}" data-konfirmasi="Hapus pagu ini?">@csrf @method('DELETE')</form>
    @endforeach
    <div class="modal fade" id="modalPagu" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('procurement.budget.store') }}">@csrf
      <input type="hidden" name="periode" value="{{ $periode }}">
      <div class="modal-header"><h5 class="modal-title">Tambah Pagu — {{ $periode }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-12"><label class="form-label">Badan usaha *</label><select name="perusahaan_id" class="form-select" required>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected($perusahaanId === $p->id)>{{ $p->kode }} — {{ $p->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Kategori budget *</label><select name="kategori_budget_id" class="form-select" required>@foreach($kategori as $k)<option value="{{ $k->id }}">{{ $k->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Cabang <span class="pp-muted">(kosong = berlaku semua cabang)</span></label><select name="cabang_id" class="form-select"><option value="">Semua cabang</option>@foreach($cabang as $c)<option value="{{ $c->id }}">{{ $c->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Nominal pagu (Rp) *</label><input type="number" inputmode="numeric" name="nominal" class="form-control" min="0" step="1" required></div>
        <div class="col-12"><label class="form-label">Catatan</label><input name="catatan" class="form-control" maxlength="255"></div>
      </div>
      <div class="modal-footer"><button class="pp-btn" type="submit">Simpan</button></div></form></div></div>
  @endif
@endsection
