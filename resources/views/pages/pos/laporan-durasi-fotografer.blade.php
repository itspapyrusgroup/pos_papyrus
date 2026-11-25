@extends('layouts.app')

@section('title', 'Laporan Durasi Fotografer')

@include('components.date-range-picker-assets')

@php
    $fmt = fn ($s) => sprintf('%02d:%02d:%02d', intdiv((int) $s, 3600), intdiv((int) $s % 3600, 60), (int) $s % 60);
@endphp

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Laporan</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item active">Laporan Durasi Fotografer</li>
            </ol>
        </nav>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Tanggal</label>
                <input type="text" class="form-control date-range-picker-input" value="{{ \Carbon\Carbon::parse($filters['date_from'])->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse($filters['date_to'])->format('d-m-Y') }}" data-date-range-picker data-date-from="#durasi_date_from" data-date-to="#durasi_date_to" readonly>
                <input type="hidden" id="durasi_date_from" name="date_from" value="{{ $filters['date_from'] }}">
                <input type="hidden" id="durasi_date_to" name="date_to" value="{{ $filters['date_to'] }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Cabang</label>
                <select name="cabang_id" class="form-select">
                    <option value="">Semua Cabang</option>
                    @foreach($cabangs as $cabang)
                        <option value="{{ $cabang->id }}" @selected((int) ($filters['cabang_id'] ?? 0) === (int) $cabang->id)>{{ $cabang->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Fotografer</label>
                <select name="fotografer_id" class="form-select">
                    <option value="">Semua Fotografer</option>
                    @foreach($fotograferList as $f)
                        <option value="{{ $f->id }}" @selected((int) ($filters['fotografer_id'] ?? 0) === (int) $f->id)>{{ $f->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-primary w-100">Tarik Laporan</button>
            </div>
            <div class="col-md-3">
                <button type="submit" name="export_xlsx" value="detail" class="btn btn-success w-100">Export Excel (Per KO)</button>
            </div>
            <div class="col-md-3">
                <button type="submit" name="export_xlsx" value="rekap" class="btn btn-outline-success w-100">Export Excel (Rekap Fotografer)</button>
            </div>
        </form>
        <small class="text-muted d-block mt-2">Hanya sesi foto yang sudah selesai (Start &amp; End) yang dihitung. Tanggal mengacu pada tanggal booking antrian.</small>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Fotografer</small><h5 class="mb-0">{{ $summary['fotografer'] }}</h5></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total KO</small><h5 class="mb-0">{{ number_format($summary['ko'], 0, ',', '.') }}</h5></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Durasi</small><h5 class="mb-0">{{ $fmt($summary['total_detik']) }}</h5></div></div></div>
</div>

<div class="card mb-3">
    <div class="card-body table-responsive">
        <h6 class="mb-3">Rekap per Fotografer</h6>
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fotografer</th>
                    <th class="text-end">Jumlah KO</th>
                    <th class="text-end">Total Durasi</th>
                    <th class="text-end">Rata-rata / KO</th>
                    <th class="text-end">Tercepat</th>
                    <th class="text-end">Terlama</th>
                </tr>
            </thead>
            <tbody>
                @forelse($report as $g)
                    <tr>
                        <td>{{ $g['nama'] }}</td>
                        <td class="text-end">{{ $g['jumlah_ko'] }}</td>
                        <td class="text-end fw-semibold">{{ $fmt($g['total_detik']) }}</td>
                        <td class="text-end">{{ $fmt($g['rata_detik']) }}</td>
                        <td class="text-end">{{ $fmt($g['min_detik']) }}</td>
                        <td class="text-end">{{ $fmt($g['max_detik']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">Belum ada data sesi foto selesai pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@foreach($report as $g)
    <div class="card mb-3">
        <div class="card-body table-responsive">
            <h6 class="mb-3">{{ $g['nama'] }} <small class="text-muted">— {{ $g['jumlah_ko'] }} KO, total {{ $fmt($g['total_detik']) }}</small></h6>
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tanggal</th>
                        <th>No KO</th>
                        <th>Nama</th>
                        <th>Studio</th>
                        <th class="text-end">Sesi</th>
                        <th class="text-end">Durasi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($g['ko'] as $k)
                        <tr>
                            <td>{{ $k['tanggal'] }}</td>
                            <td>{{ $k['no_ko'] }}</td>
                            <td>{{ $k['customer'] }}</td>
                            <td>{{ $k['studio'] }}</td>
                            <td class="text-end">{{ $k['sesi'] }}</td>
                            <td class="text-end">{{ $fmt($k['detik']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach
@endsection
