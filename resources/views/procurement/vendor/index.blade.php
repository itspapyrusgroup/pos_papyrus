@extends('procurement.layouts.app')
@section('title', 'Database Vendor')

@section('content')
  <div class="pp-title">Database Vendor
    @if(auth()->user()->hasPermission('procurement.vendor.manage'))
      <button type="button" class="pp-btn ms-auto" data-bs-toggle="modal" data-bs-target="#modalVendor"><i class="bi bi-plus-lg"></i> Vendor Baru</button>
    @endif
  </div>

  <form method="GET" class="pp-card">
    <div class="row g-2">
      <div class="col-12 col-md-5"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama, kategori, PIC"></div>
      <div class="col-6 col-md-3"><select name="tipe" class="form-select"><option value="">Semua tipe</option>
        @foreach(config('procurement.tipe_vendor') as $k => $l)<option value="{{ $k }}" @selected(request('tipe') === $k)>{{ $l }}</option>@endforeach</select></div>
      <div class="col-6 col-md-3"><select name="aktif" class="form-select">
        <option value="1" @selected(request('aktif', '1') === '1')>Aktif</option><option value="0" @selected(request('aktif') === '0')>Nonaktif</option><option value="semua" @selected(request('aktif') === 'semua')>Semua</option></select></div>
      <div class="col-12 col-md-1"><button class="pp-btn pp-block" type="submit"><i class="bi bi-search"></i></button></div>
    </div>
  </form>

  <div class="pp-grid pp-3">
    @forelse($daftar as $v)
      <a class="pp-list-item mb-0" href="{{ route('procurement.vendor.show', $v->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $v->nama }}</span>
          @if($v->rating())<span class="pp-status pp-status-sebagian"><i class="bi bi-star-fill"></i> {{ number_format($v->rating(), 1, ',', '.') }}</span>@endif</div>
        <div class="pp-muted mt-1">{{ $v->labelTipe() }}@if($v->kategori && $v->kategori !== 'Default') · {{ $v->kategori }}@endif @unless($v->status)· <b>Nonaktif</b>@endunless</div>
        <div class="pp-muted">PIC: {{ $v->kontak ?: '-' }} · {{ $v->whatsapp ?: $v->telepon ?: '-' }}</div>
        <div class="mt-1"><span class="pp-status pp-status-draft">{{ $v->labelTop() }}</span>
          <span class="pp-status pp-status-draft">Lead time {{ $v->lead_time_hari }} hari</span>
          <span class="pp-status pp-status-draft">{{ $v->pesanan_pembelian_count }} PO</span></div>
      </a>
    @empty
      <div class="pp-card pp-empty" style="grid-column:1/-1"><i class="bi bi-shop"></i>Belum ada vendor yang cocok.</div>
    @endforelse
  </div>
  <div class="mt-3">{{ $daftar->links() }}</div>

  @if(auth()->user()->hasPermission('procurement.vendor.manage'))
    <div class="modal fade" id="modalVendor" tabindex="-1">
      <div class="modal-dialog modal-lg modal-fullscreen-md-down modal-dialog-scrollable"><form class="modal-content" method="POST" action="{{ route('procurement.vendor.store') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Vendor Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">@include('procurement.vendor._form', ['vendor' => new \App\Models\Pemasok()])</div>
        <div class="modal-footer"><button type="submit" class="pp-btn">Simpan Vendor</button></div>
      </form></div>
    </div>
  @endif
@endsection
