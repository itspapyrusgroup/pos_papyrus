@extends('procurement.layouts.app')
@section('title', $retur->nomor_retur)
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); $kelola = auth()->user()->hasPermission('procurement.retur.manage'); @endphp

@section('content')
  <div class="pp-card">
    <div class="pp-row"><div class="pp-title mb-0">{{ $retur->nomor_retur }}</div><span class="pp-status {{ $retur->dibatalkan() ? 'pp-status-gagal' : 'pp-status-sukses' }}">{{ $retur->dibatalkan() ? 'Dibatalkan' : 'Diposting' }}</span></div>
    <div class="pp-muted">{{ $retur->pemasok?->nama }} • GR <a href="{{ route('procurement.gr.show', $retur->penerimaan_barang_id) }}">{{ $retur->penerimaanBarang?->nomor_penerimaan }}</a> • PO {{ $retur->pesananPembelian?->nomor_po }} • {{ $retur->cabang?->nama }} • {{ $retur->tanggal_retur?->format('d/m/Y') }}</div>
    @if($retur->catatan)<div class="mt-1">{{ $retur->catatan }}</div>@endif
    @if($retur->dibatalkan())<div class="alert alert-danger py-2 mt-2 mb-0"><b>Dibatalkan</b> {{ $retur->dibatalkan_at->format('d/m/Y H:i') }} — {{ $retur->alasan_batal }}</div>@endif
    <a class="pp-btn pp-ghost mt-3" href="{{ route('procurement.retur.pdf', $retur->id) }}"><i class="bi bi-file-earmark-pdf"></i> Unduh PDF</a>
  </div>
  <div class="pp-card"><h2>Barang</h2>
    @foreach($retur->items as $i)<div class="d-flex justify-content-between border-bottom py-1"><span>{{ $i->produk?->nama }} <span class="pp-muted">— {{ $i->alasan_retur }}</span></span><b>{{ $n($i->qty) }}</b></div>@endforeach
  </div>
  @if($kelola && !$retur->dibatalkan())
    <div class="pp-card">
      <form method="POST" action="{{ route('procurement.retur.batal', $retur->id) }}" class="d-flex flex-wrap gap-2" data-konfirmasi="Batalkan retur ini? Stok dikembalikan.">
        @csrf<input class="form-control" style="flex:1 1 200px" name="alasan" placeholder="Alasan membatalkan retur" aria-label="Alasan membatalkan retur" required maxlength="500"><button class="pp-btn pp-danger" type="submit">Batalkan Retur</button></form>
    </div>
  @endif
  @if($riwayat->isNotEmpty())
    <div class="pp-card"><h2>Riwayat</h2>
      <ul class="pp-timeline mb-0">
        @foreach($riwayat as $r)
          <li class="ok"><b>{{ $r->aksi }}</b>
            <span class="pp-muted">· {{ $r->user?->name ?? 'Sistem' }} · {{ $r->created_at->format('d/m/Y H:i') }}</span>
            @if($r->komentar)<div>{{ $r->komentar }}</div>@endif</li>
        @endforeach
      </ul>
    </div>
  @endif
@endsection
