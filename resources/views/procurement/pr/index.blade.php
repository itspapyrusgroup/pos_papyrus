@extends('procurement.layouts.app')
@section('title', 'Purchase Request')

@php use App\Models\PermintaanBarang as PR; @endphp
@section('content')
  <div class="pp-title">Purchase Request
    @if(auth()->user()->hasPermission('procurement.pr.create'))
      <a href="{{ route('procurement.pr.create') }}" class="pp-btn ms-auto"><i class="bi bi-plus-lg"></i> PR Baru</a>
    @endif
  </div>

  <form method="GET" class="pp-card">
    <div class="row g-2">
      <div class="col-12 col-md-4"><input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nomor PR / catatan"></div>
      <div class="col-6 col-md-3">
        <select name="status" class="form-select">
          <option value="">Semua status</option>
          <option value="DRAFT" @selected(request('status') === 'DRAFT')>Draft</option>
          <option value="MENUNGGU" @selected(request('status') === 'MENUNGGU')>Menunggu Approval</option>
          <option value="REVISI" @selected(request('status') === 'REVISI')>Revisi Diminta</option>
          <option value="DISETUJUI" @selected(request('status') === 'DISETUJUI')>Disetujui</option>
          <option value="SEBAGIAN_PO" @selected(request('status') === 'SEBAGIAN_PO')>Sebagian di-PO</option>
          <option value="SELESAI_PO" @selected(request('status') === 'SELESAI_PO')>Selesai di-PO</option>
          <option value="DITOLAK" @selected(request('status') === 'DITOLAK')>Ditolak</option>
          <option value="DIBATALKAN" @selected(request('status') === 'DIBATALKAN')>Dibatalkan</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <select name="cabang_id" class="form-select">
          <option value="">Semua cabang</option>
          @foreach($cabangList as $c)<option value="{{ $c->id }}" @selected((int) request('cabang_id') === $c->id)>{{ $c->nama }}</option>@endforeach
        </select>
      </div>
      <div class="col-8 col-md-1 d-flex align-items-center">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="milik_saya" value="1" id="ms" @checked(request()->boolean('milik_saya'))><label class="form-check-label small" for="ms">Milik saya</label></div>
      </div>
      <div class="col-4 col-md-1"><button class="pp-btn pp-block" type="submit"><i class="bi bi-funnel"></i></button></div>
    </div>
  </form>

  @forelse($daftar as $pr)
    <a class="pp-list-item pp-only-mobile" href="{{ route('procurement.pr.show', $pr->id) }}">
      <div class="pp-row"><span class="pp-no">{{ $pr->nomor_permintaan }}</span>
        <span class="pp-status {{ PR::kelasStatus($pr->status) }}">{{ PR::labelStatus($pr->status) }}</span></div>
      <div class="pp-row mt-1"><span class="pp-muted">{{ $pr->cabang?->nama }} · {{ $pr->departemen?->nama ?? '-' }}</span><span class="pp-total">Rp {{ number_format($pr->total_estimasi, 0, ',', '.') }}</span></div>
      <div class="pp-muted">{{ $pr->pembuat?->name }} · {{ $pr->tanggal_permintaan?->format('d/m/Y') }}
        @if($pr->prioritas !== 'NORMAL') · <span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ PR::PRIORITAS[$pr->prioritas] }}</span>@endif</div>
    </a>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-inbox"></i>Belum ada PR yang cocok.</div>
  @endforelse

  @if($daftar->isNotEmpty())
    <div class="pp-card pp-only-desktop p-0 table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>No. PR</th><th>Tanggal</th><th>Pemohon</th><th>Cabang</th><th>Departemen</th><th>Prioritas</th><th class="text-end">Total</th><th>Status</th></tr></thead>
        <tbody>
          @foreach($daftar as $pr)
            <tr onclick="location='{{ route('procurement.pr.show', $pr->id) }}'" style="cursor:pointer">
              <td><a href="{{ route('procurement.pr.show', $pr->id) }}"><b>{{ $pr->nomor_permintaan }}</b></a></td>
              <td>{{ $pr->tanggal_permintaan?->format('d/m/Y') }}</td>
              <td>{{ $pr->pembuat?->name }}</td>
              <td>{{ $pr->cabang?->nama }}</td>
              <td>{{ $pr->departemen?->nama ?? '-' }}</td>
              <td><span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ PR::PRIORITAS[$pr->prioritas] ?? $pr->prioritas }}</span></td>
              <td class="text-end">Rp {{ number_format($pr->total_estimasi, 0, ',', '.') }}</td>
              <td><span class="pp-status {{ PR::kelasStatus($pr->status) }}">{{ PR::labelStatus($pr->status) }}</span></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif

  {{ $daftar->links() }}
@endsection
