@extends('procurement.layouts.app')
@section('title', 'Catat Faktur Vendor')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp

@section('content')
  <div class="pp-title">Faktur Vendor — {{ $po->nomor_po }}</div>
  <form method="POST" action="{{ route('procurement.tagihan.store', $po->id) }}" data-konfirmasi="Simpan faktur vendor ini?">
    @csrf
    <div class="pp-card">
      <div class="pp-muted mb-2">Vendor <b class="text-dark">{{ $po->pemasok?->nama }}</b>@if($po->pemasok?->credit_terms_hari) • termin {{ $po->pemasok->credit_terms_hari }} hari (jatuh tempo diisi otomatis bila kosong)@endif</div>
      <div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label">Tanggal faktur *</label><input type="date" class="form-control" name="tanggal_faktur" value="{{ old('tanggal_faktur', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="col-6 col-md-3"><label class="form-label">Jatuh tempo</label><input type="date" class="form-control" name="jatuh_tempo" value="{{ old('jatuh_tempo') }}"></div>
        <div class="col-12 col-md-6"><label class="form-label">No. faktur dari vendor</label><input class="form-control" name="nomor_faktur_supplier" maxlength="60" value="{{ old('nomor_faktur_supplier') }}" placeholder="Mencegah faktur ganda"></div>
      </div>
    </div>

    <div class="pp-card">
      <h2 class="mb-0">Barang yang ditagih</h2>
      <div class="pp-muted mb-2">Qty maksimal = diterima − retur − sudah difakturkan. Harga berbeda &gt; {{ $toleransi }}% dari PO wajib diberi alasan.</div>
      @foreach($baris as $b)
        <div class="pp-item">
          <div class="d-flex justify-content-between flex-wrap gap-2"><b>{{ $b['nama'] }}</b>
            <span class="pp-muted">Diterima {{ $n($b['diterima']) }} • retur {{ $n($b['retur']) }} • difaktur {{ $n($b['difaktur']) }} • <b>sisa {{ $n($b['sisa']) }}</b> {{ $b['satuan'] }} • harga PO {{ $rp($b['harga_po']) }}</span></div>
          <div class="row g-2 mt-1">
            <div class="col-6"><label class="form-label">Qty ditagih</label>
              <input class="form-control" type="number" inputmode="decimal" step="any" min="0" max="{{ $b['sisa'] }}" name="baris[{{ $b['produk_id'] }}][qty]" value="{{ old("baris.{$b['produk_id']}.qty", $b['sisa'] > 0 ? $n($b['sisa']) : 0) }}" @disabled($b['sisa'] <= 0)></div>
            <div class="col-6"><label class="form-label">Harga satuan (faktur)</label>
              <input class="form-control" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $b['produk_id'] }}][harga]" value="{{ old("baris.{$b['produk_id']}.harga", $n($b['harga_po'])) }}" @disabled($b['sisa'] <= 0)></div>
          </div>
        </div>
      @endforeach
      <div class="row g-2 mt-2">
        <div class="col-12 col-md-6"><label class="form-label">Alasan selisih harga <span class="pp-muted">(wajib bila harga menyimpang)</span></label><input class="form-control" name="alasan_selisih" maxlength="500" value="{{ old('alasan_selisih') }}"></div>
        <div class="col-12 col-md-6"><label class="form-label">Catatan</label><input class="form-control" name="catatan" maxlength="1000" value="{{ old('catatan') }}"></div>
      </div>
    </div>

    <div class="pp-sticky-actions">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.tagihan.pilih-po') }}">Batal</a>
      <button class="pp-btn" type="submit">Simpan Faktur</button>
    </div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection
