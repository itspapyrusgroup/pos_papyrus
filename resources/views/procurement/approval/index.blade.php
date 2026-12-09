@extends('procurement.layouts.app')
@section('title', 'Approval')

@php use App\Models\PermintaanBarang as PR; @endphp
@section('content')
  <div class="pp-title">Inbox Approval <span class="pp-status pp-status-menunggu">{{ $daftar->count() }}</span></div>

  @forelse($daftar as $pr)
    <a class="pp-list-item" href="{{ route('procurement.pr.show', $pr->id) }}">
      <div class="pp-row">
        <span class="pp-no">{{ $pr->nomor_permintaan }}</span>
        <span class="pp-status {{ PR::kelasStatus($pr->status) }}">{{ PR::labelStatus($pr->status) }}</span>
      </div>
      <div class="pp-row mt-1">
        <span>{{ $pr->pembuat?->name }} · {{ $pr->cabang?->nama }}</span>
        <span class="pp-total">Rp {{ number_format($pr->total_estimasi, 0, ',', '.') }}</span>
      </div>
      <div class="pp-muted">
        Diajukan {{ $pr->diajukan_at?->diffForHumans() }} · {{ $pr->items->count() }} barang
        @if($pr->prioritas !== 'NORMAL') · <span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ PR::PRIORITAS[$pr->prioritas] }}</span>@endif
      </div>
    </a>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-check2-circle"></i>Tidak ada PR yang menunggu persetujuan Anda.</div>
  @endforelse
@endsection
