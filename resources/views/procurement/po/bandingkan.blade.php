@extends('procurement.layouts.app')
@section('title', 'Bandingkan Vendor & Buat PO')
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); $service = app(\App\Services\Procurement\PurchaseOrderService::class); @endphp

@section('content')
  <div class="pp-title">Bandingkan Vendor &amp; Buat PO</div>
  <div class="pp-muted mb-2">Pilih vendor per barang. Baris dengan vendor yang sama otomatis digabung menjadi satu draft PO (per badan usaha).</div>

  <form method="POST" action="{{ route('procurement.po.store') }}">
    @csrf
    <div class="pp-card">
      <label class="form-label">Gudang / cabang tujuan</label>
      <select name="cabang_id" class="form-select">@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected($c->id == $cabangDefault)>{{ $c->nama }}</option>@endforeach</select>
    </div>

    @foreach($baris as $i => $b)
      @php $item = $b['item']; @endphp
      <div class="pp-card baris-po" data-i="{{ $i }}">
        <input type="hidden" name="baris[{{ $i }}][item_id]" value="{{ $item->id }}">
        <div class="d-flex justify-content-between gap-2">
          <div><b>{{ $item->namaTampil() }}</b><div class="pp-muted">{{ $item->permintaanBarang->nomor_permintaan }} · {{ $item->permintaanBarang->cabang?->nama }} · est. {{ $rp($item->harga_estimasi) }}</div></div>
          <div class="form-check"><input class="form-check-input pilih" style="width:22px;height:22px" type="checkbox" name="baris[{{ $i }}][pilih]" value="1" checked></div>
        </div>

        @if($b['opsi']->isNotEmpty())
          <div class="table-responsive mt-2">
            <table class="table table-sm align-middle mb-0">
              <thead><tr><th>Vendor</th><th class="text-end">3 harga terakhir</th><th>Lead</th><th>ToP</th><th>Rating</th><th></th></tr></thead>
              <tbody>
              @foreach($b['opsi'] as $o)
                <tr>
                  <td>{{ $o['vendor']->nama }}
                    @if($o['vendor']->id === $b['termurah'])<span class="pp-status pp-status-sukses">Termurah</span>@endif
                    @if($o['vendor']->id === $b['tercepat'])<span class="pp-status pp-status-sebagian">Tercepat</span>@endif</td>
                  <td class="text-end text-nowrap">{{ collect($o['harga'])->map(fn ($h) => number_format($h, 0, ',', '.'))->implode(' · ') }}</td>
                  <td class="text-nowrap">{{ $o['vendor']->lead_time_hari }} hr</td>
                  <td class="text-nowrap">{{ $o['vendor']->labelTop() }}</td>
                  <td>{{ $o['vendor']->rating() ? number_format($o['vendor']->rating(), 1, ',', '.') : '-' }}</td>
                  <td><button type="button" class="pp-btn pp-ghost py-0 px-2 pakai" style="min-height:34px" data-vendor="{{ $o['vendor']->id }}" data-harga="{{ $o['terakhir'] }}">Pakai</button></td>
                </tr>
              @endforeach
              </tbody>
            </table>
          </div>
        @else
          <div class="pp-muted mt-2">Belum ada riwayat harga untuk barang ini. Isi harga penawaran secara manual.</div>
        @endif

        <div class="row g-2 mt-1">
          <div class="col-12 col-md-4"><label class="form-label">Vendor</label>
            <select class="form-select vendor" name="baris[{{ $i }}][pemasok_id]"><option value="">— pilih vendor —</option>
              @foreach($vendors as $v)<option value="{{ $v->id }}" @selected($v->id == $b['default'])>{{ $v->nama }}</option>@endforeach</select></div>
          <div class="col-4 col-md-2"><label class="form-label">Qty ({{ $item->satuan ?: $item->produk?->satuan?->nama }})</label>
            <input class="form-control qty" type="number" inputmode="decimal" step="any" min="0" max="{{ $service->outstanding($item) }}" name="baris[{{ $i }}][qty]" value="{{ $service->outstanding($item) }}"></div>
          <div class="col-4 col-md-3"><label class="form-label">Harga penawaran</label>
            <input class="form-control harga" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $i }}][harga]" value="{{ $b['hargaDefault'] }}"></div>
          <div class="col-4 col-md-3"><label class="form-label">Diskon (Rp)</label>
            <input class="form-control" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $i }}][diskon]" value="0"></div>
        </div>
      </div>
    @endforeach

    <div class="pp-sticky-actions">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.po.antrean') }}">Kembali</a>
      <button class="pp-btn" type="submit"><i class="bi bi-file-earmark-plus"></i> Buat Draft PO</button>
    </div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection

@push('scripts')
<script>
  document.querySelectorAll('.pakai').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('.baris-po');
      card.querySelector('.vendor').value = btn.dataset.vendor;
      card.querySelector('.harga').value = btn.dataset.harga;
    });
  });
</script>
@endpush
