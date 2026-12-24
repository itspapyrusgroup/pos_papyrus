@php
  $user = auth()->user();
  $jumlahApproval = $user->hasPermission('procurement.approval.approve') ? app(\App\Services\Procurement\ApprovalService::class)->inboxCount($user) : 0;
  $jumlahNotif = $user->unreadNotifications()->count();
  $cabangIdsLayout = $user->cabang()->pluck('cabang.id')->all();
  $bolehKonfirmasiTerima = $user->hasPermission('procurement.distribusi.confirm');
  $jumlahTerimaBarang = $bolehKonfirmasiTerima ? \App\Models\Distribusi::query()->where('status', \App\Models\Distribusi::DIKIRIM)
    ->where(function ($q) use ($user, $cabangIdsLayout) {
      $q->whereHas('permintaanBarang', fn ($p) => $p->where('dibuat_oleh', $user->id));
      if (!empty($cabangIdsLayout)) { $q->orWhereIn('cabang_tujuan_id', $cabangIdsLayout); }
    })->count() : 0;
  $aktif = fn (string $pola) => request()->routeIs($pola) ? 'active' : '';
  $bolehPengaturan = $user->hasPermission('procurement.pengaturan.manage');
  $namaBu = $user->cabang()->with('perusahaan:id,nama')->get()->pluck('perusahaan.nama')->filter()->unique()->first() ?? 'Papyrus';
  $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $periodeRequest = (string) request('periode', '');
  if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periodeRequest, $m)) {
    $periode = $bulan[(int) $m[2]] . ' ' . $m[1];
  } else {
    $periode = $bulan[(int) now()->format('n')] . ' ' . now()->format('Y');
  }
  $levelSaya = $user->hasPermission('procurement.approval.approve')
    ? \App\Models\AturanApproval::query()->where('status', true)->where(fn ($q) => $q->where('role_id', $user->role_id)->orWhere('user_id', $user->id))->orderBy('level')->get()
    : collect();
@endphp
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#059669">
  <title>@yield('title', 'Purchasing') — Papyrus</title>
  <link rel="icon" href="{{ asset('assets/images/Papyrus Logo.png') }}" type="image/png">
  <link href="{{ asset('assets/ltr/assets/css/bootstrap.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/select2/css/select2.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/vendor/fonts/noto-sans.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/procurement/procurement.css') }}?v=5" rel="stylesheet">
  @stack('styles')
