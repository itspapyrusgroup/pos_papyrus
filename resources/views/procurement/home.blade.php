@extends('procurement.layouts.app')
@section('title', 'Beranda')

@section('content')
  <div class="pp-title">Halo, {{ auth()->user()->name }}</div>

  @if(auth()->user()->hasPermission('procurement.pr.create'))
    <a href="{{ route('procurement.pr.create') }}" class="pp-btn pp-block mb-3"><i class="bi bi-plus-lg"></i> Buat PR Baru</a>
  @endif

  <div class="pp-grid pp-2">
    @if(auth()->user()->hasPermission('procurement.approval.approve'))
      <div class="pp-card">
        <h2>Perlu persetujuan saya <span class="pp-status pp-status-menunggu">{{ $inbox->count() }}</span></h2>
        @forelse($inbox as $pr)
          <a class="pp-list-item" href="{{ route('procurement.pr.show', $pr->id) }}">
            <div class="pp-row"><span class="pp-no">{{ $pr->nomor_permintaan }}</span><span class="pp-total">Rp {{ number_format($pr->total_estimasi, 0, ',', '.') }}</span></div>
            <div class="pp-muted">{{ $pr->pembuat?->name }} · {{ $pr->cabang?->nama }}</div>
          </a>
        @empty
          <div class="pp-empty"><i class="bi bi-check2-circle"></i>Tidak ada PR yang menunggu Anda.</div>
        @endforelse
        @if($inbox->isNotEmpty())<a href="{{ route('procurement.approval.index') }}">Lihat semua →</a>@endif
      </div>
    @endif

    <div class="pp-card">
      <h2>PR saya perlu revisi <span class="pp-status pp-status-revisi">{{ $perluRevisi->count() }}</span></h2>
      @forelse($perluRevisi as $pr)
        <a class="pp-list-item" href="{{ route('procurement.pr.show', $pr->id) }}">
          <div class="pp-row"><span class="pp-no">{{ $pr->nomor_permintaan }}</span><span class="pp-status pp-status-revisi">Revisi</span></div>
        </a>
      @empty
        <div class="pp-empty"><i class="bi bi-emoji-smile"></i>Tidak ada revisi.</div>
      @endforelse
    </div>

    <div class="pp-card">
      <h2>Menunggu persetujuan</h2>
      @forelse($menunggu as $pr)
        <a class="pp-list-item" href="{{ route('procurement.pr.show', $pr->id) }}">
          <div class="pp-row"><span class="pp-no">{{ $pr->nomor_permintaan }}</span>
            <span class="pp-status {{ \App\Models\PermintaanBarang::kelasStatus($pr->status) }}">{{ \App\Models\PermintaanBarang::labelStatus($pr->status) }}</span></div>
        </a>
      @empty
        <div class="pp-empty"><i class="bi bi-hourglass"></i>Tidak ada PR yang sedang diproses.</div>
      @endforelse
    </div>

    <div class="pp-card">
      <h2>Draft saya</h2>
      @forelse($draft as $pr)
        <a class="pp-list-item" href="{{ route('procurement.pr.show', $pr->id) }}">
          <div class="pp-row"><span class="pp-no">{{ $pr->nomor_permintaan }}</span><span class="pp-total">Rp {{ number_format($pr->total_estimasi, 0, ',', '.') }}</span></div>
        </a>
      @empty
        <div class="pp-empty"><i class="bi bi-file-earmark"></i>Tidak ada draft.</div>
      @endforelse
    </div>
  </div>
@endsection
