@extends('procurement.layouts.app')
@section('title', $judul)
@php
  $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
  $atur = auth()->user()->hasPermission('procurement.stok.manage');
  $bolehPr = auth()->user()->bolehMengajukanPr();
  $kelasStatus = ['AMAN' => 'pp-status-sukses', 'MENIPIS' => 'pp-status-menunggu', 'HABIS' => 'pp-status-gagal'];
@endphp

@section('content')
  <div class="pp-title">{{ $judul }}</div>
  <form method="GET" class="pp-card">
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
      <div class="pp-chips">
        @foreach(['' => 'Semua', 'MENIPIS' => 'Menipis', 'HABIS' => 'Habis'] as $k => $l)
          <a class="pp-chip {{ (string) request('status') === (string) $k ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['status' => $k ?: null, 'page' => null]) }}">{{ $l }}</a>
        @endforeach
      </div>
      <div class="d-flex flex-wrap gap-2 align-items-end">
        <div><div class="pp-muted">Valuasi Aset Stok</div><b>{{ $rp($valuasi) }}</b></div>
        <select name="cabang_id" class="form-select" style="max-width:200px" onchange="this.form.submit()" aria-label="Cabang">@foreach($cabangList as $c)<option value="{{ $c->id }}" @selected($cabangId === $c->id)>{{ $c->nama }}</option>@endforeach</select>
        <select name="kategori" class="form-select" style="max-width:200px" onchange="this.form.submit()" aria-label="Kategori barang"><option value="">Semua kategori</option>@foreach($kategoriList as $k)<option value="{{ $k->kode }}" @selected(request('kategori') === $k->kode)>{{ $k->nama }}</option>@endforeach</select>
        <input type="search" name="q" value="{{ request('q') }}" class="form-control" style="max-width:220px;border-radius:12px" placeholder="Cari kode / nama barang..." aria-label="Cari kode atau nama barang">
        @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <button class="pp-btn" type="submit" aria-label="Terapkan filter"><i class="bi bi-funnel"></i></button>
      </div>
    </div>
  </form>

  <div class="pp-card p-0 table-responsive d-none d-md-block">
    <table class="table align-middle mb-0">
      <thead><tr><th>Kode</th><th>Nama Barang</th><th>Kategori</th><th class="text-end">Stok</th><th class="text-end">Min / Maks</th><th class="text-end">Dalam Pesanan</th><th class="text-end">Harga Terakhir</th><th>Status</th><th></th></tr></thead>
      <tbody>
      @forelse($daftar as $p)
        <tr>
          <td><code>{{ $p->kode }}</code></td>
          <td><b>{{ $p->nama }}</b></td>
          <td class="pp-muted">{{ $p->kategoriProduk?->nama }}</td>
          <td class="text-end"><b>{{ $n($p->stok) }}</b> <span class="pp-muted">{{ $p->satuan?->nama }}</span></td>
          <td class="text-end pp-muted">{{ $n($p->stok_min) }} / {{ $n($p->stok_maks) }}</td>
          <td class="text-end">{{ $n(max($p->dalam_pesanan, 0)) }}</td>
          <td class="text-end">{{ $p->harga_terakhir ? $rp($p->harga_terakhir) : '-' }}</td>
          <td><span class="pp-status {{ $kelasStatus[$p->status_stok] }}">{{ $monitor::LABEL[$p->status_stok] }}</span></td>
          <td class="text-end text-nowrap">
            @if($p->saran > 0 && $bolehPr)
              <a class="pp-btn pp-ghost py-0 px-2" style="min-height:34px" href="{{ route('procurement.pr.create', ['cabang_id' => $cabangId, 'jenis' => $kelompok, 'isi' => [$p->id => $p->saran]]) }}" aria-label="Buat PR untuk {{ $p->nama }}">+ Buat PR ({{ $n($p->saran) }})</a>
            @endif
            <a class="pp-btn pp-ghost py-0 px-2" style="min-height:34px" href="{{ route('procurement.stok.kartu', [$p->id, 'cabang_id' => $cabangId]) }}" title="Kartu stok" aria-label="Kartu stok {{ $p->nama }}"><i class="bi bi-journal-text"></i></a>
            @if($atur)<button type="button" class="pp-btn pp-ghost py-0 px-2 js-batas" style="min-height:34px" data-produk="{{ $p->id }}" data-nama="{{ $p->nama }}" data-min="{{ $p->stok_min }}" data-maks="{{ $p->stok_maks }}" aria-label="Atur batas stok {{ $p->nama }}"><i class="bi bi-sliders"></i></button>@endif
          </td>
        </tr>
      @empty
        <tr><td colspan="9"><div class="pp-empty"><i class="bi bi-box-seam"></i>Tidak ada barang yang cocok.</div></td></tr>
      @endforelse
      </tbody>
    </table>
  </div>

  <div class="d-md-none">
    @forelse($daftar as $p)
      <div class="pp-card">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div><div class="pp-muted small"><code>{{ $p->kode }}</code> • {{ $p->kategoriProduk?->nama }}</div><b class="fs-5">{{ $p->nama }}</b></div>
          <span class="pp-status {{ $kelasStatus[$p->status_stok] }}">{{ $monitor::LABEL[$p->status_stok] }}</span>
        </div>
        <div class="row g-2 mt-2 small">
          <div class="col-6"><div class="pp-muted">Stok</div><b>{{ $n($p->stok) }} {{ $p->satuan?->nama }}</b></div>
          <div class="col-6"><div class="pp-muted">Min / Maks</div><b>{{ $n($p->stok_min) }} / {{ $n($p->stok_maks) }}</b></div>
          <div class="col-6"><div class="pp-muted">Dalam pesanan</div><b>{{ $n(max($p->dalam_pesanan, 0)) }}</b></div>
          <div class="col-6"><div class="pp-muted">Harga terakhir</div><b>{{ $p->harga_terakhir ? $rp($p->harga_terakhir) : '-' }}</b></div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
          @if($p->saran > 0 && $bolehPr)
            <a class="pp-btn pp-ghost" href="{{ route('procurement.pr.create', ['cabang_id' => $cabangId, 'jenis' => $kelompok, 'isi' => [$p->id => $p->saran]]) }}">+ Buat PR ({{ $n($p->saran) }})</a>
          @endif
          <a class="pp-btn pp-ghost" href="{{ route('procurement.stok.kartu', [$p->id, 'cabang_id' => $cabangId]) }}" aria-label="Kartu stok {{ $p->nama }}"><i class="bi bi-journal-text"></i> Kartu Stok</a>
          @if($atur)<button type="button" class="pp-btn pp-ghost js-batas" data-produk="{{ $p->id }}" data-nama="{{ $p->nama }}" data-min="{{ $p->stok_min }}" data-maks="{{ $p->stok_maks }}" aria-label="Atur batas stok {{ $p->nama }}"><i class="bi bi-sliders"></i> Batas Stok</button>@endif
        </div>
      </div>
    @empty
      <div class="pp-card pp-empty"><i class="bi bi-box-seam"></i>Tidak ada barang yang cocok.</div>
    @endforelse
  </div>

  {{ $daftar->links() }}

  @if($atur)
    <div class="modal fade" id="modalBatas" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('procurement.stok.batas') }}">@csrf
      <input type="hidden" name="produk_id" id="bProduk"><input type="hidden" name="cabang_id" value="{{ $cabangId }}">
      <div class="modal-header"><h5 class="modal-title" id="bNama">Batas Stok</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body row g-2">
        <div class="col-6"><label class="form-label" for="bMin">Stok minimum</label><input class="form-control" type="number" step="any" min="0" name="stok_minimum" id="bMin" required></div>
        <div class="col-6"><label class="form-label" for="bMaks">Stok maksimum</label><input class="form-control" type="number" step="any" min="0" name="stok_maksimum" id="bMaks" required></div>
        <div class="pp-muted">Saran reorder mengisi sampai stok maksimum dikurangi qty yang sedang dipesan.</div></div>
      <div class="modal-footer"><button class="pp-btn" type="submit">Simpan</button></div></form></div></div>
  @endif
@endsection

@push('scripts')
<script>
  document.querySelectorAll('.js-batas').forEach(function (b) {
    b.addEventListener('click', function () {
      document.getElementById('bProduk').value = b.dataset.produk; document.getElementById('bNama').textContent = b.dataset.nama;
      document.getElementById('bMin').value = b.dataset.min || 0; document.getElementById('bMaks').value = b.dataset.maks || 0;
      new bootstrap.Modal(document.getElementById('modalBatas')).show();
    });
  });
</script>
@endpush
