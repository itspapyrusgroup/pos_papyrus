<?php

use App\Http\Controllers\AddonController;
use App\Http\Controllers\ApiKlienController;
use App\Http\Controllers\ActiveCabangController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DaftarQcController;
use App\Http\Controllers\DivisiController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InputAntrianController;
use App\Http\Controllers\InputOrderController;
use App\Http\Controllers\JabatanController;
use App\Http\Controllers\KonfirmasiController;
use App\Http\Controllers\KoreksiTransaksiPenjualanController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\LaporanKasirController;
use App\Http\Controllers\LaporanDurasiFotograferController;
use App\Http\Controllers\LaporanKpiController;
use App\Http\Controllers\LaporanMenuController;
use App\Http\Controllers\LaporanPembelianController;
use App\Http\Controllers\LaporanPembayaranController;
use App\Http\Controllers\LaporanRekapPenjualanController;
use App\Http\Controllers\LaporanPerformaKaryawanController;
use App\Http\Controllers\LaporanPromosiController;
use App\Http\Controllers\LaporanVoidController;
use App\Http\Controllers\LaporanCustomerController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MetodePembayaranController;
use App\Http\Controllers\KategoriAddonController;
use App\Http\Controllers\KategoriPaketController;
use App\Http\Controllers\PaketMasterController;
use App\Http\Controllers\PenjualanPaymentMethodController;
use App\Http\Controllers\PenjualanVoidController;
use App\Http\Controllers\PemasokController;
use App\Http\Controllers\PekerjaanDgController;
use App\Http\Controllers\PerusahaanController;
use App\Http\Controllers\CabangController;
use App\Http\Controllers\Pembelian\FakturPembelianController;
use App\Http\Controllers\Pembelian\PembayaranPembelianController;
use App\Http\Controllers\Pembelian\PenerimaanBarangController;
use App\Http\Controllers\Pembelian\PesananPembelianController;
use App\Http\Controllers\Pembelian\ReturPembelianController;
use App\Http\Controllers\PermintaanBarangController;
use App\Http\Controllers\Procurement\ApprovalController;
use App\Http\Controllers\Procurement\HomeController as ProcurementHomeController;
use App\Http\Controllers\Procurement\NotifikasiController;
use App\Http\Controllers\Procurement\ReturController as ProcurementReturController;
use App\Http\Controllers\Procurement\TagihanController;
use App\Http\Controllers\Procurement\PengaturanController as ProcurementPengaturanController;
use App\Http\Controllers\Procurement\BudgetController as ProcurementBudgetController;
use App\Http\Controllers\Procurement\ImportController as ProcurementImportController;
use App\Http\Controllers\Procurement\LaporanController as ProcurementLaporanController;
use App\Http\Controllers\Procurement\DistribusiController;
use App\Http\Controllers\Procurement\GoodsReceiptController;
use App\Http\Controllers\Procurement\PurchaseOrderController;
use App\Http\Controllers\Procurement\StokController as ProcurementStokController;
use App\Http\Controllers\Procurement\VendorController;
use App\Http\Controllers\Procurement\PurchaseRequestController;
use App\Http\Controllers\Persediaan\BarangJasaController;
use App\Http\Controllers\Persediaan\GolonganController;
use App\Http\Controllers\Persediaan\SatuanController;
use App\Http\Controllers\Persediaan\StokController;
use App\Http\Controllers\Persediaan\StokPenyesuaianController;
use App\Http\Controllers\PromosiController;
use App\Http\Controllers\RoleUserController;
use App\Http\Controllers\SalesModeController;
use App\Http\Controllers\ShiftKasirController;
use App\Http\Controllers\SyncControlController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\StudioAntrianController;
use App\Http\Controllers\TemplateHargaController;
use App\Http\Controllers\TrackingReferenceController;
use App\Http\Controllers\TrackingOrderController;
use App\Http\Controllers\TransaksiPenjualanController;
use Illuminate\Support\Facades\Route;

// Halaman fallback offline untuk Service Worker (tidak perlu auth)
// Tautan PDF PO untuk vendor (WhatsApp): tanpa login, wajib signed URL & kedaluwarsa otomatis.
Route::get('/po-publik/{pesananPembelian}/pdf', [PurchaseOrderController::class, 'pdfPublik'])
    ->middleware('signed')->name('po.pdf-publik');

Route::get('/offline', function () {
    return view('offline');
})->name('offline');

