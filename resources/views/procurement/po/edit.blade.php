@extends('procurement.layouts.app')
@section('title', 'Ubah Draft ' . $po->nomor_po)
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); $mp = $po->tipe === 'MARKETPLACE'; @endphp

@section('content')
  <div class="pp-title">Ubah Draft {{ $po->nomor_po }}</div>

  <form method="POST" action="{{ route('procurement.po.update', $po->id) }}" enctype="multipart/form-data" id="formPo">
    @csrf @method('PUT')
    <div class="pp-card">
      <h2>Header</h2>
      <div class="pp-muted mb-2">Vendor: <b>{{ $po->pemasok->nama }}</b> · Badan usaha: <b>{{ $po->perusahaan?->nama }}</b></div>
      <div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label" for="editTanggalPo">Tanggal PO</label><input type="date" class="form-control" id="editTanggalPo" name="tanggal_po" value="{{ old('tanggal_po', $po->tanggal_po?->format('Y-m-d')) }}" required></div>
        <div class="col-6 col-md-3"><label class="form-label" for="editEstimasiTiba">Estimasi tiba</label><input type="date" class="form-control" id="editEstimasiTiba" name="estimasi_tiba" value="{{ old('estimasi_tiba', $po->estimasi_tiba?->format('Y-m-d')) }}"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="editTop">Term of Payment</label>
          <select class="form-select" id="editTop" name="top_kode">@foreach(config('procurement.top') as $k => $t)<option value="{{ $k }}" @selected(old('top_kode', $po->top_kode) === $k)>{{ $t[0] }}</option>@endforeach</select></div>
        <div class="col-6 col-md-3"><label class="form-label" for="editCabang">Gudang / cabang tujuan</label>
          <select class="form-select" id="editCabang" name="cabang_id">@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected(old('cabang_id', $po->cabang_id) == $c->id)>{{ $c->nama }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label" for="editCatatanSupplier">Catatan untuk supplier (tercetak di PDF)</label><textarea class="form-control" id="editCatatanSupplier" name="catatan_supplier" rows="2">{{ old('catatan_supplier', $po->catatan_supplier) }}</textarea></div>
        <div class="col-12"><label class="form-label" for="editCatatanInternal">Catatan internal</label><textarea class="form-control" id="editCatatanInternal" name="catatan" rows="1">{{ old('catatan', $po->catatan) }}</textarea></div>
      </div>
    </div>

    @if($mp)
      <div class="pp-card">
        <h2>Pembelian Online / Marketplace</h2>
        <div class="row g-2">
          <div class="col-12 col-md-4"><label class="form-label" for="editNamaToko">Nama toko *</label><input class="form-control" id="editNamaToko" name="nama_toko" value="{{ old('nama_toko', $po->nama_toko) }}" maxlength="150"></div>
          <div class="col-12 col-md-4"><label class="form-label" for="editNomorPesanan">No. pesanan</label><input class="form-control" id="editNomorPesanan" name="nomor_pesanan_marketplace" value="{{ old('nomor_pesanan_marketplace', $po->nomor_pesanan_marketplace) }}" maxlength="100"></div>
          <div class="col-12 col-md-4"><label class="form-label" for="editLinkPesanan">Tautan pesanan</label><input class="form-control" id="editLinkPesanan" type="url" name="link_pesanan" value="{{ old('link_pesanan', $po->link_pesanan) }}" maxlength="500"></div>
          <div class="col-12"><label class="form-label" for="editBuktiBayar">Bukti bayar (foto / PDF, maks 5 MB)</label>
            <input class="form-control" id="editBuktiBayar" type="file" name="bukti_bayar" accept="image/*,application/pdf" aria-label="Bukti bayar">
            @if($po->bukti_bayar_nama)<div class="pp-muted mt-1">Terunggah: {{ $po->bukti_bayar_nama }}</div>@endif</div>
        </div>
      </div>
    @endif

    <div class="pp-card">
      <h2>Barang</h2>
      @foreach($po->items as $b)
        <div class="pp-item baris" data-max="{{ $service->outstanding($b->itemPr) + (float) $b->qty }}">
          <b>{{ $b->produk?->nama }}</b> <span class="pp-muted">{{ $b->produk?->kode }} · dari {{ $b->itemPr?->permintaanBarang?->nomor_permintaan }}</span>
          <div class="row g-2 mt-1">
            <div class="col-4"><label class="form-label" for="editQty{{ $b->id }}">Qty ({{ $b->satuan }}) <span class="pp-muted">0 = hapus</span></label>
              <input class="form-control qty" id="editQty{{ $b->id }}" type="number" inputmode="decimal" step="any" min="0" max="{{ $service->outstanding($b->itemPr) + (float) $b->qty }}" name="baris[{{ $b->id }}][qty]" value="{{ $n($b->qty) }}"></div>
            <div class="col-4"><label class="form-label" for="editHarga{{ $b->id }}">Harga</label><input class="form-control harga" id="editHarga{{ $b->id }}" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $b->id }}][harga]" value="{{ $n($b->harga) }}"></div>
            <div class="col-4"><label class="form-label" for="editDiskon{{ $b->id }}">Diskon (Rp)</label><input class="form-control diskon" id="editDiskon{{ $b->id }}" type="number" inputmode="decimal" step="any" min="0" name="baris[{{ $b->id }}][diskon]" value="{{ $n($b->diskon) }}"></div>
          </div>
          <div class="pp-sub mt-1">Subtotal: <span class="sub">0</span></div>
        </div>
      @endforeach
    </div>

    <div class="pp-card">
      <h2>Footer</h2>
      <div class="row g-2">
        <div class="col-6 col-md-3"><label class="form-label" for="diskonTotal">Diskon total (Rp)</label><input class="form-control" id="diskonTotal" type="number" inputmode="decimal" step="any" min="0" name="diskon" value="{{ $n(old('diskon', $po->diskon)) }}"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="ongkir">Ongkos kirim</label><input class="form-control" id="ongkir" type="number" inputmode="decimal" step="any" min="0" name="ongkir" value="{{ $n(old('ongkir', $po->ongkir)) }}"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="biayaLain">Biaya lain</label><input class="form-control" id="biayaLain" type="number" inputmode="decimal" step="any" min="0" name="biaya_lain" value="{{ $n(old('biaya_lain', $po->biaya_lain)) }}"></div>
        <div class="col-6 col-md-3 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="ppn" name="ppn_aktif" value="1" @checked(old('ppn_aktif', $po->ppn_aktif))><label class="form-check-label" for="ppn">PPN {{ config('procurement.ppn_persen') }}%</label></div></div>
      </div>
      <hr>
      <div class="d-flex justify-content-between"><span>Subtotal</span><b id="tSub">0</b></div>
      <div class="d-flex justify-content-between"><span>PPN</span><b id="tPpn">0</b></div>
      <div class="pp-total-bar mt-1"><span>Grand Total</span><span id="tGrand">0</span></div>
    </div>

    <div class="pp-sticky-actions">
      <a class="pp-btn pp-ghost" href="{{ route('procurement.po.show', $po->id) }}">Batal</a>
      <button class="pp-btn" type="submit">Simpan Draft</button>
    </div>
    <div class="mb-5 pb-4"></div>
  </form>
