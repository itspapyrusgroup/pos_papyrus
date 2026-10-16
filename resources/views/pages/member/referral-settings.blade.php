@extends('layouts.app')

@section('title', 'Konfigurasi Kode Referral Member')

@section('content')
<div class="page-breadcrumb d-flex align-items-center mb-3">
    <div><h5 class="mb-0">Konfigurasi Kode Referral Member</h5><small class="text-muted">Tambahkan kode kustom ke daftar yang dapat diklaim member.</small></div>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<div class="card mb-3"><div class="card-header fw-semibold">Tambah Kode Referral</div><div class="card-body">
    <form method="POST" action="{{ route('konfigurasi.member-referral.custom') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-5"><label class="form-label" for="custom_referral_code">Kode referral</label><input id="custom_referral_code" name="code" class="form-control text-uppercase" maxlength="20" value="{{ old('code') }}" placeholder="CONTOH-2026" required><small class="text-muted">Huruf, angka, dan tanda hubung. Kode tidak boleh sama dengan kode yang sudah terdaftar.</small></div>
        <div class="col-md-3"><button class="btn btn-outline-primary">Tambahkan ke Daftar</button></div>
        <div class="col-12"><small class="text-muted">Kode tersedia untuk diklaim: {{ number_format($availableCount, 0, ',', '.') }}.</small></div>
    </form>
</div></div>

<div class="card"><div class="card-body table-responsive text-center">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Kode Referral</th><th>Jumlah Klaim</th><th>Dibuat</th></tr></thead>
        <tbody>
            @forelse($codes as $code)
                <tr><td class="fw-semibold">{{ $code->code }}</td><td>{{ number_format((int) $code->claim_count, 0, ',', '.') }}</td><td>{{ \Carbon\Carbon::parse($code->created_at)->format('d/m/Y H:i') }}</td></tr>
            @empty
                <tr><td colspan="3" class="text-center text-muted">Belum ada kode referral. Silakan tambahkan kode yang dapat diklaim member.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="mt-3">{{ $codes->links() }}</div>
</div></div>
@endsection