Route::get('/', function () {
    if (!auth()->check()) {
        return redirect()->route('login');
    }

    $user = auth()->user();
    if ($user?->hasPermission('dashboard.view')) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('home');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/home', [HomeController::class, 'index'])->name('home');
    Route::post('/active-cabang', [ActiveCabangController::class, 'update'])->name('active-cabang.update');

    Route::middleware(['permission.route', 'local.master.restrict'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/input-antrian', [InputAntrianController::class, 'index'])->name('input-antrian');
        Route::get('/input-antrian/ko-cari', [InputAntrianController::class, 'cariKo'])->name('input-antrian.ko-search');
        Route::post('/input-antrian/simpan', [InputAntrianController::class, 'simpan'])->name('input-antrian.enqueue');
        Route::post('/input-antrian/urutkan', [InputAntrianController::class, 'urutkan'])->name('input-antrian.reorder');
        Route::delete('/input-antrian/{antrianStudio}', [InputAntrianController::class, 'hapus'])->name('input-antrian.delete');
        Route::post('/input-antrian/{antrianStudio}/siap', [InputAntrianController::class, 'tandaiSiap'])->name('input-antrian.siap');

        Route::get('/input-order', [InputOrderController::class, 'index'])->name('input-order');
        Route::get('/input-order/user-cari', [InputOrderController::class, 'cariUser'])->name('input-order.user-cari');
        Route::get('/input-order/produk-cari', [InputOrderController::class, 'cariProduk'])->name('input-order.produk-cari');
        Route::get('/input-order/cek-ko', [InputOrderController::class, 'cekKo'])->name('input-order.cek-ko');
        Route::get('/input-order/promosi-tersedia', [InputOrderController::class, 'promosiTersedia'])->name('input-order.promosi-tersedia');
        Route::post('/input-order/simpan', [InputOrderController::class, 'simpan'])->name('input-order.simpan');

        Route::get('/transaksi-penjualan', [TransaksiPenjualanController::class, 'index'])->name('transaksi-penjualan');
        Route::get('/transaksi-penjualan/produk-cari', [TransaksiPenjualanController::class, 'cariProduk'])->name('transaksi-penjualan.produk-cari');
        Route::get('/transaksi-penjualan/cek-ko', [TransaksiPenjualanController::class, 'cekKo'])->name('transaksi-penjualan.cek-ko');
        Route::get('/transaksi-penjualan/promosi-tersedia', [TransaksiPenjualanController::class, 'promosiTersedia'])->name('transaksi-penjualan.promosi-tersedia');
        Route::post('/transaksi-penjualan/lampiran', [TransaksiPenjualanController::class, 'uploadLampiran'])->name('transaksi-penjualan.lampiran');
        Route::get('/transaksi-penjualan/lampiran/{pesananPenjualan}', [TransaksiPenjualanController::class, 'downloadLampiran'])->name('transaksi-penjualan.lampiran.download');
        Route::post('/transaksi-penjualan/simpan', [TransaksiPenjualanController::class, 'simpan'])->name('transaksi-penjualan.simpan');
        Route::post('/pos/authorize-price-override', [TransaksiPenjualanController::class, 'authorizePriceOverride'])->name('pos.authorize-price-override');
        Route::get('/transaksi-penjualan/struk/{pesananPenjualan}', [TransaksiPenjualanController::class, 'struk'])->name('transaksi-penjualan.struk');
        Route::get('/riwayat-penjualan', [TransaksiPenjualanController::class, 'riwayat'])->name('riwayat-penjualan');
        Route::get('/riwayat-penjualan/{pesananPenjualan}', [TransaksiPenjualanController::class, 'riwayatDetail'])->name('riwayat-penjualan.detail');
        Route::get('/riwayat-penjualan/{pesananPenjualan}/reprint-struk', [TransaksiPenjualanController::class, 'reprintStruk'])->name('riwayat-penjualan.reprint');
        Route::post('/riwayat-penjualan/{pesananPenjualan}/void', [PenjualanVoidController::class, 'voidRiwayat'])->name('riwayat-penjualan.void');
        Route::post('/riwayat-penjualan/{pesananPenjualan}/pembayaran/{pembayaranPenjualan}/metode', [PenjualanPaymentMethodController::class, 'update'])->name('riwayat-penjualan.payment-method.update');
        Route::get('/koreksi-transaksi-penjualan', [KoreksiTransaksiPenjualanController::class, 'index'])->name('koreksi-transaksi-penjualan');
        Route::get('/koreksi-transaksi-penjualan/produk-cari', [KoreksiTransaksiPenjualanController::class, 'produkCari'])->name('koreksi-transaksi-penjualan.produk-cari');
        Route::put('/koreksi-transaksi-penjualan/{pesananPenjualan}', [KoreksiTransaksiPenjualanController::class, 'update'])->name('koreksi-transaksi-penjualan.update');
        Route::get('/laporan-penjualan', [TransaksiPenjualanController::class, 'laporan'])->name('laporan-penjualan');
        Route::get('/laporan-penjualan-paket', [TransaksiPenjualanController::class, 'laporanPaket'])->name('laporan-penjualan-paket');
        Route::redirect('/laporan-rekap-penjualan-paket', '/laporan-rekap-penjualan');
        Route::get('/laporan-penjualan-barang-jasa', [TransaksiPenjualanController::class, 'laporanBarangJasa'])->name('laporan-penjualan-barang-jasa');
        Route::redirect('/laporan-rekap-barang-jasa', '/laporan-rekap-penjualan');
        Route::get('/laporan-rekap-penjualan', [LaporanRekapPenjualanController::class, 'index'])->name('laporan-rekap-penjualan');
        Route::get('/pos/generate-otp-void', [PenjualanVoidController::class, 'index'])->name('pos.void-otp');
        Route::get('/pos/generate-otp-void/cari-order', [PenjualanVoidController::class, 'cariOrder'])->name('pos.void-otp.cari-order');
        Route::post('/pos/generate-otp-void/generate', [PenjualanVoidController::class, 'generateOtp'])->name('pos.void-otp.generate');
        Route::get('/laporan-booking', [TransaksiPenjualanController::class, 'laporanBooking'])->name('laporan-booking');
        Route::get('/laporan-promosi', [LaporanPromosiController::class, 'index'])->name('laporan-promosi');
        Route::get('/laporan-customer', [LaporanCustomerController::class, 'index'])->name('laporan-customer');
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::get('/members/cabang-options', [MemberController::class, 'searchCabangOptions'])->name('members.cabang-options');
        Route::get('/members/referral-codes', [MemberController::class, 'searchReferralCodes'])->name('members.referral-codes');
        Route::get('/laporan-member-referral', [MemberController::class, 'referralReport'])->name('laporan-member-referral');
        Route::post('/members', [MemberController::class, 'store'])->name('members.store');
        Route::put('/members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::patch('/members/{member}/status', [MemberController::class, 'status'])->name('members.status');
        Route::get('/laporan-pembayaran', [LaporanPembayaranController::class, 'index'])->name('laporan-pembayaran');
        Route::get('/laporan-pembayaran-detail', [LaporanPembayaranController::class, 'detail'])->name('laporan-pembayaran-detail');
        Route::get('/laporan-void', [LaporanVoidController::class, 'index'])->name('laporan-void');
        Route::get('/laporan-kasir', [LaporanKasirController::class, 'index'])->name('laporan-kasir');
        Route::get('/laporan-kasir-detail', [LaporanKasirController::class, 'detail'])->name('laporan-kasir-detail');
        Route::get('/laporan-performa-karyawan', [LaporanPerformaKaryawanController::class, 'index'])->name('laporan-performa-karyawan');
        Route::get('/laporan-durasi-fotografer', [LaporanDurasiFotograferController::class, 'index'])->name('laporan-durasi-fotografer');
        Route::get('/laporan-kpi', [LaporanKpiController::class, 'index'])->name('laporan-kpi.index');
        Route::get('/laporan-kpi/export', [LaporanKpiController::class, 'export'])->name('laporan-kpi.export');
        Route::get('/laporan-kpi/konfigurasi', [LaporanKpiController::class, 'konfigurasi'])->name('laporan-kpi.konfigurasi');
        Route::post('/laporan-kpi/konfigurasi/simpan', [LaporanKpiController::class, 'simpanKonfigurasi'])->name('laporan-kpi.konfigurasi.simpan');
        Route::get('/laporan-tutup-kasir', [ShiftKasirController::class, 'laporan'])->name('laporan-tutup-kasir');
        Route::post('/laporan-tutup-kasir/{shiftKasir}/resend-email', [ShiftKasirController::class, 'kirimUlangEmail'])->name('laporan-tutup-kasir.resend-email');
        Route::get('/laporan-pembelian-pesanan', [LaporanPembelianController::class, 'pesanan'])->name('laporan-pembelian-pesanan');
        Route::get('/laporan-pembelian-penerimaan', [LaporanPembelianController::class, 'penerimaan'])->name('laporan-pembelian-penerimaan');
        Route::get('/laporan-pembelian-faktur', [LaporanPembelianController::class, 'faktur'])->name('laporan-pembelian-faktur');
        Route::get('/laporan-pembelian-pembayaran', [LaporanPembelianController::class, 'pembayaran'])->name('laporan-pembelian-pembayaran');
        Route::get('/laporan-pembelian-retur', [LaporanPembelianController::class, 'retur'])->name('laporan-pembelian-retur');
        Route::get('/laporan', [LaporanMenuController::class, 'index'])->name('laporan.menu');
        Route::get('/pos/tutup-kasir', [ShiftKasirController::class, 'index'])->name('pos.tutup-kasir');
        Route::post('/pos/tutup-kasir/open', [ShiftKasirController::class, 'buka'])->name('pos.tutup-kasir.open');
        Route::post('/pos/tutup-kasir/close', [ShiftKasirController::class, 'tutup'])->name('pos.tutup-kasir.close');

        Route::prefix('paket')->group(function () {
            Route::get('/list', [PaketMasterController::class, 'index'])->name('paket.list');
            Route::get('/produk-cari', [PaketMasterController::class, 'cariProdukSelect'])->name('paket.produk-cari');
            Route::post('/list', [PaketMasterController::class, 'store'])->name('paket.store');
            Route::post('/list/batch-status', [PaketMasterController::class, 'batchUpdateStatus'])->name('paket.batch-status');
            Route::put('/list/{paket}', [PaketMasterController::class, 'update'])->name('paket.update');
            Route::delete('/list/{paket}', [PaketMasterController::class, 'destroy'])->name('paket.destroy');

            Route::get('/kategori', [KategoriPaketController::class, 'index'])->name('paket.kategori');
            Route::post('/kategori', [KategoriPaketController::class, 'store'])->name('paket.kategori.store');
            Route::put('/kategori/{kategoriPaket}', [KategoriPaketController::class, 'update'])->name('paket.kategori.update');
            Route::delete('/kategori/{kategoriPaket}', [KategoriPaketController::class, 'destroy'])->name('paket.kategori.destroy');

            Route::get('/addon', [AddonController::class, 'index'])->name('paket.addon');
            Route::post('/addon', [AddonController::class, 'store'])->name('paket.addon.store');
            Route::put('/addon/{addon}', [AddonController::class, 'update'])->name('paket.addon.update');
            Route::delete('/addon/{addon}', [AddonController::class, 'destroy'])->name('paket.addon.destroy');

            Route::get('/kategori-addon', [KategoriAddonController::class, 'index'])->name('paket.kategori-addon');
            Route::post('/kategori-addon', [KategoriAddonController::class, 'store'])->name('paket.kategori-addon.store');
            Route::put('/kategori-addon/{kategoriAddon}', [KategoriAddonController::class, 'update'])->name('paket.kategori-addon.update');
            Route::delete('/kategori-addon/{kategoriAddon}', [KategoriAddonController::class, 'destroy'])->name('paket.kategori-addon.destroy');

            Route::get('/template-harga', [TemplateHargaController::class, 'index'])->name('template.harga');
            Route::post('/template-harga', [TemplateHargaController::class, 'store'])->name('template.harga.store');
            Route::put('/template-harga/{templateHarga}', [TemplateHargaController::class, 'update'])->name('template.harga.update');
            Route::delete('/template-harga/{templateHarga}', [TemplateHargaController::class, 'destroy'])->name('template.harga.destroy');
            Route::get('/template-harga/{templateHarga}/detail', [TemplateHargaController::class, 'detail'])->name('template.harga.detail');
            Route::post('/template-harga/{templateHarga}/detail', [TemplateHargaController::class, 'simpanDetail'])->name('template.harga.detail.simpan');
            Route::get('/template-harga/{templateHarga}/copy-source', [TemplateHargaController::class, 'copySource'])->name('template.harga.copy-source');
        });

        Route::get('/sales-mode', [SalesModeController::class, 'index'])->name('sales-mode');
        Route::post('/sales-mode', [SalesModeController::class, 'store'])->name('sales-mode.store');
        Route::put('/sales-mode/{salesMode}', [SalesModeController::class, 'update'])->name('sales-mode.update');
        Route::delete('/sales-mode/{salesMode}', [SalesModeController::class, 'destroy'])->name('sales-mode.destroy');

        Route::get('/promosi', [PromosiController::class, 'index'])->name('promosi');
        Route::get('/promosi/produk-cari', [PromosiController::class, 'produkCari'])->name('promosi.produk-cari');
        Route::post('/promosi/voucher', [PromosiController::class, 'storeVoucher'])->name('promosi.voucher.store');
        Route::put('/promosi/voucher/{voucherPromosi}', [PromosiController::class, 'updateVoucher'])->name('promosi.voucher.update');
        Route::delete('/promosi/voucher/{voucherPromosi}', [PromosiController::class, 'destroyVoucher'])->name('promosi.voucher.destroy');
        Route::post('/promosi/diskon-otomatis', [PromosiController::class, 'storeDiskonOtomatis'])->name('promosi.diskon.store');
        Route::put('/promosi/diskon-otomatis/{diskonOtomati}', [PromosiController::class, 'updateDiskonOtomatis'])->name('promosi.diskon.update');
        Route::delete('/promosi/diskon-otomatis/{diskonOtomati}', [PromosiController::class, 'destroyDiskonOtomatis'])->name('promosi.diskon.destroy');

        Route::get('/tracking-order', [TrackingOrderController::class, 'index'])->name('tracking-order');
        Route::put('/tracking-order/ko-check', [TrackingOrderController::class, 'updateKoCheck'])->name('tracking-order.ko-check.update');
        Route::put('/tracking-order/item-check', [TrackingOrderController::class, 'updateItemCheck'])->name('tracking-order.item-check.update');

        Route::prefix('konfigurasi')->group(function () {
            Route::get('/member-referral', [MemberController::class, 'referralSettings'])->name('konfigurasi.member-referral');
            Route::post('/member-referral/custom', [MemberController::class, 'storeCustomReferralCode'])->name('konfigurasi.member-referral.custom');
            Route::get('/member-points', [MemberController::class, 'pointSettings'])->name('konfigurasi.member-points');
            Route::post('/member-points', [MemberController::class, 'updatePointSettings'])->name('konfigurasi.member-points.update');

            Route::get('/perusahaan', function () {
                return view('pages.master.perusahaan.index');
            })->name('perusahaan.index');

            Route::prefix('perusahaan/data')->group(function () {
                Route::get('/generate-kode', [PerusahaanController::class, 'generateKode'])->name('konfigurasi.perusahaan.data.generate-kode');
                Route::get('/', [PerusahaanController::class, 'index'])->name('konfigurasi.perusahaan.data.index');
                Route::post('/', [PerusahaanController::class, 'store'])->name('konfigurasi.perusahaan.data.store');
                Route::get('/{id}', [PerusahaanController::class, 'show'])->name('konfigurasi.perusahaan.data.show');
                Route::put('/{id}', [PerusahaanController::class, 'update'])->name('konfigurasi.perusahaan.data.update');
                Route::delete('/{id}', [PerusahaanController::class, 'destroy'])->name('konfigurasi.perusahaan.data.destroy');
            });

            Route::get('/cabang', function () {
                return view('pages.master.cabang.index');
            })->name('cabang.index');

            Route::prefix('cabang/data')->group(function () {
                Route::get('/', [CabangController::class, 'index'])->name('konfigurasi.cabang.data.index');
                Route::get('/perusahaan/list', [CabangController::class, 'getPerusahaan'])->name('konfigurasi.cabang.data.perusahaan-list');
                Route::get('/sales-mode-template/list', [CabangController::class, 'getSalesModeTemplate'])->name('konfigurasi.cabang.data.sales-mode-template-list');
                Route::get('/generate-kode', [CabangController::class, 'generateKode'])->name('konfigurasi.cabang.data.generate-kode');
                Route::post('/', [CabangController::class, 'store'])->name('konfigurasi.cabang.data.store');
                Route::get('/{id}', [CabangController::class, 'show'])->name('konfigurasi.cabang.data.show');
                Route::put('/{id}', [CabangController::class, 'update'])->name('konfigurasi.cabang.data.update');
                Route::delete('/{id}', [CabangController::class, 'destroy'])->name('konfigurasi.cabang.data.destroy');
            });

            Route::get('/divisi', [DivisiController::class, 'index'])->name('konfigurasi.divisi');
            Route::post('/divisi', [DivisiController::class, 'store'])->name('konfigurasi.divisi.store');
            Route::put('/divisi/{divisi}', [DivisiController::class, 'update'])->name('konfigurasi.divisi.update');
            Route::delete('/divisi/{divisi}', [DivisiController::class, 'destroy'])->name('konfigurasi.divisi.destroy');

            Route::get('/jabatan', [JabatanController::class, 'index'])->name('konfigurasi.jabatan');
            Route::post('/jabatan', [JabatanController::class, 'store'])->name('konfigurasi.jabatan.store');
            Route::put('/jabatan/{jabatan}', [JabatanController::class, 'update'])->name('konfigurasi.jabatan.update');
            Route::delete('/jabatan/{jabatan}', [JabatanController::class, 'destroy'])->name('konfigurasi.jabatan.destroy');
            Route::get('/jabatan/{jabatan}/tracking-ko', [JabatanController::class, 'trackingKo'])->name('konfigurasi.jabatan.tracking-ko');
            Route::put('/jabatan/{jabatan}/tracking-ko', [JabatanController::class, 'updateTrackingKo'])->name('konfigurasi.jabatan.tracking-ko.update');

            Route::get('/tracking', [TrackingReferenceController::class, 'index'])->name('konfigurasi.tracking');
            Route::post('/tracking', [TrackingReferenceController::class, 'store'])->name('konfigurasi.tracking.store');
            Route::put('/tracking/{tracking}', [TrackingReferenceController::class, 'update'])->name('konfigurasi.tracking.update');
            Route::delete('/tracking/{tracking}', [TrackingReferenceController::class, 'destroy'])->name('konfigurasi.tracking.destroy');

            Route::get('/studio', function () {
                return view('pages.master.studio.index');
            })->name('konfigurasi.studio');

            Route::prefix('studio/data')->group(function () {
                Route::get('/', [StudioController::class, 'index'])->name('konfigurasi.studio.data.index');
                Route::get('/cabang/list', [StudioController::class, 'getCabang'])->name('konfigurasi.studio.data.cabang-list');
                Route::get('/tema-studio/list', [StudioController::class, 'getTemaStudio'])->name('konfigurasi.studio.data.tema-studio-list');
                Route::post('/', [StudioController::class, 'store'])->name('konfigurasi.studio.data.store');
                Route::get('/{id}', [StudioController::class, 'show'])->name('konfigurasi.studio.data.show');
                Route::put('/{id}', [StudioController::class, 'update'])->name('konfigurasi.studio.data.update');
                Route::post('/{id}/move', [StudioController::class, 'move'])->name('konfigurasi.studio.data.move');
                Route::delete('/{id}', [StudioController::class, 'destroy'])->name('konfigurasi.studio.data.destroy');
            });

            Route::get('/karyawan', [KaryawanController::class, 'index'])->name('konfigurasi.karyawan');
            Route::get('/karyawan/create', [KaryawanController::class, 'create'])->name('konfigurasi.karyawan.create');
            Route::post('/karyawan', [KaryawanController::class, 'store'])->name('konfigurasi.karyawan.store');
            Route::get('/karyawan/{karyawan}/edit', [KaryawanController::class, 'edit'])->name('konfigurasi.karyawan.edit');
            Route::put('/karyawan/{karyawan}', [KaryawanController::class, 'update'])->name('konfigurasi.karyawan.update');
            Route::delete('/karyawan/{karyawan}', [KaryawanController::class, 'destroy'])->name('konfigurasi.karyawan.destroy');

            Route::get('/api-klien', [ApiKlienController::class, 'index'])->name('konfigurasi.api-klien');
            Route::post('/api-klien', [ApiKlienController::class, 'store'])->name('konfigurasi.api-klien.store');
            Route::put('/api-klien/{apiKlien}', [ApiKlienController::class, 'update'])->name('konfigurasi.api-klien.update');
            Route::post('/api-klien/{apiKlien}/token-baru', [ApiKlienController::class, 'tokenBaru'])->name('konfigurasi.api-klien.token');
            Route::delete('/api-klien/{apiKlien}', [ApiKlienController::class, 'destroy'])->name('konfigurasi.api-klien.destroy');
            Route::get('/role-karyawan', [RoleUserController::class, 'index'])->name('konfigurasi.role-karyawan');
            Route::get('/role-karyawan/create', [RoleUserController::class, 'create'])->name('konfigurasi.role-karyawan.create');
            Route::post('/role-karyawan', [RoleUserController::class, 'store'])->name('konfigurasi.role-karyawan.store');
            Route::get('/role-karyawan/{role}/edit', [RoleUserController::class, 'edit'])->name('konfigurasi.role-karyawan.edit');
            Route::put('/role-karyawan/{role}', [RoleUserController::class, 'update'])->name('konfigurasi.role-karyawan.update');
            Route::delete('/role-karyawan/{role}', [RoleUserController::class, 'destroy'])->name('konfigurasi.role-karyawan.destroy');
        });

        // Modul Purchasing & Procurement (area terpisah, session & auth sama dengan POS).
        Route::prefix('procurement')->name('procurement.')->group(function () {
            Route::get('/', [ProcurementHomeController::class, 'index'])->name('home');

            Route::get('/pr', [PurchaseRequestController::class, 'index'])->name('pr.index');
            Route::get('/pr/tracking', [PurchaseRequestController::class, 'tracking'])->name('pr.tracking');
            Route::get('/pr/baru', [PurchaseRequestController::class, 'create'])->name('pr.create');
            Route::post('/pr', [PurchaseRequestController::class, 'store'])->name('pr.store');
            Route::get('/pr/produk-cari', [PurchaseRequestController::class, 'produkCari'])->name('pr.produk-cari');
            Route::get('/pr/produk-dari-supplier', [PurchaseRequestController::class, 'produkDariSupplier'])->name('pr.produk-dari-supplier');
            Route::get('/pr/jalur', [PurchaseRequestController::class, 'jalur'])->name('pr.jalur');
            Route::get('/pr/{permintaanBarang}', [PurchaseRequestController::class, 'show'])->name('pr.show');
            Route::get('/pr/{permintaanBarang}/ubah', [PurchaseRequestController::class, 'edit'])->name('pr.edit');
            Route::put('/pr/{permintaanBarang}', [PurchaseRequestController::class, 'update'])->name('pr.update');
            Route::post('/pr/{permintaanBarang}/ajukan', [PurchaseRequestController::class, 'ajukan'])->name('pr.ajukan');
            Route::post('/pr/{permintaanBarang}/batalkan', [PurchaseRequestController::class, 'batalkan'])->name('pr.batalkan');
            Route::post('/pr/{permintaanBarang}/tutup', [PurchaseRequestController::class, 'tutup'])->name('pr.tutup');
            Route::post('/pr/{permintaanBarang}/duplikat', [PurchaseRequestController::class, 'duplikat'])->name('pr.duplikat');
            Route::get('/lampiran/{lampiran}', [PurchaseRequestController::class, 'unduhLampiran'])->name('lampiran.download');

            Route::get('/approval', [ApprovalController::class, 'index'])->name('approval.index');
            Route::post('/pr/{permintaanBarang}/setujui', [ApprovalController::class, 'setujui'])->name('pr.setujui');
            Route::post('/pr/{permintaanBarang}/tolak', [ApprovalController::class, 'tolak'])->name('pr.tolak');
            Route::post('/pr/{permintaanBarang}/revisi', [ApprovalController::class, 'revisi'])->name('pr.revisi');

            Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
            Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
            Route::post('/notifikasi/{id}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');

            Route::get('/vendor', [VendorController::class, 'index'])->name('vendor.index');
            Route::post('/vendor', [VendorController::class, 'store'])->name('vendor.store');
            Route::get('/vendor/{pemasok}', [VendorController::class, 'show'])->name('vendor.show');
            Route::put('/vendor/{pemasok}', [VendorController::class, 'update'])->name('vendor.update');

            Route::get('/po', [PurchaseOrderController::class, 'index'])->name('po.index');
            Route::get('/po/antrean', [PurchaseOrderController::class, 'antrean'])->name('po.antrean');
            Route::get('/po/bandingkan', [PurchaseOrderController::class, 'bandingkan'])->name('po.bandingkan');
            Route::get('/po/produk-cari', [PurchaseOrderController::class, 'produkCari'])->name('po.produk-cari');
            Route::post('/po/tautkan', [PurchaseOrderController::class, 'tautkan'])->name('po.tautkan');
            Route::post('/po', [PurchaseOrderController::class, 'store'])->name('po.store');
            Route::get('/po/{pesananPembelian}', [PurchaseOrderController::class, 'show'])->name('po.show');
            Route::get('/po/{pesananPembelian}/ubah', [PurchaseOrderController::class, 'edit'])->name('po.edit');
            Route::put('/po/{pesananPembelian}', [PurchaseOrderController::class, 'update'])->name('po.update');
            Route::post('/po/{pesananPembelian}/terbitkan', [PurchaseOrderController::class, 'terbitkan'])->name('po.terbitkan');
            Route::post('/po/{pesananPembelian}/batalkan', [PurchaseOrderController::class, 'batalkan'])->name('po.batalkan');
            Route::post('/po/{pesananPembelian}/revisi', [PurchaseOrderController::class, 'revisi'])->name('po.revisi');
            Route::get('/po/{pesananPembelian}/pdf', [PurchaseOrderController::class, 'pdf'])->name('po.pdf');
            Route::get('/po/{pesananPembelian}/bukti', [PurchaseOrderController::class, 'bukti'])->name('po.bukti');

            Route::get('/gr', [GoodsReceiptController::class, 'index'])->name('gr.index');
            Route::get('/gr/po/{pesananPembelian}/terima', [GoodsReceiptController::class, 'create'])->name('gr.create');
            Route::post('/gr/po/{pesananPembelian}', [GoodsReceiptController::class, 'store'])->name('gr.store');
            Route::get('/gr/{penerimaanBarang}', [GoodsReceiptController::class, 'show'])->name('gr.show');

            Route::get('/tagihan', [TagihanController::class, 'index'])->name('tagihan.index');
            Route::get('/tagihan/baru', [TagihanController::class, 'pilihPo'])->name('tagihan.pilih-po');
            Route::get('/tagihan/po/{pesananPembelian}', [TagihanController::class, 'create'])->name('tagihan.create');
            Route::post('/tagihan/po/{pesananPembelian}', [TagihanController::class, 'store'])->name('tagihan.store');
            Route::get('/tagihan/{fakturPembelian}', [TagihanController::class, 'show'])->name('tagihan.show');
            Route::get('/tagihan/{fakturPembelian}/pdf', [TagihanController::class, 'pdf'])->name('tagihan.pdf');
            Route::post('/tagihan/{fakturPembelian}/bayar', [TagihanController::class, 'bayar'])->name('tagihan.bayar');
            Route::post('/tagihan/{fakturPembelian}/batalkan', [TagihanController::class, 'batalFaktur'])->name('tagihan.batalkan');
            Route::post('/pembayaran/{pembayaranPembelian}/batalkan', [TagihanController::class, 'batalBayar'])->name('tagihan.batal-bayar');

            Route::get('/retur', [ProcurementReturController::class, 'index'])->name('retur.index');
            Route::get('/retur/gr/{penerimaanBarang}', [ProcurementReturController::class, 'create'])->name('retur.create');
            Route::post('/retur/gr/{penerimaanBarang}', [ProcurementReturController::class, 'store'])->name('retur.store');
            Route::get('/retur/{returPembelian}', [ProcurementReturController::class, 'show'])->name('retur.show');
            Route::get('/retur/{returPembelian}/pdf', [ProcurementReturController::class, 'pdf'])->name('retur.pdf');
            Route::post('/retur/{returPembelian}/batalkan', [ProcurementReturController::class, 'batal'])->name('retur.batal');
            Route::post('/gr/{penerimaanBarang}/batalkan', [GoodsReceiptController::class, 'batalkan'])->name('gr.batalkan');
            Route::get('/gr/{penerimaanBarang}/foto/{jenis}', [GoodsReceiptController::class, 'foto'])->whereIn('jenis', ['surat-jalan', 'barang'])->name('gr.foto');

            Route::get('/distribusi', [DistribusiController::class, 'index'])->name('distribusi.index');
            Route::get('/distribusi/terima-barang', [DistribusiController::class, 'terimaBarang'])->name('distribusi.terima');
            Route::get('/distribusi/pr/{permintaanBarang}/baru', [DistribusiController::class, 'create'])->name('distribusi.create');
            Route::post('/distribusi/pr/{permintaanBarang}', [DistribusiController::class, 'store'])->name('distribusi.store');
            Route::get('/distribusi/{distribusi}', [DistribusiController::class, 'show'])->name('distribusi.show');
            Route::post('/distribusi/{distribusi}/kirim', [DistribusiController::class, 'kirim'])->name('distribusi.kirim');
            Route::post('/distribusi/{distribusi}/konfirmasi', [DistribusiController::class, 'konfirmasi'])->name('distribusi.konfirmasi');
            Route::post('/distribusi/{distribusi}/batalkan', [DistribusiController::class, 'batalkan'])->name('distribusi.batalkan');

            Route::get('/stok', [ProcurementStokController::class, 'index'])->name('stok.index');
            Route::get('/stok-supplies', [ProcurementStokController::class, 'supplies'])->name('stok.supplies');
            Route::post('/stok/batas', [ProcurementStokController::class, 'simpanBatas'])->name('stok.batas');
            Route::get('/stok/kartu/{produk}', [ProcurementStokController::class, 'kartu'])->name('stok.kartu');

            Route::get('/import', [ProcurementImportController::class, 'index'])->name('import.index');
            Route::get('/import/template/{jenis}', [ProcurementImportController::class, 'template'])->name('import.template');
            Route::post('/import/unggah', [ProcurementImportController::class, 'unggah'])->name('import.unggah');
            Route::get('/import/{token}', [ProcurementImportController::class, 'preview'])->name('import.preview');
            Route::post('/import/{token}/proses', [ProcurementImportController::class, 'proses'])->name('import.proses');
            Route::get('/import/{token}/hasil', [ProcurementImportController::class, 'hasil'])->name('import.hasil');

            Route::get('/laporan', [ProcurementLaporanController::class, 'index'])->name('laporan.index');
            Route::get('/laporan/{kode}', [ProcurementLaporanController::class, 'show'])->name('laporan.show');
            Route::get('/laporan/{kode}/ekspor/{format}', [ProcurementLaporanController::class, 'export'])->name('laporan.export');

            Route::get('/budget', [ProcurementBudgetController::class, 'index'])->name('budget.index');
            Route::post('/budget', [ProcurementBudgetController::class, 'store'])->name('budget.store');
            Route::post('/budget/salin', [ProcurementBudgetController::class, 'salin'])->name('budget.salin');
            Route::put('/budget/{budget}', [ProcurementBudgetController::class, 'update'])->name('budget.update');
            Route::delete('/budget/{budget}', [ProcurementBudgetController::class, 'destroy'])->name('budget.destroy');

            Route::get('/pengaturan', [ProcurementPengaturanController::class, 'index'])->name('pengaturan.index');
            Route::post('/pengaturan/departemen', [ProcurementPengaturanController::class, 'simpanDepartemen'])->name('pengaturan.departemen.store');
            Route::put('/pengaturan/departemen/{departemen}', [ProcurementPengaturanController::class, 'ubahDepartemen'])->name('pengaturan.departemen.update');
            Route::delete('/pengaturan/departemen/{departemen}', [ProcurementPengaturanController::class, 'hapusDepartemen'])->name('pengaturan.departemen.destroy');
            Route::post('/pengaturan/kategori-budget', [ProcurementPengaturanController::class, 'simpanKategori'])->name('pengaturan.kategori.store');
            Route::put('/pengaturan/kategori-budget/{kategoriBudget}', [ProcurementPengaturanController::class, 'ubahKategori'])->name('pengaturan.kategori.update');
            Route::delete('/pengaturan/kategori-budget/{kategoriBudget}', [ProcurementPengaturanController::class, 'hapusKategori'])->name('pengaturan.kategori.destroy');
            Route::post('/pengaturan/aturan-approval', [ProcurementPengaturanController::class, 'simpanAturan'])->name('pengaturan.aturan.store');
            Route::put('/pengaturan/aturan-approval/{aturanApproval}', [ProcurementPengaturanController::class, 'ubahAturan'])->name('pengaturan.aturan.update');
            Route::put('/pengaturan/perusahaan/{perusahaan}', [ProcurementPengaturanController::class, 'ubahKodePo'])->name('pengaturan.perusahaan.update');
            Route::delete('/pengaturan/aturan-approval/{aturanApproval}', [ProcurementPengaturanController::class, 'hapusAturan'])->name('pengaturan.aturan.destroy');
        });

        Route::prefix('persediaan')->group(function () {
            Route::get('/barang-jasa', [BarangJasaController::class, 'index'])->name('persediaan.barang-jasa');
            Route::post('/barang-jasa', [BarangJasaController::class, 'store'])->name('persediaan.barang-jasa.store');
            Route::post('/barang-jasa/batch-update', [BarangJasaController::class, 'batchUpdate'])->name('persediaan.barang-jasa.batch-update');
            Route::put('/barang-jasa/{barangJasa}', [BarangJasaController::class, 'update'])->name('persediaan.barang-jasa.update');
            Route::delete('/barang-jasa/{barangJasa}', [BarangJasaController::class, 'destroy'])->name('persediaan.barang-jasa.destroy');

            Route::get('/satuan', [SatuanController::class, 'index'])->name('persediaan.satuan');
            Route::post('/satuan', [SatuanController::class, 'store'])->name('persediaan.satuan.store');
            Route::put('/satuan/{satuan}', [SatuanController::class, 'update'])->name('persediaan.satuan.update');
            Route::delete('/satuan/{satuan}', [SatuanController::class, 'destroy'])->name('persediaan.satuan.destroy');

            Route::get('/golongan', [GolonganController::class, 'index'])->name('persediaan.golongan');
            Route::post('/golongan', [GolonganController::class, 'store'])->name('persediaan.golongan.store');
            Route::put('/golongan/{golongan}', [GolonganController::class, 'update'])->name('persediaan.golongan.update');
            Route::delete('/golongan/{golongan}', [GolonganController::class, 'destroy'])->name('persediaan.golongan.destroy');

            Route::get('/stok', [StokController::class, 'index'])->name('persediaan.stok');
            Route::get('/stok/penyesuaian', [StokPenyesuaianController::class, 'index'])->name('persediaan.stok.penyesuaian');
            Route::get('/stok/penyesuaian/create', [StokPenyesuaianController::class, 'create'])->name('persediaan.stok.penyesuaian.create');
            Route::get('/stok/penyesuaian/produk-cari', [StokPenyesuaianController::class, 'searchProduk'])->name('persediaan.stok.penyesuaian.produk-cari');
            Route::get('/stok/penyesuaian/{penyesuaian}', [StokPenyesuaianController::class, 'show'])->name('persediaan.stok.penyesuaian.show');
            Route::get('/stok/penyesuaian/{penyesuaian}/edit', [StokPenyesuaianController::class, 'edit'])->name('persediaan.stok.penyesuaian.edit');
            Route::post('/stok/penyesuaian', [StokPenyesuaianController::class, 'store'])->name('persediaan.stok.penyesuaian.store');
            Route::put('/stok/penyesuaian/{penyesuaian}', [StokPenyesuaianController::class, 'update'])->name('persediaan.stok.penyesuaian.update');
            Route::delete('/stok/penyesuaian/{penyesuaian}', [StokPenyesuaianController::class, 'destroy'])->name('persediaan.stok.penyesuaian.destroy');
        });

        Route::prefix('permintaan-barang')->group(function () {
            Route::get('/', [PermintaanBarangController::class, 'index'])->name('permintaan-barang.index');
            Route::get('/create', [PermintaanBarangController::class, 'create'])->name('permintaan-barang.create');
            Route::post('/', [PermintaanBarangController::class, 'store'])->name('permintaan-barang.store');
            Route::get('/{permintaanBarang}', [PermintaanBarangController::class, 'show'])->name('permintaan-barang.show');
            Route::get('/{permintaanBarang}/pdf', [PermintaanBarangController::class, 'pdf'])->name('permintaan-barang.pdf');
            Route::get('/{permintaanBarang}/edit', [PermintaanBarangController::class, 'edit'])->name('permintaan-barang.edit');
            Route::put('/{permintaanBarang}', [PermintaanBarangController::class, 'update'])->name('permintaan-barang.update');
            Route::delete('/{permintaanBarang}', [PermintaanBarangController::class, 'destroy'])->name('permintaan-barang.destroy');
        });

        Route::prefix('pemasok')->group(function () {
            Route::get('/', [PemasokController::class, 'index'])->name('pemasok.index');
            Route::get('/create', [PemasokController::class, 'create'])->name('pemasok.create');
            Route::post('/', [PemasokController::class, 'store'])->name('pemasok.store');
            Route::get('/{id}/edit', [PemasokController::class, 'edit'])->name('pemasok.edit');
            Route::put('/{id}', [PemasokController::class, 'update'])->name('pemasok.update');
            Route::delete('/{id}', [PemasokController::class, 'destroy'])->name('pemasok.destroy');
        });

        Route::prefix('pembelian')->group(function () {
            Route::get('/pesanan', fn () => redirect()->route('procurement.po.index'))->name('pembelian.pesanan');
            Route::get('/pesanan/create', [PesananPembelianController::class, 'create'])->name('pembelian.pesanan.create');
            Route::get('/pesanan/permintaan-options', [PesananPembelianController::class, 'permintaanOptions'])->name('pembelian.pesanan.permintaan-options');
            Route::get('/pesanan/permintaan/{permintaanBarang}', [PesananPembelianController::class, 'permintaanShow'])->name('pembelian.pesanan.permintaan-show');
            Route::post('/pesanan', [PesananPembelianController::class, 'store'])->name('pembelian.pesanan.store');
            Route::get('/pesanan/{pesananPembelian}', [PesananPembelianController::class, 'show'])->name('pembelian.pesanan.show');
            Route::get('/pesanan/{pesananPembelian}/pdf', [PesananPembelianController::class, 'pdf'])->name('pembelian.pesanan.pdf');
            Route::get('/pesanan/{pesananPembelian}/edit', [PesananPembelianController::class, 'edit'])->name('pembelian.pesanan.edit');
            Route::put('/pesanan/{pesananPembelian}', [PesananPembelianController::class, 'update'])->name('pembelian.pesanan.update');
            Route::delete('/pesanan/{pesananPembelian}', [PesananPembelianController::class, 'destroy'])->name('pembelian.pesanan.destroy');
            Route::post('/pesanan/{pesananPembelian}/close', [PesananPembelianController::class, 'close'])->name('pembelian.pesanan.close');

            Route::get('/penerimaan', fn () => redirect()->route('procurement.gr.index'))->name('pembelian.penerimaan');
            Route::get('/penerimaan/create', [PenerimaanBarangController::class, 'create'])->name('pembelian.penerimaan.create');
            Route::post('/penerimaan', [PenerimaanBarangController::class, 'store'])->name('pembelian.penerimaan.store');
            Route::get('/penerimaan/{penerimaanBarang}', [PenerimaanBarangController::class, 'show'])->name('pembelian.penerimaan.show');
            Route::get('/penerimaan/{penerimaanBarang}/pdf', [PenerimaanBarangController::class, 'pdf'])->name('pembelian.penerimaan.pdf');

            Route::get('/faktur', fn () => redirect()->route('procurement.tagihan.index'))->name('pembelian.faktur');
            Route::get('/faktur/create', [FakturPembelianController::class, 'create'])->name('pembelian.faktur.create');
            Route::post('/faktur', [FakturPembelianController::class, 'store'])->name('pembelian.faktur.store');
            Route::get('/faktur/{fakturPembelian}', [FakturPembelianController::class, 'show'])->name('pembelian.faktur.show');
            Route::get('/faktur/{fakturPembelian}/pdf', [FakturPembelianController::class, 'pdf'])->name('pembelian.faktur.pdf');

            Route::get('/pembayaran', fn () => redirect()->route('procurement.tagihan.index'))->name('pembelian.pembayaran');
            Route::post('/pembayaran', [PembayaranPembelianController::class, 'store'])->name('pembelian.pembayaran.store');
            Route::get('/pembayaran/{pembayaranPembelian}', [PembayaranPembelianController::class, 'show'])->name('pembelian.pembayaran.show');
            Route::get('/pembayaran/{pembayaranPembelian}/pdf', [PembayaranPembelianController::class, 'pdf'])->name('pembelian.pembayaran.pdf');

            Route::get('/retur', fn () => redirect()->route('procurement.retur.index'))->name('pembelian.retur');
            Route::get('/retur/create', [ReturPembelianController::class, 'create'])->name('pembelian.retur.create');
            Route::post('/retur', [ReturPembelianController::class, 'store'])->name('pembelian.retur.store');
            Route::get('/retur/{returPembelian}', [ReturPembelianController::class, 'show'])->name('pembelian.retur.show');
            Route::get('/retur/{returPembelian}/pdf', [ReturPembelianController::class, 'pdf'])->name('pembelian.retur.pdf');

            Route::get('/kategori-pemasok', function () {
                return view('pembelian.kategori-pemasok');
            })->name('pembelian.kategori-pemasok');
        });

        Route::get('/coa', function () {
            return view('coa');
        })->name('coa');

        Route::get('/tax', function () {
            return view('tax');
        })->name('tax');

        Route::get('/metode-pembayaran', [MetodePembayaranController::class, 'index'])->name('metode-pembayaran');
        Route::post('/metode-pembayaran', [MetodePembayaranController::class, 'store'])->name('metode-pembayaran.store');
        Route::put('/metode-pembayaran/{metodePembayaran}', [MetodePembayaranController::class, 'update'])->name('metode-pembayaran.update');
        Route::delete('/metode-pembayaran/{metodePembayaran}', [MetodePembayaranController::class, 'destroy'])->name('metode-pembayaran.destroy');

        Route::get('/pekerjaan-dg', [PekerjaanDgController::class, 'index'])->name('pekerjaan-dg');
        Route::post('/pekerjaan-dg/mark-done', [PekerjaanDgController::class, 'markDone'])->name('pekerjaan-dg.mark-done');

        Route::get('/daftar-qc', [DaftarQcController::class, 'index'])->name('daftar-qc');

        Route::get('/antrian-studio', [StudioAntrianController::class, 'index'])->name('antrian-studio');
        Route::get('/antrian-studio/board', [StudioAntrianController::class, 'board'])->name('antrian-studio.board');
        Route::get('/antrian-studio/stream', [StudioAntrianController::class, 'stream'])->name('antrian-studio.stream');
        Route::get('/antrian-studio/display/customer', [StudioAntrianController::class, 'customerDisplay'])->name('antrian-studio.display.customer');
        Route::get('/antrian-studio/display/customer/board', [StudioAntrianController::class, 'customerBoard'])->name('antrian-studio.display.customer.board');
        Route::get('/antrian-studio/display/customer/stream', [StudioAntrianController::class, 'customerStream'])->name('antrian-studio.display.customer.stream');
        Route::get('/antrian-studio/audio-announcer', [StudioAntrianController::class, 'audioAnnouncer'])->name('antrian-studio.audio-announcer');
        Route::get('/antrian-studio/audio-announcer/board', [StudioAntrianController::class, 'audioBoard'])->name('antrian-studio.audio-announcer.board');
        Route::get('/antrian-studio/audio-announcer/stream', [StudioAntrianController::class, 'audioStream'])->name('antrian-studio.audio-announcer.stream');
        Route::post('/antrian-studio/{antrianStudio}/call', [StudioAntrianController::class, 'panggil'])->name('antrian-studio.call');
        Route::post('/antrian-studio/{antrianStudio}/start', [StudioAntrianController::class, 'start'])->name('antrian-studio.start');
        Route::post('/antrian-studio/{antrianStudio}/end', [StudioAntrianController::class, 'end'])->name('antrian-studio.end');
        Route::post('/antrian-studio/tugas/{antrianStudioTugas}/toggle', [StudioAntrianController::class, 'toggleTugas'])->name('antrian-studio.tugas.toggle');
        Route::get('/antrian-studio/{antrianStudio}/tracking-detail', [StudioAntrianController::class, 'trackingDetail'])->name('antrian-studio.tracking-detail');
        Route::post('/antrian-studio/{antrianStudio}/tracking-item-check', [StudioAntrianController::class, 'updateTrackingItemCheck'])->name('antrian-studio.tracking-item-check');

        Route::get('/konfirmasi', [KonfirmasiController::class, 'index'])->name('konfirmasi');
        Route::put('/konfirmasi/ko-check', [KonfirmasiController::class, 'updateKoStep'])->name('konfirmasi.ko-check.update');

        Route::get('/documentation', function () {
            return view('documentation');
        })->name('documentation');

        Route::get('/support', function () {
            return view('support');
        })->name('support');

        Route::get('/sync-control', [SyncControlController::class, 'index'])->name('sync-control');
        Route::post('/sync-control/manual-push', [SyncControlController::class, 'manualPush'])->name('sync-control.manual-push');
        Route::post('/sync-control/manual-bootstrap', [SyncControlController::class, 'manualBootstrap'])->name('sync-control.manual-bootstrap');
    });
});
