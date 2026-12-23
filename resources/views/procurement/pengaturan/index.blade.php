@extends('procurement.layouts.app')
@section('title', 'Pengaturan Purchasing')

@section('content')
  <div class="pp-title">Pengaturan Purchasing</div>

  <div class="pp-card">
    <h2>Aturan Approval Berjenjang</h2>
    <p class="pp-muted">Satu baris = satu level. Level berlaku bila total PR ≥ nominal minimum (dan &lt; maksimum bila diisi). Aturan yang lebih spesifik (badan usaha / kategori) mengalahkan aturan umum untuk level yang sama.</p>
    @foreach($aturan as $a)
      <div class="pp-item mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
          <b>Aturan Level {{ $a->level }}</b>
          <div class="d-flex flex-wrap gap-2">
            <button class="pp-btn pp-ok" type="submit" form="fAturan{{ $a->id }}">Simpan</button>
            <button class="pp-btn pp-danger" type="submit" form="hapusAturan{{ $a->id }}">Hapus</button>
          </div>
        </div>
        <div class="row g-2">
          @include('procurement.pengaturan._aturan_fields', ['a' => $a, 'formId' => 'fAturan' . $a->id])
        </div>
      </div>
    @endforeach

    <div class="pp-item mb-0" style="background:var(--pp-bg)">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <b>Tambah aturan baru</b>
        <button class="pp-btn" type="submit" form="fAturanBaru"><i class="bi bi-plus-lg"></i> Tambah Aturan</button>
      </div>
      <div class="row g-2">
        @include('procurement.pengaturan._aturan_fields', ['a' => null, 'formId' => 'fAturanBaru'])
      </div>
    </div>

    @foreach($aturan as $a)
      <form id="fAturan{{ $a->id }}" method="POST" action="{{ route('procurement.pengaturan.aturan.update', $a->id) }}">@csrf @method('PUT')</form>
      <form id="hapusAturan{{ $a->id }}" method="POST" action="{{ route('procurement.pengaturan.aturan.destroy', $a->id) }}" data-konfirmasi="Hapus aturan level {{ $a->level }} ini?">@csrf @method('DELETE')</form>
    @endforeach
    <form id="fAturanBaru" method="POST" action="{{ route('procurement.pengaturan.aturan.store') }}">@csrf</form>
  </div>

  <div class="pp-grid pp-2">
    <div class="pp-card">
      <h2>Departemen</h2>
      @foreach($departemen as $d)
        <form method="POST" action="{{ route('procurement.pengaturan.departemen.update', $d->id) }}" class="d-flex flex-wrap gap-2 mb-2 align-items-center">@csrf @method('PUT')
          <input name="nama" class="form-control" style="flex:1 1 180px" value="{{ $d->nama }}" required aria-label="Nama departemen">
          <div class="form-check mb-0"><input type="hidden" name="status" value="0"><input class="form-check-input" type="checkbox" name="status" value="1" id="depStatus{{ $d->id }}" @checked($d->status)><label class="form-check-label small" for="depStatus{{ $d->id }}">Aktif</label></div>
          <button class="pp-btn pp-ok" type="submit">Simpan</button>
          <button class="pp-btn pp-danger" form="hapusDep{{ $d->id }}" type="submit" aria-label="Hapus departemen {{ $d->nama }}">Hapus</button>
        </form>
        <form id="hapusDep{{ $d->id }}" method="POST" action="{{ route('procurement.pengaturan.departemen.destroy', $d->id) }}" data-konfirmasi="Hapus departemen {{ $d->nama }}?">@csrf @method('DELETE')</form>
      @endforeach
      <form method="POST" action="{{ route('procurement.pengaturan.departemen.store') }}" class="d-flex flex-wrap gap-2 mt-3">@csrf
        <input name="nama" class="form-control" style="flex:1 1 180px" placeholder="Departemen baru" aria-label="Nama departemen baru" required><button class="pp-btn" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button></form>
    </div>

    <div class="pp-card">
      <h2>Kategori Budget</h2>
      @foreach($kategori as $k)
        <form method="POST" action="{{ route('procurement.pengaturan.kategori.update', $k->id) }}" class="d-flex flex-wrap gap-2 mb-2 align-items-center">@csrf @method('PUT')
          <input name="kode" class="form-control" style="max-width:110px" value="{{ $k->kode }}" required aria-label="Kode kategori {{ $k->nama }}">
          <input name="nama" class="form-control" style="flex:1 1 150px" value="{{ $k->nama }}" required aria-label="Nama kategori">
          <div class="form-check mb-0"><input type="hidden" name="status" value="0"><input class="form-check-input" type="checkbox" name="status" value="1" id="katStatus{{ $k->id }}" @checked($k->status)><label class="form-check-label small" for="katStatus{{ $k->id }}">Aktif</label></div>
          <button class="pp-btn pp-ok" type="submit">Simpan</button>
          <button class="pp-btn pp-danger" form="hapusKat{{ $k->id }}" type="submit" aria-label="Hapus kategori {{ $k->nama }}">Hapus</button>
        </form>
        <form id="hapusKat{{ $k->id }}" method="POST" action="{{ route('procurement.pengaturan.kategori.destroy', $k->id) }}" data-konfirmasi="Hapus kategori {{ $k->nama }}?">@csrf @method('DELETE')</form>
      @endforeach
      <form method="POST" action="{{ route('procurement.pengaturan.kategori.store') }}" class="d-flex flex-wrap gap-2 mt-3">@csrf
        <input name="kode" class="form-control" style="max-width:110px" placeholder="Kode" aria-label="Kode kategori baru" required>
        <input name="nama" class="form-control" style="flex:1 1 150px" placeholder="Kategori baru" aria-label="Nama kategori baru" required><button class="pp-btn" type="submit"><i class="bi bi-plus-lg"></i> Tambah</button></form>
    </div>
  </div>
  <div class="pp-card"><h2>Kode PO per Badan Usaha</h2>
    <p class="pp-muted">Dipakai pada nomor PO (mis. PO/CKU/2026/0001). Kosong = memakai kode perusahaan. Hanya berlaku untuk PO berikutnya.</p>
    @foreach($perusahaan as $p)
      <form method="POST" action="{{ route('procurement.pengaturan.perusahaan.update', $p->id) }}" class="d-flex flex-wrap gap-2 mb-2 align-items-center">@csrf @method('PUT')
        <span class="fw-semibold" style="flex:1 1 160px">{{ $p->nama }}</span>
        <input name="kode_po" class="form-control text-uppercase" style="max-width:140px" maxlength="10" value="{{ old('kode_po', $p->kode_po) }}" placeholder="{{ $p->kode }}" aria-label="Kode PO untuk {{ $p->nama }}">
        <button class="pp-btn pp-ok" type="submit">Simpan</button>
      </form>
    @endforeach
  </div>
  <p class="pp-muted">Badan usaha dikelola di POS: Konfigurasi → Perusahaan.</p>
@endsection
