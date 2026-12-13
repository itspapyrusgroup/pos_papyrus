@extends('layouts.app')

@section('title', 'API Aplikasi Eksternal')

@section('content')
@php
    $namaCabang = $cabangList->pluck('nama', 'id');
    $tokenBaru = session('token_baru');
@endphp
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Konfigurasi</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="javascript:;"><i class="bx bx-home-alt"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">API Aplikasi Eksternal</li>
            </ol>
        </nav>
    </div>
    <div class="ms-auto">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahApi">
            <i class="bi bi-plus-circle"></i> Tambah Aplikasi
        </button>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

@if($tokenBaru)
    <div class="alert alert-warning">
        <div class="fw-bold mb-1">Token untuk "{{ $tokenBaru['nama'] }}" — salin sekarang, token tidak akan ditampilkan lagi.</div>
        <div class="input-group">
            <input type="text" class="form-control font-monospace" id="tokenBaru" value="{{ $tokenBaru['token'] }}" readonly>
            <button type="button" class="btn btn-dark" onclick="navigator.clipboard.writeText(document.getElementById('tokenBaru').value); this.textContent='Tersalin';">Salin</button>
        </div>
    </div>
@endif

<div class="card mb-3">
    <div class="card-body">
        <div class="fw-bold mb-1">Cara memakai</div>
        <div class="small text-muted">Base URL: <code>{{ $baseUrl }}</code> — kirim header <code>Authorization: Bearer &lt;token&gt;</code>. Hanya baca (GET): <code>/penjualan</code> dan <code>/penjualan/{nomor_so}</code>. Filter: <code>dari</code>, <code>sampai</code>, <code>cabang_id</code>, <code>status_pembayaran</code>, <code>updated_since</code>, <code>termasuk_void=1</code>, <code>per_page</code>. Batas {{ config('sync.api_klien_rate_limit', 120) }} permintaan/menit per token. Data pelanggan (nama dan no HP) ikut terkirim.</div>
    </div>
</div>

<div class="card">
    <div class="card-body table-responsive">
        <table class="table table-hover align-middle">
            <thead class="table-light">
                <tr><th>Aplikasi</th><th>Cabang</th><th>Status</th><th>Kedaluwarsa</th><th>Terakhir dipakai</th><th width="260">Aksi</th></tr>
            </thead>
            <tbody>
            @forelse($klien as $k)
                @php $kedaluwarsa = $k->kedaluwarsa_pada && $k->kedaluwarsa_pada->isPast(); @endphp
                <tr>
                    <td class="fw-semibold">{{ $k->nama }}</td>
                    <td>
                        @if($k->cabangDiizinkan())
                            {{ collect($k->cabangDiizinkan())->map(fn ($id) => $namaCabang[$id] ?? ('#'.$id))->implode(', ') }}
                        @else
                            <span class="badge bg-light text-dark">Semua cabang</span>
                        @endif
                    </td>
                    <td>
                        @if($kedaluwarsa)<span class="badge bg-warning text-dark">Kedaluwarsa</span>
                        @elseif($k->aktif)<span class="badge bg-success">Aktif</span>
                        @else<span class="badge bg-secondary">Nonaktif</span>@endif
                    </td>
                    <td>{{ $k->kedaluwarsa_pada?->format('d/m/Y') ?? '-' }}</td>
                    <td>{{ $k->terakhir_dipakai_pada ? $k->terakhir_dipakai_pada->format('d/m/Y H:i') . ' • ' . $k->terakhir_dipakai_ip : 'Belum pernah' }}</td>
                    <td class="d-flex flex-wrap gap-1">
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#modalEditApi{{ $k->id }}">Edit</button>
                        <form method="POST" action="{{ route('konfigurasi.api-klien.token', $k) }}" data-swal-message="Ganti token? Token lama langsung tidak berlaku dan aplikasi harus memakai yang baru.">@csrf
                            <button class="btn btn-sm btn-outline-primary">Token Baru</button></form>
                        <form method="POST" action="{{ route('konfigurasi.api-klien.destroy', $k) }}" data-swal-message="Hapus aplikasi ini? Tokennya langsung tidak berlaku.">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">Hapus</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada aplikasi eksternal. Klik "Tambah Aplikasi" untuk membuat token.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@include('pages.master.konfigurasi.api_klien._modal', ['id' => 'modalTambahApi', 'judul' => 'Tambah Aplikasi', 'aksi' => route('konfigurasi.api-klien.store'), 'k' => null])
@foreach($klien as $k)
    @include('pages.master.konfigurasi.api_klien._modal', ['id' => 'modalEditApi' . $k->id, 'judul' => 'Edit Aplikasi', 'aksi' => route('konfigurasi.api-klien.update', $k), 'k' => $k])
@endforeach
@endsection
