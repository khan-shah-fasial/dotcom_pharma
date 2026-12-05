-- Indexes on product_id for tables the storefront looks up per product.
-- Fixes the slow search page (~17 s on staging): its sidebar counts re-scanned
-- product_stocks and product_translations for every product_categories row.
--
-- Structure only: adds indexes, no rows are changed.
-- Same change as database/migrations/2026_12_05_000001_add_product_id_indexes.php
-- (use one or the other; the migration skips indexes that already exist).
--
-- Run once. If a line says "Duplicate key name", that index is already there: skip it.

ALTER TABLE `product_stocks`       ADD INDEX `product_stocks_product_id_index` (`product_id`);
ALTER TABLE `product_translations` ADD INDEX `product_translations_product_id_index` (`product_id`);
ALTER TABLE `product_categories`   ADD INDEX `product_categories_product_id_index` (`product_id`);
ALTER TABLE `product_taxes`        ADD INDEX `product_taxes_product_id_index` (`product_id`);
