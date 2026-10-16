<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Papyrus POS – Offline</title>
  <link rel="manifest" href="{{ asset('manifest.json') }}">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      display: flex; align-items: center; justify-content: center;
      min-height: 100vh;
      background: linear-gradient(135deg, #0d6efd15, #6610f215);
    }
    .card {
      background: #fff;
      border-radius: 16px;
      padding: 48px 40px;
      max-width: 480px;
      width: 90%;
      box-shadow: 0 8px 40px rgba(0,0,0,.12);
      text-align: center;
    }
    .icon-wrap {
      width: 88px; height: 88px; border-radius: 50%;
      background: linear-gradient(135deg, #dc354520, #dc354540);
      display: inline-flex; align-items: center; justify-content: center;
      margin-bottom: 24px;
    }
    .icon-wrap svg { width: 44px; height: 44px; fill: #dc3545; }
    h1 { font-size: 1.6rem; font-weight: 700; color: #1e293b; margin-bottom: 12px; }
    p  { color: #64748b; line-height: 1.6; margin-bottom: 20px; }
    .badge-offline {
      display: inline-flex; align-items: center; gap: 6px;
      background: #dc354515; color: #dc3545;
      padding: 6px 14px; border-radius: 20px;
      font-size: .8rem; font-weight: 600; margin-bottom: 28px;
    }
    .pulse { width: 8px; height: 8px; border-radius: 50%; background: #dc3545;
             animation: pulse 1.4s ease-in-out infinite; }
    @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.3} }
    .btn-retry {
      display: inline-block; padding: 10px 28px;
      background: linear-gradient(135deg, #0d6efd, #0b5ed7);
      color: #fff; border-radius: 8px; font-weight: 600;
      font-size: .95rem; text-decoration: none; border: none; cursor: pointer;
      transition: opacity .2s;
    }
    .btn-retry:hover { opacity: .85; }
    .tip {
      margin-top: 28px; padding: 14px; background: #f8fafc;
      border-radius: 10px; border-left: 3px solid #0d6efd;
      text-align: left;
    }
    .tip p { margin: 0; font-size: .82rem; color: #475569; }
    .tip strong { color: #1e293b; }
    footer { margin-top: 32px; font-size: .75rem; color: #94a3b8; }
  </style>
</head>
<body>
  <div class="card">
    <div class="icon-wrap">
      <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
        <path d="M1 1l22 22M16.72 11.06A10.94 10.94 0 0 1 19 12.55M5 12.55a10.94 10.94 0 0 1 5.17-2.39M10.71 5.05A16 16 0 0 1 22.56 9M1.42 9a15.91 15.91 0 0 1 4.7-2.88M8.53 16.11a6 6 0 0 1 6.95 0M12 20h.01"/>
      </svg>
    </div>

    <div class="badge-offline">
      <span class="pulse"></span>
      Tidak Ada Koneksi Internet
    </div>

    <h1>Papyrus POS Offline</h1>
    <p>
      Halaman ini belum tersimpan di cache browser. Buka halaman POS saat internet aktif terlebih dahulu,
      browser akan menyimpan cache-nya sehingga bisa dibuka saat offline.
    </p>

    <button class="btn-retry" onclick="location.reload()">
      Coba Lagi
    </button>

    <div class="tip">
      <p>
        <strong>💡 Tips:</strong> Setelah membuka halaman POS saat online,
        browser akan menyimpannya secara otomatis. Lain kali internet mati,
        halaman tetap bisa dibuka dari cache.
      </p>
    </div>

    <footer>Papyrus POS &bull; Offline Mode</footer>
  </div>

  <script>
    // Auto reload saat internet kembali
    window.addEventListener('online', function () {
      setTimeout(function () { location.reload(); }, 1000);
    });
  </script>
</body>
</html>
