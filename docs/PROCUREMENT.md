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

## Fase 3 — Penerimaan barang (GR), stok, distribusi

**Alur:** PO terbit → *Penerimaan Barang* (GR parsial, foto, QC) → stok gudang bertambah → *Distribusi* (Draft → Dikirim → Diterima) → PR `SELESAI`.

- **StokService** (`app/Services/StokService.php`): satu pintu mutasi `stok_cabang` + `kartu_stok` dengan row lock dan penolakan saldo negatif.
  Dipakai GR dan distribusi. Controller POS lama (penjualan, retur, penyesuaian, dll.) belum dimigrasikan ke service ini — dilakukan bertahap
  agar kasir tidak terganggu.
- **GR:** `GR-YYMM-####`. Per baris: qty diterima (lolos QC), qty reject + alasan (wajib), batch/expired opsional. Validasi total diterima ≤ qty PO
  (+ `PROCUREMENT_TOLERANSI_TERIMA`, persen, default 0). Posting dalam satu transaksi: stok masuk (tipe `PEMBELIAN`), `qty_diterima` baris PR,
  status PO (`PARTIAL_RECEIVED` / `RECEIVED`), rating otomatis vendor. Foto surat jalan & barang disimpan privat (disk `local`).
  GR tidak diedit; **Batalkan GR** membuat mutasi balik (`PEMBATALAN_GR`) dan gagal bila stok sudah terpakai. Qty yang dibatalkan dipindah ke
  `qty_dibatalkan` (`qty_terima` jadi 0) agar laporan lama yang menjumlahkan `qty_terima` tetap benar.
- **Rating vendor otomatis:** 50% ketepatan waktu, 30% kesesuaian qty, 20% bebas reject; override manual tetap diprioritaskan.
- **Distribusi:** `DST-YYMM-####`, referensi PR. *Kirim* mengurangi stok gudang (`DISTRIBUSI`); pemohon/penerima *Konfirmasi* qty diterima (catatan wajib bila
  kurang) → stok masuk ke cabang tujuan, selisih kembali ke gudang. Gudang = cabang tujuan → tanpa mutasi, hanya konfirmasi. PR menjadi `SELESAI`
  bila semua barang sudah di-PO penuh dan terdistribusi.
- **Stok Bahan:** tabel `stok_batas` (min/maks per item per lokasi; tidak mengubah `stok_cabang` POS). Status Aman/Menipis/Habis, qty dalam pemesanan
  (outstanding PO), harga terakhir, valuasi (perkiraan = stok × harga beli terakhir), kartu stok, dan **Saran Reorder** → *+ Buat PR* mengisi form PR
  (maksimum − stok − qty dipesan, atau 2× minimum bila maksimum kosong). Peringatan stok menipis tampil di beranda.
- **Menu lama:** *Penerimaan Barang → Tambah* dialihkan ke modul ini.

Permission baru: `procurement.gr.read|manage`, `procurement.distribusi.read|manage|confirm`, `procurement.stok.read|manage`.
Migrasi: `2026_12_12_000001_create_procurement_gr_distribusi_stok_tables`, `2026_12_12_000002_add_procurement_gr_distribusi_stok_permissions`.

## Fase 4 — Budget, dashboard, laporan, import

- **Budget** (`budget`): pagu per periode (bulan) × badan usaha × kategori (× cabang opsional); baris tanpa cabang berlaku semua cabang. Kombinasi tanpa pagu = tidak dibatasi.
  - *Komitmen* = PO terbit (per bulan tanggal PO, kategori dari PR asal). *Aktual* = GR yang diposting (qty lolos QC × harga PO).
  - Pengecekan saat **PR diajukan** (pagu − komitmen PO − PR lain yang masih berjalan − nilai PR ini) dan saat **PO diterbitkan** (pagu − komitmen PO lain − nilai PO).
  - Mode lewat `PROCUREMENT_BUDGET_MODE`: `warn` (default; lolos + peringatan + audit `peringatan_budget`) atau `block` (ditolak kecuali user berizin
    `procurement.budget.override`, yang lolos dengan audit `lewati_budget`).
  - Halaman *Budget*: realisasi vs pagu per kategori, kelola pagu, salin dari bulan sebelumnya. Detail PR menampilkan sisa budget kategori.
