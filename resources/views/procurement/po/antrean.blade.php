@extends('procurement.layouts.app')
@section('title', 'Siap di-PO')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp

@section('content')
  <div class="pp-title">Siap di-PO <span class="pp-muted">PR disetujui yang belum seluruhnya dibuatkan PO</span></div>

  <form method="GET" action="{{ route('procurement.po.bandingkan') }}" id="formAntrean">
    @forelse($perPr as $prId => $items)
      @php $pr = $items->first()->permintaanBarang; @endphp
      <div class="pp-card">
        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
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
                <i class="bi bi-link-45deg fs-4 text-warning"></i>
              @endif
              <div class="flex-grow-1">
                <label for="i{{ $item->id }}" class="mb-0"><b>{{ $item->namaTampil() }}</b></label>
                <div class="pp-muted">Sisa {{ $n($service->outstanding($item)) }} {{ $item->satuan ?: $item->produk?->satuan?->nama }} dari {{ $n($item->qtyEfektif()) }}
                  · est. {{ $rp($item->harga_estimasi) }}@if($item->pemasokUsulan) · usul: {{ $item->pemasokUsulan->nama }}@endif</div>
                @unless($item->produk_id)
                  <div class="pp-muted text-danger">Item baru: tautkan ke master barang sebelum dibuatkan PO.</div>
                  @if(auth()->user()->hasPermission('procurement.po.manage'))
                    <div class="d-flex gap-2 mt-1">
                      <select class="form-select tautkan-produk" data-item="{{ $item->id }}" style="min-width:220px"></select>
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
  function hitung() { var n = document.querySelectorAll('.cek-baris:checked').length; document.getElementById('jml').textContent = n; var b = document.getElementById('btnBandingkan'); if (b) { b.disabled = n === 0; } }
  document.querySelectorAll('.cek-baris').forEach(function (c) { c.addEventListener('change', hitung); });
  $('.tautkan-produk').each(function () {
    var item = $(this).data('item');
    $(this).select2({ placeholder: 'Tautkan ke master barang…', ajax: { url: @json(route('procurement.po.produk-cari')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term || '' }; }, processResults: function (d) { return d; } } })
      .on('select2:select', function (e) { $('#tautItem').val(item); $('#tautProduk').val(e.params.data.id); $('#formTautkan').trigger('submit'); });
  });
  // Pilih hanya dari PR tertentu bila tombol "Bandingkan" dipicu dari halaman PR: ?pr_id=
  hitung();
</script>
@endpush
