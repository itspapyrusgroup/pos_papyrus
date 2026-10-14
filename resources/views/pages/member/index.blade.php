@extends('layouts.app')

@section('title', 'Member')

@section('content')
@php
    $user = auth()->user();
    $canCreate = $user?->hasPermission('member.create') ?? false;
    $canUpdate = $user?->hasPermission('member.update') ?? false;
    $canReport = $user?->hasPermission('laporan.customer.read') ?? false;
@endphp
<div class="page-breadcrumb d-flex align-items-center mb-3">
    <div><h5 class="mb-0">Manajemen Member</h5><small class="text-muted">Cabang: {{ $cabangAktif?->nama ?? '-' }} · Setiap member terdaftar pada satu cabang.</small></div>
    @if($canCreate || $canReport)<div class="ms-auto d-flex gap-2">@if($canReport)<a class="btn btn-outline-primary" href="{{ route('laporan-member-referral') }}">Rekap Referral</a>@endif @if($canCreate)<button class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#form-create-member">+ Daftarkan Member</button>@endif</div>@endif
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if($canCreate)
<div class="collapse mb-3 {{ $errors->any() && !old('_method') ? 'show' : '' }}" id="form-create-member">
    <div class="card"><div class="card-header fw-semibold">Registrasi Member</div><div class="card-body">
        <form method="POST" action="{{ route('members.store') }}" class="row g-3">@csrf
            <div class="col-md-4"><label class="form-label">Nama lengkap</label><input name="nama" class="form-control" maxlength="150" value="{{ old('nama') }}" required></div>
            <div class="col-md-4"><label class="form-label">Nomor HP</label><input name="phone_number" class="form-control" placeholder="081234567890" value="{{ old('phone_number') }}" required><small class="text-muted">Format 08, 62, atau +62 akan disimpan sebagai 62.</small></div>
            <div class="col-md-4"><label class="form-label">Email (opsional)</label><input name="email" type="email" class="form-control" value="{{ old('email') }}"></div>
            <div class="col-md-4"><label class="form-label">Kode referral (opsional)</label><input name="referral_code" class="form-control text-uppercase" maxlength="20" value="{{ old('referral_code') }}" placeholder="Otomatis jika kosong"><small class="text-muted">Huruf, angka, dan tanda hubung.</small></div>
            <div class="col-md-4"><label class="form-label">Tanggal lahir</label><input name="date_of_birth" type="date" class="form-control" value="{{ old('date_of_birth') }}"></div>
            <div class="col-md-4"><label class="form-label">Jenis kelamin (opsional)</label><select name="gender" class="form-select"><option value="">Tidak diisi</option><option value="L">Laki-laki</option><option value="P">Perempuan</option></select></div>
            <div class="col-md-12"><label class="form-label">Alamat (opsional)</label><textarea name="alamat" class="form-control" rows="2">{{ old('alamat') }}</textarea></div>
            <div class="col-12"><button class="btn btn-primary">Simpan Member</button></div>
        </form>
    </div></div>
</div>
@endif

