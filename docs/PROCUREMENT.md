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

## Fase 2 — Vendor, perbandingan harga, Purchase Order

**Alur:** PR `DISETUJUI` → menu *PO → Buat PO dari PR* (antrean baris PR lintas-PR) → *Bandingkan Vendor & Buat PO* → draft PO per
(vendor, badan usaha) → ubah draft → *Terbitkan* → PDF / WhatsApp → *Revisi* atau *Batalkan*.

- **Vendor** memperluas tabel `pemasok` (tipe, WhatsApp, email, ToP, lead time, rekening, rating manual/otomatis). Tidak ada tabel supplier baru.
- **Riwayat harga:** `harga_supplier_history` terisi otomatis saat PO terbit (dihapus bila PO dibatalkan) dan di-backfill dari PO lama oleh migrasi.
- **Reservasi qty:** `permintaan_barang_item.qty_po` mencatat qty yang sudah dialokasikan ke PO (draft + terbit). Satu baris PR tidak bisa
  dialokasikan melebihi qty disetujui; status PR (`DISETUJUI` / `SEBAGIAN_PO` / `SELESAI_PO`) dihitung ulang dari qty per baris.
- **Item baru (belum ada di master)** harus ditautkan ke master barang di halaman antrean sebelum bisa masuk PO.
- **Nomor PO:** `{YYMMDD}/{URUT}/{KODE}` (config `procurement.format_po`). `{URUT}` reset per hari per badan usaha,
  `{KODE}` = `perusahaan.kode_po`, fallback ke `perusahaan.kode`. **Isi `kode_po` (mis. CKU/CKH/CWW) per badan usaha** sebelum PO pertama.
- **Status PO** memakai kode lama agar penerimaan/faktur lama tetap jalan: `DRAFT`, `ORDERED` (Diterbitkan), `PARTIAL_RECEIVED`, `RECEIVED`,
  `CLOSED`, plus `CANCELLED` (baru, wajib alasan). PO terbit tidak bisa diedit; *Revisi* membatalkan PO lama dan membuat draft `-R2`, `-R3`, dst.
- **WhatsApp:** tombol membuka `wa.me` berisi tautan PDF bertanda tangan (signed URL, kedaluwarsa 14 hari, tanpa login).
- **PO marketplace:** vendor bertipe Marketplace menghasilkan PO bertipe Marketplace (nama toko wajib, no. pesanan, tautan, bukti bayar privat).
- **Menu lama:** *Pesanan Pembelian → Tambah* dialihkan ke alur baru; PO dari modul ini tidak bisa diedit/dihapus lewat menu lama.

Permission baru: `procurement.vendor.read|manage`, `procurement.po.read|manage` (role lama dengan `pembelian.pesanan.read/create` mewarisinya
lewat migrasi; `ProcurementSeeder` memberi akses ke role Purchasing / Manager Purchasing / Owner / Finance).

Migrasi: `2026_12_11_000001_create_procurement_po_and_vendor_tables`, `2026_12_11_000002_add_procurement_po_vendor_permissions`.
