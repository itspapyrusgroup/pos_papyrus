@extends('procurement.layouts.app')
@section('title', 'Kartu Stok')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp

@section('content')
  <div class="pp-title">{{ $produk->nama }} <small>{{ $produk->kode }} • {{ $cabang?->nama }}</small>
    <form method="GET" class="ms-auto"><select name="cabang_id" class="form-select" onchange="this.form.submit()">@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected($cabangId === $c->id)>{{ $c->nama }}</option>@endforeach</select></form></div>
  <div class="pp-card p-0 table-responsive">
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
  {{ $mutasi->links() }}
@endsection