- **Dashboard:** filter periode / badan usaha / cabang; KPI pengeluaran vs pagu (%), sisa budget (progress), PR menunggu, PO aktif; grafik realisasi vs pagu per
  kategori; widget *Tugas Saya* sesuai izin (approval, PO draft, PR siap PO, PO menunggu barang, distribusi menunggu konfirmasi).
- **Laporan** (`/procurement/laporan`): PR outstanding & umur, PO outstanding & keterlambatan, pengeluaran per BU/cabang/departemen/kategori/supplier/periode,
  riwayat harga (+ tren), performa vendor, lead time PR→PO→GR→distribusi, realisasi vs budget. Semua bisa difilter dan diekspor **XLSX/CSV**
  (sel teks disimpan sebagai string). Ekspor akuntansi generik: PO (per baris barang) dan GR (per baris barang); pemetaan kolom final menyusul.
  Data selalu dibatasi cabang yang boleh diakses user.
- **Rating vendor otomatis:** dihitung saat GR diposting dan ulang tiap malam (`procurement:rating-vendor`, terjadwal 01:30).
- **Import spreadsheet** (`/procurement/import`): unggah → pemetaan kolom (ditebak otomatis dari header) → preview dengan status Siap/Periksa/Duplikat/Error → impor baris
  yang dicentang → laporan baris dilewati. Berkas privat, milik user pengunggah, dianalisis ulang di server saat proses.
  - *Master supplier:* duplikat dideteksi dari nama yang sama setelah dinormalisasi (awalan PT/CV/UD/Toko diabaikan, huruf ganda dilebur: "Shoopee" = "SHOPEE"); nama mirip ditandai dan tidak dicentang.
  - *Riwayat pembelian:* masuk ke `harga_supplier_history` (sumber `IMPORT`), tanpa PO/mutasi stok. Barang dicocokkan ke master POS lewat kode atau nama persis (tidak cocok → dilaporkan,
    tidak dibuat); supplier tidak dikenal dibuat baru; duplikat terhadap data yang ada dilewati.
  - *Tanggal:* dd/mm/yyyy, d/m (tahun default dari form), "4 Mei 2026", yyyy-mm-dd, serial Excel. dd/mm vs mm/dd yang ambigu diasumsikan dd/mm, ditandai, dan tidak dicentang otomatis.

Permission baru: `procurement.budget.read|manage|override`, `procurement.laporan.read`, `procurement.import.manage`.
Migrasi: `2026_12_13_000001_create_procurement_budget_table`, `2026_12_13_000002_add_procurement_budget_laporan_import_permissions`.

## Backlog 1 — Tutup PR, kode PO, pratinjau budget

- **Tutup PR** (`POST /procurement/pr/{id}/tutup`, izin `procurement.po.manage`): PR berstatus `SEBAGIAN_PO`/`SELESAI_PO` menjadi `SELESAI` dengan alasan wajib (audit `tutup`). PR hilang dari laporan outstanding dan nilai terbukanya tidak lagi dihitung di budget. PO yang sudah terbit tidak berubah.
- **Kode PO per badan usaha**: Pengaturan → Kode PO per Badan Usaha. Huruf/angka (maks 10), unik, kosong = kode perusahaan. Hanya memengaruhi nomor PO berikutnya.
- **Pratinjau budget di form PR**: endpoint `pr.jalur` kini juga mengembalikan `budget` (pagu, terpakai, sisa, lewat, mode) lewat `BudgetService::cekRencana()`; ditampilkan di bawah total estimasi. Tanpa pagu tidak ada tampilan.
- Tanpa migrasi baru.

## API baca-saja untuk aplikasi eksternal (`/api/v1`)

Terpisah dari modul Purchasing (tidak ada endpoint pengadaan). Autentikasi token Bearer per aplikasi (tabel `api_klien`, hanya hash sha256 yang disimpan), dibatasi cabang, rate limit `API_KLIEN_RATE_LIMIT` (default 120/menit/token).

