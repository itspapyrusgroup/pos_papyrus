<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <link rel="icon" href="{{ asset('assets/images/Papyrus Logo.png') }}" type="image/png">
  <link rel="manifest" href="{{ asset('manifest.json') }}">
  <meta name="theme-color" content="#0d6efd">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <title>@yield('title', 'Papyrus POS')</title>

  <script>
    (function () {
      try {
        var themeKey = 'papyrus_pos_theme';
        var allowed = ['light', 'dark', 'semi-dark', 'minimal-theme', 'shadow-theme', 'light-theme', 'dark-theme'];
        var saved = localStorage.getItem(themeKey);
        if (!saved || allowed.indexOf(saved) === -1) return;
        var normalized = saved === 'light-theme' ? 'light' : (saved === 'dark-theme' ? 'dark' : saved);
        document.documentElement.setAttribute('data-bs-theme', normalized);
      } catch (e) {}
    })();
  </script>

  <link href="{{ asset('assets/ltr/assets/plugins/perfect-scrollbar/css/perfect-scrollbar.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/metismenu/css/metisMenu.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/simplebar/css/simplebar.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/vectormap/jquery-jvectormap-2.0.2.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/select2/css/select2.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/plugins/select2/css/select2-bootstrap4.css') }}" rel="stylesheet">

  <link href="{{ asset('assets/ltr/assets/css/pace.min.css') }}" rel="stylesheet">
  <script src="{{ asset('assets/ltr/assets/js/pace.min.js') }}"></script>
  <link href="{{ asset('assets/ltr/assets/css/bootstrap.min.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/icons.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/main.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/select2-theme.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/dark-theme.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/semi-dark-theme.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/minimal-theme.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/ltr/assets/css/shadow-theme.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/vendor/fonts/noto-sans.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}" rel="stylesheet">

  <style>
    .menu-label {
      font-size: .72rem;
      font-weight: 700;
      letter-spacing: .08em;
      text-transform: uppercase;
      opacity: .75;
    }
    .top-right-menu {
      margin-left: auto;
      flex-direction: row !important;
      align-items: center;
    }
    .top-right-menu .profile-toggle {
      width: auto !important;
      height: auto !important;
      border: 0 !important;
      background: transparent !important;
      padding: 0 !important;
      display: block !important;
    }
    .top-right-menu .profile-toggle:hover,
    .top-right-menu .profile-toggle:focus {
      border: 0 !important;
      background: transparent !important;
      box-shadow: none !important;
    }
    /* ===== Offline Status Indicator ===== */
    #pos-conn-status {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 32px;
      height: 32px;
      border-radius: 50%;
      font-size: .75rem;
      cursor: default;
      transition: background .3s, color .3s;
      position: relative;
    }
    #pos-conn-status.online {
      background: rgba(25, 135, 84, 0.15);
      color: #198754;
    }
    #pos-conn-status.offline {
      background: rgba(220, 53, 69, 0.15);
      color: #dc3545;
      animation: pos-pulse 1.5s ease-in-out infinite;
    }
    @keyframes pos-pulse {
      0%, 100% { opacity: 1; }
      50%        { opacity: .45; }
    }
    #pos-offline-badge {
      position: absolute;
      top: -4px;
      right: -4px;
      min-width: 18px;
      height: 18px;
      padding: 0 4px;
      background: #dc3545;
      color: #fff;
      border-radius: 9px;
      font-size: .65rem;
      font-weight: 700;
      display: none;
      align-items: center;
      justify-content: center;
      line-height: 1;
      z-index: 10;
    }
    /* ===== Offline Toast ===== */
    .pos-toast-container {
      position: fixed;
      bottom: 1.25rem;
      right: 1.25rem;
      z-index: 9999;
    }
    .pos-toast { min-width: 300px; }
    .pos-toast-success { background: #198754; color: #fff; }
    .pos-toast-warning { background: #ffc107; color: #212529; }
    .pos-toast-danger  { background: #dc3545; color: #fff; }
    .pos-toast-info    { background: #0d6efd; color: #fff; }
    .pos-toast .btn-close { filter: invert(1) grayscale(1); }
    /* Offline banner */
    #pos-offline-banner {
      display: none;
      position: fixed;
      top: 0; left: 0; right: 0;
      z-index: 99999;
      background: #dc3545;
      color: #fff;
      text-align: center;
      padding: 6px 12px;
      font-size: .85rem;
      font-weight: 600;
      letter-spacing: .02em;
    }
  </style>

  @stack('styles')
</head>
<body>
  @include('layouts.header')
  @include('layouts.sidebar')

  <main class="page-content">
    @yield('content')
  </main>

  <div class="overlay btn-toggle-menu"></div>

  <script src="{{ asset('assets/ltr/assets/js/jquery.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/metismenu/js/metisMenu.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/simplebar/js/simplebar.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/vectormap/jquery-jvectormap-2.0.2.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/vectormap/jquery-jvectormap-world-mill-en.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/chartjs/chart.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/apex/apexcharts.min.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/plugins/select2/js/select2.min.js') }}"></script>
  <script src="{{ asset('assets/js/form-select2.js') }}"></script>
  <script src="{{ asset('assets/ltr/assets/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('assets/vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>

  {{-- Offline PWA Scripts --}}
  <script src="{{ asset('assets/js/offline-queue.js') }}"></script>
  <script src="{{ asset('assets/js/offline-sync.js') }}"></script>

  @stack('scripts')

  <script>
    (function () {
      if (typeof jQuery !== 'undefined') {
        $('#menu').metisMenu();
      }

      document.addEventListener('click', function (event) {
        var toggle = event.target.closest('.btn-toggle-menu, .sidebar-close');
        if (!toggle) return;
        event.preventDefault();
        document.body.classList.toggle('toggled');
      });

      document.addEventListener('click', function (event) {
        var darkToggle = event.target.closest('.dark-mode');
        if (!darkToggle) return;
        event.preventDefault();
        event.stopPropagation();
        var html = document.documentElement;
        var nextTheme = html.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        html.setAttribute('data-bs-theme', nextTheme);
        localStorage.setItem('papyrus_pos_theme', nextTheme);
      }, true);

      document.querySelectorAll('form[onsubmit]').forEach(function (form) {
        const onsubmit = form.getAttribute('onsubmit') || '';
        const match = onsubmit.match(/return\s+confirm\((['"])(.*?)\1\)/i);
        if (!match) return;
        form.dataset.swalMessage = match[2] || 'Yakin melanjutkan proses ini?';
        form.removeAttribute('onsubmit');
      });

      const flash = {
        success: @json(session('success')),
        error: @json(session('error')),
        warning: @json(session('warning')),
      };

      if (typeof Swal !== 'undefined') {
        if (flash.success) Swal.fire({ icon: 'success', title: 'Berhasil', text: flash.success, confirmButtonText: 'OK' });
        else if (flash.error) Swal.fire({ icon: 'error', title: 'Gagal', text: flash.error, confirmButtonText: 'OK' });
        else if (flash.warning) Swal.fire({ icon: 'warning', title: 'Perhatian', text: flash.warning, confirmButtonText: 'OK' });
      }

      document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form || form.tagName !== 'FORM') return;
        if (form.dataset.swalConfirmed === '1') return;
        const message = form.dataset.swalMessage;
        if (!message) return;

        event.preventDefault();
        const isDelete = (form.querySelector('input[name="_method"][value="DELETE"]') !== null) || /hapus/i.test(message);
        const proceed = function () {
          form.dataset.swalConfirmed = '1';
          form.submit();
        };

        if (typeof Swal === 'undefined') {
          proceed();
          return;
        }

        Swal.fire({
          title: isDelete ? 'Konfirmasi Hapus' : 'Konfirmasi',
          text: message,
          icon: isDelete ? 'warning' : 'question',
          showCancelButton: true,
          confirmButtonText: isDelete ? 'Ya, lanjutkan' : 'Ya',
          cancelButtonText: 'Batal',
          reverseButtons: true,
        }).then(function (result) {
          if (result.isConfirmed) proceed();
        });
      }, true);

      // Keyboard Navigation: Enter moves to next field, Arrow Down/Up for dropdowns
      function getFocusableElements(container) {
        const root = container || document;
        const selector = [
          'input:not([type="hidden"]):not([type="button"]):not([type="submit"]):not([type="reset"]):not([disabled]):not([readonly])',
          'select:not([disabled])',
          'textarea:not([disabled]):not([readonly])'
        ].join(', ');

        const all = Array.from(root.querySelectorAll(selector));
        return all.filter(function (el) {
          if (el.tagName === 'SELECT' && el.classList.contains('select2-hidden-accessible')) {
            const s2 = el.nextElementSibling;
            return s2 && s2.classList.contains('select2-container') && s2.offsetParent !== null;
          }
          return el.offsetParent !== null && !el.closest('.d-none') && window.getComputedStyle(el).display !== 'none';
        });
      }

      function focusField(el) {
        if (!el) return;
        if (el.tagName === 'SELECT' && el.classList.contains('select2-hidden-accessible')) {
          const $s2 = $(el).next('.select2-container').find('.select2-selection');
          if ($s2.length) {
            $s2.trigger('focus');
            return;
          }
        }
        el.focus();
        if (el.select && typeof el.select === 'function' && !['date', 'time', 'checkbox', 'radio'].includes(el.type)) {
          el.select();
        }
      }

      function moveToNextField(currentEl) {
        const container = currentEl.closest('.modal-content') || currentEl.closest('form') || currentEl.closest('.card-body') || document.body;
        const focusables = getFocusableElements(container);
        const index = focusables.indexOf(currentEl);
        if (index !== -1 && index < focusables.length - 1) {
          focusField(focusables[index + 1]);
        }
      }

      // Enter key to move to next field
      document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.keyCode !== 13) return;

        const target = e.target;
        if (!target) return;

        // Skip buttons and submit inputs
        if (target.tagName === 'BUTTON' || (target.tagName === 'INPUT' && ['submit', 'button', 'reset'].includes(target.type))) {
          return;
        }

        // Allow normal newline in textarea
        if (target.tagName === 'TEXTAREA') {
          return;
        }

        // Let SweetAlert2 handle Enter if active
        if (document.querySelector('.swal2-shown')) {
          return;
        }

        // If Select2 dropdown popup is currently open, Select2 handles Enter to pick option
        if (document.querySelector('.select2-container--open')) {
          return;
        }

        // Specific fields that handle their own Enter key (search & payment modal)
        if (['product-search', 'product_search', 'payment-modal-amount'].includes(target.id)) {
          return;
        }

        // If focus is on a closed Select2 selection box
        if (target.classList.contains('select2-selection')) {
          const s2Container = target.closest('.select2-container');
          const select = s2Container ? s2Container.previousElementSibling : null;
          if (select && select.tagName === 'SELECT') {
            e.preventDefault();
            moveToNextField(select);
            return;
          }
        }

        // Normal inputs or native selects
        if (target.tagName === 'INPUT' || target.tagName === 'SELECT') {
          e.preventDefault();
          moveToNextField(target);
        }
      });

      // Arrow Down / Up on native select and Select2 selection
      document.addEventListener('keydown', function (e) {
        const target = e.target;
        if (!target) return;

        // Native select: change option on ArrowDown/ArrowUp
        if (target.tagName === 'SELECT' && !target.classList.contains('select2-hidden-accessible')) {
          if (e.key === 'ArrowDown' || e.keyCode === 40) {
            if (target.selectedIndex < target.options.length - 1) {
              target.selectedIndex++;
              target.dispatchEvent(new Event('change', { bubbles: true }));
            }
            e.preventDefault();
          } else if (e.key === 'ArrowUp' || e.keyCode === 38) {
            if (target.selectedIndex > 0) {
              target.selectedIndex--;
              target.dispatchEvent(new Event('change', { bubbles: true }));
            }
            e.preventDefault();
          }
          return;
        }

        // Select2 container: open dropdown on ArrowDown, Space, or typing
        if (target.classList.contains('select2-selection')) {
          const isPrintable = e.key && e.key.length === 1 && !e.altKey && !e.ctrlKey && !e.metaKey;
          if (e.key === 'ArrowDown' || e.keyCode === 40 || e.key === ' ' || isPrintable) {
            const s2Container = target.closest('.select2-container');
            const select = s2Container ? s2Container.previousElementSibling : null;
            if (select && $(select).data('select2')) {
              if (!$(select).data('select2').isOpen()) {
                e.preventDefault();
                $(select).select2('open');
                if (isPrintable) {
                  setTimeout(function () {
                    const searchInput = document.querySelector('.select2-container--open .select2-search__field');
                    if (searchInput) {
                      searchInput.value = e.key;
                      searchInput.dispatchEvent(new Event('input', { bubbles: true }));
                      searchInput.focus();
                    }
                  }, 40);
                }
              }
            }
          }
        }
      });

      // Auto-advance to next field when an option in Select2 is selected
      if (typeof jQuery !== 'undefined') {
        $(document).on('select2:select', function (e) {
          const select = e.target;
          if (select && select.tagName === 'SELECT') {
            setTimeout(function () {
              moveToNextField(select);
            }, 60);
          }
        });

        // Auto-focus search field when any Select2 dropdown opens so user can immediately type
        $(document).on('select2:open', function () {
          window.setTimeout(function () {
            const searchField = document.querySelector('.select2-container--open .select2-search__field');
            if (searchField) {
              searchField.focus();
            }
          }, 30);
        });
      }
    })();
  </script>

  {{-- Offline Banner --}}
  <div id="pos-offline-banner">
    <i class="bi bi-wifi-off me-1"></i>
    Anda sedang OFFLINE — Transaksi akan disimpan lokal dan dikirim otomatis saat internet kembali.
  </div>

  {{-- Offline Toast Container --}}
  <div class="pos-toast-container">
    <div id="pos-offline-toast" class="toast align-items-center border-0 pos-toast pos-toast-info" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body fw-semibold"></div>
        <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
      </div>
    </div>
  </div>

  {{-- Register Service Worker --}}
  <script>
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register('{{ asset('sw.js') }}', { scope: '{{ url('/') }}' })
          .then(function (reg) {
            console.log('[PWA] Service Worker terdaftar. Scope:', reg.scope);
          })
          .catch(function (err) {
            console.warn('[PWA] Service Worker gagal didaftarkan:', err);
          });
      });
    }

    // Offline banner logic
    (function () {
      var banner = document.getElementById('pos-offline-banner');
      function updateBanner() {
        if (banner) banner.style.display = navigator.onLine ? 'none' : 'block';
      }
      updateBanner();
      window.addEventListener('online',  updateBanner);
      window.addEventListener('offline', updateBanner);
    })();
  </script>
</body>
</html>
