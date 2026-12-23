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
      <div class="col-12 col-md-5"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama, kategori, PIC" aria-label="Cari vendor"></div>
      <div class="col-6 col-md-3"><select name="tipe" class="form-select" aria-label="Tipe vendor"><option value="">Semua tipe</option>
        @foreach(config('procurement.tipe_vendor') as $k => $l)<option value="{{ $k }}" @selected(request('tipe') === $k)>{{ $l }}</option>@endforeach</select></div>
      <div class="col-6 col-md-3"><select name="aktif" class="form-select" aria-label="Status vendor">
        <option value="1" @selected(request('aktif', '1') === '1')>Aktif</option><option value="0" @selected(request('aktif') === '0')>Nonaktif</option><option value="semua" @selected(request('aktif') === 'semua')>Semua</option></select></div>
      <div class="col-12 col-md-1"><button class="pp-btn pp-block" type="submit" aria-label="Cari vendor"><i class="bi bi-search"></i></button></div>
    </div>
  </form>

  <div class="pp-grid pp-2">
    @forelse($daftar as $v)
      <div class="pp-card pp-card-vendor mb-0">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <span class="pp-tag pp-tag-hijau">{{ $v->kategori && $v->kategori !== 'Default' ? $v->kategori : $v->labelTipe() }}</span>
          @if($v->rating())<span class="pp-rating"><i class="bi bi-star-fill"></i> {{ number_format($v->rating(), 1, ',', '.') }}</span>@endif
        </div>
        <a href="{{ route('procurement.vendor.show', $v->id) }}" class="d-block fs-5 fw-bold mt-2" style="color:var(--pp-ink)">{{ $v->nama }}@unless($v->status) <span class="pp-status pp-status-draft">Nonaktif</span>@endunless</a>
        <div class="pp-info"><i class="bi bi-person-check"></i><span>PIC: <b>{{ $v->kontak ?: '-' }}</b></span></div>
        <div class="pp-info"><i class="bi bi-telephone"></i><span>{{ $v->whatsapp ?: $v->telepon ?: '-' }}</span></div>
        <div class="pp-info"><i class="bi bi-geo-alt"></i><span>{{ \Illuminate\Support\Str::limit($v->alamat ?: '-', 70) }}</span></div>
        <div class="pp-foot">
          <div><span class="pp-tag">ToP: {{ $v->labelTop() }}</span> <span class="pp-muted ms-1">Lead: {{ $v->lead_time_hari }} hr</span></div>
          <a href="{{ route('procurement.vendor.show', $v->id) }}" class="fw-bold">{{ auth()->user()->hasPermission('procurement.vendor.manage') ? 'Edit' : 'Detail' }}</a>
        </div>
      </div>
    @empty
      <div class="pp-card pp-empty" style="grid-column:1/-1"><i class="bi bi-shop"></i>Belum ada vendor yang cocok.</div>
    @endforelse
  </div>
  <div class="mt-3">{{ $daftar->links() }}</div>

  @if(auth()->user()->hasPermission('procurement.vendor.manage'))
    <div class="modal fade" id="modalVendor" tabindex="-1">
      <div class="modal-dialog modal-lg modal-fullscreen-md-down modal-dialog-scrollable"><form class="modal-content" method="POST" action="{{ route('procurement.vendor.store') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Vendor Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body">@include('procurement.vendor._form', ['vendor' => new \App\Models\Pemasok()])</div>
        <div class="modal-footer"><button type="submit" class="pp-btn">Simpan Vendor</button></div>
      </form></div>
    </div>
  @endif
@endsection
