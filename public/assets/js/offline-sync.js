/**
 * POS Offline Sync Manager
 * Mendeteksi koneksi online/offline dan mensinkronkan antrian transaksi ke server.
 * Bergantung pada: offline-queue.js (PosOfflineQueue)
 * Versi: 1.0.0
 */
(function (window, $) {
    'use strict';

    var _syncInProgress = false;
    var _badge          = null;
    var _statusDot      = null;
    var _toast          = null;
    var CSRF_TOKEN      = document.querySelector('meta[name="csrf-token"]')
                          ? document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                          : '';

    /* ---------------------------------------------------------------
       UI Helpers
    --------------------------------------------------------------- */
    function updateBadge(count) {
        if (!_badge) return;
        if (count > 0) {
            _badge.textContent = count;
            _badge.style.display = 'inline-flex';
        } else {
            _badge.style.display = 'none';
        }
    }

    function setStatusDot(online) {
        if (!_statusDot) return;
        var icon = _statusDot.querySelector('i');
        if (online) {
            _statusDot.classList.remove('offline');
            _statusDot.classList.add('online');
            _statusDot.title = 'Koneksi: Online';
            if (icon) { icon.className = 'bi bi-wifi'; }
        } else {
            _statusDot.classList.remove('online');
            _statusDot.classList.add('offline');
            _statusDot.title = 'Koneksi: Offline – transaksi akan disimpan lokal';
            if (icon) { icon.className = 'bi bi-wifi-off'; }
        }
    }

    function showToast(message, type) {
        if (!_toast) return;
        var el = document.getElementById('pos-offline-toast');
        if (!el) return;
        el.querySelector('.toast-body').innerHTML = message;
        el.className = 'toast align-items-center border-0 pos-toast pos-toast-' + (type || 'info');
        var bsToast = bootstrap && bootstrap.Toast ? new bootstrap.Toast(el, { delay: 4000 }) : null;
        if (bsToast) bsToast.show();
    }

    function refreshBadge() {
        if (!window.PosOfflineQueue) return;
        PosOfflineQueue.countPending().then(function (count) {
            updateBadge(count);
        });
    }

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : CSRF_TOKEN;
    }

    /* ---------------------------------------------------------------
       Sync Logic
    --------------------------------------------------------------- */
    function syncOne(item) {
        return new Promise(function (resolve) {
            var ajaxData = item.data;
            var isJson = item.contentType && item.contentType.indexOf('json') !== -1;
            if (isJson && typeof ajaxData === 'object') {
                try { ajaxData = JSON.stringify(ajaxData); } catch (e) {}
            } else if (!isJson && typeof ajaxData === 'string') {
                try { ajaxData = JSON.parse(ajaxData); } catch (e) {}
            }

            var ajaxOpts = {
                url    : item.url,
                method : item.method || 'POST',
                data   : ajaxData,
                headers: { 'X-CSRF-TOKEN': getCsrfToken() },
                timeout: 20000
            };

            if (item.contentType) {
                ajaxOpts.contentType = item.contentType;
            }

            $.ajax(ajaxOpts).done(function (res) {
                PosOfflineQueue.updateItem(item.id, {
                    status   : 'done',
                    synced_at: Date.now(),
                    error    : null
                }).then(function () { resolve({ ok: true, item: item, res: res }); });
            }).fail(function (xhr) {
                var newRetries = (item.retries || 0) + 1;
                var newStatus  = newRetries >= 5 ? 'failed' : 'pending';
                var errMsg     = xhr.responseJSON && xhr.responseJSON.message
                                 ? xhr.responseJSON.message
                                 : ('HTTP ' + (xhr.status || 'ERR'));

                PosOfflineQueue.updateItem(item.id, {
                    status : newStatus,
                    retries: newRetries,
                    error  : errMsg
                }).then(function () { resolve({ ok: false, item: item, error: errMsg }); });
            });
        });
    }

    function syncAll() {
        if (_syncInProgress || !navigator.onLine || !window.PosOfflineQueue) return Promise.resolve();
        _syncInProgress = true;

        return PosOfflineQueue.getAll().then(function (items) {
            if (!items || items.length === 0) {
                _syncInProgress = false;
                return;
            }

            showToast('<i class="bi bi-arrow-repeat me-1"></i> Menyinkronkan ' + items.length + ' transaksi...', 'info');

            var chain = Promise.resolve();
            var successCount = 0;
            var failCount    = 0;

            items.forEach(function (item) {
                chain = chain.then(function () {
                    return syncOne(item).then(function (result) {
                        if (result.ok) { successCount++; } else { failCount++; }
                        refreshBadge();
                    });
                });
            });

            return chain.then(function () {
                _syncInProgress = false;
                if (successCount > 0 && failCount === 0) {
                    showToast('<i class="bi bi-check-circle-fill me-1"></i> ' + successCount + ' transaksi berhasil disinkronkan!', 'success');
                } else if (successCount > 0 && failCount > 0) {
                    showToast('<i class="bi bi-exclamation-triangle-fill me-1"></i> ' + successCount + ' berhasil, ' + failCount + ' gagal.', 'warning');
                } else if (failCount > 0) {
                    showToast('<i class="bi bi-x-circle-fill me-1"></i> ' + failCount + ' transaksi gagal disinkronkan.', 'danger');
                }
                refreshBadge();
                PosOfflineQueue.cleanOld();
            });
        }).catch(function () {
            _syncInProgress = false;
        });
    }

    /* ---------------------------------------------------------------
       Offline AJAX wrapper – digunakan oleh halaman POS
       Jika offline → simpan ke antrian. Jika online → kirim normal.
       Returns: jQuery Deferred-like object.
    --------------------------------------------------------------- */
    function offlineAjax(opts) {
        var deferred = $.Deferred();

        if (!navigator.onLine) {
            // Simpan ke antrian offline
            var queueOpts = {
                type       : opts.offlineType  || 'transaction',
                label      : opts.offlineLabel || 'Transaksi',
                url        : opts.url,
                method     : opts.method || opts.type || 'POST',
                data       : opts.data   || {},
                contentType: opts.contentType || null
            };
            PosOfflineQueue.enqueue(queueOpts).then(function (id) {
                refreshBadge();
                var offlineRes = { _offline: true, _queue_id: id };
                if (typeof opts.success === 'function') {
                    opts.success(offlineRes);
                }
                deferred.resolve(offlineRes);
            }).catch(function (err) {
                var errRes = { _offline: true, _error: err };
                if (typeof opts.error === 'function') {
                    opts.error(errRes);
                }
                deferred.reject(errRes);
            });
        } else {
            // Online – kirim normal
            $.ajax(opts)
              .done(function (res, status, xhr) { deferred.resolve(res, status, xhr); })
              .fail(function (xhr, status, err) {
                  // Jika network error (status 0) atau koneksi putus saat kirim
                  if ((xhr.status === 0 || !navigator.onLine) && window.PosOfflineQueue) {
                      var queueOpts2 = {
                          type       : opts.offlineType  || 'transaction',
                          label      : opts.offlineLabel || 'Transaksi',
                          url        : opts.url,
                          method     : opts.method || opts.type || 'POST',
                          data       : opts.data   || {},
                          contentType: opts.contentType || null
                      };
                      PosOfflineQueue.enqueue(queueOpts2).then(function (qid) {
                          refreshBadge();
                          var offlineRes2 = { _offline: true, _queue_id: qid };
                          if (typeof opts.success === 'function') {
                              opts.success(offlineRes2);
                          }
                          deferred.resolve(offlineRes2);
                      }).catch(function () {
                          deferred.reject(xhr, status, err);
                      });
                  } else {
                      deferred.reject(xhr, status, err);
                  }
              });
        }

        return deferred.promise();
    }

    /* ---------------------------------------------------------------
       Init
    --------------------------------------------------------------- */
    function init() {
        _badge     = document.getElementById('pos-offline-badge');
        _statusDot = document.getElementById('pos-conn-status');
        _toast     = document.getElementById('pos-offline-toast');

        // Set status awal
        setStatusDot(navigator.onLine);
        refreshBadge();

        // Click status dot untuk info / manual sync
        if (_statusDot) {
            _statusDot.style.cursor = 'pointer';
            _statusDot.addEventListener('click', function () {
                if (!window.PosOfflineQueue) return;
                PosOfflineQueue.countPending().then(function (count) {
                    var statusText = navigator.onLine
                        ? '<span class="text-success"><i class="bi bi-wifi me-1"></i>Online (Terhubung)</span>'
                        : '<span class="text-danger"><i class="bi bi-wifi-off me-1"></i>Offline (Tidak Ada Internet)</span>';

                    var infoMsg = '<div class="text-start mb-3">'
                                + '<p class="mb-1"><b>Status Koneksi:</b> ' + statusText + '</p>'
                                + '<p class="mb-0"><b>Antrian Transaksi Offline:</b> <span class="badge bg-' + (count > 0 ? 'warning text-dark' : 'success') + '">' + count + ' transaksi</span></p>'
                                + '</div>';

                    if (window.Swal) {
                        Swal.fire({
                            title: 'Status Koneksi & Antrian',
                            html: infoMsg,
                            icon: count > 0 ? 'warning' : 'info',
                            showCancelButton: count > 0 && navigator.onLine,
                            confirmButtonText: count > 0 && navigator.onLine ? '<i class="bi bi-arrow-repeat me-1"></i> Sinkronkan Sekarang' : 'Tutup',
                            cancelButtonText: 'Batal'
                        }).then(function (result) {
                            if (result.isConfirmed && count > 0 && navigator.onLine) {
                                syncAll();
                            }
                        });
                    } else {
                        if (count > 0 && navigator.onLine) {
                            syncAll();
                        } else {
                            showToast(statusText + ' — ' + count + ' antrian offline.', 'info');
                        }
                    }
                });
            });
        }

        // Listener online/offline
        window.addEventListener('online', function () {
            setStatusDot(true);
            showToast('<i class="bi bi-wifi me-1"></i> Koneksi kembali online. Sinkronisasi dimulai...', 'success');
            setTimeout(syncAll, 1500);
        });

        window.addEventListener('offline', function () {
            setStatusDot(false);
            showToast('<i class="bi bi-wifi-off me-1"></i> Koneksi terputus. Transaksi akan disimpan offline.', 'warning');
        });

        // Auto-sync saat halaman dibuka (kalau ada antrian yang tertinggal)
        if (navigator.onLine) {
            setTimeout(syncAll, 3000);
        }

        // Bersihkan item lama setiap buka halaman
        if (window.PosOfflineQueue) {
            PosOfflineQueue.cleanOld();
        }
    }

    // Expose ke global
    window.PosOfflineSync = {
        init       : init,
        syncAll    : syncAll,
        offlineAjax: offlineAjax,
        refresh    : refreshBadge
    };

    // Auto-init setelah DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}(window, jQuery));
