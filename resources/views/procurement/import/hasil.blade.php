@extends('procurement.layouts.app')
@section('title', 'Hasil Import')
@php $badge = ['error' => 'pp-status-gagal', 'duplikat' => 'pp-status-sebagian', 'dilewati' => 'pp-status-menunggu']; @endphp
@section('content')
  <div class="pp-card">
    <h2>Hasil Import — {{ \App\Services\Procurement\Import\ImportService::JENIS[$hasil['jenis']] }} <small class="pp-muted">{{ $hasil['nama'] }}</small></h2>
    <div class="pp-grid pp-3">
      <div class="pp-kpi"><div><div class="judul">Berhasil diimpor</div><div class="nilai" style="color:#059669">{{ $hasil['dibuat'] }}</div></div></div>
      <div class="pp-kpi"><div><div class="judul">Dilewati / bermasalah</div><div class="nilai" style="color:#b45309">{{ $hasil['dilewati'] }}</div></div></div>
      <div class="pp-kpi"><div><div class="judul">Supplier baru dibuat</div><div class="nilai">{{ $hasil['pemasok_baru'] }}</div></div></div>
      @if($hasil['jenis'] === 'riwayat')
        <div class="pp-kpi"><div><div class="judul">Barang baru dibuat</div><div class="nilai">{{ $hasil['barang_baru'] ?? 0 }}</div></div></div>
        <div class="pp-kpi"><div><div class="judul">Masuk riwayat harga</div><div class="nilai">{{ $hasil['riwayat'] ?? $hasil['dibuat'] }}</div></div></div>
      @endif
    </div>
  </div>
  <div class="pp-card p-0 table-responsive">
    <div class="p-3"><h2 class="mb-0">Laporan Baris Dilewati (duplikat, error, tidak dicentang)</h2></div>
    <table class="table align-middle mb-0 pp-table-stack"><thead><tr><th>Baris</th><th>Status</th><th>Data</th><th>Alasan</th></tr></thead><tbody>
      @forelse($hasil['masalah'] as $m)
        <tr><td data-label="Baris">{{ $m['baris'] }}</td><td data-label="Status"><span class="pp-status {{ $badge[$m['status']] ?? '' }}">{{ ucfirst($m['status']) }}</span></td><td data-label="Data">{{ $m['ringkas'] }}</td><td data-label="Alasan" class="small">{{ implode(' ', $m['pesan']) }}</td></tr>
      @empty
        <tr><td colspan="4"><div class="pp-empty"><i class="bi bi-check2-circle"></i>Semua baris berhasil diimpor.</div></td></tr>
      @endforelse
    </tbody></table>
  </div>
  <a class="pp-btn pp-ghost mb-5" href="{{ route('procurement.import.index') }}">Import lagi</a>
@endsection
