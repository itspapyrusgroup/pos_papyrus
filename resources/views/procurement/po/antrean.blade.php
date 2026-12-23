@extends('procurement.layouts.app')
@section('title', 'Siap di-PO')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp

@section('content')
  <div class="pp-title">Siap di-PO <span class="pp-muted">PR disetujui yang belum seluruhnya dibuatkan PO</span></div>

  <form method="GET" action="{{ route('procurement.po.bandingkan') }}" id="formAntrean">
    @if($perPr->isNotEmpty())
      <div class="pp-card">
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <input type="search" id="cariAntrean" class="form-control" style="max-width:340px" placeholder="Cari barang / PR / cabang..." aria-label="Cari antrean PR">
          <button type="button" class="pp-btn pp-ghost" id="btnPilihSemua"><i class="bi bi-check2-square"></i> <span>Pilih semua</span></button>
          @if($prDipilih)<a class="pp-btn pp-ghost" href="{{ route('procurement.po.antrean') }}">Tampilkan semua PR</a>@endif
        </div>
        <div class="pp-muted mt-2">Centang barang yang akan dibuatkan PO. Baris dengan vendor yang sama otomatis digabung menjadi satu draft PO.</div>
      </div>
    @endif
    @forelse($perPr as $prId => $items)
      @php $pr = $items->first()->permintaanBarang; @endphp
      <div class="pp-card pr-antrean-card">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2 pr-antrean-head">
          <div><a href="{{ route('procurement.pr.show', $pr->id) }}"><b>{{ $pr->nomor_permintaan }}</b></a>
            <span class="pp-muted">· {{ $pr->cabang?->nama }} · {{ $pr->pembuat?->name }} · {{ $pr->tanggal_permintaan?->format('d/m/Y') }}</span></div>
          <span class="pp-status {{ \App\Models\PermintaanBarang::kelasStatus($pr->status) }}">{{ \App\Models\PermintaanBarang::labelStatus($pr->status) }}</span>
        </div>
        @foreach($items as $item)
          <div class="pp-item">
            <div class="d-flex gap-2 align-items-start">
              @if($item->produk_id)
                <input class="form-check-input mt-1 cek-baris" style="width:22px;height:22px" type="checkbox" name="item[]" value="{{ $item->id }}" id="i{{ $item->id }}">
              @else
                <i class="bi bi-link-45deg fs-4 text-warning" aria-hidden="true"></i>
              @endif
              <div class="flex-grow-1">
                <label for="i{{ $item->id }}" class="mb-0"><b>{{ $item->namaTampil() }}</b></label>
                <div class="pp-muted">Sisa {{ $n($service->outstanding($item)) }} {{ $item->satuan ?: $item->produk?->satuan?->nama }} dari {{ $n($item->qtyEfektif()) }}
                  · est. {{ $rp($item->harga_estimasi) }}@if($item->pemasokUsulan) · usul: {{ $item->pemasokUsulan->nama }}@endif</div>
                @unless($item->produk_id)
                  <div class="pp-muted text-danger">Item baru: tautkan ke master barang sebelum dibuatkan PO.</div>
                  @if(auth()->user()->hasPermission('procurement.po.manage'))
                    <div class="d-flex gap-2 mt-1">
                      <select class="form-select tautkan-produk" id="taut{{ $item->id }}" data-item="{{ $item->id }}" aria-label="Tautkan {{ $item->namaTampil() }} ke master barang" style="min-width:220px"></select>
                    </div>
                  @endif
                @endunless
              </div>
            </div>
          </div>
        @endforeach
      </div>
    @empty
      <div class="pp-card pp-empty"><i class="bi bi-check2-circle"></i>Tidak ada PR yang menunggu dibuatkan PO.</div>
    @endforelse

    @if($perPr->isNotEmpty())
      <div class="pp-sticky-actions"><button type="submit" class="pp-btn" id="btnBandingkan" disabled><i class="bi bi-arrow-left-right"></i> Bandingkan Vendor &amp; Buat PO (<span id="jml">0</span>)</button></div>
      <div class="mb-5 pb-4"></div>
    @endif
  </form>

  <form method="POST" action="{{ route('procurement.po.tautkan') }}" id="formTautkan" class="d-none">@csrf
    <input type="hidden" name="item_id" id="tautItem"><input type="hidden" name="produk_id" id="tautProduk"></form>
