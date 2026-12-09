@extends('procurement.layouts.app')
@section('title', 'Beranda')

@section('content')
  @php $rpj = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp
  <div class="pp-grid pp-3 mb-3">
    <div class="pp-card mb-0"><div class="pp-kpi"><div><div class="judul">Pengeluaran Bulan Ini</div><div class="nilai">{{ $rpj($kpi['pengeluaran']) }}</div>
      <div class="pp-muted">Dari PO terbit bulan ini (komitmen)</div></div><div class="ikon"><i class="bi bi-graph-up-arrow"></i></div></div></div>
    <div class="pp-card mb-0"><div class="pp-kpi"><div><div class="judul">PR Menunggu Approval</div><div class="nilai">{{ $kpi['pr_menunggu'] }} Dokumen</div>
      <div class="small" style="color:#b45309">Senilai {{ $rpj($kpi['pr_menunggu_nilai']) }}</div></div><div class="ikon kuning"><i class="bi bi-clock"></i></div></div></div>
    <div class="pp-card mb-0"><div class="pp-kpi"><div><div class="judul">PO Aktif / Pengiriman</div><div class="nilai">{{ $kpi['po_aktif'] }} PO Aktif</div>
      <div class="small" style="color:#2563eb">Total {{ $rpj($kpi['po_aktif_nilai']) }}</div></div><div class="ikon biru"><i class="bi bi-truck"></i></div></div></div>
  </div>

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
