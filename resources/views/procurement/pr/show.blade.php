@extends('procurement.layouts.app')
@section('title', $pr->nomor_permintaan)

@php
  use App\Models\PermintaanBarang as PR;
  use App\Models\Approval;
  $user = auth()->user();
  $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
  $adaPengurangan = $pr->items->contains(fn ($i) => $i->qty_disetujui !== null && (float) $i->qty_disetujui !== (float) $i->qty);
  $kelasTimeline = ['DISETUJUI' => 'ok', 'MENUNGGU' => 'wait', 'DITOLAK' => 'bad', 'REVISI' => 'rev', 'DIBATALKAN' => '', 'ANTRI' => ''];
  $labelAksi = ['buat' => 'PR dibuat', 'ubah' => 'PR diubah', 'ajukan' => 'Diajukan', 'setujui' => 'Disetujui', 'tolak' => 'Ditolak',
                'minta_revisi' => 'Diminta revisi', 'batalkan' => 'Dibatalkan', 'duplikat' => 'Diduplikat'];
  $revisiTerakhir = $riwayat->where('status', Approval::REVISI)->sortByDesc('id')->first();
  $tolakTerakhir = $riwayat->where('status', Approval::DITOLAK)->sortByDesc('id')->first();
@endphp

@section('content')
  <div class="pp-title">{{ $pr->nomor_permintaan }}
    <span class="pp-status {{ PR::kelasStatus($pr->status) }}">{{ PR::labelStatus($pr->status) }}</span>
    @if($pr->prioritas !== 'NORMAL')<span class="pp-status pp-prio-{{ $pr->prioritas }}">{{ PR::PRIORITAS[$pr->prioritas] }}</span>@endif
    <span class="pp-tag">{{ PR::JENIS_BARANG[$pr->jenis_barang] ?? 'Stok Bahan / Inventory' }}</span>
  </div>

  @include('procurement.pr._tabs')

  @if($pr->status === PR::STATUS_REVISI && $revisiTerakhir)
    <div class="alert alert-warning" role="status">
      <b><i class="bi bi-pencil-square"></i> Diminta revisi</b>
      @if($revisiTerakhir->komentar) — “{{ $revisiTerakhir->komentar }}”@endif
      <div class="small mt-1">Pemohon dapat mengubah PR lalu mengajukan ulang.</div>
    </div>
  @elseif($pr->status === PR::STATUS_DITOLAK && $tolakTerakhir)
    <div class="alert alert-danger" role="status">
      <b><i class="bi bi-x-circle"></i> PR ditolak</b>
      @if($tolakTerakhir->komentar) — “{{ $tolakTerakhir->komentar }}”@endif
    </div>
  @endif

  @if($milikSendiri || $user->bolehMengajukanPr())
    <div class="d-flex flex-wrap gap-2 mb-3">
      @if($milikSendiri && $pr->bisaDiedit())
        <a class="pp-btn" href="{{ route('procurement.pr.edit', $pr->id) }}"><i class="bi bi-pencil"></i> Ubah</a>
        <form method="POST" action="{{ route('procurement.pr.ajukan', $pr->id) }}" data-konfirmasi="Ajukan PR ini untuk persetujuan?">@csrf
          <button class="pp-btn pp-ok" type="submit"><i class="bi bi-send"></i> Ajukan</button></form>
      @endif
      @if($milikSendiri && $pr->bisaDibatalkan())
        <form method="POST" action="{{ route('procurement.pr.batalkan', $pr->id) }}" data-konfirmasi="Batalkan PR ini? Tindakan ini tidak dapat diurungkan.">@csrf
          <button class="pp-btn pp-danger" type="submit"><i class="bi bi-x-circle"></i> Batalkan</button></form>
      @endif
      @if($user->bolehMengajukanPr())
        <form method="POST" action="{{ route('procurement.pr.duplikat', $pr->id) }}">@csrf
          <button class="pp-btn pp-ghost" type="submit"><i class="bi bi-copy"></i> Duplikat</button></form>
      @endif
    </div>
  @endif

  @if($budget['ada_pagu'])
    <div class="pp-card d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-left:4px solid {{ $budget['lewat'] ? '#dc2626' : '#059669' }}">
      <div><b><i class="bi bi-wallet2"></i> Budget {{ $pr->kategoriBudget?->nama }} — {{ $budget['periode'] }}</b>
        <div class="pp-muted">Pagu {{ $rp($budget['pagu']) }} • sudah terpakai/berjalan {{ $rp($budget['terpakai']) }} • PR ini {{ $rp($budget['nilai']) }}</div></div>
      <div class="text-end"><div class="pp-muted">Sisa setelah PR ini</div><b style="color:{{ $budget['lewat'] ? '#dc2626' : '#059669' }}">{{ $rp($budget['sisa']) }}</b>
        @if($budget['lewat'])<div class="small text-danger fw-semibold">Melewati pagu</div>@endif</div>
    </div>
  @endif

  <div class="pp-card">
    <div class="pp-meta">
      <div><div class="pp-muted">Pemohon</div><b>{{ $pr->pembuat?->name ?? '-' }}</b></div>
      <div><div class="pp-muted">Cabang</div><b>{{ $pr->cabang?->nama }}</b></div>
      <div><div class="pp-muted">Badan Usaha</div><b>{{ $pr->perusahaan?->kode }} — {{ $pr->perusahaan?->nama }}</b></div>
      <div><div class="pp-muted">Departemen</div><b>{{ $pr->departemen?->nama ?? '-' }}</b></div>
      <div><div class="pp-muted">Kategori Budget</div><b>{{ $pr->kategoriBudget?->nama ?? '-' }}</b></div>
      <div><div class="pp-muted">Tanggal</div><b>{{ $pr->tanggal_permintaan?->format('d/m/Y') }}</b>
        @if($pr->tanggal_dibutuhkan)<div class="pp-muted">Dibutuhkan {{ $pr->tanggal_dibutuhkan->format('d/m/Y') }}</div>@endif</div>
    </div>
    @if($pr->catatan)<hr><div class="pp-muted">Catatan</div>{!! nl2br(e($pr->catatan)) !!}@endif
  </div>

  <form method="POST" id="formAksi" action="{{ route('procurement.pr.setujui', $pr->id) }}">
    @csrf

    {{-- Bar keputusan approver (sticky di bawah topbar) --}}
    @if($tugas)
      <div class="pp-approval-bar" role="region" aria-label="Keputusan approval">
        <span class="fw-semibold me-auto">Keputusan Anda — Level {{ $tugas->level }}</span>
        <button type="submit" class="pp-btn pp-danger" formaction="{{ route('procurement.pr.tolak', $pr->id) }}">Tolak</button>
        <button type="submit" class="pp-btn pp-warn" formaction="{{ route('procurement.pr.revisi', $pr->id) }}">Minta Revisi</button>
        <button type="submit" class="pp-btn pp-ok">Setujui</button>
      </div>
    @endif
    <div class="pp-card">
      <h2>Daftar Barang</h2>
      @foreach($pr->items as $item)
        <div class="pp-item">
          <div class="d-flex justify-content-between gap-2">
            <div>
              <b>{{ $item->namaTampil() }}</b>
              @if($item->is_item_baru || !$item->produk_id)<span class="pp-status pp-status-revisi">Item baru</span>@endif
              @if($item->kodeTampil())<div class="pp-muted">{{ $item->kodeTampil() }}</div>@endif
            </div>
            <div class="text-end text-nowrap"><b>{{ $rp($item->qtyEfektif() * $item->harga_estimasi) }}</b></div>
          </div>
          <div class="pp-muted mt-1">
            Qty {{ rtrim(rtrim(number_format($item->qty, 2, ',', '.'), '0'), ',') }} {{ $item->satuan }}
            @if($item->qty_disetujui !== null && (float) $item->qty_disetujui !== (float) $item->qty)
              → <b class="text-danger">disetujui {{ rtrim(rtrim(number_format($item->qty_disetujui, 2, ',', '.'), '0'), ',') }}</b>
            @endif
            · est. {{ $rp($item->harga_estimasi) }}
            @if(isset($hargaTerakhir[$item->produk_id]) && (float) $hargaTerakhir[$item->produk_id] > 0)
              · harga beli terakhir {{ $rp($hargaTerakhir[$item->produk_id]) }}
            @endif
            @if($item->pemasokUsulan) · usul: {{ $item->pemasokUsulan->nama }}@endif
          </div>
          @if($item->catatan)<div class="pp-muted">Catatan: {{ $item->catatan }}</div>@endif
          @if($item->catatan_approver)<div class="pp-muted text-danger">Catatan approver: {{ $item->catatan_approver }}</div>@endif

          @if($tugas)
            <div class="row g-2 mt-2">
              <div class="col-5 col-md-3">
                <label class="form-label" for="qtySetuju{{ $item->id }}">Qty disetujui</label>
                <input type="number" step="any" min="0" max="{{ $item->qtyEfektif() }}" inputmode="decimal" class="form-control js-qty-setuju"
                       id="qtySetuju{{ $item->id }}" data-item="{{ $item->id }}" data-qty-asli="{{ $item->qtyEfektif() }}"
                       name="qty_disetujui[{{ $item->id }}]" value="{{ $item->qtyEfektif() }}">
              </div>
              <div class="col-7 col-md-9">
                <label class="form-label" for="catatanItem{{ $item->id }}">Catatan (wajib bila qty dikurangi)</label>
                <input type="text" class="form-control js-catatan-item" id="catatanItem{{ $item->id }}" data-item="{{ $item->id }}"
                       name="catatan_item[{{ $item->id }}]" maxlength="500">
              </div>
            </div>
          @endif
        </div>
      @endforeach
      <hr>
      <div class="pp-total-bar"><span>Total {{ $adaPengurangan ? 'Disetujui' : 'Estimasi' }}</span><span>{{ $rp($pr->items->sum(fn ($i) => $i->qtyEfektif() * $i->harga_estimasi)) }}</span></div>
      @if($adaPengurangan)<div class="pp-muted text-end">Estimasi awal {{ $rp($pr->total_estimasi) }}</div>@endif
    </div>

    @if($tugas)
      <div class="pp-card">
        <h2>Keputusan Anda (Level {{ $tugas->level }})</h2>
        <label class="form-label" for="komentar">Komentar <span class="pp-muted">(wajib untuk Tolak / Minta Revisi)</span></label>
        <textarea name="komentar" id="komentar" rows="2" class="form-control" maxlength="1000">{{ old('komentar') }}</textarea>
      </div>
    @endif
  </form>

  @if($pr->lampiran->isNotEmpty())
    <div class="pp-card">
      <h2>Lampiran</h2>
      @foreach($pr->lampiran as $l)
        <div><a href="{{ route('procurement.lampiran.download', $l->id) }}"><i class="bi bi-paperclip"></i> {{ $l->nama_asli }}</a>
          <span class="pp-muted">({{ number_format($l->ukuran / 1024, 0, ',', '.') }} KB)</span></div>
      @endforeach
    </div>
  @endif

  <div class="pp-card">
    <h2>Jalur Approval</h2>
    @if($riwayat->isEmpty())
      <div class="pp-muted">Belum diajukan. Jalur saat ini: {{ app(\App\Services\Procurement\ApprovalService::class)->ringkasJalur($jalur) }}</div>
    @else
      @foreach($riwayat->groupBy('siklus') as $siklus => $baris)
        @if($riwayat->groupBy('siklus')->count() > 1)<div class="pp-muted mb-1">Pengajuan ke-{{ $siklus }}</div>@endif
        <ul class="pp-timeline mb-3">
          @foreach($baris as $a)
            <li class="{{ $kelasTimeline[$a->status] ?? '' }}">
              <b>Level {{ $a->level }} — {{ $a->labelTugas() }}</b>
              <span class="pp-status {{ ['DISETUJUI' => 'pp-status-sukses', 'MENUNGGU' => 'pp-status-menunggu', 'DITOLAK' => 'pp-status-gagal', 'REVISI' => 'pp-status-revisi'][$a->status] ?? 'pp-status-draft' }}">{{ ucfirst(strtolower($a->status)) }}</span>
              @if($a->acted_at)<div class="pp-muted">{{ $a->approver?->name }} · {{ $a->acted_at->format('d/m/Y H:i') }}</div>@endif
              @if($a->komentar)<div>“{{ $a->komentar }}”</div>@endif
            </li>
          @endforeach
        </ul>
      @endforeach
    @endif
  </div>

  <div class="pp-card">
    <h2>Riwayat Aktivitas</h2>
    <ul class="pp-timeline mb-0">
      @foreach($audit as $log)
        <li class="ok">
          <b>{{ $labelAksi[$log->aksi] ?? $log->aksi }}</b>
          <span class="pp-muted">· {{ $log->user?->name ?? 'Sistem' }}@if($log->role_nama) ({{ $log->role_nama }})@endif · <time data-ts="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->format('d/m/Y H:i') }}</time></span>
          @if($log->komentar)<div>“{{ $log->komentar }}”</div>@endif
        </li>
      @endforeach
    </ul>
  </div>

  @if($user->hasPermission('procurement.po.manage') && in_array($pr->status, [PR::STATUS_DISETUJUI, PR::STATUS_SEBAGIAN_PO], true))
    <div class="pp-card d-flex flex-wrap gap-2 align-items-center justify-content-between">
      <div>Qty sudah di-PO:
        <b>{{ rtrim(rtrim(number_format($pr->items->sum('qty_po'), 2, ',', '.'), '0'), ',') }}</b> dari
        {{ rtrim(rtrim(number_format($pr->items->sum(fn ($i) => $i->qtyEfektif()), 2, ',', '.'), '0'), ',') }}</div>
      <a class="pp-btn" href="{{ route('procurement.po.antrean', ['pr_id' => $pr->id]) }}"><i class="bi bi-arrow-left-right"></i> Bandingkan Vendor &amp; Buat PO</a>
    </div>
  @endif

  @if($user->hasPermission('procurement.distribusi.manage') && in_array($pr->status, [PR::STATUS_SEBAGIAN_PO, PR::STATUS_SELESAI_PO], true))
    <div class="pp-card d-flex flex-wrap gap-2 align-items-center justify-content-between">
      <div>Diterima di gudang: <b>{{ rtrim(rtrim(number_format($pr->items->sum('qty_diterima'), 2, ',', '.'), '0'), ',') }}</b> • terdistribusi: <b>{{ rtrim(rtrim(number_format($pr->items->sum('qty_didistribusi'), 2, ',', '.'), '0'), ',') }}</b></div>
      <a class="pp-btn pp-ghost" href="{{ route('procurement.distribusi.create', $pr->id) }}"><i class="bi bi-truck"></i> Buat Distribusi</a>
    </div>
  @endif

  @if($user->hasPermission('procurement.po.manage') && in_array($pr->status, [PR::STATUS_SEBAGIAN_PO, PR::STATUS_SELESAI_PO], true))
    <div class="pp-card"><h2>Tutup PR</h2>
      <p class="pp-muted mb-2">Gunakan bila sisa barang tidak akan dipesan atau diterima lagi. PR berstatus Selesai dan keluar dari laporan outstanding.</p>
      <form method="POST" action="{{ route('procurement.pr.tutup', $pr->id) }}" class="d-flex gap-2" data-konfirmasi="Tutup PR ini? Tindakan ini tidak dapat diurungkan.">@csrf
        <input name="alasan" class="form-control" maxlength="500" placeholder="Alasan penutupan (wajib)" required>
        <button class="pp-btn pp-danger" type="submit"><i class="bi bi-check2-circle"></i> Tutup PR</button></form>
    </div>
  @endif

  @if($pr->pesananPembelian->isNotEmpty())
    <div class="pp-card"><h2>Purchase Order terkait</h2>
      @foreach($pr->pesananPembelian as $po)
        <a class="pp-list-item" href="{{ route('procurement.po.show', $po->id) }}"><div class="pp-row"><span class="pp-no">{{ $po->nomor_po }}</span>
          <span class="pp-status {{ $po::kelasStatus($po->status) }}">{{ $po::labelStatus($po->status) }}</span></div></a>
      @endforeach
    </div>
  @endif