@endsection

@push('scripts')
<script>
  var PPN = {{ (float) config('procurement.ppn_persen') }};
  var rp = function (v) { return 'Rp ' + Math.round(v).toLocaleString('id-ID'); };
  function hitung() {
    var sub = 0;
    document.querySelectorAll('.baris').forEach(function (b) {
      var s = Math.max((parseFloat(b.querySelector('.qty').value) || 0) * (parseFloat(b.querySelector('.harga').value) || 0) - (parseFloat(b.querySelector('.diskon').value) || 0), 0);
      b.querySelector('.sub').textContent = rp(s); sub += s;
    });
    var dasar = Math.max(sub - (parseFloat(document.getElementById('diskonTotal').value) || 0), 0);
    var ppn = document.getElementById('ppn').checked ? dasar * PPN / 100 : 0;
    document.getElementById('tSub').textContent = rp(sub);
    document.getElementById('tPpn').textContent = rp(ppn);
    document.getElementById('tGrand').textContent = rp(dasar + ppn + (parseFloat(document.getElementById('ongkir').value) || 0) + (parseFloat(document.getElementById('biayaLain').value) || 0));
  }
  document.getElementById('formPo').addEventListener('input', hitung);
  document.getElementById('formPo').addEventListener('change', hitung);
  hitung();
</script>
@endpush
