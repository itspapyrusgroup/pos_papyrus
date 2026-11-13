@extends('layouts.app')

@section('title', 'Rekap Penjualan Barang, Jasa & Paket')

@include('components.date-range-picker-assets')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Laporan</div>
    <div class="ps-3"><nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 p-0"><li class="breadcrumb-item active">Rekap Penjualan Barang, Jasa & Paket</li></ol></nav></div>
</div>

<div class="card mb-3"><div class="card-body">
    <form method="GET" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Tanggal Penjualan</label>
            <input type="text" id="rekap_gabungan_date_range" class="form-control date-range-picker-input" value="{{ \Carbon\Carbon::parse($dateFrom)->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse($dateTo)->format('d-m-Y') }}" data-date-range-picker data-date-from="#rekap_gabungan_date_from" data-date-to="#rekap_gabungan_date_to" readonly>
            <input type="hidden" id="rekap_gabungan_date_from" name="date_from" value="{{ $dateFrom }}">
            <input type="hidden" id="rekap_gabungan_date_to" name="date_to" value="{{ $dateTo }}">
        </div>
        <div class="col-md-2"><label class="form-label">Cabang</label><select name="cabang_id" class="form-select"><option value="" @selected(!$selectedCabangId)>Semua Cabang</option>@foreach($cabangs as $cabang)<option value="{{ $cabang->id }}" @selected((string) $selectedCabangId === (string) $cabang->id)>{{ $cabang->nama }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">No KO</label><input type="text" name="no_ko" class="form-control" value="{{ request('no_ko') }}" placeholder="KO-..."></div>
        <div class="col-md-2"><label class="form-label">Barang/Jasa</label><input type="text" name="produk" class="form-control" value="{{ request('produk') }}" placeholder="Nama/Kode"></div>
        <div class="col-md-2"><label class="form-label">Paket</label><input type="text" name="paket" class="form-control" value="{{ request('paket') }}" placeholder="Nama/Kode"></div>
        <div class="col-12 d-flex flex-wrap gap-2"><button class="btn btn-primary">Tarik Rekap</button><button type="submit" name="export_xlsx" value="1" class="btn btn-success">Export Excel</button><button type="submit" name="export_item_xlsx" value="1" class="btn btn-outline-success">Export Rekap Isi Paket</button><button type="submit" name="export_pdf" value="1" class="btn btn-danger">Export PDF</button><a href="{{ route('laporan-rekap-penjualan') }}" class="btn btn-outline-secondary">Reset</a></div>
    </form>
</div></div>

<div class="btn-group mb-3" role="group" aria-label="Filter kategori rekap">
    <button type="button" class="btn btn-primary active" data-rekap-tab="gabungan">Gabungan <span class="badge bg-light text-primary ms-1">{{ number_format($gabunganSummary['jenis'], 0, ',', '.') }} jenis</span></button>
    <button type="button" class="btn btn-outline-secondary" data-rekap-tab="barang">Barang <span class="badge bg-secondary ms-1">{{ number_format($barangSummary['produk'], 0, ',', '.') }}</span></button>
    <button type="button" class="btn btn-outline-secondary" data-rekap-tab="jasa">Jasa <span class="badge bg-secondary ms-1">{{ number_format($jasaSummary['produk'], 0, ',', '.') }}</span></button>
    <button type="button" class="btn btn-outline-secondary" data-rekap-tab="paket">Paket <span class="badge bg-secondary ms-1">{{ number_format($paketSummary['paket'], 0, ',', '.') }}</span></button>
</div>

<section data-rekap-panel="gabungan">
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Jenis Barang/Jasa & Paket</small><h5 class="mb-0">{{ number_format($gabunganSummary['jenis'], 0, ',', '.') }}</h5></div></div></div>
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas Terjual</small><h5 class="mb-0">{{ rtrim(rtrim(number_format($gabunganSummary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format($gabunganSummary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
    </div>
    <div class="card mb-4"><div class="card-body table-responsive"><table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>#</th><th>Kategori</th><th>Kode</th><th>Nama Barang/Jasa/Paket</th><th>Satuan</th><th class="text-end">Qty Terjual</th><th class="text-end">Jumlah Baris</th><th class="text-end">Total Penjualan</th></tr></thead>
        <tbody>
            @php $gabunganRows = $barangJasaRows->map(fn ($row) => ['kategori' => strtoupper((string) $row->produk?->kategoriProduk?->tipe) === 'JASA' ? 'Jasa' : 'Barang', 'kode' => $row->produk?->kode ?? '-', 'nama' => $row->produk?->nama ?? 'Produk dihapus', 'satuan' => $row->produk?->satuan?->nama ?? '-', 'qty' => $row->total_qty, 'baris' => $row->jumlah_transaksi, 'subtotal' => $row->total_subtotal])->concat($paketRows->map(fn ($row) => ['kategori' => 'Paket', 'kode' => $row->paket?->kode ?? '-', 'nama' => $row->paket?->nama ?? 'Paket dihapus', 'satuan' => '-', 'qty' => $row->total_qty, 'baris' => $row->jumlah_baris, 'subtotal' => $row->total_subtotal]))->sortByDesc('qty')->values(); @endphp
            @forelse($gabunganRows as $index => $rekap)
                <tr><td>{{ $index + 1 }}</td><td>{{ $rekap['kategori'] }}</td><td>{{ $rekap['kode'] }}</td><td>{{ $rekap['nama'] }}</td><td>{{ $rekap['satuan'] }}</td><td class="text-end fw-semibold">{{ rtrim(rtrim(number_format((float) $rekap['qty'], 2, ',', '.'), '0'), ',') }}</td><td class="text-end">{{ number_format((int) $rekap['baris'], 0, ',', '.') }}</td><td class="text-end">Rp {{ number_format((float) $rekap['subtotal'], 0, ',', '.') }}</td></tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">Belum ada penjualan barang/jasa atau paket untuk filter ini.</td></tr>
            @endforelse
        </tbody>
    </table></div></div>
</section>

<section data-rekap-panel="barang" hidden>
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Jenis Barang Terjual</small><h5 class="mb-0">{{ number_format($barangSummary['produk'], 0, ',', '.') }}</h5></div></div></div>
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas Terjual</small><h5 class="mb-0">{{ rtrim(rtrim(number_format($barangSummary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format($barangSummary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
    </div>
    @include('pages.pos.partials.rekap-barang-jasa-table', ['rekapRows' => $barangRows, 'emptyMessage' => 'Belum ada penjualan barang untuk filter ini.'])
    @php($barangPaketRows = $paketItemRows->where('jenis', 'BARANG'))
    <div class="card mt-3"><div class="card-header"><strong>Barang dalam Paket Terjual</strong></div><div class="card-body table-responsive">
        <table class="table table-sm table-hover align-middle mb-0"><thead class="table-light"><tr><th>Kode</th><th>Nama Barang</th><th>Satuan</th><th class="text-end">Total Qty dalam Paket</th><th class="text-end">Paket Terjual</th></tr></thead><tbody>
            @forelse($barangPaketRows as $item)
                <tr><td>{{ $item['kode'] }}</td><td>{{ $item['nama'] }}</td><td>{{ $item['satuan'] }}</td><td class="text-end">{{ rtrim(rtrim(number_format($item['total_qty'], 2, ',', '.'), '0'), ',') }}</td><td class="text-end">{{ rtrim(rtrim(number_format($item['jumlah_paket'], 2, ',', '.'), '0'), ',') }}</td></tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted">Tidak ada barang dalam paket terjual.</td></tr>
            @endforelse
        </tbody></table>
    </div></div>
</section>

<section data-rekap-panel="jasa" hidden>
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Jenis Jasa Terjual</small><h5 class="mb-0">{{ number_format($jasaSummary['produk'], 0, ',', '.') }}</h5></div></div></div>
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas Terjual</small><h5 class="mb-0">{{ rtrim(rtrim(number_format($jasaSummary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
        <div class="col-md-4"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format($jasaSummary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
    </div>
    @include('pages.pos.partials.rekap-barang-jasa-table', ['rekapRows' => $jasaRows, 'emptyMessage' => 'Belum ada penjualan jasa untuk filter ini.'])
    @php($jasaPaketRows = $paketItemRows->where('jenis', 'JASA'))
    <div class="card mt-3"><div class="card-header"><strong>Jasa dalam Paket Terjual</strong></div><div class="card-body table-responsive">
        <table class="table table-sm table-hover align-middle mb-0"><thead class="table-light"><tr><th>Kode</th><th>Nama Jasa</th><th>Satuan</th><th class="text-end">Total Qty dalam Paket</th><th class="text-end">Paket Terjual</th></tr></thead><tbody>
            @forelse($jasaPaketRows as $item)
                <tr><td>{{ $item['kode'] }}</td><td>{{ $item['nama'] }}</td><td>{{ $item['satuan'] }}</td><td class="text-end">{{ rtrim(rtrim(number_format($item['total_qty'], 2, ',', '.'), '0'), ',') }}</td><td class="text-end">{{ rtrim(rtrim(number_format($item['jumlah_paket'], 2, ',', '.'), '0'), ',') }}</td></tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted">Tidak ada jasa dalam paket terjual.</td></tr>
            @endforelse
        </tbody></table>
    </div></div>
</section>

<section data-rekap-panel="paket" hidden>
    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Paket Terjual</small><h5 class="mb-0">{{ number_format($paketSummary['paket'], 0, ',', '.') }}</h5></div></div></div>
        <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Kuantitas</small><h5 class="mb-0">{{ rtrim(rtrim(number_format($paketSummary['qty'], 2, ',', '.'), '0'), ',') }}</h5></div></div></div>
        <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Transaksi</small><h5 class="mb-0">{{ number_format($paketSummary['transaksi'], 0, ',', '.') }}</h5></div></div></div>
        <div class="col-md-3"><div class="card h-100"><div class="card-body"><small class="text-muted">Total Penjualan</small><h5 class="mb-0">Rp {{ number_format($paketSummary['subtotal'], 0, ',', '.') }}</h5></div></div></div>
    </div>
    @include('pages.pos.partials.rekap-paket-table')
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const buttons = document.querySelectorAll('[data-rekap-tab]');
    const panels = document.querySelectorAll('[data-rekap-panel]');
    buttons.forEach((button) => button.addEventListener('click', function () {
        const selected = button.dataset.rekapTab;
        buttons.forEach((item) => {
            const active = item === button;
            item.classList.toggle('active', active);
            item.classList.toggle('btn-primary', active);
            item.classList.toggle('btn-outline-secondary', !active);
            const badge = item.querySelector('.badge');
            if (badge) {
                badge.classList.toggle('bg-light', active);
                badge.classList.toggle('text-primary', active);
                badge.classList.toggle('bg-secondary', !active);
            }
        });
        panels.forEach((panel) => { panel.hidden = panel.dataset.rekapPanel !== selected; });
    }));
});
</script>
@endsection
