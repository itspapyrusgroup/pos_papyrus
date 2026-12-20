<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111827; }
  .kop { border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
  .kop .nama { font-size: 17px; font-weight: 700; text-transform: uppercase; }
  .kop .alamat { margin-top: 3px; color: #374151; line-height: 1.45; }
  .judul { text-align: right; font-size: 15px; font-weight: 700; text-transform: uppercase; }
  .head { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
  .head td { vertical-align: top; }
  .meta td { padding: 1.5px 0; } .meta td:first-child { width: 92px; color: #4b5563; }
  .tabel { width: 100%; border-collapse: collapse; margin-top: 6px; }
  .tabel th { background: #f3f4f6; border: 1px solid #d1d5db; padding: 6px; text-align: left; }
  .tabel td { border: 1px solid #d1d5db; padding: 6px; }
  .r { text-align: right; }
  .ringkas { width: 300px; margin-left: auto; margin-top: 10px; border-collapse: collapse; }
  .ringkas td { padding: 3px 0; } .ringkas td:last-child { text-align: right; width: 110px; }
  .total td { border-top: 1px solid #111827; font-weight: 700; font-size: 12px; padding-top: 5px; }
  .ttd { width: 100%; margin-top: 26px; text-align: center; } .ttd td { width: 50%; } .ttd .ruang { height: 54px; }
</style>
</head>
<body>
@php
  $bu = $po->perusahaan ?? $po->cabang?->perusahaan;
  $rp = fn ($n) => number_format((float) $n, 0, ',', '.');
  $angka = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
@endphp
<div class="kop">
  <div class="nama">{{ $bu?->nama ?? 'PERUSAHAAN' }}</div>
  <div class="alamat">{{ $bu?->alamat ?: '-' }}@if($bu?->no_hp) · Telp {{ $bu->no_hp }}@endif @if($bu?->npwp) · NPWP {{ $bu->npwp }}@endif</div>
</div>

<table class="head"><tr>
  <td style="width:52%">
    <div style="color:#6b7280">Kepada</div>
    <b>{{ $po->pemasok->nama }}</b><br>
    {{ $po->pemasok->alamat ?: '-' }}<br>
    @if($po->pemasok->kontak)PIC: {{ $po->pemasok->kontak }}<br>@endif
    @if($po->pemasok->whatsapp ?: $po->pemasok->telepon)Telp/WA: {{ $po->pemasok->whatsapp ?: $po->pemasok->telepon }}@endif
  </td>
  <td>
    <div class="judul">Purchase Order</div>
    <table class="meta">
      <tr><td>No. PO</td><td>: <b>{{ $po->nomor_po }}</b></td></tr>
      <tr><td>Tanggal</td><td>: {{ $po->tanggal_po?->format('d/m/Y') }}</td></tr>
      <tr><td>Estimasi tiba</td><td>: {{ $po->estimasi_tiba?->format('d/m/Y') ?? '-' }}</td></tr>
      <tr><td>Term of Payment</td><td>: {{ config('procurement.top.' . $po->top_kode . '.0', '-') }}</td></tr>
      <tr><td>Kirim ke</td><td>: {{ $po->cabang?->nama }}</td></tr>
      @if($po->versi > 1)<tr><td>Revisi</td><td>: versi {{ $po->versi }}</td></tr>@endif
    </table>
  </td>
</tr></table>

<table class="tabel">
  <thead><tr><th style="width:24px">No</th><th>Barang</th><th class="r">Qty</th><th>Satuan</th><th class="r">Harga</th><th class="r">Diskon</th><th class="r">Subtotal</th></tr></thead>
  <tbody>
  @foreach($po->items as $i => $b)
    <tr><td>{{ $i + 1 }}</td><td>{{ $b->produk?->nama }}@if($b->produk?->kode)<br><span style="color:#6b7280">{{ $b->produk->kode }}</span>@endif</td>
      <td class="r">{{ $angka($b->qty) }}</td><td>{{ $b->satuan }}</td><td class="r">{{ $rp($b->harga) }}</td><td class="r">{{ $rp($b->diskon) }}</td><td class="r">{{ $rp($b->subtotal) }}</td></tr>
  @endforeach
  </tbody>
</table>

<table class="ringkas">
  <tr><td>Subtotal</td><td>Rp {{ $rp($po->subtotal) }}</td></tr>
  @if($po->diskon > 0)<tr><td>Diskon</td><td>- Rp {{ $rp($po->diskon) }}</td></tr>@endif
  @if($po->ppn_aktif)<tr><td>PPN {{ config('procurement.ppn_persen') }}%</td><td>Rp {{ $rp($po->ppn_nilai) }}</td></tr>@endif
  @if($po->ongkir > 0)<tr><td>Ongkos kirim</td><td>Rp {{ $rp($po->ongkir) }}</td></tr>@endif
  @if($po->biaya_lain > 0)<tr><td>Biaya lain</td><td>Rp {{ $rp($po->biaya_lain) }}</td></tr>@endif
  <tr class="total"><td>Grand Total</td><td>Rp {{ $rp($po->grand_total) }}</td></tr>
</table>

@if($po->catatan_supplier)<p><b>Catatan untuk supplier:</b><br>{!! nl2br(e($po->catatan_supplier)) !!}</p>@endif

<table class="ttd"><tr>
  <td>Hormat kami,<div class="ruang"></div><b>{{ $bu?->nama }}</b></td>
  <td>Diterima oleh,<div class="ruang"></div><b>{{ $po->pemasok->nama }}</b></td>
</tr></table>
</body>
</html>
