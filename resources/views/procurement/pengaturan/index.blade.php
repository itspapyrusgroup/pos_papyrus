@extends('procurement.layouts.app')
@section('title', 'Pengaturan Purchasing')

@section('content')
  <div class="pp-title">Pengaturan Purchasing</div>

  <div class="pp-card">
    <h2>Aturan Approval Berjenjang</h2>
    <p class="pp-muted">Satu baris = satu level. Level berlaku bila total PR ≥ nominal minimum (dan &lt; maksimum bila diisi). Aturan yang lebih spesifik (badan usaha / kategori) mengalahkan aturan umum untuk level yang sama.</p>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Lv</th><th>Min (Rp)</th><th>Max (Rp)</th><th>Role</th><th>User khusus</th><th>Badan usaha</th><th>Kategori</th><th>Aktif</th><th></th></tr></thead>
        <tbody>
          @foreach($aturan as $a)
            <tr>
              @include('procurement.pengaturan._aturan_fields', ['a' => $a, 'formId' => 'fAturan' . $a->id])
              <td class="text-nowrap">
                <button class="btn btn-sm btn-primary" type="submit" form="fAturan{{ $a->id }}">Simpan</button>
                <button class="btn btn-sm btn-outline-danger" type="submit" form="hapusAturan{{ $a->id }}">Hapus</button>
              </td>
            </tr>
          @endforeach
          <tr class="table-light">
            @include('procurement.pengaturan._aturan_fields', ['a' => null, 'formId' => 'fAturanBaru'])
            <td><button class="btn btn-sm btn-success" type="submit" form="fAturanBaru">Tambah</button></td>
          </tr>
        </tbody>
      </table>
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
        <form method="POST" action="{{ route('procurement.pengaturan.departemen.update', $d->id) }}" class="d-flex gap-2 mb-2 align-items-center">@csrf @method('PUT')
          <input name="nama" class="form-control" value="{{ $d->nama }}" required>
          <div class="form-check"><input type="hidden" name="status" value="0"><input class="form-check-input" type="checkbox" name="status" value="1" @checked($d->status)></div>
          <button class="btn btn-sm btn-primary">Simpan</button>
          <button class="btn btn-sm btn-outline-danger" form="hapusDep{{ $d->id }}" type="submit">×</button>
        </form>
        <form id="hapusDep{{ $d->id }}" method="POST" action="{{ route('procurement.pengaturan.departemen.destroy', $d->id) }}" data-konfirmasi="Hapus departemen {{ $d->nama }}?">@csrf @method('DELETE')</form>
      @endforeach
      <form method="POST" action="{{ route('procurement.pengaturan.departemen.store') }}" class="d-flex gap-2 mt-3">@csrf
        <input name="nama" class="form-control" placeholder="Departemen baru" required><button class="btn btn-success">Tambah</button></form>
    </div>

    <div class="pp-card">
      <h2>Kategori Budget</h2>
      @foreach($kategori as $k)
        <form method="POST" action="{{ route('procurement.pengaturan.kategori.update', $k->id) }}" class="d-flex gap-2 mb-2 align-items-center">@csrf @method('PUT')
          <input name="kode" class="form-control" style="max-width:110px" value="{{ $k->kode }}" required>
          <input name="nama" class="form-control" value="{{ $k->nama }}" required>
          <div class="form-check"><input type="hidden" name="status" value="0"><input class="form-check-input" type="checkbox" name="status" value="1" @checked($k->status)></div>
          <button class="btn btn-sm btn-primary">Simpan</button>
          <button class="btn btn-sm btn-outline-danger" form="hapusKat{{ $k->id }}" type="submit">×</button>
        </form>
        <form id="hapusKat{{ $k->id }}" method="POST" action="{{ route('procurement.pengaturan.kategori.destroy', $k->id) }}" data-konfirmasi="Hapus kategori {{ $k->nama }}?">@csrf @method('DELETE')</form>
      @endforeach
      <form method="POST" action="{{ route('procurement.pengaturan.kategori.store') }}" class="d-flex gap-2 mt-3">@csrf
        <input name="kode" class="form-control" style="max-width:110px" placeholder="Kode" required>
        <input name="nama" class="form-control" placeholder="Kategori baru" required><button class="btn btn-success">Tambah</button></form>
    </div>
  </div>
  <div class="pp-card"><h2>Kode PO per Badan Usaha</h2>
    <p class="pp-muted">Dipakai pada nomor PO (mis. PO/CKU/2026/0001). Kosong = memakai kode perusahaan. Hanya berlaku untuk PO berikutnya.</p>
    @foreach($perusahaan as $p)
      <form method="POST" action="{{ route('procurement.pengaturan.perusahaan.update', $p->id) }}" class="d-flex gap-2 mb-2 align-items-center">@csrf @method('PUT')
        <span style="min-width:180px">{{ $p->nama }}</span>
        <input name="kode_po" class="form-control text-uppercase" style="max-width:140px" maxlength="10" value="{{ old('kode_po', $p->kode_po) }}" placeholder="{{ $p->kode }}">
        <button class="btn btn-sm btn-primary">Simpan</button>
      </form>
    @endforeach
  </div>
  <p class="pp-muted">Badan usaha dikelola di POS: Konfigurasi → Perusahaan.</p>
@endsection