</head>
<body class="pp-body">
  <a class="pp-skip-link" href="#ppMain">Lewati ke konten</a>
  <header class="pp-topbar">
    <button type="button" class="pp-iconbtn d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#ppLainnya" aria-label="Menu"><i class="bi bi-list"></i></button>
    <a class="pp-brand" href="{{ route('procurement.home') }}"><b>@yield('title', 'Purchasing')</b><small>{{ $namaBu }} • Periode {{ $periode }}</small></a>
    <span class="pp-rolechip">{{ $user->role?->nama ?? 'Pengguna' }}</span>
    <a class="pp-iconbtn" href="{{ route('procurement.notifikasi.index') }}" aria-label="Notifikasi">
      <i class="bi bi-bell"></i>
      @if($jumlahNotif > 0)<span class="pp-badge">{{ $jumlahNotif > 99 ? '99+' : $jumlahNotif }}</span>@endif
    </a>
    @if($user->bolehMengajukanPr())
      <a class="pp-btn" href="{{ route('procurement.pr.create') }}"><i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline"> Buat PR Baru</span></a>
    @endif
    <a class="pp-iconbtn d-none d-lg-inline-flex" href="{{ route('home') }}" aria-label="Kembali ke POS" title="Kembali ke POS"><i class="bi bi-box-arrow-left"></i></a>
  </header>
  <div class="pp-banner">
    <div><span class="pp-tag">Aktif sebagai: {{ $user->role?->nama ?? 'Pengguna' }}</span>
      @if($user->isSuperAdmin())Akses penuh (Super Admin)
      @elseif($levelSaya->isNotEmpty())Approver Level {{ $levelSaya->pluck('level')->unique()->implode(', ') }}
      @elseif($user->hasPermission('procurement.approval.approve'))Approver
      @else Pemohon / pengguna modul Purchasing @endif</div>
    <div>Persetujuan PR berjenjang sesuai nominal: Level 1 → Level 2 → Level 3.</div>
  </div>

  <aside class="pp-sidebar">
    <a class="{{ $aktif('procurement.home') }}" href="{{ route('procurement.home') }}"><i class="bi bi-house"></i> Beranda</a>
    @if($user->hasPermission('procurement.pr.read'))
      <a class="{{ request()->routeIs('procurement.pr.*') && !request()->routeIs('procurement.pr.tracking') ? 'active' : '' }}" href="{{ route('procurement.pr.index') }}"><i class="bi bi-file-earmark-text"></i> Purchase Request</a>
      <a class="{{ $aktif('procurement.pr.tracking') }}" href="{{ route('procurement.pr.tracking') }}"><i class="bi bi-signpost-split"></i> Tracking PR</a>
    @endif
    @if($user->hasPermission('procurement.po.read'))
      <a class="{{ $aktif('procurement.po.*') }}" href="{{ route('procurement.po.index') }}"><i class="bi bi-bag-check"></i> Purchase Order</a>
    @endif
    @if($user->hasPermission('procurement.gr.read'))
      <a class="{{ $aktif('procurement.gr.*') }}" href="{{ route('procurement.gr.index') }}"><i class="bi bi-box-seam"></i> Penerimaan Barang</a>
    @endif
    @if($bolehKonfirmasiTerima)
      <a class="{{ $aktif('procurement.distribusi.terima') }}" href="{{ route('procurement.distribusi.terima') }}" style="{{ $aktif('procurement.distribusi.terima') || $jumlahTerimaBarang > 0 ? 'color:#0891b2;font-weight:600' : '' }}">
        <i class="bi bi-box-arrow-in-down"></i> Terima Barang
        @if($jumlahTerimaBarang > 0)<span class="pp-badge">{{ $jumlahTerimaBarang }}</span>@endif
      </a>
    @endif
    @if($user->hasPermission('procurement.distribusi.read'))
      <a class="{{ $aktif('procurement.distribusi.index') }}" href="{{ route('procurement.distribusi.index') }}"><i class="bi bi-truck"></i> Distribusi</a>
    @endif
    @if($user->hasPermission('procurement.tagihan.read'))
      <a class="{{ $aktif('procurement.tagihan.*') }}" href="{{ route('procurement.tagihan.index') }}"><i class="bi bi-receipt"></i> Tagihan & Hutang</a>
    @endif
    @if($user->hasPermission('procurement.retur.read'))
      <a class="{{ $aktif('procurement.retur.*') }}" href="{{ route('procurement.retur.index') }}"><i class="bi bi-arrow-return-left"></i> Retur Pembelian</a>
    @endif
    @if($user->hasPermission('procurement.stok.read'))
      <a class="{{ $aktif('procurement.stok.index') }} {{ $aktif('procurement.stok.kartu') }}" href="{{ route('procurement.stok.index') }}"><i class="bi bi-boxes"></i> Stok Bahan</a>
      <a class="{{ $aktif('procurement.stok.supplies') }}" href="{{ route('procurement.stok.supplies') }}"><i class="bi bi-basket"></i> Stok Supplies</a>
    @endif
    @if($user->hasPermission('procurement.budget.read'))
      <a class="{{ $aktif('procurement.budget.*') }}" href="{{ route('procurement.budget.index') }}"><i class="bi bi-wallet2"></i> Budget</a>
    @endif
    @if($user->hasPermission('procurement.laporan.read'))
      <a class="{{ $aktif('procurement.laporan.*') }}" href="{{ route('procurement.laporan.index') }}"><i class="bi bi-file-earmark-bar-graph"></i> Laporan</a>
    @endif
    @if($user->hasPermission('procurement.import.manage'))
      <a class="{{ $aktif('procurement.import.*') }}" href="{{ route('procurement.import.index') }}"><i class="bi bi-upload"></i> Import Data</a>
    @endif
    @if($user->hasPermission('procurement.vendor.read'))
      <a class="{{ $aktif('procurement.vendor.*') }}" href="{{ route('procurement.vendor.index') }}"><i class="bi bi-shop"></i> Database Vendor</a>
    @endif
    @if($user->hasPermission('procurement.approval.read'))
      <a class="{{ $aktif('procurement.approval.*') }}" href="{{ route('procurement.approval.index') }}"><i class="bi bi-check2-square"></i> Approval
        @if($jumlahApproval > 0)<span class="pp-badge">{{ $jumlahApproval }}</span>@endif</a>
    @endif
    <a class="{{ $aktif('procurement.notifikasi.*') }}" href="{{ route('procurement.notifikasi.index') }}"><i class="bi bi-bell"></i> Notifikasi
      @if($jumlahNotif > 0)<span class="pp-badge">{{ $jumlahNotif }}</span>@endif</a>
    @if($bolehPengaturan)
      <a class="{{ $aktif('procurement.pengaturan.*') }}" href="{{ route('procurement.pengaturan.index') }}"><i class="bi bi-gear"></i> Pengaturan</a>
    @endif
    <hr>
    <a href="{{ route('home') }}"><i class="bi bi-box-arrow-left"></i> Kembali ke POS</a>
  </aside>

  <main class="pp-main" id="ppMain">
    <div class="pp-inner">
      <div id="pp-alerts" aria-live="polite">
        @if(session('success'))<div class="alert alert-success py-2" role="status">{{ session('success') }}</div>@endif
        @if(session('error'))<div class="alert alert-danger py-2" role="alert">{{ session('error') }}</div>@endif
        @if(session('warning'))<div class="alert alert-warning py-2" role="alert"><i class="bi bi-exclamation-triangle"></i> {{ session('warning') }}</div>@endif
        @if($errors->any())
          <div class="alert alert-danger py-2" role="alert" tabindex="-1"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif
      </div>
      @yield('content')
    </div>
  </main>

  <nav class="pp-bottomnav" aria-label="Navigasi utama">
    <a class="{{ $aktif('procurement.home') }}" href="{{ route('procurement.home') }}"><i class="bi bi-house"></i>Beranda</a>
    @if($user->hasPermission('procurement.pr.read'))
      <a class="{{ $aktif('procurement.pr.*') }}" href="{{ route('procurement.pr.index') }}"><i class="bi bi-file-earmark-text"></i>PR</a>
    @endif
    @if($user->hasPermission('procurement.approval.read'))
      <a class="{{ $aktif('procurement.approval.*') }}" href="{{ route('procurement.approval.index') }}"><i class="bi bi-check2-square"></i>Approval
        @if($jumlahApproval > 0)<span class="pp-badge">{{ $jumlahApproval }}</span>@endif</a>
    @endif
    @if($user->hasPermission('procurement.po.read'))
      <a class="{{ $aktif('procurement.po.*') }}" href="{{ route('procurement.po.index') }}"><i class="bi bi-bag-check"></i>PO</a>
    @endif
    @if($user->hasPermission('procurement.gr.read'))
      <a class="{{ $aktif('procurement.gr.*') }}" href="{{ route('procurement.gr.index') }}"><i class="bi bi-box-seam"></i>GR</a>
    @endif
    @if($bolehKonfirmasiTerima)
      <a class="{{ $aktif('procurement.distribusi.terima') }}" href="{{ route('procurement.distribusi.terima') }}" style="{{ $aktif('procurement.distribusi.terima') ? '' : ($jumlahTerimaBarang > 0 ? 'color:#0891b2' : '') }}">
        <i class="bi bi-box-arrow-in-down"></i>Terima
        @if($jumlahTerimaBarang > 0)<span class="pp-badge">{{ $jumlahTerimaBarang }}</span>@endif
      </a>
    @endif
    <a class="{{ $aktif('procurement.notifikasi.*') }}" href="{{ route('procurement.notifikasi.index') }}"><i class="bi bi-bell"></i>Notifikasi
      @if($jumlahNotif > 0)<span class="pp-badge">{{ $jumlahNotif }}</span>@endif</a>
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#ppLainnya"><i class="bi bi-three-dots"></i>Lainnya</button>
  </nav>

  <div class="offcanvas offcanvas-bottom" tabindex="-1" id="ppLainnya" style="height:auto">
    <div class="offcanvas-header"><h5 class="offcanvas-title">Menu Lainnya</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button></div>
    <div class="offcanvas-body d-grid gap-2 pb-4">
      @if($bolehKonfirmasiTerima)
        <a class="pp-btn pp-ghost" href="{{ route('procurement.distribusi.terima') }}"><i class="bi bi-box-arrow-in-down"></i> Terima Barang @if($jumlahTerimaBarang > 0)<span class="pp-badge" style="position:static;margin-left:auto">{{ $jumlahTerimaBarang }}</span>@endif</a>
      @endif
      @if($user->hasPermission('procurement.distribusi.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.distribusi.index') }}"><i class="bi bi-truck"></i> Distribusi</a>@endif
      @if($user->hasPermission('procurement.tagihan.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.tagihan.index') }}"><i class="bi bi-receipt"></i> Tagihan &amp; Hutang</a>@endif
      @if($user->hasPermission('procurement.retur.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.retur.index') }}"><i class="bi bi-arrow-return-left"></i> Retur Pembelian</a>@endif
      @if($user->hasPermission('procurement.stok.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.stok.index') }}"><i class="bi bi-boxes"></i> Stok Bahan</a><a class="pp-btn pp-ghost" href="{{ route('procurement.stok.supplies') }}"><i class="bi bi-basket"></i> Stok Supplies</a>@endif
      @if($user->hasPermission('procurement.budget.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.budget.index') }}"><i class="bi bi-wallet2"></i> Budget</a>@endif
      @if($user->hasPermission('procurement.vendor.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.vendor.index') }}"><i class="bi bi-shop"></i> Database Vendor</a>@endif
      @if($user->hasPermission('procurement.laporan.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.laporan.index') }}"><i class="bi bi-file-earmark-bar-graph"></i> Laporan</a>@endif
      @if($user->hasPermission('procurement.import.manage'))<a class="pp-btn pp-ghost" href="{{ route('procurement.import.index') }}"><i class="bi bi-upload"></i> Import Data</a>@endif
      @if($bolehPengaturan)<a class="pp-btn pp-ghost" href="{{ route('procurement.pengaturan.index') }}"><i class="bi bi-gear"></i> Pengaturan</a>@endif
      <a class="pp-btn pp-ghost" href="{{ route('home') }}"><i class="bi bi-box-arrow-left"></i> Kembali ke POS</a>
    </div>
  </div>

  <script src="{{ asset('assets/ltr/assets/js/jquery.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/select2/js/select2.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
  <script>
    // Konfirmasi aksi penting tanpa alert() bawaan browser: <form data-konfirmasi="Pesan">
    document.addEventListener('submit', function (e) {
      var f = e.target, pesan = f.getAttribute('data-konfirmasi');
      if (!pesan || f.dataset.sudahKonfirmasi) { return; }
      e.preventDefault();
      Swal.fire({ title: pesan, icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: '#059669' })
        .then(function (r) { if (r.isConfirmed) { f.dataset.sudahKonfirmasi = '1'; f.submit(); } });
    });
    // Cegah kirim ganda: tombol submit dinonaktifkan setelah diklik.
    document.addEventListener('submit', function (e) {
      if (e.defaultPrevented) { return; }
      e.target.querySelectorAll('button[type=submit]').forEach(function (b) { setTimeout(function () { b.disabled = true; }, 0); });
    });
    // Timestamp relatif: ubah elemen <time data-ts="..."> menjadi "3 jam lalu"
    (function () {
      function relatif(ts) {
        var detik = Math.floor((Date.now() - new Date(ts)) / 1000);
        if (detik < 60)   return 'baru saja';
        if (detik < 3600) return Math.floor(detik / 60) + ' menit lalu';
        if (detik < 86400) return Math.floor(detik / 3600) + ' jam lalu';
        if (detik < 172800) return 'kemarin';
        return Math.floor(detik / 86400) + ' hari lalu';
      }
      document.querySelectorAll('time[data-ts]').forEach(function (el) {
        el.title = el.textContent.trim();
        el.textContent = relatif(el.dataset.ts);
      });
    })();
    // Tandai halaman aktif untuk pembaca layar
    document.querySelectorAll('.pp-sidebar a.active, .pp-bottomnav a.active').forEach(function (a) {
      a.setAttribute('aria-current', 'page');
    });
    // Pastikan pesan error validasi terlihat dan mendapat fokus
    (function () {
      var err = document.querySelector('#pp-alerts .alert-danger');
      if (!err) { return; }
      requestAnimationFrame(function () {
        var y = err.getBoundingClientRect().top + window.pageYOffset - 86;
        window.scrollTo({ top: Math.max(y, 0), behavior: 'smooth' });
        err.focus({ preventScroll: true });
      });
    })();
  </script>
  @stack('scripts')
</body>
</html>
