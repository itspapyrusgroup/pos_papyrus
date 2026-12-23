@extends('procurement.layouts.app')
@section('title', $d->nomor)
@php
  use App\Models\Distribusi as D;
  $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $kelola = auth()->user()->hasPermission('procurement.distribusi.manage');
  $labelAksi = ['buat' => 'Draft dibuat', 'kirim' => 'Dikirim', 'konfirmasi' => 'Diterima / dikonfirmasi', 'batalkan' => 'Dibatalkan'];
@endphp

@section('content')
  <div class="pp-title">{{ $d->nomor }} <span class="pp-status {{ D::kelasStatus($d->status) }}">{{ D::labelStatus($d->status) }}</span></div>
  <div class="pp-card"><div class="pp-meta">
    <div><div class="pp-muted">Referensi PR</div><b>@if($d->permintaanBarang)<a href="{{ route('procurement.pr.show', $d->permintaan_barang_id) }}">{{ $d->permintaanBarang->nomor_permintaan }}</a>@else - @endif</b></div>
    <div><div class="pp-muted">Gudang asal</div><b>{{ $d->gudang?->nama }}</b></div>
    <div><div class="pp-muted">Cabang tujuan</div><b>{{ $d->tujuan?->nama }}</b></div>
    <div><div class="pp-muted">Departemen</div><b>{{ $d->departemen?->nama ?? '-' }}</b></div>
    <div><div class="pp-muted">Tanggal</div><b>{{ $d->tanggal?->format('d/m/Y') }}</b></div>
    <div><div class="pp-muted">Dibuat oleh</div><b>{{ $d->pembuat?->name ?? '-' }}</b></div>
  </div>
  @if($d->catatan)<hr><div class="pp-muted">Catatan</div>{{ $d->catatan }}@endif
  @if($d->alasan_batal)<hr><div class="text-danger"><b>Dibatalkan:</b> {{ $d->alasan_batal }}</div>@endif
  @if($d->catatan_konfirmasi)<hr><div class="pp-muted">Catatan penerima</div>{{ $d->catatan_konfirmasi }}@endif</div>

  @if($bolehKonfirmasi)
    <form method="POST" action="{{ route('procurement.distribusi.konfirmasi', $d->id) }}" data-konfirmasi="Konfirmasi penerimaan barang ini?">@csrf
  @endif
  <div class="pp-card"><h2>Barang</h2>
    @foreach($d->items as $i)
      <div class="pp-item">
        <div class="d-flex justify-content-between"><b>{{ $i->produk?->nama }}</b><span>Dikirim <b>{{ $n($i->qty_kirim) }}</b>@if($i->qty_diterima !== null) • diterima <b>{{ $n($i->qty_diterima) }}</b>@endif</span></div>
        @if($i->catatan && !$bolehKonfirmasi)<div class="pp-muted">{{ $i->catatan }}</div>@endif
        @if($bolehKonfirmasi)
          <div class="row g-2 mt-1">
            <div class="col-5 col-md-3"><label class="form-label" for="qtyDst{{ $i->id }}">Qty diterima</label><input class="form-control" id="qtyDst{{ $i->id }}" type="number" inputmode="decimal" step="any" min="0" max="{{ $i->qty_kirim }}" name="item[{{ $i->id }}][qty_diterima]" value="{{ old("item.{$i->id}.qty_diterima", $n($i->qty_kirim)) }}" required></div>
            <div class="col-7 col-md-9"><label class="form-label" for="catatanDst{{ $i->id }}">Catatan <span class="pp-muted">(wajib bila kurang/rusak)</span></label><input class="form-control" id="catatanDst{{ $i->id }}" name="item[{{ $i->id }}][catatan]" maxlength="500"></div>
          </div>
        @endif
      </div>
    @endforeach
    @if($bolehKonfirmasi)<label class="form-label mt-2" for="catatanUmumDst">Catatan umum</label><textarea class="form-control" id="catatanUmumDst" name="catatan" rows="1"></textarea>@endif
  </div>
  @if($bolehKonfirmasi)
    <div class="pp-sticky-actions"><button type="submit" class="pp-btn pp-ok">Konfirmasi Barang Diterima</button></div><div class="mb-5 pb-4"></div></form>
  @endif

  <div class="pp-card"><h2>Riwayat</h2><ul class="pp-timeline mb-0">@foreach($riwayat as $log)
    <li class="ok"><b>{{ $labelAksi[$log->aksi] ?? $log->aksi }}</b> <span class="pp-muted">· {{ $log->user?->name ?? 'Sistem' }} · {{ $log->created_at?->format('d/m/Y H:i') }}</span>@if($log->komentar)<div>“{{ $log->komentar }}”</div>@endif</li>@endforeach</ul></div>

  @if($kelola && in_array($d->status, [D::DRAFT, D::DIKIRIM], true))
    <div class="d-flex flex-wrap gap-2 mb-5 pb-4">
      @if($d->status === D::DRAFT)
        <form method="POST" action="{{ route('procurement.distribusi.kirim', $d->id) }}" data-konfirmasi="Kirim distribusi? Stok gudang akan berkurang.">@csrf<button class="pp-btn pp-ok" type="submit"><i class="bi bi-truck"></i> Kirim</button></form>
      @endif
      <button type="button" class="pp-btn pp-danger" data-bs-toggle="modal" data-bs-target="#modalBatalDst"><i class="bi bi-x-circle"></i> Batalkan</button>
    </div>
    <div class="modal fade" id="modalBatalDst" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('procurement.distribusi.batalkan', $d->id) }}">@csrf
      <div class="modal-header"><h5 class="modal-title">Batalkan Distribusi</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body"><label class="form-label" for="alasanBatalDst">Alasan *</label><textarea id="alasanBatalDst" name="alasan" class="form-control" rows="3" required maxlength="500"></textarea>@if($d->status === D::DIKIRIM)<div class="pp-muted mt-2">Stok dikembalikan ke gudang asal.</div>@endif</div>
      <div class="modal-footer"><button type="submit" class="pp-btn pp-danger">Batalkan</button></div></form></div></div>
  @endif
@endsection
