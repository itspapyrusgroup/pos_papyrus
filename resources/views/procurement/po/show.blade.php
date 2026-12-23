@extends('procurement.layouts.app')
@section('title', $po->nomor_po)
@php
  use App\Models\PesananPembelian as PO;
  $user = auth()->user();
  $bolehKelola = $user->hasPermission('procurement.po.manage');
  $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
  $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $labelAksi = ['buat_draft' => 'Draft dibuat', 'ubah_draft' => 'Draft diubah', 'terbitkan' => 'Diterbitkan', 'batalkan' => 'Dibatalkan', 'revisi' => 'Dibuat sebagai revisi'];
@endphp

@section('content')
  <div class="pp-title">{{ $po->nomor_po }}
    <span class="pp-status {{ PO::kelasStatus($po->status) }}">{{ PO::labelStatus($po->status) }}</span>
    @if($po->terlambat())<span class="pp-status pp-status-gagal">Terlambat</span>@endif
    @if($po->tipe === 'MARKETPLACE')<span class="pp-status pp-status-sebagian">Marketplace</span>@endif
  </div>

  <div class="pp-card">
    <div class="pp-meta">
      <div><div class="pp-muted">Vendor</div><b><a href="{{ route('procurement.vendor.show', $po->pemasok_id) }}">{{ $po->pemasok->nama }}</a></b></div>
      <div><div class="pp-muted">Badan Usaha</div><b>{{ $po->perusahaan?->nama ?? '-' }}</b></div>
      <div><div class="pp-muted">Gudang / cabang tujuan</div><b>{{ $po->cabang?->nama }}</b></div>
      <div><div class="pp-muted">Tanggal PO</div><b>{{ $po->tanggal_po?->format('d/m/Y') }}</b></div>
      <div><div class="pp-muted">Estimasi tiba</div><b>{{ $po->estimasi_tiba?->format('d/m/Y') ?? '-' }}</b></div>
      <div><div class="pp-muted">Term of Payment</div><b>{{ config('procurement.top.' . $po->top_kode . '.0', '-') }}</b></div>
      <div><div class="pp-muted">Referensi PR</div>
        <b>@foreach($po->items->map(fn ($i) => $i->itemPr?->permintaanBarang)->filter()->unique('id') as $pr)<a href="{{ route('procurement.pr.show', $pr->id) }}">{{ $pr->nomor_permintaan }}</a>@if(!$loop->last), @endif @endforeach</b></div>
      <div><div class="pp-muted">Dibuat oleh</div><b>{{ $po->pembuat?->name ?? '-' }}</b></div>
      <div><div class="pp-muted">Versi</div><b>{{ $po->versi }}</b>@if($po->poSebelumnya)<div class="pp-muted">dari {{ $po->poSebelumnya->nomor_po }}</div>@endif</div>
    </div>
    @if($po->catatan_supplier)<hr><div class="pp-muted">Catatan untuk supplier</div>{!! nl2br(e($po->catatan_supplier)) !!}@endif
    @if($po->status === PO::DIBATALKAN)<hr><div class="text-danger"><b>Dibatalkan:</b> {{ $po->alasan_batal }}</div>@endif
  </div>

  @if($po->tipe === 'MARKETPLACE')
    <div class="pp-card">
      <h2>Pembelian Online / Marketplace</h2>
      <div class="pp-meta">
        <div><div class="pp-muted">Nama toko</div><b>{{ $po->nama_toko ?: '-' }}</b></div>
        <div><div class="pp-muted">No. pesanan</div><b>{{ $po->nomor_pesanan_marketplace ?: '-' }}</b></div>
        <div><div class="pp-muted">Tautan pesanan</div>@if($po->link_pesanan)<a href="{{ $po->link_pesanan }}" target="_blank" rel="noopener noreferrer">Buka</a>@else<b>-</b>@endif</div>
      </div>
      @if($po->bukti_bayar_path)<div class="mt-2"><a href="{{ route('procurement.po.bukti', $po->id) }}"><i class="bi bi-paperclip"></i> {{ $po->bukti_bayar_nama }}</a></div>@endif
    </div>
  @endif

  <div class="pp-card">
    <h2>Barang</h2>
    @foreach($po->items as $b)
      <div class="pp-item">
        <div class="d-flex justify-content-between gap-2">
          <div><b>{{ $b->produk?->nama }}</b><div class="pp-muted">{{ $b->produk?->kode }}</div></div>
          <b class="text-nowrap">{{ $rp($b->subtotal) }}</b>
        </div>
        <div class="pp-muted">{{ $n($b->qty) }} {{ $b->satuan }} × {{ $rp($b->harga) }}@if($b->diskon > 0) − diskon {{ $rp($b->diskon) }}@endif
          @if($b->itemPr) · dari {{ $b->itemPr->permintaanBarang?->nomor_permintaan }}@endif</div>
      </div>
    @endforeach
    <hr>
    <div class="d-flex justify-content-between"><span>Subtotal</span><span>{{ $rp($po->subtotal) }}</span></div>
    @if($po->diskon > 0)<div class="d-flex justify-content-between"><span>Diskon</span><span>− {{ $rp($po->diskon) }}</span></div>@endif
    @if($po->ppn_aktif)<div class="d-flex justify-content-between"><span>PPN {{ config('procurement.ppn_persen') }}%</span><span>{{ $rp($po->ppn_nilai) }}</span></div>@endif
    @if($po->ongkir > 0)<div class="d-flex justify-content-between"><span>Ongkos kirim</span><span>{{ $rp($po->ongkir) }}</span></div>@endif
    @if($po->biaya_lain > 0)<div class="d-flex justify-content-between"><span>Biaya lain</span><span>{{ $rp($po->biaya_lain) }}</span></div>@endif
    <div class="pp-total-bar mt-2"><span>Grand Total</span><span>{{ $rp($po->grand_total) }}</span></div>
  </div>

  @if($po->penerimaan->isNotEmpty())
    <div class="pp-card"><h2>Penerimaan Barang (GR)</h2>
      @php
        $totalQtyPo  = $po->items->sum('qty');
        $totalQtyGr  = $po->penerimaan->where('dibatalkan_at', null)->flatMap->items->sum('qty_diterima');
        $pctGr       = $totalQtyPo > 0 ? min(round($totalQtyGr / $totalQtyPo * 100), 100) : 0;
        $warnaGr     = $pctGr >= 100 ? '#059669' : ($pctGr > 0 ? '#0891b2' : '#94a3b8');
      @endphp
      <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="pp-muted">Total diterima</span>
        <span><b>{{ $n($totalQtyGr) }}</b> / {{ $n($totalQtyPo) }} unit <b style="color:{{ $warnaGr }}">{{ $pctGr }}%</b></span>
      </div>
      <div class="pp-progress mb-3"><span style="width:{{ $pctGr }}%;background:{{ $warnaGr }}"></span></div>
      @foreach($po->penerimaan->sortByDesc('id') as $g)
        <a class="pp-list-item" href="{{ route('procurement.gr.show', $g->id) }}"><div class="pp-row"><span class="pp-no">{{ $g->nomor_penerimaan }}</span>
          <span class="pp-status {{ $g->dibatalkan() ? 'pp-status-gagal' : 'pp-status-sukses' }}">{{ $g->dibatalkan() ? 'Dibatalkan' : 'Diposting' }}</span></div>
          <div class="pp-muted">{{ $g->tanggal_penerimaan?->format('d/m/Y') }}</div></a>
      @endforeach
    </div>
  @endif

  <div class="pp-card">
    <h2>Riwayat</h2>
    <ul class="pp-timeline mb-0">
      @foreach($riwayat as $log)
        <li class="ok"><b>{{ $labelAksi[$log->aksi] ?? $log->aksi }}</b>
          <span class="pp-muted">· {{ $log->user?->name ?? 'Sistem' }} · {{ $log->created_at?->format('d/m/Y H:i') }}</span>
          @if($log->komentar)<div>“{{ $log->komentar }}”</div>@endif</li>
      @endforeach
    </ul>
  </div>

  <div class="d-flex flex-wrap gap-2 mb-5 pb-4">
    @if($po->status !== PO::DRAFT)
      <a class="pp-btn pp-ghost" href="{{ route('procurement.po.pdf', $po->id) }}"><i class="bi bi-file-earmark-pdf"></i> Unduh PDF</a>
    @endif
    @if($wa)<a class="pp-btn pp-ok" href="{{ $wa }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-whatsapp"></i> Kirim via WhatsApp</a>
    @elseif($po->status !== PO::DRAFT && $po->status !== PO::DIBATALKAN)<span class="pp-muted align-self-center">Isi nomor WhatsApp vendor untuk berbagi PO.</span>@endif

    @if(in_array($po->status, [PO::DITERBITKAN, PO::SEBAGIAN], true) && $user->hasPermission('procurement.gr.manage'))
      <a class="pp-btn" href="{{ route('procurement.gr.create', $po->id) }}"><i class="bi bi-box-seam"></i> Terima Barang</a>
    @endif
    @if($bolehKelola && $po->status === PO::DRAFT)
      <a class="pp-btn" href="{{ route('procurement.po.edit', $po->id) }}"><i class="bi bi-pencil"></i> Ubah Draft</a>
      <form method="POST" action="{{ route('procurement.po.terbitkan', $po->id) }}" data-konfirmasi="Terbitkan PO {{ $po->nomor_po }}? Setelah terbit PO tidak bisa diedit.">@csrf
        <button class="pp-btn pp-ok" type="submit"><i class="bi bi-send-check"></i> Terbitkan PO</button></form>
    @endif
    @if($bolehKelola && $po->status === PO::DITERBITKAN && $po->bisaDibatalkan())
      <form method="POST" action="{{ route('procurement.po.revisi', $po->id) }}" data-konfirmasi="Revisi PO ini? PO lama dibatalkan dan dibuat draft versi baru.">@csrf
        <button class="pp-btn pp-warn" type="submit"><i class="bi bi-arrow-repeat"></i> Revisi</button></form>
    @endif
    @if($bolehKelola && $po->bisaDibatalkan())
      <button type="button" class="pp-btn pp-danger" data-bs-toggle="modal" data-bs-target="#modalBatal"><i class="bi bi-x-circle"></i> Batalkan PO</button>
    @endif
  </div>

  @if($bolehKelola && $po->bisaDibatalkan())
    <div class="modal fade" id="modalBatal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('procurement.po.batalkan', $po->id) }}">
      @csrf
      <div class="modal-header"><h5 class="modal-title">Batalkan PO</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body"><label class="form-label" for="alasanBatalPo">Alasan pembatalan *</label><textarea id="alasanBatalPo" name="alasan" class="form-control" rows="3" required maxlength="500"></textarea>
        <div class="pp-muted mt-2">Qty pada PR akan dibebaskan kembali sehingga bisa dibuatkan PO lain.</div></div>
      <div class="modal-footer"><button type="submit" class="pp-btn pp-danger">Batalkan PO</button></div>
    </form></div></div>
  @endif
@endsection