@endsection

@push('scripts')
<script>
  (function () {
    var form = document.getElementById('formAksi');
    if (!form) { return; }
    form.addEventListener('submit', function (e) {
      var btn = e.submitter;
      var action = btn ? (btn.getAttribute('formaction') || '') : '';
      if (/tolak|revisi/i.test(action)) {
        var komentar = document.getElementById('komentar');
        if (komentar && !komentar.value.trim()) {
          e.preventDefault();
          Swal.fire({ icon: 'warning', title: 'Komentar wajib diisi', text: 'Tuliskan alasan penolakan atau permintaan revisi pada kolom Komentar.', confirmButtonColor: '#059669' });
          komentar.focus();
          return;
        }
      }
      var catatanKurang = null;
      form.querySelectorAll('.js-qty-setuju').forEach(function (inp) {
        if (catatanKurang) { return; }
        var asli = parseFloat(inp.dataset.qtyAsli || '0');
        var baru = parseFloat(inp.value || '0');
        if (!isNaN(baru) && baru < asli) {
          var cat = form.querySelector('.js-catatan-item[data-item="' + inp.dataset.item + '"]');
          if (cat && !cat.value.trim()) { catatanKurang = cat; }
        }
      });
      if (catatanKurang) {
        e.preventDefault();
        Swal.fire({ icon: 'warning', title: 'Catatan pengurangan qty wajib diisi', text: 'Setiap baris yang qty disetujuinya dikurangi harus diberi catatan.', confirmButtonColor: '#059669' });
        catatanKurang.focus();
      }
    });
  })();
</script>
@endpush
