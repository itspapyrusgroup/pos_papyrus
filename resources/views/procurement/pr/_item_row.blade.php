@php
  /** @var \App\Models\PermintaanBarangItem|null $item */
  $item = $item ?? null;
  $baru = $item ? ($item->is_item_baru || !$item->produk_id) : false;
  $uid = 'baru' . ($item?->id ?? 'x') . '_' . substr(md5(uniqid('', true)), 0, 6);
@endphp
<div class="pp-item">
  <div class="pp-item-head">
    <strong>Barang #<span class="js-no">1</span></strong>
    <button type="button" class="pp-btn pp-danger py-0 px-2 js-hapus" style="min-height:38px" aria-label="Hapus baris" title="Hapus baris"><i class="bi bi-trash"></i></button>
  </div>

  <div class="form-check form-switch mb-2">
    <input class="form-check-input js-baru" type="checkbox" id="{{ $uid }}" @checked($baru)>
    <label class="form-check-label small" for="{{ $uid }}">Item belum ada di master</label>
  </div>

  <div class="js-blok-master mb-2">
    <label class="form-label">Barang</label>
    <select name="produk_id[]" class="form-select js-produk" aria-label="Barang">
      <option value=""></option>
      @if($item && $item->produk)
        <option value="{{ $item->produk_id }}" selected>{{ $item->produk->kode }} - {{ $item->produk->nama }}</option>
      @endif
    </select>
    <div class="pp-muted mt-1">Satuan: <span class="js-satuan-text">{{ $item && !$baru ? ($item->satuan ?? '-') : '-' }}</span>
    <span class="js-harga-hint" style="display:none"> &mdash; harga terakhir: <b class="js-harga-hint-val"></b></span></div>
  </div>

  <div class="js-blok-baru row g-2 mb-2" style="display:none">
    <div class="col-12 col-md-8">
      <label class="form-label">Nama barang baru</label>
      <input type="text" name="nama_bebas[]" class="form-control js-nama-bebas" maxlength="150" aria-label="Nama barang baru" value="{{ $baru ? $item?->nama_bebas : '' }}">
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label">Satuan</label>
      <input type="text" class="form-control js-satuan" name="satuan[]" maxlength="30" aria-label="Satuan" value="{{ $item?->satuan }}" placeholder="pcs / kg / roll">
    </div>
  </div>

  <div class="row g-2">
    <div class="col-6 col-md-3">
      <label class="form-label">Qty</label>
      <input type="number" name="qty[]" class="form-control js-qty" aria-label="Qty" inputmode="decimal" step="any" min="0.01" value="{{ $item?->qty ?? 1 }}" required>
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label">Est. harga satuan</label>
      <input type="number" name="harga_estimasi[]" class="form-control js-harga" aria-label="Estimasi harga satuan" inputmode="numeric" step="any" min="0" value="{{ $item?->harga_estimasi ?? 0 }}">
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label">Supplier usulan</label>
      <select name="pemasok_usulan_id[]" class="form-select" aria-label="Supplier usulan">
        <option value="">—</option>
        @foreach($pemasokList as $p)
          <option value="{{ $p->id }}" @selected($item && (int) $item->pemasok_usulan_id === (int) $p->id)>{{ $p->nama }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label">Subtotal</label>
      <div class="pp-sub js-sub pt-2">Rp 0</div>
    </div>
    <div class="col-12">
      <input type="text" name="catatan_item[]" class="form-control" maxlength="500" aria-label="Catatan barang" placeholder="Catatan barang (opsional)" value="{{ $item?->catatan }}">
    </div>
  </div>
</div>
