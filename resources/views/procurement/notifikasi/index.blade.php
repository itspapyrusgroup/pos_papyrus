@extends('procurement.layouts.app')
@section('title', 'Notifikasi')

@section('content')
  <div class="pp-title">Notifikasi
    @if(auth()->user()->unreadNotifications()->count() > 0)
      <form method="POST" action="{{ route('procurement.notifikasi.baca-semua') }}" class="ms-auto">@csrf
        <button class="pp-btn pp-ghost" type="submit">Tandai semua dibaca</button></form>
    @endif
  </div>

  @forelse($notifikasi as $n)
    <form method="POST" action="{{ route('procurement.notifikasi.baca', $n->id) }}">@csrf
      <button type="submit" class="pp-list-item w-100 text-start" style="{{ $n->read_at ? 'opacity:.65' : 'border-left:4px solid var(--pp-accent)' }}">
        <div class="pp-row"><strong>{{ $n->data['judul'] ?? 'Notifikasi' }}</strong><span class="pp-muted">{{ $n->created_at->diffForHumans() }}</span></div>
        <div class="pp-muted">{{ $n->data['pesan'] ?? '' }}</div>
      </button>
    </form>
  @empty
    <div class="pp-card pp-empty"><i class="bi bi-bell-slash"></i>Belum ada notifikasi.</div>
  @endforelse

  {{ $notifikasi->links() }}
@endsection
