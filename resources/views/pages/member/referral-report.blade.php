@extends('layouts.app')

@section('title', 'Rekap Referral Member')

@section('content')
<div class="page-breadcrumb d-flex align-items-center mb-3">
    <div><h5 class="mb-0">Rekap Referral Member</h5><small class="text-muted">Cabang: {{ $cabangAktif?->nama ?? '-' }} · Rekap transaksi yang menggunakan kode referral member.</small></div>
    <div class="ms-auto"><a href="{{ route('members.index') }}" class="btn btn-outline-secondary">Kembali ke Member</a></div>
</div>

@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<div class="card mb-3"><div class="card-body">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label">Kode Referral</label><input name="referral_code" class="form-control text-uppercase" value="{{ $filters['referral_code'] ?? '' }}" placeholder="Cari kode"></div>
        <div class="col-md-2"><label class="form-label">Tanggal Dari</label><input type="date" name="date_from" class="form-control" value="{{ $filters['date_from'] ?? '' }}"></div>
        <div class="col-md-2"><label class="form-label">Tanggal Sampai</label><input type="date" name="date_to" class="form-control" value="{{ $filters['date_to'] ?? '' }}"></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary">Filter</button><a href="{{ route('laporan-member-referral') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form>
</div></div>

<div class="card"><div class="card-body table-responsive">
    <table class="table table-striped align-middle">
        <thead><tr><th>Kode Referral</th><th>Member</th><th class="text-end">Jumlah Transaksi</th><th class="text-end">Nilai Transaksi</th><th class="text-end">Total Dibayar</th><th>Pemakaian Pertama</th><th>Pemakaian Terakhir</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td><span class="badge bg-light text-dark border">{{ $row->referral_code }}</span></td>
                <td>{{ $row->nama_member }} <small class="text-muted">{{ $row->referral_member_id ? '#'.$row->referral_member_id : '' }}</small></td>
                <td class="text-end">{{ number_format((int)$row->transaksi_count, 0, ',', '.') }}</td>
                <td class="text-end">Rp {{ number_format((float)$row->total_transaksi, 0, ',', '.') }}</td>
                <td class="text-end">Rp {{ number_format((float)$row->total_dibayar, 0, ',', '.') }}</td>
                <td>{{ $row->pertama_dipakai ? \Carbon\Carbon::parse($row->pertama_dipakai)->format('d/m/Y') : '-' }}</td>
                <td>{{ $row->terakhir_dipakai ? \Carbon\Carbon::parse($row->terakhir_dipakai)->format('d/m/Y') : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada transaksi dengan kode referral pada filter ini.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $rows->links() }}
</div></div>
@endsection