@endsection

@push('scripts')
<script>
  function hitung() {
    var jml = document.getElementById('jml');
    if (!jml) { return; }
    var semua = Array.prototype.slice.call(document.querySelectorAll('.cek-baris'));
    function terlihat(c) {
      var item = c.closest('.pp-item'), card = c.closest('.pr-antrean-card');
      return item && card && item.style.display !== 'none' && card.style.display !== 'none';
    }
    var visibles = semua.filter(terlihat);
    var n = visibles.filter(function (c) { return c.checked; }).length;
    jml.textContent = n;
    var b = document.getElementById('btnBandingkan');
    if (b) { b.disabled = n === 0; }
    var btnSemua = document.getElementById('btnPilihSemua');
    if (btnSemua) {
      var semuaTercentang = visibles.length > 0 && visibles.every(function (c) { return c.checked; });
      btnSemua.querySelector('span').textContent = semuaTercentang ? 'Batalkan pilihan' : 'Pilih semua';
      btnSemua.setAttribute('aria-pressed', semuaTercentang ? 'true' : 'false');
    }
  }
  document.querySelectorAll('.cek-baris').forEach(function (c) { c.addEventListener('change', hitung); });
  var btnPilihSemua = document.getElementById('btnPilihSemua');
  if (btnPilihSemua) {
    btnPilihSemua.addEventListener('click', function () {
      var cards = Array.prototype.slice.call(document.querySelectorAll('.pr-antrean-card'));
      var visibles = Array.prototype.slice.call(document.querySelectorAll('.cek-baris')).filter(function (c) {
        var item = c.closest('.pp-item'), card = c.closest('.pr-antrean-card');
        return item && card && item.style.display !== 'none' && card.style.display !== 'none';
      });
      var semuaTercentang = visibles.length > 0 && visibles.every(function (c) { return c.checked; });
      visibles.forEach(function (c) { c.checked = !semuaTercentang; });
      hitung();
    });
  }
  var cariAntrean = document.getElementById('cariAntrean');
  if (cariAntrean) {
    cariAntrean.addEventListener('input', function () {
      var q = cariAntrean.value.trim().toLowerCase();
      document.querySelectorAll('.pr-antrean-card').forEach(function (card) {
        var head = card.querySelector('.pr-antrean-head');
        var cocokHead = head && head.textContent.toLowerCase().indexOf(q) !== -1;
        var ada = false;
        card.querySelectorAll('.pp-item').forEach(function (item) {
          var tampil = !q || cocokHead || item.textContent.toLowerCase().indexOf(q) !== -1;
          item.style.display = tampil ? '' : 'none';
          if (tampil) { ada = true; }
        });
        card.style.display = (!q || ada) ? '' : 'none';
      });
      hitung();
    });
  }
  var s2id = {
    noResults: function () { return 'Barang tidak ditemukan'; },
    searching: function () { return 'Mencari…'; },
    inputTooShort: function () { return 'Ketik untuk mencari…'; }
  };
  $('.tautkan-produk').each(function () {
    var item = $(this).data('item');
    $(this).select2({ placeholder: 'Tautkan ke master barang…', language: s2id, ajax: { url: @json(route('procurement.po.produk-cari')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term || '' }; }, processResults: function (d) { return d; } } })
      .on('select2:select', function (e) { $('#tautItem').val(item); $('#tautProduk').val(e.params.data.id); $('#formTautkan').trigger('submit'); });
  });
  hitung();
</script>
@endpush
