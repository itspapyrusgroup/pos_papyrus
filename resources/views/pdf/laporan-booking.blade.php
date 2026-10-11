<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Booking</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { margin: 0 0 6px; font-size: 18px; }
        .meta { margin-bottom: 14px; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 6px; text-align: left; }
        th { background: #eee; }
        .number { text-align: right; }
    </style>
</head>
<body>
    <h1>Laporan Booking</h1>
    <div class="meta">
        Periode: {{ $dateFrom ? \Carbon\Carbon::parse($dateFrom)->format('d-m-Y') : '-' }}
        s/d {{ $dateTo ? \Carbon\Carbon::parse($dateTo)->format('d-m-Y') : '-' }}
        &nbsp; | &nbsp; Total booking: {{ number_format($total, 0, ',', '.') }}
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 5%">#</th>
                <th style="width: 18%">No KO</th>
                <th style="width: 25%">Nama</th>
                <th>Paket / Produk</th>
                <th style="width: 12%">Tanggal Booking</th>
                <th style="width: 10%">Jam Booking</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                @php
                    $items = $row->pesananPenjualan?->items ?? collect();
                    $namaItems = $items
                        ->map(fn ($item) => $item->produk?->nama ?? $item->paket?->nama)
                        ->filter()
                        ->unique()
                        ->values();
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $row->pesananPenjualan?->kantongOrder?->nomor_ko ?? '-' }}</td>
                    <td>{{ $row->pelanggan?->nama ?? $row->pesananPenjualan?->pelanggan?->nama ?? '-' }}</td>
                    <td>{{ $namaItems->isNotEmpty() ? $namaItems->implode(', ') : '-' }}</td>
                    <td>{{ $row->tanggal_booking?->format('d-m-Y') ?? '-' }}</td>
                    <td>{{ $row->tanggal_booking?->format('H:i') ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="text-align:center">Data booking tidak ditemukan.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
