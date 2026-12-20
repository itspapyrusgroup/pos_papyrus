@extends('procurement.layouts.app')
@section('title', 'Terima Barang')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); @endphp

@section('content')
  <div class="pp-title">Terima Barang — {{ $po->nomor_po }}</div>
  <form method="POST" action="{{ route('procurement.gr.store', $po->id) }}" enctype="multipart/form-data" data-konfirmasi="Posting GR? Stok gudang akan bertambah dan tidak bisa diedit (hanya dibatalkan).">
    @csrf
    <div class="pp-card">
      <div class="pp-muted mb-2">Vendor <b class="text-dark">{{ $po->pemasok->nama }}</b> • Tujuan stok <b class="text-dark">{{ $po->cabang?->nama }}</b>
        @if($toleransi > 0) • toleransi kelebihan {{ $toleransi }}%@endif</div>
      <div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label">Tanggal terima *</label><input type="date" class="form-control" name="tanggal_penerimaan" value="{{ old('tanggal_penerimaan', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="col-6 col-md-3"><label class="form-label">No. surat jalan</label><input class="form-control" name="nomor_surat_jalan" value="{{ old('nomor_surat_jalan') }}" maxlength="50"></div>
        <div class="col-6 col-md-3"><label class="form-label">Foto surat jalan</label><input class="form-control" type="file" name="foto_surat_jalan" accept="image/*,application/pdf" capture="environment"></div>
        <div class="col-6 col-md-3"><label class="form-label">Foto barang</label><input class="form-control" type="file" name="foto_barang" accept="image/*" capture="environment"></div>
        <div class="col-12"><label class="form-label">Catatan</label><textarea class="form-control" name="catatan" rows="1">{{ old('catatan') }}</textarea></div>
      </div>
    </div>

    <div class="pp-card">
      <h2>Barang</h2>
      @foreach($po->items as $b)
        @php $sebelumnya = $service->diterima($b->id); $sisa = $service->sisa($b); @endphp
        <div class="pp-item">
          <div class="d-flex justify-content-between flex-wrap gap-2"><b>{{ $b->produk?->nama }}</b>
            <span class="pp-muted">Dipesan {{ $n($b->qty) }} {{ $b->satuan }} • sudah diterima {{ $n($sebelumnya) }} • <b>sisa {{ $n($sisa) }}</b></span></div>
          <div class="row g-2 mt-1">
            <div class="col-6 col-md-2"><label class="form-label">Diterima (lolos QC)</label>
              <input class="form-control" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $b->id }}][qty]" value="{{ old("baris.{$b->id}.qty", $sisa > 0 ? $n($sisa) : 0) }}"></div>
            <div class="col-6 col-md-2"><label class="form-label">Reject QC</label>
              <input class="form-control" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $b->id }}][reject]" value="{{ old("baris.{$b->id}.reject", 0) }}"></div>
            <div class="col-12 col-md-8"><label class="form-label">Alasan reject <span class="pp-muted">(wajib bila ada reject)</span></label>
              <input class="form-control" name="baris[{{ $b->id }}][alasan_reject]" maxlength="255" value="{{ old("baris.{$b->id}.alasan_reject") }}"></div>
            <div class="col-6 col-md-3"><label class="form-label">Batch (opsional)</label><input class="form-control" name="baris[{{ $b->id }}][batch]" maxlength="50"></div>
            <div class="col-6 col-md-3"><label class="form-label">Expired (opsional)</label><input class="form-control" type="date" name="baris[{{ $b->id }}][expired_date]"></div>
            <div class="col-12 col-md-6"><label class="form-label">Catatan baris</label><input class="form-control" name="baris[{{ $b->id }}][catatan]" maxlength="500"></div>
          </div>
        </div>
      @endforeach
    </div>

    <div class="pp-sticky-actions">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.gr.index') }}">Batal</a>
      <button class="pp-btn" type="submit">Posting GR</button>
    </div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection
