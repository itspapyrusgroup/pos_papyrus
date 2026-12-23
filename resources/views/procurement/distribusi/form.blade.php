@extends('procurement.layouts.app')
@section('title', 'Buat Distribusi')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); @endphp

@section('content')
  <div class="pp-title">Distribusi untuk {{ $pr->nomor_permintaan }}</div>
  <form method="POST" action="{{ route('procurement.distribusi.store', $pr->id) }}">
    @csrf
    <div class="pp-card">
      <div class="row g-2">
        <div class="col-12 col-md-6"><label class="form-label" for="gudangAsal">Gudang asal</label>
          <select class="form-select" id="gudangAsal" name="gudang_id">@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected(old('gudang_id', $gudangDefault) == $c->id)>{{ $c->nama }}</option>@endforeach</select></div>
        <div class="col-12 col-md-6"><label class="form-label" for="cabangTujuan">Cabang tujuan</label>
          <select class="form-select" id="cabangTujuan" name="cabang_tujuan_id">@foreach(\App\Models\Cabang::query()->where('status', true)->orderBy('nama')->get(['id', 'nama']) as $c)<option value="{{ $c->id }}" @selected(old('cabang_tujuan_id', $pr->cabang_id) == $c->id)>{{ $c->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="catatanDistribusi">Catatan</label><textarea class="form-control" id="catatanDistribusi" name="catatan" rows="1">{{ old('catatan') }}</textarea></div>
      </div>
      <div class="pp-muted mt-2">Bila gudang asal sama dengan cabang tujuan, tidak ada perpindahan stok — hanya konfirmasi penerimaan.</div>
    </div>
    <div class="pp-card"><h2>Barang</h2>
      @foreach($items as $i)
        @php $sisa = $svc->sisaDistribusi($i); @endphp
        <div class="pp-item d-flex justify-content-between align-items-center gap-3 flex-wrap">
          <div><b>{{ $i->namaTampil() }}</b><div class="pp-muted">Diterima di gudang {{ $n($i->qty_diterima) }} • terdistribusi {{ $n($i->qty_didistribusi) }} • <b>tersedia {{ $n($sisa) }}</b> {{ $i->satuan }}</div></div>
          <div style="width:140px"><label class="form-label" for="qtyKirim{{ $i->id }}">Qty kirim</label>
            <input class="form-control" id="qtyKirim{{ $i->id }}" type="number" inputmode="decimal" step="any" min="0" max="{{ $sisa }}" name="qty[{{ $i->id }}]" value="{{ old("qty.{$i->id}", $n($sisa)) }}"></div>
        </div>
      @endforeach
    </div>
    <div class="pp-sticky-actions"><a class="pp-btn pp-ghost" href="{{ route('procurement.distribusi.index') }}">Batal</a><button class="pp-btn" type="submit">Simpan Draft</button></div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection
