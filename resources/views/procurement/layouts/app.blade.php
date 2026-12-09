@php
  $user = auth()->user();
  $jumlahApproval = $user->hasPermission('procurement.approval.approve') ? app(\App\Services\Procurement\ApprovalService::class)->inbox($user)->count() : 0;
  $jumlahNotif = $user->unreadNotifications()->count();
  $aktif = fn (string $pola) => request()->routeIs($pola) ? 'active' : '';
  $bolehPengaturan = $user->hasPermission('procurement.pengaturan.manage');
@endphp
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#c8102e">
  <title>@yield('title', 'Purchasing') — Papyrus</title>
  <link rel="icon" href="{{ asset('assets/images/Papyrus Logo.png') }}" type="image/png">
  <link href="{{ asset('assets/ltr/assets/css/bootstrap.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/select2/css/select2.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/vendor/fonts/noto-sans.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/procurement/procurement.css') }}" rel="stylesheet">
  @stack('styles')
</head>
<body class="pp-body">
  <header class="pp-topbar">
    <a class="pp-brand" href="{{ route('procurement.home') }}">Purchasing<small>Papyrus</small></a>
    <a class="pp-iconbtn" href="{{ route('procurement.notifikasi.index') }}" aria-label="Notifikasi">
      <i class="bi bi-bell"></i>
      @if($jumlahNotif > 0)<span class="pp-badge">{{ $jumlahNotif > 99 ? '99+' : $jumlahNotif }}</span>@endif
    </a>
    <a class="pp-iconbtn" href="{{ route('home') }}" aria-label="Kembali ke POS" title="Kembali ke POS"><i class="bi bi-box-arrow-left"></i></a>
  </header>

  <aside class="pp-sidebar">
    <a class="{{ $aktif('procurement.home') }}" href="{{ route('procurement.home') }}"><i class="bi bi-house"></i> Beranda</a>
    @if($user->hasPermission('procurement.pr.read'))
      <a class="{{ $aktif('procurement.pr.*') }}" href="{{ route('procurement.pr.index') }}"><i class="bi bi-file-earmark-text"></i> Purchase Request</a>
    @endif
    @if($user->hasPermission('procurement.po.read'))
      <a class="{{ $aktif('procurement.po.*') }}" href="{{ route('procurement.po.index') }}"><i class="bi bi-bag-check"></i> Purchase Order</a>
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

  <main class="pp-main">
    <div class="pp-inner">
      @if(session('success'))<div class="alert alert-success py-2">{{ session('success') }}</div>@endif
      @if(session('error'))<div class="alert alert-danger py-2">{{ session('error') }}</div>@endif
      @if($errors->any())
        <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
      @endif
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
    <a class="{{ $aktif('procurement.notifikasi.*') }}" href="{{ route('procurement.notifikasi.index') }}"><i class="bi bi-bell"></i>Notifikasi
      @if($jumlahNotif > 0)<span class="pp-badge">{{ $jumlahNotif }}</span>@endif</a>
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#ppLainnya"><i class="bi bi-three-dots"></i>Lainnya</button>
  </nav>

  <div class="offcanvas offcanvas-bottom" tabindex="-1" id="ppLainnya" style="height:auto">
    <div class="offcanvas-header"><h5 class="offcanvas-title">Menu Lainnya</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button></div>
    <div class="offcanvas-body d-grid gap-2 pb-4">
      @if($user->hasPermission('procurement.vendor.read'))<a class="pp-btn pp-ghost" href="{{ route('procurement.vendor.index') }}"><i class="bi bi-shop"></i> Database Vendor</a>@endif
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
      Swal.fire({ title: pesan, icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: '#c8102e' })
        .then(function (r) { if (r.isConfirmed) { f.dataset.sudahKonfirmasi = '1'; f.submit(); } });
    });
    // Cegah kirim ganda: tombol submit dinonaktifkan setelah diklik.
    document.addEventListener('submit', function (e) {
      if (e.defaultPrevented) { return; }
      e.target.querySelectorAll('button[type=submit]').forEach(function (b) { setTimeout(function () { b.disabled = true; }, 0); });
    });
  </script>
  @stack('scripts')
</body>
</html>
