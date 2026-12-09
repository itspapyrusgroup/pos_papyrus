# Modul Purchasing & Procurement

Area terpisah di `/procurement` (layout mobile-first sendiri), tetapi satu aplikasi, satu database, dan satu login dengan POS.
Menu "Purchasing" ada di sidebar POS; tombol "Kembali ke POS" ada di modul.

## Status pengerjaan

| Fase | Isi | Status |
|---|---|---|
| 0 | Audit & rencana | selesai |
| 1 | Fondasi, PR, approval berjenjang, inbox, audit log, notifikasi in-app | **selesai** |
| 2 | Vendor, perbandingan harga, PO (PPN/diskon/ongkir, penomoran per badan usaha, PDF, WhatsApp) | belum |
| 3 | GR + QC, `StokService`, distribusi, stok min/max | belum |
| 4 | Dashboard, budget, laporan, import spreadsheet | belum |

## Alur PR (Fase 1)

`Draft → Menunggu Approval L1 [→ L2 [→ L3]] → Disetujui` — juga `Ditolak`, `Revisi Diminta`, `Dibatalkan`.

* Nomor PR otomatis `PR-YYMM-####` (counter aman race condition di tabel `nomor_dokumen`).
* Jalur approval dihitung dari total estimasi saat PR diajukan lalu **dibekukan** (satu baris `approval` per level per siklus).
  Revisi → pemohon mengubah → ajukan ulang membuat siklus baru; riwayat siklus lama tetap tersimpan.
* Approver boleh **setuju**, **tolak** (komentar wajib), **minta revisi** (komentar wajib), dan **mengurangi qty** per baris
  (wajib catatan; tidak boleh menambah).
* Pemohon tidak bisa menyetujui PR miliknya sendiri. Approver level dibatasi ke cabang PR bila user punya penugasan cabang.
  Super Admin selalu boleh dan selalu dihitung sebagai approver yang tersedia.
* Pengajuan ditolak sistem bila ada level tanpa approver (mencegah PR macet).
* Semua aksi tercatat di `audit_log` (tabel lama, diperluas) dan memicu notifikasi in-app (tabel `notifications` Laravel).

### Aturan approval default (`aturan_approval`, bisa diubah di Pengaturan)

| Total PR | Jalur |
|---|---|
| < Rp 5.000.000 | L1 Supervisor |
| Rp 5.000.000 – Rp 25.000.000 | L1 → L2 Manager Purchasing |
| > Rp 25.000.000 | L1 → L2 → L3 Owner |

Satu baris aturan = satu level, berlaku bila `min_nominal <= total < max_nominal` (max kosong = tanpa batas).
L3 dimulai dari Rp 25.000.000,01 sehingga tepat Rp 25 juta masih berhenti di L2.
Aturan yang lebih spesifik (badan usaha dan/atau kategori budget) mengalahkan aturan umum untuk level yang sama.

## Permission

`procurement.access`, `procurement.pr.read`, `procurement.pr.read_all`, `procurement.pr.create`, `procurement.pr.update`,
`procurement.pr.cancel`, `procurement.approval.read`, `procurement.approval.approve`, `procurement.pengaturan.manage`.

Setiap route baru **wajib** dipetakan di `config/rbac.php` (`route_permission_map`) — kalau tidak, middleware
`permission.route` menjawab 403. `tests/Unit/ProcurementRouteMapTest.php` menjaga hal ini.

Visibilitas PR: milik sendiri, PR di cabang yang ditugaskan ke user, PR yang menugaskan user sebagai approver,
atau semua PR bila user punya `procurement.pr.read_all`.

## Deploy

1. Deploy menjalankan `php artisan migrate --force` (tidak menjalankan seeder). Migrasi memasukkan permission baru dan
   memberi role pengguna lama "Permintaan Barang" akses PR yang setara.
2. **Sekali setelah deploy pertama**, jalankan data awal (role, departemen, kategori, aturan approval default):
   `php artisan db:seed --class=ProcurementSeeder` — idempotent, tidak menimpa data/role yang sudah ada.
3. Tetapkan role Supervisor/Manager Purchasing/Owner ke user yang tepat (Konfigurasi → Role Karyawan) dan tugaskan
   cabang ke Supervisor agar approval Level 1 terbatas pada cabangnya.
4. Modul ini **hanya berjalan di node `cloud_center`**; di `local_branch` seluruh route `procurement.*` diblokir
   (`config/sync.php → local_blocked_route_names`).

### Perubahan pada fitur lama

* Tabel `permintaan_barang` di-upgrade menjadi PR. Status lama dipetakan otomatis:
  `APPROVED→DISETUJUI`, `PROCESSED→SELESAI_PO`, `CANCELLED→DIBATALKAN`, `DRAFT` tetap. Rollback memetakan balik.
* Menu/route lama `permintaan-barang.*` kini mengalihkan ke modul baru; status tidak bisa lagi diatur manual.
* Pembuatan PO lama hanya menawarkan PR berstatus Disetujui / Sebagian di-PO, memakai qty yang disetujui,
  dan melewati item baru yang belum ditautkan ke master barang.

## Pengujian

* `tests/Unit/ProcurementApprovalTest.php` — engine approval (batas nominal, urutan level, tolak/revisi, siklus,
  pengurangan qty, cabang, penomoran). Pakai skema inline sqlite, aman untuk CI.
* `tests/Unit/ProcurementRouteMapTest.php` — pemetaan permission semua route.
* `tests/Feature/ProcurementPrFlowTest.php` — alur HTTP end-to-end. **Butuh MySQL yang sudah dimigrasi**
  (migrasi lama tidak kompatibel sqlite) sehingga dilewati otomatis di CI. Jalankan lokal:
  `DB_CONNECTION=mysql DB_HOST=... DB_DATABASE=... vendor/bin/pest tests/Feature/ProcurementPrFlowTest.php`
  (memakai `DatabaseTransactions`; jangan arahkan ke database produksi).
