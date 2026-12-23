@extends('procurement.layouts.app')
@section('title', 'Pratinjau Import')
@php
  $jenis = $meta['jenis'];
  $label = ['ok' => ['Siap', 'pp-status-sukses'], 'peringatan' => ['Periksa', 'pp-status-menunggu'], 'duplikat' => ['Duplikat', 'pp-status-sebagian'], 'error' => ['Error', 'pp-status-gagal']];
  $kolomTampil = $jenis === 'supplier' ? ['nama' => 'Nama', 'tipe' => 'Tipe', 'telepon' => 'Telepon', 'email' => 'Email'] : ['tanggal_mentah' => 'Tanggal asli', 'tanggal' => 'Tanggal terbaca', 'supplier' => 'Supplier', 'barang_nama' => 'Barang', 'qty' => 'Qty', 'harga' => 'Harga', 'nomor_po' => 'No. PO'];
  $batas = 1000;
@endphp
@section('content')
  <div class="pp-title">Pratinjau Import — {{ \App\Services\Procurement\Import\ImportService::JENIS[$jenis] }} <small>{{ $meta['nama'] }}</small></div>

  <form method="GET" class="pp-card">
    <h2>1. Pemetaan Kolom</h2>
    <div class="row g-2">
      @if(count($berkas['sheets']) > 1)
        <div class="col-12 col-md-3"><label class="form-label" for="importSheet">Sheet</label><select id="importSheet" name="sheet" class="form-select" onchange="this.form.submit()">@foreach($berkas['sheets'] as $i => $n)<option value="{{ $i }}" @selected($sheet === $i)>{{ $n }}</option>@endforeach</select></div>
      @endif
      @foreach($field as $k => [$nama, $wajib])
        <div class="col-6 col-md-3"><label class="form-label" for="peta{{ $k }}">{{ $nama }} @if($wajib)<span class="text-danger">*</span>@endif</label>
          <select id="peta{{ $k }}" name="peta[{{ $k }}]" class="form-select"><option value="">— tidak ada —</option>@foreach($berkas['header'] as $i => $h)<option value="{{ $i }}" @selected(($peta[$k] ?? null) === $i)>{{ $h !== '' ? $h : 'Kolom ' . ($i + 1) }}</option>@endforeach</select></div>
      @endforeach
      @if($jenis === 'riwayat')
        <div class="col-6 col-md-3"><label class="form-label" for="importTahun">Tahun bila tanggal tanpa tahun</label><input id="importTahun" type="number" name="tahun" class="form-control" value="{{ $opsi['tahun'] }}" min="2000" max="2100"></div>
        <div class="col-12 col-md-6"><label class="form-label d-block">Barang yang belum ada di master</label>
          <input type="hidden" name="buat_barang" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="buat_barang" value="1" id="buatBarang" @checked($opsi['buat_barang'])><label class="form-check-label" for="buatBarang">Buat barang baru di master (tanpa ini, barang tak dikenal dilewati)</label></div></div>
        <div class="col-6 col-md-3"><label class="form-label" for="importMinFrek">Dicentang otomatis bila muncul ≥ (kali)</label><input id="importMinFrek" type="number" name="min_frekuensi" class="form-control" value="{{ $opsi['min_frekuensi'] }}" min="1" max="50"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="importPerusahaan">Badan usaha bila kolom kosong</label><select id="importPerusahaan" name="perusahaan_id" class="form-select"><option value="">— tidak ada —</option>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected(($opsi['perusahaan_id'] ?? null) == $p->id)>{{ $p->kode }}</option>@endforeach</select></div>
      @endif
      <div class="col-12"><button class="pp-btn pp-ghost" type="submit"><i class="bi bi-arrow-repeat"></i> Perbarui Pratinjau</button></div>
    </div>
  </form>

  <div class="pp-card">
    <h2>2. Hasil Pemeriksaan</h2>
    <div class="d-flex flex-wrap gap-2 mb-2">@foreach($label as $k => [$l, $kelas])<span class="pp-status {{ $kelas }}">{{ $l }}: {{ $hitung[$k] ?? 0 }}</span>@endforeach<span class="pp-muted">dari {{ count($analisis) }} baris</span></div>
    @unless($wajibLengkap)<div class="alert alert-warning py-2">Petakan semua kolom wajib (*) lebih dulu.</div>@endunless

    <form method="POST" action="{{ route('procurement.import.proses', $token) }}" data-konfirmasi="Simpan baris yang dicentang? Aksi ini tidak dapat dibatalkan otomatis.">
      @csrf
      <input type="hidden" name="sheet" value="{{ $sheet }}"><input type="hidden" name="tahun" value="{{ $opsi['tahun'] }}"><input type="hidden" name="perusahaan_id" value="{{ $opsi['perusahaan_id'] }}"><input type="hidden" name="buat_barang" value="{{ $opsi['buat_barang'] ? 1 : 0 }}"><input type="hidden" name="min_frekuensi" value="{{ $opsi['min_frekuensi'] }}">
      @foreach($peta as $k => $i)<input type="hidden" name="peta[{{ $k }}]" value="{{ $i }}">@endforeach
      <div class="table-responsive" style="max-height:560px">
        <table class="table table-sm align-middle">
          <thead class="sticky-top bg-white"><tr><th style="width:36px"><input type="checkbox" class="form-check-input" id="semua" title="Pilih semua baris yang bisa diimpor" aria-label="Pilih semua baris yang bisa diimpor"></th><th>Baris</th><th>Status</th>@foreach($kolomTampil as $l)<th>{{ $l }}</th>@endforeach<th>Catatan</th></tr></thead>
          <tbody>
          @foreach(array_slice($analisis, 0, $batas, true) as $no => $r)
            <tr class="{{ $r['status'] === 'error' ? 'table-danger' : ($r['status'] === 'peringatan' ? 'table-warning' : ($r['status'] === 'duplikat' ? 'table-light text-muted' : '')) }}">
              <td>@if($r['bisa'])<input type="checkbox" class="form-check-input pilih" name="pilih[]" value="{{ $no }}" @checked($r['pilih'])>@endif</td>
              <td>{{ $no }}</td><td><span class="pp-status {{ $label[$r['status']][1] }}">{{ $label[$r['status']][0] }}</span></td>
              @foreach($kolomTampil as $k => $l)<td>{{ is_float($r['data'][$k] ?? null) ? rtrim(rtrim(number_format($r['data'][$k], 2, ',', '.'), '0'), ',') : ($r['data'][$k] ?? '') }}</td>@endforeach
              <td class="small">{{ implode(' ', $r['pesan']) }}</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
      @if(count($analisis) > $batas)<div class="pp-muted">Pratinjau dan impor dibatasi {{ $batas }} baris per berkas; baris selebihnya tidak diproses. Bagi berkas menjadi beberapa bagian bila lebih.</div>@endif
      <div class="pp-sticky-actions"><a class="pp-btn pp-ghost" href="{{ route('procurement.import.index') }}">Batal</a><button class="pp-btn" type="submit" @disabled(!$wajibLengkap)>Impor Baris Terpilih</button></div>
    </form>
  </div>
@endsection
@push('scripts')
<script>document.getElementById('semua')?.addEventListener('change', function () { document.querySelectorAll('.pilih').forEach(c => c.checked = this.checked); });</script>
@endpush
