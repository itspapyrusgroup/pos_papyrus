@extends('procurement.layouts.app')
@section('title', 'Kartu Stok')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp

@section('content')
  <div class="pp-title">{{ $produk->nama }} <small>{{ $produk->kode }} • {{ $cabang?->nama }}</small>
    <form method="GET" class="ms-auto"><select name="cabang_id" class="form-select" onchange="this.form.submit()" aria-label="Cabang">@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected($cabangId === $c->id)>{{ $c->nama }}</option>@endforeach</select></form></div>
  <div class="pp-card p-0 table-responsive d-none d-md-block">
    <table class="table align-middle mb-0">
      <thead><tr><th>Tanggal</th><th>Tipe</th><th>Referensi</th><th class="text-end">Masuk</th><th class="text-end">Keluar</th><th class="text-end">Saldo</th><th>Catatan</th></tr></thead>
      <tbody>
      @forelse($mutasi as $m)
        <tr><td class="text-nowrap">{{ $m->tanggal_mutasi?->format('d/m/Y H:i') }}</td><td><span class="pp-tag">{{ $m->tipe_mutasi }}</span></td><td class="pp-muted">{{ $m->referensi_tipe }} #{{ $m->referensi_id }}</td>
          <td class="text-end text-success">{{ $m->qty_masuk > 0 ? '+' . $n($m->qty_masuk) : '' }}</td><td class="text-end text-danger">{{ $m->qty_keluar > 0 ? '−' . $n($m->qty_keluar) : '' }}</td>
          <td class="text-end"><b>{{ $n($m->saldo_akhir) }}</b></td><td class="pp-muted">{{ $m->catatan }}</td></tr>
      @empty
        <tr><td colspan="7"><div class="pp-empty"><i class="bi bi-journal"></i>Belum ada mutasi.</div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>

  <div class="d-md-none">
    @forelse($mutasi as $m)
      <div class="pp-card">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div><b>{{ $m->tanggal_mutasi?->format('d/m/Y H:i') }}</b><div class="pp-muted small">{{ $m->referensi_tipe }} #{{ $m->referensi_id }}</div></div>
          <span class="pp-tag">{{ $m->tipe_mutasi }}</span>
        </div>
        <div class="row g-2 mt-2 small">
          <div class="col-4"><div class="pp-muted">Masuk</div><b class="text-success">{{ $m->qty_masuk > 0 ? '+' . $n($m->qty_masuk) : '-' }}</b></div>
          <div class="col-4"><div class="pp-muted">Keluar</div><b class="text-danger">{{ $m->qty_keluar > 0 ? '−' . $n($m->qty_keluar) : '-' }}</b></div>
          <div class="col-4"><div class="pp-muted">Saldo</div><b>{{ $n($m->saldo_akhir) }}</b></div>
        </div>
        @if($m->catatan)<div class="pp-muted small mt-1">{{ $m->catatan }}</div>@endif
      </div>
    @empty
      <div class="pp-card pp-empty"><i class="bi bi-journal"></i>Belum ada mutasi.</div>
    @endforelse
  </div>

  {{ $mutasi->links() }}
@endsection
