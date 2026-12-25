@extends('procurement.layouts.app')
@section('title', 'Tracking PR')

@php use App\Models\PermintaanBarang as PR; @endphp
@section('content')
  <div class="pp-title">Tracking PR <small>Pantau progres PR sampai distribusi</small></div>

  @include('procurement.pr._tabs')

  <form method="GET" class="pp-card">
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
      <div class="pp-chips">
        @foreach($chips as $k => $l)
          <a class="pp-chip {{ $tahap === $k ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['tahap' => $k === 'semua' ? null : $k, 'page' => null]) }}">{{ $l }}</a>
        @endforeach
      </div>
      <div class="d-flex flex-wrap gap-2 justify-content-end" style="min-width:260px">
        <input type="search" name="q" value="{{ request('q') }}" class="form-control" style="max-width:300px;border-radius:12px" placeholder="Cari no. PR / pemohon / catatan" aria-label="Cari tracking PR">
        <select name="cabang_id" class="form-select" style="max-width:200px" onchange="this.form.submit()" aria-label="Cabang">
          <option value="">Semua cabang</option>
          @foreach($cabangList as $c)
            <option value="{{ $c->id }}" @selected((int) request('cabang_id') === (int) $c->id)>{{ $c->nama }}</option>
          @endforeach
        </select>
        @if($tahap !== 'semua')<input type="hidden" name="tahap" value="{{ $tahap }}">@endif
        <button class="pp-btn" type="submit" aria-label="Cari"><i class="bi bi-search"></i></button>
      </div>
    </div>
  </form>

  @forelse($daftar as $pr)
    @php $t = $tracking[$pr->id]; @endphp
    <div class="pp-card">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <a href="{{ route('procurement.pr.show', $pr->id) }}" class="fs-5 fw-bold" style="color:var(--pp-ink)">{{ $pr->nomor_permintaan }}</a>
        <span class="pp-status {{ PR::kelasStatus($pr->status) }}">{{ PR::labelStatus($pr->status) }}</span>
        @if($pr->prioritas !== 'NORMAL')<span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ PR::PRIORITAS[$pr->prioritas] }}</span>@endif
        @if($t['terlambat'])<span class="pp-status pp-status-gagal">Terlambat</span>@endif
        @if($t['perlu_tindakan'])<span class="pp-status pp-status-menunggu">Perlu tindakan</span>@endif
      </div>

      <div class="pp-muted mt-2">
        Pemohon: <b class="text-dark">{{ $pr->pembuat?->name }}</b>@if($pr->departemen) ({{ $pr->departemen->nama }})@endif
        • {{ $pr->cabang?->nama }}
        • {{ $pr->items->count() }} item
        • Estimasi <b class="text-dark">Rp {{ number_format((float) $pr->total_estimasi, 0, ',', '.') }}</b>
      </div>

      <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
        @if($pr->tanggal_dibutuhkan)
          <span class="pp-tag {{ $t['terlambat'] ? 'text-danger' : '' }}">
            Dibutuhkan {{ $pr->tanggal_dibutuhkan->format('d/m/Y') }}
            @if($t['hari'] !== null)
              <span class="pp-muted">({{ $t['hari'] < 0 ? 'lewat ' . abs($t['hari']) . ' hari' : ($t['hari'] === 0 ? 'hari ini' : $t['hari'] . ' hari lagi') }})</span>
            @endif
          </span>
        @else
          <span class="pp-tag">Tanpa tanggal kebutuhan</span>
        @endif
        @if($t['aktif_approval'])
          <span class="pp-tag">Approval Lv.{{ $t['aktif_approval']->level }} — {{ $t['aktif_approval']->labelTugas() }}</span>
        @endif
        @if($t['tugas'])
          <span class="pp-status pp-status-menunggu">Menunggu keputusan Anda (Lv.{{ $t['tugas']->level }})</span>
        @endif
      </div>

      <div class="pp-track-grid">
        <div class="pp-track-box">
          <div class="judul">Approval</div>
          <div class="nilai">
            @if($t['aktif_approval'])
              Menunggu Lv.{{ $t['aktif_approval']->level }}
            @elseif(in_array($pr->status, [PR::STATUS_DISETUJUI, PR::STATUS_SEBAGIAN_PO, PR::STATUS_SELESAI_PO, PR::STATUS_SELESAI], true))
              <span class="pp-track-done">Disetujui</span>
            @else
              {{ PR::labelStatus($pr->status) }}
            @endif
          </div>
        </div>
        <div class="pp-track-box">
          <div class="judul">Purchase Order</div>
          <div class="nilai">{{ $t['po_persen'] }}%</div>
          <div class="pp-progress mt-1"><span style="width:{{ $t['po_persen'] }}%"></span></div>
        </div>
        <div class="pp-track-box">
          <div class="judul">Penerimaan (GR)</div>
          <div class="nilai">{{ $t['gr_persen'] }}%</div>
          <div class="pp-progress mt-1"><span style="width:{{ $t['gr_persen'] }}%"></span></div>
        </div>
        <div class="pp-track-box">
          <div class="judul">Distribusi</div>
          <div class="nilai">{{ $t['dist_persen'] }}%</div>
          <div class="pp-progress mt-1"><span style="width:{{ $t['dist_persen'] }}%"></span></div>
        </div>
      </div>

      @if(!empty($t['po_list']))
        <div class="d-flex flex-wrap gap-2 mt-2">
          @foreach($t['po_list'] as $po)
            <a href="{{ route('procurement.po.show', $po['id']) }}" class="pp-tag" title="{{ $po['vendor'] ?: '' }}">
              PO {{ $po['nomor_po'] }} <span class="pp-muted">· {{ $po['label'] }}</span>@if($po['estimasi_tiba']) <span class="pp-muted">· ETA {{ $po['estimasi_tiba'] }}</span>@endif
            </a>
          @endforeach
        </div>
      @else
        <div class="pp-muted mt-2">Belum ada Purchase Order.</div>
      @endif

      <div class="mt-3 d-flex flex-wrap gap-2">
        <a class="pp-btn pp-ghost py-0 px-3" style="min-height:40px" href="{{ route('procurement.pr.show', $pr->id) }}">Detail</a>
        @if($t['tugas'])
          <a class="pp-btn pp-amber py-0 px-3" style="min-height:40px" href="{{ route('procurement.pr.show', $pr->id) }}">Review &amp; Approve (Lv.{{ $t['tugas']->level }})</a>
        @endif
      </div>
    </div>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-signpost-split"></i>Tidak ada PR yang cocok dengan filter.</div>
  @endforelse

  {{ $daftar->links() }}
@endsection
