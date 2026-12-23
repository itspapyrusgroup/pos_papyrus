@extends('procurement.layouts.app')
@section('title', $gr->nomor_penerimaan)
@php
  $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $labelAksi = ['posting' => 'GR diposting', 'batalkan' => 'GR dibatalkan'];
  $bolehKelola = auth()->user()->hasPermission('procurement.gr.manage');
@endphp

@section('content')
  <div class="pp-title">{{ $gr->nomor_penerimaan }}
    <span class="pp-status {{ $gr->dibatalkan() ? 'pp-status-gagal' : 'pp-status-sukses' }}">{{ $gr->dibatalkan() ? 'Dibatalkan' : 'Diposting' }}</span></div>

  <div class="pp-card">
    <div class="pp-meta">
      <div><div class="pp-muted">PO</div><b><a href="{{ route('procurement.po.show', $gr->pesanan_pembelian_id) }}">{{ $gr->pesananPembelian?->nomor_po }}</a></b></div>
      <div><div class="pp-muted">Vendor</div><b>{{ $gr->pesananPembelian?->pemasok?->nama }}</b></div>
      <div><div class="pp-muted">Gudang tujuan</div><b>{{ $gr->cabang?->nama }}</b></div>
      <div><div class="pp-muted">Tanggal terima</div><b>{{ $gr->tanggal_penerimaan?->format('d/m/Y') }}</b></div>
      <div><div class="pp-muted">No. surat jalan</div><b>{{ $gr->nomor_surat_jalan ?: '-' }}</b></div>
      <div><div class="pp-muted">Penerima</div><b>{{ $gr->pembuat?->name ?? '-' }}</b></div>
    </div>
    @if($gr->catatan)<hr><div class="pp-muted">Catatan</div>{{ $gr->catatan }}@endif
    @if($gr->dibatalkan())<hr><div class="text-danger"><b>Dibatalkan:</b> {{ $gr->alasan_batal }}</div>@endif
    <div class="mt-2 d-flex gap-3 flex-wrap">
      @if($gr->foto_surat_jalan_path)<a href="{{ route('procurement.gr.foto', [$gr->id, 'surat-jalan']) }}" target="_blank"><i class="bi bi-image"></i> Foto surat jalan</a>@endif
      @if($gr->foto_barang_path)<a href="{{ route('procurement.gr.foto', [$gr->id, 'barang']) }}" target="_blank"><i class="bi bi-image"></i> Foto barang</a>@endif
    </div>
  </div>

  <div class="pp-card">
    <h2>Barang</h2>
    @foreach($gr->items as $it)
      <div class="pp-item">
        <b>{{ $it->produk?->nama }}</b>
        <div class="pp-muted">Diterima <b class="text-dark">{{ $n($gr->dibatalkan() ? $it->qty_dibatalkan : $it->qty_terima) }}</b>@if($gr->dibatalkan()) (dibatalkan)@endif
          @if($it->qty_reject > 0) • reject <b class="text-danger">{{ $n($it->qty_reject) }}</b> ({{ $it->alasan_reject }})@endif
          @if($it->batch) • batch {{ $it->batch }}@endif @if($it->expired_date) • exp {{ $it->expired_date->format('d/m/Y') }}@endif</div>
        @if($it->catatan)<div class="pp-muted">{{ $it->catatan }}</div>@endif
      </div>
    @endforeach
  </div>

  <div class="pp-card"><h2>Riwayat</h2>
    <ul class="pp-timeline mb-0">@foreach($riwayat as $log)
      <li class="ok"><b>{{ $labelAksi[$log->aksi] ?? $log->aksi }}</b> <span class="pp-muted">· {{ $log->user?->name ?? 'Sistem' }} · {{ $log->created_at?->format('d/m/Y H:i') }}</span>
        @if($log->komentar)<div>“{{ $log->komentar }}”</div>@endif</li>@endforeach</ul>
  </div>

  @if($bolehKelola && !$gr->dibatalkan())
    <div class="mb-5 pb-4"><button type="button" class="pp-btn pp-danger" data-bs-toggle="modal" data-bs-target="#modalBatalGr"><i class="bi bi-x-circle"></i> Batalkan GR</button></div>
    <div class="modal fade" id="modalBatalGr" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('procurement.gr.batalkan', $gr->id) }}">
      @csrf
      <div class="modal-header"><h5 class="modal-title">Batalkan GR</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body"><label class="form-label" for="alasanBatalGr">Alasan *</label><textarea id="alasanBatalGr" name="alasan" class="form-control" rows="3" required maxlength="500"></textarea>
        <div class="pp-muted mt-2">Stok dikurangi kembali lewat mutasi balik. Gagal bila stok sudah terpakai atau terdistribusi.</div></div>
      <div class="modal-footer"><button type="submit" class="pp-btn pp-danger">Batalkan GR</button></div>
    </form></div></div>
  @endif
@endsection