<div class="card mb-3"><div class="card-body">
    <form method="GET" class="row g-2">
        <div class="col-md-6"><input name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari nama, ID member, kode, atau nomor HP"></div>
        <div class="col-md-3"><select name="status" class="form-select"><option value="">Semua status</option>@foreach(['active'=>'Aktif','inactive'=>'Nonaktif','blocked'=>'Diblokir'] as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-3"><button class="btn btn-primary">Cari</button> <a href="{{ route('members.index') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form>
</div></div>

<div class="card"><div class="card-body table-responsive">
    <table class="table table-striped align-middle"><thead><tr><th>Member</th><th>Kode Referral</th><th>Nomor HP</th><th>Poin</th><th>Email</th><th>Terdaftar</th><th>Status</th>@if($canUpdate)<th>Aksi</th>@endif</tr></thead><tbody>
    @forelse($members as $member)
        <tr>
            <td><div class="fw-semibold">{{ $member->nama }}</div><small class="text-muted">{{ $member->member_code }} · {{ $member->member_id }}</small></td>
            <td><span class="badge bg-light text-dark border">{{ $member->referral_code ?? '-' }}</span></td>
            <td>{{ $member->phone_number ?? $member->no_hp }} @if($member->phone_verified)<span class="badge bg-success">Terverifikasi</span>@else <span class="badge bg-secondary">Belum diverifikasi</span>@endif</td>
            <td class="fw-semibold">{{ number_format((int) $member->member_points_balance, 0, ',', '.') }} poin</td><td>{{ $member->email ?: '-' }}</td><td>{{ $member->created_at?->format('d/m/Y') ?? '-' }}</td>
            <td><span class="badge bg-{{ $member->membership_status==='active'?'success':($member->membership_status==='blocked'?'danger':'secondary') }}">{{ ['active'=>'Aktif','inactive'=>'Nonaktif','blocked'=>'Diblokir'][$member->membership_status] ?? $member->membership_status }}</span></td>
            @if($canUpdate)<td class="text-nowrap">
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#edit-member-{{ $member->id }}">Edit</button>
                <form method="POST" action="{{ route('members.status', $member) }}" class="d-inline">@csrf @method('PATCH')
                    <select name="membership_status" class="form-select form-select-sm d-inline-block w-auto" aria-label="Status member">@foreach(['active'=>'Aktif','inactive'=>'Nonaktif','blocked'=>'Diblokir'] as $key=>$label)<option value="{{ $key }}" @selected($member->membership_status===$key)>{{ $label }}</option>@endforeach</select>
                    <button class="btn btn-sm btn-outline-dark">Ubah Status</button>
                </form>
            </td>@endif
        </tr>
        @if($canUpdate)
        <tr><td colspan="8" class="p-0 border-0">
        <div class="modal fade" id="edit-member-{{ $member->id }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
            <form method="POST" action="{{ route('members.update', $member) }}">@csrf @method('PUT')
                <div class="modal-header"><h5 class="modal-title">Edit Member {{ $member->member_code }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body"><div class="alert alert-light border"><strong>ID tetap:</strong> {{ $member->member_id }} · <strong>Terdaftar:</strong> {{ $member->created_at?->format('d/m/Y H:i') }}</div><div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Nama</label><input name="nama" class="form-control" value="{{ $member->nama }}" required></div>
                    <div class="col-md-6"><label class="form-label">Nomor HP</label><input name="phone_number" class="form-control" value="{{ $member->phone_number ?? $member->no_hp }}" required></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input name="email" type="email" class="form-control" value="{{ $member->email }}"></div>
                    <div class="col-md-6"><label class="form-label">Kode referral</label><input name="referral_code" class="form-control text-uppercase" maxlength="20" value="{{ $member->referral_code }}" required><small class="text-muted">Kode baru berlaku untuk transaksi berikutnya; rekap transaksi lama tetap memakai kode saat digunakan.</small></div>
                    <div class="col-md-6"><label class="form-label">Tanggal lahir</label><input name="date_of_birth" type="date" class="form-control" value="{{ $member->date_of_birth?->format('Y-m-d') }}"></div>
                    <div class="col-md-6"><label class="form-label">Jenis kelamin</label><select name="gender" class="form-select"><option value="">Tidak diisi</option><option value="L" @selected($member->gender==='L')>Laki-laki</option><option value="P" @selected($member->gender==='P')>Perempuan</option></select></div>
                    <div class="col-12"><label class="form-label">Alamat</label><textarea name="alamat" class="form-control" rows="2">{{ $member->alamat }}</textarea></div>
                </div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan Perubahan</button></div>
            </form>
        </div></div></div>
        </td></tr>
        @endif
    @empty<tr><td colspan="{{ $canUpdate?8:7 }}" class="text-center text-muted py-4">Belum ada member yang cocok.</td>@endforelse
    </tbody></table>
    {{ $members->links() }}
</div></div>
@endsection