- Kelola token: `php artisan api:klien buat "Nama" --cabang=1 --cabang=2 [--hari=90]`, `api:klien daftar`, `api:klien cabut <id>`, `api:klien aktifkan <id>`. Token tampil sekali saat dibuat.
- `GET /api/v1/penjualan` — filter `dari`, `sampai` (Y-m-d), `cabang_id`, `status_pembayaran`, `updated_since`, `no_ko`, `termasuk_void=1`, `per_page` (maks 200), `page`. Urut `updated_at` naik, cocok untuk tarik berkala. Response menyertakan `nomor_ko`.
- `GET /api/v1/penjualan/{nomor_so}` — satu transaksi dengan item dan pembayaran (termasuk `nomor_ko`).
- `GET /api/v1/penjualan/ko/{nomor_ko}` — satu transaksi berdasarkan No. KO.
- Header: `Authorization: Bearer <token>`. Data dilayani dari database node tempat API berjalan; untuk data seluruh cabang jalankan di `cloud_center`.

**Kelola token lewat web:** menu Konfigurasi → API Aplikasi Eksternal (izin `konfigurasi.api_klien.manage`; otomatis dimiliki Super Admin, role lain diberi lewat Role Karyawan). Tambah/ubah/nonaktifkan/hapus aplikasi, batasi cabang, set kedaluwarsa, dan ganti token. Token hanya tampil sekali. Menu Konfigurasi hanya tersedia di node `cloud_center`. Perintah `php artisan api:klien` tetap bisa dipakai.

## Import riwayat: format perencanaan pembelian (supplier + barang + riwayat harga)

Menu Import Data → Riwayat Pembelian. Selain tabel datar, kini membaca berkas "perencanaan pembelian" (banyak blok, header berulang, baris TOTAL, supplier/tgl PO/no PO hanya di baris pertama tiap PO): header ulang dan TOTAL dibuang, sel kosong diisi dari baris atasnya dalam blok yang sama, ditambah kolom "Tanggal Efektif" (tgl PO, bila kosong tgl pengajuan).

- **Supplier:** ejaan sama/mirip digabung jadi satu ("PRINMATE"="PRINTMATE", "SAEatk"="SAE ATK", "TUNGGAL BERKAH"="…SELALU"); dicocokkan dulu ke supplier yang sudah ada. Nama placeholder (`ONLINE`, `XYZ`, `LAINNYA`, kosong — daftar di `config/procurement.php → import.supplier_abaikan`) bukan supplier: barangnya tetap diisi, riwayat harga dilewati. Shopee/Tokopedia/dst. bertipe Marketplace.
- **Barang:** opsi "Buat barang baru di master" (default aktif). Nama dirapikan (huruf besar, spasi, catatan seperti "(untuk SMB)", "(URGENT)", "=2ROLL" dibuang; baris "(CANCEL)" dan status cancel/batal dilewati) lalu satu nama = satu barang. Hanya barang yang muncul ≥ N kali (default 2) yang dibuat; barang jarang dilewati bersama riwayat harganya, tetapi suppliernya tetap diisi. Kategori diambil dari kolom kategori (dibuat bila belum ada, tipe BARANG), satuan dibakukan (BTL→BOTOL, MTR→METER, dst.), harga default = harga beli terbaru di berkas, kode `BRG-00001`, `track_stok` aktif.
- **Tanpa harga** (mis. berkas permintaan): hanya mengisi master supplier dan barang. Tanggal/qty kosong pada baris berharga juga menurunkannya menjadi "hanya master" (peringatan), bukan error.
- Tidak membuat PO maupun mutasi stok. Impor ulang aman: supplier/barang yang sudah ada tidak dibuat ulang dan riwayat terdeteksi duplikat.

## Pengaju PR, jenis barang (Supplies / Stok Bahan), dan Stok Supplies

