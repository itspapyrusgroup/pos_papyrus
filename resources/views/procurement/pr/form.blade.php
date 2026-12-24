@extends('procurement.layouts.app')
@section('title', $pr->exists ? 'Ubah PR' : 'PR Baru')

@php
  $edit = $pr->exists;
  $nilai = fn (string $k, $default = null) => old($k, $edit ? $pr->{$k} : $default);
  $cabangAwal = old('cabang_id', $pr->cabang_id ?? ($cabangList->count() === 1 ? $cabangList->first()->id : null));
  $perusahaanAwal = old('perusahaan_id', $pr->perusahaan_id ?? $cabangList->firstWhere('id', (int) $cabangAwal)?->perusahaan_id);
  $tglAcuan = old('tanggal_dibutuhkan', $pr->tanggal_dibutuhkan?->toDateString());
  $tglMin = ($tglAcuan && $tglAcuan < now()->toDateString()) ? $tglAcuan : now()->toDateString();
@endphp

@section('content')
  <div class="pp-title">{{ $edit ? 'Ubah ' . $pr->nomor_permintaan : 'Buat Purchase Request' }}
    @if($edit)<span class="pp-status {{ \App\Models\PermintaanBarang::kelasStatus($pr->status) }}">{{ \App\Models\PermintaanBarang::labelStatus($pr->status) }}</span>@endif
  </div>

  <form method="POST" enctype="multipart/form-data" id="formPr"
        action="{{ $edit ? route('procurement.pr.update', $pr->id) : route('procurement.pr.store') }}">
    @csrf
    @if($edit) @method('PUT') @endif

    <div class="pp-card">
      <h2>Informasi Permintaan</h2>
      @php $jenisAwal = old('jenis_barang', $pr->jenis_barang ?: 'INVENTORY'); @endphp
      <div class="mb-3">
        <label class="form-label" for="jenis_barang">Jenis barang yang diminta <span class="text-danger">*</span></label>
        <select name="jenis_barang" id="jenis_barang" class="form-select" required>
          @foreach(\App\Models\PermintaanBarang::JENIS_BARANG as $v => $l)
            <option value="{{ $v }}" @selected($jenisAwal === $v)>{{ $v === 'SUPPLIES' ? 'Kategori Supplies — perlengkapan habis pakai (trash bag, lakban, ATK, kebersihan)' : 'Stok Bahan / Inventory — bahan baku & barang persediaan' }}</option>
          @endforeach
        </select>
      </div>
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label" for="cabang_id">Cabang</label>
          <select name="cabang_id" id="cabang_id" class="form-select" required>
            <option value="">Pilih cabang</option>
            @foreach($cabangList as $c)
              <option value="{{ $c->id }}" data-perusahaan="{{ $c->perusahaan_id }}" @selected((int) $cabangAwal === (int) $c->id)>{{ $c->nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="perusahaan_id">Badan Usaha</label>
          <select name="perusahaan_id" id="perusahaan_id" class="form-select" required>
            <option value="">Pilih badan usaha</option>
            @foreach($perusahaanList as $p)
              <option value="{{ $p->id }}" @selected((int) $perusahaanAwal === (int) $p->id)>{{ $p->kode }} — {{ $p->nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="departemen_id">Departemen</label>
          <select name="departemen_id" id="departemen_id" class="form-select" required>
            <option value="">Pilih departemen</option>
            @foreach($departemenList as $d)
              <option value="{{ $d->id }}" @selected((int) $nilai('departemen_id') === (int) $d->id)>{{ $d->nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="kategori_budget_id">Kategori Budget</label>
          <select name="kategori_budget_id" id="kategori_budget_id" class="form-select" required>
            <option value="">Pilih kategori</option>
            @foreach($kategoriList as $k)
              <option value="{{ $k->id }}" @selected((int) $nilai('kategori_budget_id') === (int) $k->id)>{{ $k->nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="tanggal_dibutuhkan">Tanggal dibutuhkan</label>
          <input type="date" class="form-control" id="tanggal_dibutuhkan" name="tanggal_dibutuhkan" min="{{ $tglMin }}"
                 value="{{ old('tanggal_dibutuhkan', $pr->tanggal_dibutuhkan?->toDateString()) }}">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="prioritas">Prioritas</label>
          <select name="prioritas" id="prioritas" class="form-select">
            @foreach(\App\Models\PermintaanBarang::PRIORITAS as $v => $l)
              <option value="{{ $v }}" @selected($nilai('prioritas', 'NORMAL') === $v)>{{ $l }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="catatan">Catatan / keperluan</label>
          <textarea name="catatan" id="catatan" rows="2" class="form-control" maxlength="2000">{{ $nilai('catatan') }}</textarea>
        </div>
      </div>
    </div>

    <div class="pp-card">
      <h2>Daftar Barang Diminta</h2>

      {{-- Panel: Tambah dari Supplier --}}
      <div class="pp-card" style="background:#f8f9fa;border:1px dashed #adb5bd;margin-bottom:1rem">
        <button type="button" class="d-flex align-items-center gap-2 w-100 bg-transparent border-0 p-0 text-start"
                data-bs-toggle="collapse" data-bs-target="#panelSupplier" aria-expanded="false">
          <i class="bi bi-shop"></i>
          <strong>Tambah dari Supplier</strong>
          <span class="pp-muted small ms-1">— klik untuk pilih supplier &amp; centang barang</span>
          <i class="bi bi-chevron-down ms-auto" style="transition:.2s"></i>
        </button>
        <div class="collapse" id="panelSupplier">
          <div class="row g-2 align-items-end mt-2">
          <div class="col-12 col-md-5">
            <label class="form-label mb-1 small" for="supplierPilih">Supplier</label>
            <select id="supplierPilih" class="form-select form-select-sm">
              <option value="">— Pilih supplier —</option>
              @foreach($pemasokList as $p)
                <option value="{{ $p->id }}">{{ $p->nama }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-12 col-md-7">
            <div id="supplierBarangWrap" style="display:none">
              <div class="mb-2">
                <input type="search" id="cariSupplierBarang" class="form-control form-control-sm" placeholder="Cari kode / nama barang..." autocomplete="off" aria-label="Cari barang dari supplier">
              </div>
              <div id="supplierBarangList" class="border rounded bg-white p-2" style="max-height:220px;overflow-y:auto"></div>
              <div id="supplierBarangNoMatch" class="pp-muted small mt-1" style="display:none">Barang tidak ditemukan.</div>
              <button type="button" class="pp-btn pp-ghost mt-2" id="tambahDariSupplier" style="width:100%">
                <i class="bi bi-plus-lg"></i> Tambahkan barang yang dicentang
              </button>
            </div>
            <div id="supplierBarangKosong" class="pp-muted small" style="display:none">Belum ada riwayat pembelian dari supplier ini.</div>
            <div id="supplierBarangLoading" class="pp-muted small" style="display:none">Memuat…</div>
          </div>
        </div>{{-- /.row --}}
      </div>{{-- /.collapse --}}
      </div>{{-- /.pp-card panel supplier --}}

      <div id="itemList">
        @if(old('produk_id'))
          @foreach(old('produk_id') as $i => $pid)
            @php
              $stub = new \App\Models\PermintaanBarangItem([
                'produk_id' => $pid ?: null, 'is_item_baru' => !$pid, 'nama_bebas' => old("nama_bebas.$i"), 'satuan' => old("satuan.$i"),
                'qty' => old("qty.$i"), 'harga_estimasi' => old("harga_estimasi.$i"), 'pemasok_usulan_id' => old("pemasok_usulan_id.$i"), 'catatan' => old("catatan_item.$i"),
              ]);
              if ($pid) { $stub->setRelation('produk', \App\Models\Produk::find($pid)); }
            @endphp
            @include('procurement.pr._item_row', ['item' => $stub])
          @endforeach
        @elseif($edit || $pr->items->isNotEmpty())
          @foreach($pr->items as $it) @include('procurement.pr._item_row', ['item' => $it]) @endforeach
        @endif
      </div>
      <button type="button" class="pp-btn pp-ghost pp-block" id="tambahBaris"><i class="bi bi-plus-lg"></i> Tambah Barang</button>

      <hr>
      <div class="pp-total-bar"><span>Total Estimasi</span><span id="totalEstimasi">Rp 0</span></div>
      <div class="pp-jalur" id="budgetCek" style="display:none"></div>
      <div class="pp-jalur" id="jalurApproval">Memuat alur persetujuan…</div>
    </div>

    <div class="pp-card">
      <h2>Lampiran <span class="pp-muted">(opsional, maks. 5 file × 5 MB)</span></h2>
      @if($edit && $pr->lampiran->isNotEmpty())
        <div class="mb-2">
          @foreach($pr->lampiran as $l)
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="hapus_lampiran[]" value="{{ $l->id }}" id="hl{{ $l->id }}">
              <label class="form-check-label" for="hl{{ $l->id }}"><i class="bi bi-paperclip"></i> {{ $l->nama_asli }} <span class="pp-muted">(centang untuk hapus)</span></label>
            </div>
          @endforeach
        </div>
      @endif
      <input type="file" name="lampiran[]" class="form-control" multiple accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx,image/*" aria-label="Lampiran PR">
    </div>

    <div class="pp-sticky-actions">
      <a href="{{ $edit ? route('procurement.pr.show', $pr->id) : route('procurement.pr.index') }}" class="pp-btn pp-ghost">Batal</a>
      <button type="submit" name="aksi" value="draft" class="pp-btn pp-ghost">Simpan Draft</button>
      <button type="submit" name="aksi" value="ajukan" class="pp-btn">Simpan &amp; Ajukan</button>
    </div>
  </form>

  <template id="itemTpl">@include('procurement.pr._item_row', ['item' => null])</template>
@endsection

@push('scripts')
  <script>window.PR_FORM = { produkUrl: @json(route('procurement.pr.produk-cari')), produkDariSupplierUrl: @json(route('procurement.pr.produk-dari-supplier')), jalurUrl: @json(route('procurement.pr.jalur')), prId: @json($edit ? $pr->id : null) };</script>
  <script src="{{ asset('assets/procurement/pr-form.js') }}?v=8"></script>
@endpush
