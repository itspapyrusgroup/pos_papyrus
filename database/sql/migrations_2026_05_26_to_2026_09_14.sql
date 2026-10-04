-- Jalankan setelah memilih database aplikasi yang benar, mis. db_pospapyrus.
-- Script ini idempoten: kolom dan foreign key yang sudah ada akan dilewati.
-- Tidak ada perintah DROP COLUMN; data yang ada tetap aman.

-- 2026_05_26_000001_add_fotografer_cs_to_pesanan_penjualan
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan' AND COLUMN_NAME = 'fotografer_user_id') = 0,
    'ALTER TABLE `pesanan_penjualan` ADD COLUMN `fotografer_user_id` BIGINT UNSIGNED NULL AFTER `spv_user_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan' AND CONSTRAINT_NAME = 'pesanan_penjualan_fotografer_user_id_foreign') = 0,
    'ALTER TABLE `pesanan_penjualan` ADD CONSTRAINT `pesanan_penjualan_fotografer_user_id_foreign` FOREIGN KEY (`fotografer_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2026_05_26_000003_update_cs_columns_to_separate
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan' AND COLUMN_NAME = 'cs_user_id') = 0,
    'ALTER TABLE `pesanan_penjualan` ADD COLUMN `cs_user_id` BIGINT UNSIGNED NULL AFTER `fotografer_user_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan' AND CONSTRAINT_NAME = 'pesanan_penjualan_cs_user_id_foreign') = 0,
    'ALTER TABLE `pesanan_penjualan` ADD CONSTRAINT `pesanan_penjualan_cs_user_id_foreign` FOREIGN KEY (`cs_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2026_08_30_000001_add_custom_paket_items_to_pesanan_penjualan_item
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan_item' AND COLUMN_NAME = 'custom_paket_items') = 0,
    'ALTER TABLE `pesanan_penjualan_item` ADD COLUMN `custom_paket_items` JSON NULL AFTER `paket_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2026_08_30_000002_add_warna_header_to_cabang_table
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cabang' AND COLUMN_NAME = 'warna_header') = 0,
    'ALTER TABLE `cabang` ADD COLUMN `warna_header` VARCHAR(30) NULL AFTER `struk_footer`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2026_09_09_000001_add_permission_input_order
INSERT INTO `permissions` (`kode`, `modul`, `aksi`, `label`, `created_at`, `updated_at`)
VALUES
    ('pos.input_order.read', 'pos.input_order', 'read', 'Lihat Input Order', NOW(), NOW()),
    ('pos.input_order.create', 'pos.input_order', 'create', 'Simpan Input Order', NOW(), NOW())
ON DUPLICATE KEY UPDATE
    `modul` = VALUES(`modul`), `aksi` = VALUES(`aksi`), `label` = VALUES(`label`), `updated_at` = VALUES(`updated_at`);

INSERT INTO `permission_role` (`role_id`, `permission_id`)
SELECT `r`.`id`, `p`.`id` FROM `roles` AS `r`
JOIN `permissions` AS `p` ON `p`.`kode` IN ('pos.input_order.read', 'pos.input_order.create')
WHERE `r`.`nama` = 'Super Admin'
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`), `permission_id` = VALUES(`permission_id`);

-- 2026_09_09_000002_add_catatan_and_cabang_id_to_pesanan_penjualan_item
SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan_item' AND COLUMN_NAME = 'cabang_id') = 0,
    'ALTER TABLE `pesanan_penjualan_item` ADD COLUMN `cabang_id` BIGINT UNSIGNED NULL AFTER `pesanan_penjualan_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan_item' AND CONSTRAINT_NAME = 'pesanan_penjualan_item_cabang_id_foreign') = 0,
    'ALTER TABLE `pesanan_penjualan_item` ADD CONSTRAINT `pesanan_penjualan_item_cabang_id_foreign` FOREIGN KEY (`cabang_id`) REFERENCES `cabang` (`id`) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan_penjualan_item' AND COLUMN_NAME = 'catatan') = 0,
    'ALTER TABLE `pesanan_penjualan_item` ADD COLUMN `catatan` VARCHAR(255) NULL AFTER `subtotal`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2026_09_14_000001_add_permission_override_price
INSERT INTO `permissions` (`kode`, `modul`, `aksi`, `label`, `created_at`, `updated_at`)
VALUES
    ('pos.transaksi.override_price', 'pos.transaksi', 'authorize', 'Otorisasi Perubahan Harga POS', NOW(), NOW()),
    ('laporan.customer.read', 'laporan.customer', 'read', 'Lihat Laporan Customer', NOW(), NOW())
ON DUPLICATE KEY UPDATE
    `modul` = VALUES(`modul`), `aksi` = VALUES(`aksi`), `label` = VALUES(`label`), `updated_at` = VALUES(`updated_at`);

INSERT INTO `permission_role` (`role_id`, `permission_id`)
SELECT `r`.`id`, `p`.`id` FROM `roles` AS `r`
JOIN `permissions` AS `p` ON `p`.`kode` IN ('pos.transaksi.override_price', 'laporan.customer.read')
WHERE `r`.`nama` = 'Super Admin'
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`), `permission_id` = VALUES(`permission_id`);