- **Pengaju PR dibatasi.** Hanya role `SPV Front`, `SPV Produksi`, `Manager Area` (dan Super Admin) yang dapat membuat, mengubah, mengajukan, dan menduplikat PR (`User::bolehMengajukanPr()`; tombol "Pengajuan PR" disembunyikan untuk role lain). Daftar role: env `PROCUREMENT_PR_ROLES` (dipisah koma) → `config/procurement.php`. Nama dicocokkan tanpa memperhatikan huruf besar/kecil, spasi, dan simbol. Role lain tetap bisa melihat PR sesuai izinnya dan menyetujui sesuai aturan approval.
- **Seeder:** `php artisan db:seed --class=ProcurementSeeder` memberi izin dasar Pemohon (akses, PR, distribusi, stok) ke role pengaju yang SUDAH ada. Role tidak dibuat otomatis.
- **Jenis barang pada PR:** pilihan "Kategori Supplies" atau "Stok Bahan / Inventory" (`permintaan_barang.jenis_barang`). Pencarian barang di form hanya menampilkan barang sekelompok, dan server menolak barang master yang beda kelompok (barang baru berupa teks bebas boleh). Mengganti jenis di form mengosongkan barang master yang sudah dipilih. Daftar PR bisa difilter per jenis.
- **Kelompok barang:** kolom `produk.kelompok` (`INVENTORY` default | `SUPPLIES`), diatur di POS → Persediaan → Barang & Jasa ("Kelompok (Purchasing)"). Migrasi mengisi otomatis `SUPPLIES` untuk barang yang golongannya bernama "Supplies"; import spreadsheet mengisinya dari kolom kategori.
- **Menu Stok Supplies** (`/procurement/stok-supplies`, izin `procurement.stok.read`): sama seperti Stok Bahan (stok, min/maks, dalam pesanan, saran PR, kartu stok) tetapi hanya barang berkelompok Supplies; Stok Bahan kini hanya barang Inventory. Tombol "+ Buat PR" dari halaman stok membuka PR dengan jenis yang sesuai.

## PR dari SPV wajib approval Manager Area lebih dulu

- PR yang dibuat role di `procurement.pr_spv_roles` (default: SPV Front, SPV Produksi; env `PROCUREMENT_PR_SPV_ROLES`) otomatis mendapat **Level 1 = Manager Area** (`PROCUREMENT_PR_APPROVER_AWAL`), lalu jenjang berdasarkan nominal dilanjutkan dan dinomori ulang (L2, L3, ...).
- Bila aturan nominal Level 1 sudah Manager Area, tidak digandakan. PR dari Manager Area/Super Admin memakai jalur nominal biasa.
- Syarat: ada user Manager Area aktif yang punya akses cabang PR. Jalur dibekukan saat PR diajukan; pratinjau jalur di form ikut menampilkannya.
- Setelah deploy jalankan `php artisan db:seed --class=ProcurementSeeder` agar Manager Area mendapat izin approval.
- Jalur nominal tetap harus dikonfigurasi (Pengaturan → Aturan Approval); tanpa itu pengajuan tetap ditolak.

## Tagihan Supplier, Hutang & Retur (pindahan modul Pembelian POS)

Faktur, Pembayaran, dan Retur dari menu Pembelian POS dipindah ke Purchasing (menu **Tagihan & Hutang** dan **Retur Pembelian**). Tabel lama dipakai ulang; URL lama (`/pembelian/faktur|pembayaran|retur|pesanan|penerimaan`) dialihkan ke Purchasing.

- **Faktur** dibuat dari PO dengan pencocokan 3 arah: qty ditagih ≤ barang diterima (GR) − retur − sudah difakturkan. Harga menyimpang > `PROCUREMENT_TOLERANSI_HARGA` (default 2%) dari PO wajib alasan. No. faktur vendor dicek agar tidak ganda. Jatuh tempo otomatis dari termin vendor. Nomor `FPB-YYMM-####`.
- **Pembayaran** (`BYR-YYMM-####`) tidak boleh melebihi sisa (dulu dipotong diam-diam); ada no. referensi transfer. Tidak ada hapus: pembayaran/faktur **dibatalkan** dengan alasan dan jejak audit; faktur berbayar harus membatalkan pembayarannya dulu.
- **Hutang**: ringkasan per vendor dengan umur hutang (belum JT, 1–30, 31–60, >60 hari), filter faktur terlambat/lunas/batal.
- **Retur** (`RTB-YYMM-####`) dari GR terposting: stok langsung keluar, alasan wajib, qty dibatasi sisa; pembatalan mengembalikan stok. Retur mengurangi qty yang boleh ditagih.
- Izin baru: `procurement.tagihan.read|manage`, `procurement.retur.read|manage`. Migrasi menyalin izin Pembelian lama ke izin baru; `ProcurementSeeder` mengisi role Purchasing/Finance/Inventory/Owner/Manager Purchasing.
- Menu lama POS tersembunyi (`PROCUREMENT_TAMPILKAN_MENU_LAMA=true` untuk menampilkan lagi). Tabel & data lama tidak dihapus.
