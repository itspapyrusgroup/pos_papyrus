@extends('layouts.app')

@section('title', 'Konfigurasi Poin Member')

@section('content')
<div class="page-breadcrumb d-flex align-items-center mb-3">
    <div>
        <h5 class="mb-0">Konfigurasi Poin Member</h5>
        <small class="text-muted">Atur nilai transaksi yang diperlukan untuk mendapatkan satu poin.</small>
    </div>
</div>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())
    <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="card">
    <div class="card-header fw-semibold">Aturan perolehan poin</div>
    <div class="card-body">
        <form method="POST" action="{{ route('konfigurasi.member-points.update') }}" class="row g-3 align-items-end">
            @csrf
            <div class="col-md-6 col-lg-5">
                <label class="form-label" for="rupiah_per_point">Nilai transaksi per 1 poin</label>
                <div class="input-group">
                    <span class="input-group-text">Rp</span>
                    <input type="number" id="rupiah_per_point" name="rupiah_per_point" class="form-control" min="1" max="1000000000" step="1" value="{{ old('rupiah_per_point', $rupiahPerPoint) }}" required>
                </div>
                <div class="form-text">Poin dihitung dari total transaksi lunas member. Setiap kelipatan penuh nilai ini menghasilkan 1 poin.</div>
            </div>
            <div class="col-12">
                <div class="alert alert-info mb-0">
                    Contoh: transaksi lunas Rp{{ number_format($rupiahPerPoint * 3, 0, ',', '.') }} menghasilkan 3 poin. Sisa nilai transaksi yang belum mencapai satu kelipatan tidak dihitung.
                </div>
            </div>
            <div class="col-12"><button type="submit" class="btn btn-primary"><i class="bi bi-save me-1"></i>Simpan Konfigurasi</button></div>
        </form>
    </div>
</div>
@endsection
