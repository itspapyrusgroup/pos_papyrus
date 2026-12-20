<?php

return [
    // Format nomor PO. Token: {YYMMDD}, {URUT} (reset per hari per badan usaha), {KODE} (perusahaan.kode_po, fallback perusahaan.kode).
    'format_po' => env('PROCUREMENT_FORMAT_PO', '{YYMMDD}/{URUT}/{KODE}'),

    'ppn_persen' => 11,

    // Toleransi kelebihan penerimaan terhadap qty PO (persen). 0 = tidak boleh lebih.
    'toleransi_terima_persen' => (float) env('PROCUREMENT_TOLERANSI_TERIMA', 0),

    // Term of Payment yang tersedia: kode => [label, hari jatuh tempo].
    'top' => [
        'CASH' => ['Cash', 0],
        'COD' => ['COD', 0],
        'NET7' => ['NET 7', 7],
        'NET14' => ['NET 14', 14],
        'NET30' => ['NET 30', 30],
    ],

    'tipe_vendor' => ['SUPPLIER' => 'Supplier Tetap', 'TOKO_LOKAL' => 'Toko Lokal', 'MARKETPLACE' => 'Marketplace'],

    // Masa berlaku tautan PDF PO yang dibagikan lewat WhatsApp (hari).
    'tautan_po_hari' => 14,

    // Perilaku bila melewati pagu budget: 'warn' = hanya peringatan; 'block' = ditolak kecuali user punya izin procurement.budget.override.
    'budget_mode' => env('PROCUREMENT_BUDGET_MODE', 'warn'),

    // Import spreadsheet: nama "supplier" yang sebenarnya bukan supplier (placeholder) dan nama marketplace.
    'import' => [
        'supplier_abaikan' => ['online', 'xyz', 'lainnya', 'lain', 'lainlain', 'umum', 'cash', 'tunai', 'tidakada', '-', 'na', 'tba', 'tbd'],
        'marketplace' => ['shopee', 'tokopedia', 'lazada', 'blibli', 'tiktokshop', 'bukalapak'],
    ],

    // Hanya role ini (selain Super Admin) yang boleh membuat, mengubah, dan mengajukan PR. Dicocokkan tanpa memperhatikan huruf besar/kecil/spasi/simbol.
    'pr_pengaju_roles' => array_filter(array_map('trim', explode(',', (string) env('PROCUREMENT_PR_ROLES', 'SPV Front,SPV Produksi,Manager Area')))),

    // PR yang diajukan role ini wajib lebih dulu disetujui oleh role "approver awal" (Manager Area) sebelum jenjang berdasarkan nominal.
    'pr_spv_roles' => array_filter(array_map('trim', explode(',', (string) env('PROCUREMENT_PR_SPV_ROLES', 'SPV Front,SPV Produksi')))),
    'pr_approver_awal_role' => env('PROCUREMENT_PR_APPROVER_AWAL', 'Manager Area'),

    // Menu POS lama (Permintaan Barang, Pesanan, Penerimaan, Pemasok, Faktur, Pembayaran, Retur, Kategori Pemasok) kembar dengan modul Purchasing → disembunyikan.
    'tampilkan_menu_lama' => (bool) env('PROCUREMENT_TAMPILKAN_MENU_LAMA', false),

    // Faktur supplier: selisih harga terhadap PO di atas persen ini wajib diberi alasan.
    'toleransi_selisih_harga_persen' => (float) env('PROCUREMENT_TOLERANSI_HARGA', 2),
];
