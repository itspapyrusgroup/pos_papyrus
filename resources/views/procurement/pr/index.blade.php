@extends('procurement.layouts.app')
@section('title', 'Purchase Request')

@php use App\Models\PermintaanBarang as PR; @endphp
@section('content')
  <div class="pp-title">Purchase Request
    @if(auth()->user()->bolehMengajukanPr())
      <a href="{{ route('procurement.pr.create') }}" class="pp-btn ms-auto"><i class="bi bi-plus-lg"></i> Pengajuan PR</a>
    @endif
  </div>

  @include('procurement.pr._tabs')

  @php
    $chips = ['' => 'Semua PR', 'MENUNGGU' => 'Menunggu Approval', 'DISETUJUI' => 'Disetujui', 'SEBAGIAN_PO' => 'Sebagian di-PO', 'SELESAI_PO' => 'Selesai di-PO', 'REVISI' => 'Revisi', 'DITOLAK' => 'Ditolak', 'DRAFT' => 'Draft'];
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  @endphp
  <form method="GET" class="pp-card">
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
      <div class="pp-chips">
        @foreach($chips as $k => $l)
          <a class="pp-chip {{ (string) request('status') === (string) $k ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['status' => $k ?: null, 'page' => null]) }}">{{ $l }}</a>
        @endforeach
      </div>
      <div class="d-flex gap-2 flex-grow-1 justify-content-end" style="min-width:260px">
        <input type="search" name="q" value="{{ request('q') }}" class="form-control" style="max-width:320px;border-radius:12px" placeholder="Cari nomor PR / catatan" aria-label="Cari nomor PR atau catatan">
        @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <select name="jenis" class="form-select" style="max-width:200px" onchange="this.form.submit()" aria-label="Jenis barang"><option value="">Semua jenis</option>@foreach(PR::JENIS_BARANG as $k => $l)<option value="{{ $k }}" @selected(request('jenis') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="cabang_id" class="form-select" style="max-width:180px" onchange="this.form.submit()" aria-label="Cabang">
          <option value="">Semua cabang</option>
          @foreach($cabangList as $c)<option value="{{ $c->id }}" @selected((int) request('cabang_id') === $c->id)>{{ $c->nama }}</option>@endforeach
        </select>
        <button class="pp-btn" type="submit" aria-label="Cari PR"><i class="bi bi-search"></i></button>
      </div>
    </div>
  </form>

  @forelse($daftar as $pr)
    @php
      $siklus = $pr->approvals->where('siklus', $pr->siklus_approval)->sortBy('level');
      $tgs = $tugas[$pr->id] ?? null;
    @endphp
    <div class="pp-card">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <a href="{{ route('procurement.pr.show', $pr->id) }}" class="fs-5 fw-bold" style="color:var(--pp-ink)">{{ $pr->nomor_permintaan }}</a>
        <span class="pp-status {{ PR::kelasStatus($pr->status) }}">{{ PR::labelStatus($pr->status) }}</span>
        @if($pr->prioritas !== 'NORMAL')<span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ PR::PRIORITAS[$pr->prioritas] }}</span>@endif
        <span class="pp-tag">{{ PR::JENIS_BARANG[$pr->jenis_barang] ?? 'Stok Bahan / Inventory' }}</span>
        @if($pr->kategoriBudget)<span class="pp-tag">{{ $pr->kategoriBudget->nama }}</span>@endif
      </div>
      <div class="pp-muted mt-2">Pemohon: <b class="text-dark">{{ $pr->pembuat?->name }}</b>@if($pr->departemen) ({{ $pr->departemen->nama }})@endif
        • Tgl PR: {{ $pr->tanggal_permintaan?->format('d/m/Y') }}
        @if($pr->tanggal_dibutuhkan)• Dibutuhkan: <b class="text-dark">{{ $pr->tanggal_dibutuhkan->format('d/m/Y') }}</b>@endif
        • {{ $pr->cabang?->nama }}</div>
      <div class="mt-2">
        @foreach($pr->items->take(3) as $it)<span class="pp-itemchip">{{ $it->namaTampil() }} <b>({{ $n($it->qtyEfektif()) }} {{ $it->satuan }})</b></span>@endforeach
        @if($pr->items->count() > 3)<span class="pp-itemchip">+{{ $pr->items->count() - 3 }} lainnya</span>@endif
      </div>
      <hr class="my-3">
      <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <div><div class="pp-muted">Estimasi Total</div><div class="fs-4 fw-bold">{{ $rp($pr->total_estimasi) }}</div></div>
        <div>
          @foreach($siklus as $a)
            @php $kls = ['DISETUJUI' => 'pp-lv-ok', 'MENUNGGU' => 'pp-lv-wait', 'DITOLAK' => 'pp-lv-bad', 'REVISI' => 'pp-lv-bad'][$a->status] ?? ''; @endphp
            <span class="pp-lv {{ $kls }}">@if($a->status === 'DISETUJUI')<i class="bi bi-check2"></i> @elseif($a->status === 'MENUNGGU')<i class="bi bi-clock"></i> @endif Lv.{{ $a->level }}</span>
          @endforeach
        </div>
        <div>
          @if($tgs)<a class="pp-btn pp-amber" href="{{ route('procurement.pr.show', $pr->id) }}">Tinjau &amp; Setujui (Lv.{{ $tgs->level }})</a>
          @else<a class="pp-btn pp-ghost" href="{{ route('procurement.pr.show', $pr->id) }}">Detail</a>@endif
        </div>
      </div>
    </div>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-inbox"></i>Belum ada PR yang cocok.</div>
  @endforelse

  {{ $daftar->appends(request()->query())->links() }}
@endsection
