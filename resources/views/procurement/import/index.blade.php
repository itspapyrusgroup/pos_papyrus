@extends('procurement.layouts.app')
@section('title', 'Import Data')
@section('content')
  <div class="pp-card">
    <h2>Import Data dari Spreadsheet</h2>
    <div class="pp-muted mb-3">Unggah .xlsx / .xls / .csv (maks 5 MB, 5.000 baris). Anda akan melihat pratinjau, pemetaan kolom, dan deteksi duplikat sebelum apa pun disimpan.</div>
    <form method="POST" action="{{ route('procurement.import.unggah') }}" enctype="multipart/form-data" class="row g-3">
      @csrf
      <div class="col-12 col-md-5"><label class="form-label" for="importJenis">Jenis data *</label>
        <select id="importJenis" name="jenis" class="form-select" required>@foreach($jenis as $k => $l)<option value="{{ $k }}" @selected(old('jenis') === $k)>{{ $l }}</option>@endforeach</select></div>
      <div class="col-12 col-md-7"><label class="form-label" for="importBerkas">Berkas *</label><input id="importBerkas" type="file" name="berkas" class="form-control" accept=".xlsx,.xls,.csv,.txt" required></div>
      <div class="col-12"><button class="pp-btn" type="submit"><i class="bi bi-upload"></i> Unggah & Pratinjau</button></div>
    </form>
  </div>
  <div class="pp-card">
    <h2>Template</h2>
    <div class="d-flex flex-wrap gap-2">@foreach($jenis as $k => $l)<a class="pp-btn pp-ghost" href="{{ route('procurement.import.template', $k) }}"><i class="bi bi-download"></i> {{ $l }}</a>@endforeach</div>
    <ul class="pp-muted mt-3 mb-0 ps-3">
      <li><b>Master Supplier:</b> nama yang sama/mirip dengan supplier yang sudah ada ditandai duplikat ("Shoopee" = "SHOPEE"; awalan PT/CV/UD/Toko diabaikan) dan tidak dibuat ulang.</li>
      <li><b>Riwayat Pembelian:</b> masuk ke riwayat harga sebagai harga awal; <u>tidak</u> membuat PO maupun mutasi stok. Barang dicocokkan ke master barang POS lewat kode atau nama persis; barang yang tidak ada di master bisa dibuat otomatis (opsi di preview; nama sama dirapikan jadi satu barang, satuan dan kategori diambil dari berkas). Baris tanpa harga hanya mengisi master supplier dan barang. Berkas "perencanaan pembelian" (banyak blok, header berulang, baris TOTAL) dibaca otomatis.</li>
      <li><b>Tanggal:</b> mendukung dd/mm/yyyy, d/m, "4 Mei 2026", dan serial Excel. Tanggal ambigu (mis. 04/05/2026) diasumsikan dd/mm dan ditandai untuk dicek.</li>
    </ul>
  </div>
@endsection
