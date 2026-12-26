<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Struk {{ $order->nomor_so }}</title>
    <style>
        @page { size: 76mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body {
            font-family: Consolas, "Lucida Console", "Courier New", Courier, monospace;
            font-size: 13px;
            line-height: 1.28;
            font-weight: 500;
            color: #000;
            margin: 0;
            padding: 0;
            overflow: visible;
            background: #fff;
            -webkit-font-smoothing: none;
            -moz-osx-font-smoothing: auto;
            text-rendering: optimizeSpeed;
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
            font-variant-numeric: lining-nums tabular-nums;
            font-feature-settings: "lnum" 1, "tnum" 1;
        }
        .wrap {
            width: 62mm;
            margin-left: 7mm;
            margin-right: 2mm;
            padding-top: 2mm;
            padding-bottom: 2mm;
        }
        .center { text-align: center; }
        .line {
            border-top: 1px dashed #000;
            margin: 4px 0;
        }
        .row { display: flex; justify-content: space-between; gap: 6px; }
        .item-name { font-weight: 700; }
        .change-label { font-weight: 700; text-align: right; }
        .muted { color: #000; }
        .mt-4 { margin-top: 4px; }
        .mt-8 { margin-top: 8px; }
        .bold { font-weight: 700; }
        .preline { white-space: pre-line; }
        .store {
            font-size: 14px;
            font-weight: 700;
            letter-spacing: .2px;
        }
        .meta { font-size: 12px; line-height: 1.2; }
        .summary-total {
            font-size: 14px;
            font-weight: 700;
        }
        .num {
            font-weight: 700;
            letter-spacing: .15px;
        }
        .stamp {
            margin: 8px auto 2px;
            display: inline-block;
            border: 2px solid #000;
            padding: 1px 8px;
            font-weight: 700;
            letter-spacing: 0;
            transform: none;
        }
        @media print {
            body {
                font-family: Consolas, "Lucida Console", "Courier New", Courier, monospace;
                font-size: 13px;
                line-height: 1.28;
                font-weight: 500;
            }
        }
    </style>
</head>
<body>
    @php
        $activeItems = $order->items->where('is_void', false);
        $subtotalBruto = (float) $activeItems->sum(function ($item) {
            return (float) $item->qty * (float) $item->harga;
        });
        $paymentsSorted = $order->pembayaran
            ->sortBy(fn ($payment) => optional($payment->tanggal_bayar)?->timestamp ?? 0)
            ->values();
        $receiptPrintedAt = $paymentsSorted->last()?->tanggal_bayar ?? $order->created_at;
        $totalDiskonItem = (float) $activeItems->sum('diskon');
        $diskonPromoOrderLevel = max(0, ($subtotalBruto - $totalDiskonItem) - (float) $order->total);

        $promoLines = collect(explode("\n", (string) ($order->catatan ?? '')))
            ->map(fn ($line) => trim((string) $line))
            ->filter(fn ($line) => str_starts_with($line, 'Promo dipakai:'))
            ->values();
        $promoInfo = $promoLines->last();

        $promoNominal = 0.0;
        if ($promoInfo && preg_match('/diskon Rp\s*([\d\.]+)/i', $promoInfo, $match)) {
            $promoNominal = (float) str_replace('.', '', $match[1]);
        }
        $sisaPromoSetelahOrderLevel = max(0, $promoNominal - $diskonPromoOrderLevel);
        $diskonPromoItem = min($sisaPromoSetelahOrderLevel, $totalDiskonItem);
        $diskonItemTotal = max(0, $totalDiskonItem - $diskonPromoItem);
        $diskonPromoTotal = max(0, $diskonPromoOrderLevel + $diskonPromoItem);

        $kasirList = collect();
        if ($order->shift_kasir_id && $order->kasir?->name) {
            $kasirUtama = trim((string) $order->kasir->name);
            if ($kasirUtama !== '') {
                $kasirList->push($kasirUtama);
            }
        }
        $kasirList = $kasirList
            ->concat(
                $order->items
                    ->filter(fn ($item) => !is_null($item->shift_kasir_id))
                    ->map(fn ($item) => trim((string) ($item->kasir?->name ?? '')))
                    ->filter()
            )
            ->concat(
                $order->pembayaran
                    ->map(fn ($payment) => trim((string) ($payment->kasir?->name ?? '')))
                    ->filter()
            )
            ->unique()
            ->values();
    @endphp
    <div class="wrap">
        @php
            $headerStruk = trim((string) ($order->cabang?->struk_header ?? ''));
            if ($headerStruk === '') {
                $headerStruk = strtoupper($order->cabang?->nama ?? 'PAPYRUS');
            }
        @endphp
        <div class="center store">{{ $headerStruk }}</div>
        <div class="center meta">{{ $order->cabang?->alamat ?? '-' }}</div>
        <div class="center meta">HP: {{ $order->cabang?->no_hp ?? '-' }}</div>
        <div class="center meta">{{ $website }}</div>

        <div class="line"></div>
        <div>No SO : {{ $order->nomor_so }}</div>
        <div>No KO : {{ $order->kantongOrder?->nomor_ko ?? '-' }}</div>
        <div>Cust  : {{ $order->customer_name ?? $order->pelanggan?->nama ?? '-' }}</div>
        @if($order->referral_code)<div>Direferensikan oleh: {{ $order->referralMember?->nama ?? 'Member' }} ({{ $order->referral_code }})</div>@endif
        <div>Tgl   : {{ $receiptPrintedAt?->format('d/m/Y H:i') ?? '-' }}</div>
        @if($kasirList->isNotEmpty())
            @foreach($kasirList as $kasirName)
                <div>Kasir {{ $loop->iteration }} : {{ $kasirName }}</div>
            @endforeach
        @else
            <div>Kasir 1 : -</div>
        @endif
        <div>HP    : {{ $order->customer_phone ?? $order->pelanggan?->no_hp ?? '-' }}</div>

        <div class="line"></div>
        @foreach($order->items as $item)
            @php
                $namaItem = $item->produk?->nama ?? $item->paket?->nama ?? '-';
                $subtotal = (float) $item->subtotal;
            @endphp
            @if($item->is_void && $item->paket_id && (float) $item->qty > 0)
                <div class="item-name">{{ $namaItem }}</div>
                <div class="row muted">
                    <span class="num">{{ number_format((float) $item->qty, 0, ',', '.') }} x {{ number_format((float) $item->harga, 0, ',', '.') }}</span>
                    <span class="num">{{ number_format($subtotal, 0, ',', '.') }}</span>
                </div>
                <div class="change-label">CHANGE</div>
            @elseif(!$item->is_void)
            <div class="item-name">{{ $namaItem }}</div>
            <div class="row muted">
                <span class="num">{{ number_format((float) $item->qty, 0, ',', '.') }} x {{ number_format((float) $item->harga, 0, ',', '.') }}</span>
                <span class="num">{{ number_format($subtotal, 0, ',', '.') }}</span>
            </div>
            @if((float) $item->diskon > 0)
            <div class="row muted">
                <span>&nbsp;&nbsp;Diskon</span>
                <span class="num">- {{ number_format((float) $item->diskon, 0, ',', '.') }}</span>
            </div>
            @endif
            @endif
        @endforeach

        <div class="line"></div>
        <div class="row"><span>Subtotal</span><span class="num">Rp {{ number_format($subtotalBruto, 0, ',', '.') }}</span></div>
        <div class="row"><span>Diskon Item</span><span class="num">Rp {{ number_format($diskonItemTotal, 0, ',', '.') }}</span></div>
        <div class="row"><span>Diskon Promo</span><span class="num">Rp {{ number_format($diskonPromoTotal, 0, ',', '.') }}</span></div>
        @if($order->pelanggan?->is_member)
            <div class="row"><span>Poin transaksi</span><span class="num">{{ number_format((int) $order->member_points_awarded, 0, ',', '.') }}</span></div>
            <div class="row"><span>Saldo poin member</span><span class="num">{{ number_format((int) $order->pelanggan->member_points_balance, 0, ',', '.') }}</span></div>
        @endif
        @if($promoInfo)
            <div class="muted mt-4">{{ $promoInfo }}</div>
        @endif
        <div class="row summary-total"><span>Total</span><span class="num">Rp {{ number_format((float) $order->total, 0, ',', '.') }}</span></div>
        <div class="row"><span>Terbayar</span><span class="bold num">Rp {{ number_format((float) $order->paid_total, 0, ',', '.') }}</span></div>
        <div class="row"><span>Sisa</span><span class="bold num">Rp {{ number_format((float) $order->balance, 0, ',', '.') }}</span></div>

        <div class="line"></div>
        @if(!empty($isReprint))
            <div class="center">
                <span class="stamp">REPRINT</span>
            </div>
            <div class="line"></div>
        @endif

        <div class="bold">Pembayaran</div>
        @forelse($paymentsSorted as $pay)
            <div class="row mt-4">
                <span>{{ $pay->metodePembayaran?->nama ?? '-' }} ({{ $pay->tipe }})</span>
                <span class="num">Rp {{ number_format((float) $pay->nominal, 0, ',', '.') }}</span>
            </div>
        @empty
            <div class="muted">Belum ada pembayaran</div>
        @endforelse

        <div class="line"></div>
        <div class="center preline">
            {{ trim((string) ($order->cabang?->struk_footer ?: 'Terima kasih sudah berbelanja di Papyrus.')) }}
        </div>
    </div>

    <script>
        window.addEventListener('load', function () {
            window.print();
            setTimeout(function () { window.close(); }, 600);
        });
    </script>
</body>
</html>
