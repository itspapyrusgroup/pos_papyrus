@extends('procurement.layouts.app')
@section('title', 'Catat Faktur Vendor')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp

@section('content')
  <div class="pp-title">Faktur Vendor — {{ $po->nomor_po }}</div>
  <form method="POST" id="formTagihan" action="{{ route('procurement.tagihan.store', $po->id) }}" data-konfirmasi="Simpan faktur vendor ini?">
    @csrf
    <div class="pp-card">
      <div class="pp-muted mb-2">Vendor <b class="text-dark">{{ $po->pemasok?->nama }}</b>@if($po->pemasok?->credit_terms_hari) • termin {{ $po->pemasok->credit_terms_hari }} hari (jatuh tempo diisi otomatis bila kosong)@endif</div>
      <div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label" for="tanggalFaktur">Tanggal faktur *</label><input type="date" class="form-control" id="tanggalFaktur" name="tanggal_faktur" value="{{ old('tanggal_faktur', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
        <div class="col-6 col-md-3"><label class="form-label" for="jatuhTempoFaktur">Jatuh tempo</label><input type="date" class="form-control" id="jatuhTempoFaktur" name="jatuh_tempo" value="{{ old('jatuh_tempo') }}"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="nomorFakturVendor">No. faktur dari vendor</label><input class="form-control" id="nomorFakturVendor" name="nomor_faktur_supplier" maxlength="60" value="{{ old('nomor_faktur_supplier') }}" placeholder="Mencegah faktur ganda"></div>
      </div>
    </div>

    <div class="pp-card">
      <h2 class="mb-0">Barang yang ditagih</h2>
      <div class="pp-muted mb-2">Qty maksimal = diterima − retur − sudah difakturkan. Harga berbeda &gt; {{ $toleransi }}% dari PO wajib diberi alasan.</div>
      @foreach($baris as $b)
        <div class="pp-item tagih-item" data-harga-po="{{ $b['harga_po'] }}" data-toleransi="{{ $toleransi }}">
          <div class="d-flex justify-content-between flex-wrap gap-2"><b>{{ $b['nama'] }}</b>
            <span class="pp-muted">Diterima {{ $n($b['diterima']) }} • retur {{ $n($b['retur']) }} • difaktur {{ $n($b['difaktur']) }} • <b>sisa {{ $n($b['sisa']) }}</b> {{ $b['satuan'] }} • harga PO {{ $rp($b['harga_po']) }}</span></div>
          <div class="row g-2 mt-1">
            <div class="col-6"><label class="form-label" for="qtyTagih{{ $b['produk_id'] }}">Qty ditagih</label>
              <input class="form-control js-qty-tagih" id="qtyTagih{{ $b['produk_id'] }}" type="number" inputmode="decimal" step="any" min="0" max="{{ $b['sisa'] }}" name="baris[{{ $b['produk_id'] }}][qty]" value="{{ old("baris.{$b['produk_id']}.qty", $b['sisa'] > 0 ? $n($b['sisa']) : 0) }}" @disabled($b['sisa'] <= 0)></div>
            <div class="col-6"><label class="form-label" for="hargaTagih{{ $b['produk_id'] }}">Harga satuan (faktur)</label>
              <input class="form-control js-harga-tagih" id="hargaTagih{{ $b['produk_id'] }}" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $b['produk_id'] }}][harga]" value="{{ old("baris.{$b['produk_id']}.harga", $n($b['harga_po'])) }}" @disabled($b['sisa'] <= 0)></div>
          </div>
        </div>
      @endforeach
      <div class="pp-total-bar mt-3"><span>Total Faktur</span><span id="totalFaktur">Rp 0</span></div>
      <div id="selisihInfo" class="pp-jalur" style="display:none"><i class="bi bi-exclamation-triangle"></i> Ada harga yang menyimpang lebih dari {{ $toleransi }}% dari PO — alasan selisih wajib diisi.</div>
      <div class="row g-2 mt-2">
        <div class="col-12 col-md-6"><label class="form-label" for="alasanSelisih">Alasan selisih harga <span class="pp-muted">(wajib bila harga menyimpang)</span></label><input class="form-control" id="alasanSelisih" name="alasan_selisih" maxlength="500" value="{{ old('alasan_selisih') }}"></div>
        <div class="col-12 col-md-6"><label class="form-label" for="catatanFaktur">Catatan</label><input class="form-control" id="catatanFaktur" name="catatan" maxlength="1000" value="{{ old('catatan') }}"></div>
      </div>
    </div>

    <div class="pp-sticky-actions">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.tagihan.pilih-po') }}">Batal</a>
      <button class="pp-btn" type="submit">Simpan Faktur</button>
    </div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection

@push('scripts')
<script>
  (function () {
    var form = document.getElementById('formTagihan');
    if (!form) { return; }
    function rp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    function hitung() {
      var total = 0, selisih = false;
      form.querySelectorAll('.tagih-item').forEach(function (row) {
        var q = parseFloat((row.querySelector('.js-qty-tagih') || {}).value) || 0;
        var h = parseFloat((row.querySelector('.js-harga-tagih') || {}).value) || 0;
        total += q * h;
        var hargaPo = parseFloat(row.dataset.hargaPo) || 0;
        var tol = parseFloat(row.dataset.toleransi) || 0;
        if (q > 0 && hargaPo > 0 && Math.abs(h - hargaPo) / hargaPo * 100 > tol) { selisih = true; }
      });
      var tf = document.getElementById('totalFaktur');
      if (tf) { tf.textContent = rp(total); }
      var info = document.getElementById('selisihInfo');
      if (info) { info.style.display = selisih ? '' : 'none'; }
      var alasan = document.getElementById('alasanSelisih');
      if (alasan) { alasan.required = selisih; }
    }
    form.addEventListener('input', hitung);
    form.addEventListener('change', hitung);
    hitung();
  })();
</script>
@endpush
