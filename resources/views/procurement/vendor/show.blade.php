@extends('procurement.layouts.app')
@section('title', $vendor->nama)
@php $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'); @endphp

@section('content')
  <div class="pp-title">{{ $vendor->nama }}
    <span class="pp-status {{ $vendor->status ? 'pp-status-sukses' : 'pp-status-draft' }}">{{ $vendor->status ? 'Aktif' : 'Nonaktif' }}</span>
    @if(auth()->user()->hasPermission('procurement.vendor.manage'))
      <button type="button" class="pp-btn pp-ghost ms-auto" data-bs-toggle="modal" data-bs-target="#modalVendor"><i class="bi bi-pencil"></i> Ubah</button>
    @endif
  </div>

  <div class="pp-card">
    <div class="pp-meta">
      <div><div class="pp-muted">Tipe</div><b>{{ $vendor->labelTipe() }}</b></div>
      <div><div class="pp-muted">Kategori</div><b>{{ $vendor->kategori ?: '-' }}</b></div>
      <div><div class="pp-muted">Rating</div><b>{{ $vendor->rating() ? number_format($vendor->rating(), 1, ',', '.') . ' / 5' : 'Belum ada' }}</b>
        <div class="pp-muted">{{ $vendor->rating_manual ? 'override manual' : 'otomatis dari data GR' }}</div></div>
      <div><div class="pp-muted">PIC</div><b>{{ $vendor->kontak ?: '-' }}</b></div>
      <div><div class="pp-muted">Telepon / WhatsApp</div><b>{{ $vendor->telepon ?: '-' }} / {{ $vendor->whatsapp ?: '-' }}</b></div>
      <div><div class="pp-muted">Email</div><b>{{ $vendor->email ?: '-' }}</b></div>
      <div><div class="pp-muted">Term of Payment</div><b>{{ $vendor->labelTop() }}</b></div>
      <div><div class="pp-muted">Lead time</div><b>{{ $vendor->lead_time_hari }} hari</b></div>
      <div><div class="pp-muted">NPWP</div><b>{{ $vendor->npwp ?: '-' }}</b></div>
    </div>
    @if($vendor->alamat)<hr><div class="pp-muted">Alamat</div>{{ $vendor->alamat }}@endif
    @if($vendor->rekening_bank)<div class="mt-2"><div class="pp-muted">Rekening</div>{{ $vendor->rekening_bank }}</div>@endif
    @if($vendor->catatan)<div class="mt-2"><div class="pp-muted">Catatan</div>{!! nl2br(e($vendor->catatan)) !!}</div>@endif
  </div>

  <div class="pp-card">
    <h2>Riwayat PO</h2>
    @forelse($poList as $po)
      <a class="pp-list-item" href="{{ route('procurement.po.show', $po->id) }}">
        <div class="pp-row"><span class="pp-no">{{ $po->nomor_po }}</span><span class="pp-status {{ $po::kelasStatus($po->status) }}">{{ $po::labelStatus($po->status) }}</span></div>
        <div class="pp-row"><span class="pp-muted">{{ $po->tanggal_po?->format('d/m/Y') }} · {{ $po->perusahaan?->nama }}</span><span class="pp-total">{{ $rp($po->grand_total) }}</span></div>
      </a>
    @empty
      <div class="pp-empty"><i class="bi bi-inbox"></i>Belum ada PO ke vendor ini.</div>
    @endforelse
  </div>

  <div class="pp-card">
    <h2>Item yang pernah dibeli &amp; riwayat harga</h2>
    @forelse($itemDibeli as $produkId => $baris)
      <div class="pp-item">
        <b>{{ $baris->first()->produk?->nama }}</b> <span class="pp-muted">{{ $baris->first()->produk?->kode }}</span>
        <div class="pp-muted mt-1">
          @foreach($baris->take(5) as $h)
            <span class="me-3 text-nowrap">{{ $h->tanggal->format('d/m/Y') }}: <b>{{ $rp($h->harga) }}</b>@if($h->nomor_po) <span>({{ $h->nomor_po }})</span>@endif</span>
          @endforeach
        </div>
      </div>
    @empty
      <div class="pp-empty"><i class="bi bi-graph-up"></i>Belum ada riwayat harga.</div>
    @endforelse
  </div>

  @if(auth()->user()->hasPermission('procurement.vendor.manage'))
    <div class="modal fade" id="modalVendor" tabindex="-1">
      <div class="modal-dialog modal-lg modal-fullscreen-md-down modal-dialog-scrollable"><form class="modal-content" method="POST" action="{{ route('procurement.vendor.update', $vendor->id) }}">
        @csrf @method('PUT')
        <div class="modal-header"><h5 class="modal-title">Ubah Vendor</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">@include('procurement.vendor._form', ['vendor' => $vendor])</div>
        <div class="modal-footer"><button type="submit" class="pp-btn">Simpan Perubahan</button></div>
      </form></div>
    </div>
  @endif
@endsection
