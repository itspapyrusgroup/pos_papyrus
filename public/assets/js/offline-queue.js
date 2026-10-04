/**
 * POS Offline Queue Manager (IndexedDB)
 * Menyimpan transaksi yang gagal dikirim karena offline ke IndexedDB browser.
 * Versi: 1.0.0
 */
(function (window) {
    'use strict';

    var DB_NAME    = 'papyrus_pos_offline';
    var DB_VERSION = 1;
    var STORE_NAME = 'queue';

    var _db = null;

    function openDb() {
        return new Promise(function (resolve, reject) {
            if (_db) { resolve(_db); return; }

            var req = indexedDB.open(DB_NAME, DB_VERSION);

            req.onupgradeneeded = function (e) {
                var db = e.target.result;
                if (!db.objectStoreNames.contains(STORE_NAME)) {
                    var store = db.createObjectStore(STORE_NAME, { keyPath: 'id' });
                    store.createIndex('status', 'status', { unique: false });
                    store.createIndex('created_at', 'created_at', { unique: false });
                }
            };

            req.onsuccess = function (e) {
                _db = e.target.result;
                resolve(_db);
            };

            req.onerror = function (e) {
                reject(e.target.error);
            };
        });
    }

    /**
     * Tambah transaksi ke antrian offline.
     * @param {Object} opts - { type, url, method, data, label }
     * @returns {Promise<string>} id item yang ditambahkan
     */
    function enqueue(opts) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var id  = 'offline-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8);
                var item = {
                    id         : id,
                    type       : opts.type       || 'unknown',
                    label      : opts.label      || 'Transaksi',
                    url        : opts.url,
                    method     : opts.method     || 'POST',
                    data       : opts.data       || {},
                    status     : 'pending',
                    retries    : 0,
                    created_at : Date.now(),
                    synced_at  : null,
                    error      : null
                };

                var tx    = db.transaction([STORE_NAME], 'readwrite');
                var store = tx.objectStore(STORE_NAME);
                var req   = store.add(item);

                req.onsuccess = function () { resolve(id); };
                req.onerror   = function (e) { reject(e.target.error); };
            });
        });
    }

    /**
     * Ambil semua item dengan status tertentu.
     * @param {string} status - 'pending' | 'failed' | 'done'
     * @returns {Promise<Array>}
     */
    function getByStatus(status) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx    = db.transaction([STORE_NAME], 'readonly');
                var store = tx.objectStore(STORE_NAME);
                var index = store.index('status');
                var req   = index.getAll(status);

                req.onsuccess = function (e) {
                    var items = e.target.result || [];
                    items.sort(function (a, b) { return a.created_at - b.created_at; });
                    resolve(items);
                };
                req.onerror = function (e) { reject(e.target.error); };
            });
        });
    }

    /**
     * Ambil semua item antrian (pending + failed).
     * @returns {Promise<Array>}
     */
    function getAll() {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx    = db.transaction([STORE_NAME], 'readonly');
                var store = tx.objectStore(STORE_NAME);
                var req   = store.getAll();

                req.onsuccess = function (e) {
                    var items = (e.target.result || []).filter(function (i) {
                        return i.status === 'pending' || i.status === 'failed';
                    });
                    items.sort(function (a, b) { return a.created_at - b.created_at; });
                    resolve(items);
                };
                req.onerror = function (e) { reject(e.target.error); };
            });
        });
    }

    /**
     * Update status satu item.
     * @param {string} id
     * @param {Object} updates - fields to merge
     * @returns {Promise<void>}
     */
    function updateItem(id, updates) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx    = db.transaction([STORE_NAME], 'readwrite');
                var store = tx.objectStore(STORE_NAME);
                var req   = store.get(id);

                req.onsuccess = function (e) {
                    var item = e.target.result;
                    if (!item) { resolve(); return; }
                    Object.assign(item, updates);
                    var putReq = store.put(item);
                    putReq.onsuccess = function () { resolve(); };
                    putReq.onerror   = function (ev) { reject(ev.target.error); };
                };
                req.onerror = function (e) { reject(e.target.error); };
            });
        });
    }

    /**
     * Hapus satu item dari antrian.
     * @param {string} id
     * @returns {Promise<void>}
     */
    function removeItem(id) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx    = db.transaction([STORE_NAME], 'readwrite');
                var store = tx.objectStore(STORE_NAME);
                var req   = store.delete(id);
                req.onsuccess = function () { resolve(); };
                req.onerror   = function (e) { reject(e.target.error); };
            });
        });
    }

    /**
     * Hapus semua item done/failed lama (> 7 hari).
     * @returns {Promise<number>} jumlah item yang dihapus
     */
    function cleanOld() {
        var cutoff = Date.now() - (7 * 24 * 60 * 60 * 1000);
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx     = db.transaction([STORE_NAME], 'readwrite');
                var store  = tx.objectStore(STORE_NAME);
                var req    = store.getAll();
                var count  = 0;

                req.onsuccess = function (e) {
                    var items = e.target.result || [];
                    items.forEach(function (item) {
                        if ((item.status === 'done' || item.status === 'failed') && item.created_at < cutoff) {
                            store.delete(item.id);
                            count++;
                        }
                    });
                    resolve(count);
                };
                req.onerror = function (e) { reject(e.target.error); };
            });
        });
    }

    /**
     * Hitung jumlah item pending + failed.
     * @returns {Promise<number>}
     */
    function countPending() {
        return getAll().then(function (items) { return items.length; });
    }

    // Expose ke global
    window.PosOfflineQueue = {
        enqueue      : enqueue,
        getAll       : getAll,
        getByStatus  : getByStatus,
        updateItem   : updateItem,
        removeItem   : removeItem,
        cleanOld     : cleanOld,
        countPending : countPending
    };

}(window));
