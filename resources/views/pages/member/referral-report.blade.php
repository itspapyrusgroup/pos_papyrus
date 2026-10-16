@extends('layouts.app')

@section('title', 'Rekap Referral Member')

@include('components.date-range-picker-assets')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Laporan</div>
    <div class="ps-3"><nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 p-0"><li class="breadcrumb-item active" aria-current="page">Rekap Klaim Kode Referral</li></ol></nav></div>
</div>

@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<div class="card mb-3"><div class="card-body">
    <form method="GET" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Tanggal Pendaftaran Member</label>
            <input type="text" id="member_referral_date_range" class="form-control date-range-picker-input" value="{{ \Carbon\Carbon::parse(request('date_from') ?? now()->toDateString())->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse(request('date_to') ?? request('date_from') ?? now()->toDateString())->format('d-m-Y') }}" data-date-range-picker data-date-from="#member_referral_date_from" data-date-to="#member_referral_date_to" readonly>
            <input type="hidden" id="member_referral_date_from" name="date_from" value="{{ request('date_from') ?? now()->toDateString() }}">
            <input type="hidden" id="member_referral_date_to" name="date_to" value="{{ request('date_to') ?? request('date_from') ?? now()->toDateString() }}">
        </div>
        <div class="col-md-4">
            <label class="form-label">Kode Referral</label>
            <input name="referral_code" class="form-control text-uppercase" value="{{ $filters['referral_code'] ?? '' }}" placeholder="Cari kode">
        </div>
        <div class="col-md-2 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100">Tarik Rekap</button></div>
        <div class="col-12"><a href="{{ route('laporan-member-referral') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form>
</div></div>

<div class="row g-3 mb-3">
    <div class="col-md-6"><div class="card h-100"><div class="card-body"><small class="text-muted">Jumlah Kode Referral</small><h5 class="mb-0">{{ number_format((int) $referralCodeCount, 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-6"><div class="card h-100"><div class="card-body"><small class="text-muted">Kode Referral Terpakai</small><h5 class="mb-0">{{ number_format((int) $usedReferralCodeCount, 0, ',', '.') }}</h5></div></div></div>
</div>

<div class="card"><div class="card-body table-responsive text-center">
    <table class="table table-striped align-middle">
        <thead><tr><th>Kode Referral</th><th>Jumlah Member Klaim</th><th>Pendaftaran Pertama</th><th>Pendaftaran Terakhir</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td><span class="badge bg-light text-dark border">{{ $row->referral_code }}</span></td>
                <td>{{ number_format((int) $row->member_count, 0, ',', '.') }}</td>
                <td>{{ $row->pendaftaran_pertama ? \Carbon\Carbon::parse($row->pendaftaran_pertama)->format('d/m/Y') : '-' }}</td>
                <td>{{ $row->pendaftaran_terakhir ? \Carbon\Carbon::parse($row->pendaftaran_terakhir)->format('d/m/Y') : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada member yang mengklaim kode referral pada filter ini.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $rows->links() }}
</div></div>
@endsection
