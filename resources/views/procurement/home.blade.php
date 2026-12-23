@extends('procurement.layouts.app')
@section('title', 'Beranda')

@section('content')
  @php
    $rpj = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $pct = $kpi['pct_pagu'];
    $warnaPagu = $pct === null ? '#94a3b8' : ($pct > 100 ? '#dc2626' : ($pct >= 80 ? '#f59e0b' : '#059669'));
    $tglPeriode = \Carbon\Carbon::createFromFormat('Y-m-d', $periode . '-01');
    $u = auth()->user();
    $linkBudget = $u->hasPermission('procurement.budget.read') ? route('procurement.budget.index', ['periode' => $periode]) : null;
    $linkPr = $u->hasPermission('procurement.pr.read')
      ? route('procurement.pr.index', ['status' => 'MENUNGGU'])
      : ($u->hasPermission('procurement.approval.read') ? route('procurement.approval.index') : null);
    $linkPo = $u->hasPermission('procurement.po.read') ? route('procurement.po.index') : null;
  @endphp
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <input type="month" name="periode" class="form-control" style="max-width:170px" value="{{ $periode }}" onchange="this.form.submit()" aria-label="Periode">
    <select name="perusahaan_id" class="form-select" style="max-width:220px" onchange="this.form.submit()" aria-label="Badan usaha"><option value="">Semua badan usaha</option>@foreach($perusahaanList as $p)<option value="{{ $p->id }}" @selected($perusahaanId === $p->id)>{{ $p->kode }} — {{ $p->nama }}</option>@endforeach</select>
    <select name="cabang_id" class="form-select" style="max-width:220px" onchange="this.form.submit()" aria-label="Cabang"><option value="">Semua cabang</option>@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected($cabangId === $c->id)>{{ $c->nama }}</option>@endforeach</select>
  </form>

  @if($perluRevisi->isNotEmpty())
    <div class="pp-card" style="border-left:4px solid #f59e0b">
      <h2><i class="bi bi-pencil-square"></i> PR perlu revisi ({{ $perluRevisi->count() }})</h2>
      @foreach($perluRevisi as $pr)
        <a class="pp-list-item" href="{{ route('procurement.pr.show', $pr->id) }}">
          <div class="pp-row"><span class="pp-no">{{ $pr->nomor_permintaan }}</span><span class="pp-status pp-status-revisi">Revisi Diminta</span></div>
          <div class="pp-muted">{{ $rpj($pr->total_estimasi) }} • {{ $pr->items->count() }} item @if($pr->tanggal_dibutuhkan) • dibutuhkan {{ $pr->tanggal_dibutuhkan->format('d/m/Y') }}@endif</div>
        </a>
      @endforeach
    </div>
  @endif

  <div class="pp-grid pp-4 mb-3" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
    <{{ $linkBudget ? 'a' : 'div' }} @if($linkBudget) href="{{ $linkBudget }}" @endif class="pp-card mb-0{{ $linkBudget ? ' pp-card-link' : '' }}" @if($linkBudget) aria-label="Lihat budget" @endif><div class="pp-kpi"><div><div class="judul">Pengeluaran Periode Ini</div><div class="nilai">{{ $rpj($kpi['pengeluaran']) }}</div>
      <div class="pp-muted">@if($kpi['pagu'] > 0)dari pagu {{ $rpj($kpi['pagu']) }} (<b style="color:{{ $warnaPagu }}">{{ $pct }}%</b>)@else Komitmen PO terbit — belum ada pagu @endif</div></div><div class="ikon"><i class="bi bi-graph-up-arrow"></i></div></div></{{ $linkBudget ? 'a' : 'div' }}>
    <{{ $linkBudget ? 'a' : 'div' }} @if($linkBudget) href="{{ $linkBudget }}" @endif class="pp-card mb-0{{ $linkBudget ? ' pp-card-link' : '' }}" @if($linkBudget) aria-label="Lihat sisa budget" @endif><div class="pp-kpi"><div><div class="judul">Sisa Budget Tersedia</div>
      @if($kpi['pagu'] > 0)<div class="nilai" style="color:{{ $kpi['sisa_pagu'] < 0 ? '#dc2626' : 'inherit' }}">{{ $rpj($kpi['sisa_pagu']) }}</div>
        <div class="pp-progress mt-2" style="min-width:140px"><span style="width:{{ min($pct, 100) }}%;background:{{ $warnaPagu }}"></span></div>
      @else<div class="nilai">-</div><div class="pp-muted">Pagu belum diatur</div>@endif</div><div class="ikon biru"><i class="bi bi-wallet2"></i></div></div></{{ $linkBudget ? 'a' : 'div' }}>
    <{{ $linkPr ? 'a' : 'div' }} @if($linkPr) href="{{ $linkPr }}" @endif class="pp-card mb-0{{ $linkPr ? ' pp-card-link' : '' }}" @if($linkPr) aria-label="Lihat PR menunggu approval" @endif><div class="pp-kpi"><div><div class="judul">PR Menunggu Approval</div><div class="nilai">{{ $kpi['pr_menunggu'] }} Dokumen</div>
      <div class="small" style="color:#b45309">Senilai {{ $rpj($kpi['pr_menunggu_nilai']) }}</div></div><div class="ikon kuning"><i class="bi bi-clock"></i></div></div></{{ $linkPr ? 'a' : 'div' }}>
    <{{ $linkPo ? 'a' : 'div' }} @if($linkPo) href="{{ $linkPo }}" @endif class="pp-card mb-0{{ $linkPo ? ' pp-card-link' : '' }}" @if($linkPo) aria-label="Lihat PO aktif" @endif><div class="pp-kpi"><div><div class="judul">PO Aktif / Pengiriman</div><div class="nilai">{{ $kpi['po_aktif'] }} PO Aktif</div>
      <div class="small" style="color:#2563eb">Total {{ $rpj($kpi['po_aktif_nilai']) }}</div></div><div class="ikon biru"><i class="bi bi-truck"></i></div></div></{{ $linkPo ? 'a' : 'div' }}>
  </div>

  @if(count($tugas))
    <div class="pp-card">
      <h2>Tugas Saya</h2>
      <div class="d-flex flex-wrap gap-2">
        @foreach($tugas as $t)
          <a href="{{ $t['url'] }}" class="d-flex align-items-center gap-2 p-3" style="flex:1 1 230px;background:var(--pp-bg);border:1px solid var(--pp-line);border-radius:12px;color:inherit">
            <span class="fs-4" style="color:{{ $t['warna'] }}"><i class="bi {{ $t['ikon'] }}"></i></span>
            <span class="flex-grow-1">{{ $t['judul'] }}</span><b class="fs-5" style="color:{{ $t['jumlah'] > 0 ? $t['warna'] : '#94a3b8' }}">{{ $t['jumlah'] }}</b>
          </a>
        @endforeach
      </div>
    </div>
  @endif

  @php $warna = ['#059669', '#14b8a6', '#3b82f6', '#6366f1', '#f59e0b', '#ec4899']; $maks = max(collect($ringkasan)->map(fn ($r) => max($r['komitmen'], $r['pagu'] ?? 0))->max() ?? 0, 1); @endphp
  <div class="pp-card">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
      <div><h2 class="mb-0">Realisasi Pengeluaran vs Budget per Kategori</h2><div class="pp-muted">Batang berwarna = komitmen PO terbit; garis = pagu. Aktual = barang yang sudah diterima.</div></div>
      <span class="pp-chip">{{ $tglPeriode->translatedFormat('F Y') }}</span>
    </div>
    @forelse($ringkasan as $i => $r)
      @php $w = $warna[$i % count($warna)]; $over = $r['pagu'] !== null && $r['komitmen'] > $r['pagu']; @endphp
      <div class="mb-3">
        <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <span class="fw-semibold"><i class="bi bi-circle-fill small me-2" style="color:{{ $w }}"></i>{{ $r['nama'] }}</span>
          <span><b style="{{ $over ? 'color:#dc2626' : '' }}">{{ $rpj($r['komitmen']) }}</b> <span class="pp-muted">/ {{ $r['pagu'] === null ? 'tanpa pagu' : $rpj($r['pagu']) }}@if($r['persen'] !== null) ({{ $r['persen'] }}%)@endif</span></span>
        </div>
        <div class="pp-progress mt-1" style="position:relative"><span style="width:{{ round($r['komitmen'] / $maks * 100) }}%;background:{{ $over ? '#dc2626' : $w }}"></span>
          @if($r['pagu'] !== null)<i style="position:absolute;top:-3px;bottom:-3px;width:2px;background:#0f172a;left:{{ round($r['pagu'] / $maks * 100) }}%" title="Pagu"></i>@endif</div>
        <div class="pp-muted small">Aktual diterima {{ $rpj($r['aktual']) }}</div>
      </div>
    @empty
      <div class="pp-empty"><i class="bi bi-bar-chart"></i>Belum ada PO terbit atau pagu pada periode ini.</div>
    @endforelse
  </div>

  @if(auth()->user()->hasPermission('procurement.stok.read'))
    <div class="pp-card">
      <div class="d-flex align-items-center gap-3 mb-3">
        <span class="pp-kpi"><span class="ikon" style="background:#fee2e2;color:#dc2626"><i class="bi bi-exclamation-triangle"></i></span></span>
        <div><h2 class="mb-0">Peringatan Stok Menipis</h2><div class="pp-muted">{{ $stokMenipis->count() }} item di bawah batas minimum</div></div>
      </div>
      @forelse($stokMenipis as $m)
        <div class="d-flex justify-content-between align-items-center gap-2 p-3 mb-2" style="background:#fff7f7;border:1px solid #fecaca;border-radius:12px">
          <div><div class="small fw-bold" style="color:#dc2626">{{ $m->kode }} <span class="pp-muted fw-normal">• {{ $m->cabang }}</span></div><div class="fw-semibold">{{ $m->nama }}</div>
            <div class="small">Sisa: <b style="color:#dc2626">{{ rtrim(rtrim(number_format($m->stok, 2, ',', '.'), '0'), ',') }}</b> (Min: {{ rtrim(rtrim(number_format($m->stok_minimum, 2, ',', '.'), '0'), ',') }})</div></div>
          @if(auth()->user()->bolehMengajukanPr())
            @php $saran = max(($m->stok_maksimum > 0 ? $m->stok_maksimum : $m->stok_minimum * 2) - $m->stok, 0); @endphp
            <a class="pp-btn pp-ghost" style="min-height:38px" href="{{ route('procurement.pr.create', ['cabang_id' => $m->cabang_id, 'isi' => [$m->produk_id => $saran]]) }}">+ Buat PR</a>
          @endif
        </div>
      @empty
        <div class="pp-empty"><i class="bi bi-check2-circle"></i>Semua stok di atas batas minimum.</div>
      @endforelse
    </div>
  @endif

  <div class="pp-grid pp-2">
    <div class="pp-card">
      <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="mb-0">Antrean Purchase Request Terbaru</h2><a class="fw-bold small" href="{{ route('procurement.pr.index') }}">Lihat Semua ›</a></div>
      @forelse($antreanPr as $pr)
        <a class="d-flex justify-content-between align-items-start gap-2 py-3 border-top" href="{{ route('procurement.pr.show', $pr->id) }}" style="color:inherit">
          <div><b>{{ $pr->nomor_permintaan }}</b>
            @if($pr->prioritas !== 'NORMAL')<span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ strtoupper(\App\Models\PermintaanBarang::PRIORITAS[$pr->prioritas]) }}</span>@endif
            <div class="pp-muted">{{ $pr->departemen?->nama ?? '-' }} • {{ $pr->items->count() }} item • Oleh {{ $pr->pembuat?->name }}</div></div>
          <div class="text-end"><b class="text-nowrap">{{ $rpj($pr->total_estimasi) }}</b><div><span class="pp-status {{ \App\Models\PermintaanBarang::kelasStatus($pr->status) }}">{{ \App\Models\PermintaanBarang::labelStatus($pr->status) }}</span></div></div>
        </a>
      @empty
        <div class="pp-empty"><i class="bi bi-inbox"></i>Belum ada PR.</div>
      @endforelse
    </div>
    <div class="pp-card">
      <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="mb-0">Log Aktivitas Gudang &amp; Penerimaan</h2>@if(auth()->user()->hasPermission('procurement.stok.read'))<a class="fw-bold small" href="{{ route('procurement.stok.index') }}">Cek Stok ›</a>@endif</div>
      @forelse($logGudang as $log)
        @php $pr = $produkLog[$log->produk_id] ?? null; @endphp
        <div class="d-flex justify-content-between align-items-center gap-2 p-3 mb-2" style="background:var(--pp-bg);border:1px solid var(--pp-line);border-radius:12px">
          <div><div class="small fw-bold" style="color:#059669">MASUK (GR)</div><div class="fw-semibold">{{ $pr?->nama ?? '-' }}</div>
            <div class="pp-muted">{{ $log->catatan ?: ($log->referensi_tipe . ' #' . $log->referensi_id) }} • {{ $log->tanggal_mutasi?->format('d/m/Y H:i') }}</div></div>
          <span class="pp-tag bg-white border text-nowrap">+{{ rtrim(rtrim(number_format($log->qty_masuk, 2, ',', '.'), '0'), ',') }} {{ $pr?->satuan?->nama }}</span>
        </div>
      @empty
        <div class="pp-empty"><i class="bi bi-box-seam"></i>Belum ada penerimaan barang.</div>
      @endforelse
    </div>
  </div>

  <div class="pp-grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">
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
