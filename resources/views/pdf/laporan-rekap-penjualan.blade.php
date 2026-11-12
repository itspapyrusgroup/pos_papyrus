<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Penjualan Barang, Jasa &amp; Paket</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 5px; }
        h2 { font-size: 12px; margin: 18px 0 6px; }
        p { margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 5px; }
        th { background: #eee; text-align: left; }
        .num { text-align: right; }
        .summary { margin: 10px 0; }
    </style>
</head>
<body>
    <h1>Rekap Penjualan Barang, Jasa &amp; Paket</h1>
    <p>Periode: {{ \Carbon\Carbon::parse($dateFrom)->format('d-m-Y') }} s/d {{ \Carbon\Carbon::parse($dateTo)->format('d-m-Y') }}</p>
    <p class="summary">Total jenis: {{ number_format($gabunganSummary['jenis'], 0, ',', '.') }} &nbsp; | &nbsp; Qty: {{ rtrim(rtrim(number_format($gabunganSummary['qty'], 2, ',', '.'), '0'), ',') }} &nbsp; | &nbsp; Penjualan: Rp {{ number_format($gabunganSummary['subtotal'], 0, ',', '.') }}</p>

    <h2>Barang</h2>
    <table>
        <thead><tr><th>#</th><th>Kode</th><th>Nama Barang</th><th>Satuan</th><th class="num">Qty Terjual</th><th class="num">Jumlah Baris</th><th class="num">Total Penjualan</th></tr></thead>
        <tbody>
            @forelse($barangRows as $index => $row)
                <tr><td>{{ $index + 1 }}</td><td>{{ $row->produk?->kode ?? '-' }}</td><td>{{ $row->produk?->nama ?? 'Produk dihapus' }}</td><td>{{ $row->produk?->satuan?->nama ?? '-' }}</td><td class="num">{{ rtrim(rtrim(number_format((float) $row->total_qty, 2, ',', '.'), '0'), ',') }}</td><td class="num">{{ number_format((int) $row->jumlah_transaksi, 0, ',', '.') }}</td><td class="num">Rp {{ number_format((float) $row->total_subtotal, 0, ',', '.') }}</td></tr>
            @empty<tr><td colspan="7">Tidak ada data.</td></tr>@endforelse
        </tbody>
    </table>

    <h2>Jasa</h2>
    <table>
        <thead><tr><th>#</th><th>Kode</th><th>Nama Jasa</th><th>Satuan</th><th class="num">Qty Terjual</th><th class="num">Jumlah Baris</th><th class="num">Total Penjualan</th></tr></thead>
        <tbody>
            @forelse($jasaRows as $index => $row)
                <tr><td>{{ $index + 1 }}</td><td>{{ $row->produk?->kode ?? '-' }}</td><td>{{ $row->produk?->nama ?? 'Produk dihapus' }}</td><td>{{ $row->produk?->satuan?->nama ?? '-' }}</td><td class="num">{{ rtrim(rtrim(number_format((float) $row->total_qty, 2, ',', '.'), '0'), ',') }}</td><td class="num">{{ number_format((int) $row->jumlah_transaksi, 0, ',', '.') }}</td><td class="num">Rp {{ number_format((float) $row->total_subtotal, 0, ',', '.') }}</td></tr>
            @empty<tr><td colspan="7">Tidak ada data.</td></tr>@endforelse
        </tbody>
    </table>

    <h2>Paket</h2>
    <table>
        <thead><tr><th>#</th><th>Kode</th><th>Nama Paket</th><th class="num">Qty Terjual</th><th class="num">Jumlah Baris</th><th class="num">Jumlah Transaksi</th><th class="num">Total Diskon</th><th class="num">Total Penjualan</th></tr></thead>
        <tbody>
            @forelse($paketRows as $index => $row)
                <tr><td>{{ $index + 1 }}</td><td>{{ $row->paket?->kode ?? '-' }}</td><td>{{ $row->paket?->nama ?? 'Paket dihapus' }}</td><td class="num">{{ rtrim(rtrim(number_format((float) $row->total_qty, 2, ',', '.'), '0'), ',') }}</td><td class="num">{{ number_format((int) $row->jumlah_baris, 0, ',', '.') }}</td><td class="num">{{ number_format((int) $row->jumlah_transaksi, 0, ',', '.') }}</td><td class="num">Rp {{ number_format((float) $row->total_diskon, 0, ',', '.') }}</td><td class="num">Rp {{ number_format((float) $row->total_subtotal, 0, ',', '.') }}</td></tr>
            @empty<tr><td colspan="8">Tidak ada data.</td></tr>@endforelse
        </tbody>
    </table>
</body>
</html>
