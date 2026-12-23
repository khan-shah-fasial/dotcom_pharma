-- Remember which Discount Master offer each order line used, so the invoice prints it under
-- Batchwise or Productwise even if the offer is changed or deleted later.
--
-- Structure only: adds two empty columns, no rows are changed. Older lines stay empty and print
-- as before. Same change as database/migrations/2026_12_23_000001_add_discount_master_to_order_details.php
-- (use one or the other; the migration skips columns that already exist).
--
-- Run once. If it says "Duplicate column name", it has already been run.

ALTER TABLE `order_details`
  ADD COLUMN `discount_master_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `discount_amount`,
  ADD COLUMN `discount_master_type` VARCHAR(20) NULL DEFAULT NULL AFTER `discount_master_id`;
