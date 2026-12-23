-- Remember which coupon code an order used, so the invoice prints it under "Less: Coupon Discount".
-- Without it every coupon prints under "Less: Additional Discount".
--
-- Structure only: adds one empty column, no rows are changed. Same change as
-- database/migrations/2026_12_23_000002_add_coupon_code_to_orders.php (use one or the other).
--
-- Run once. If it says "Duplicate column name", it has already been run.

ALTER TABLE `orders`
  ADD COLUMN `coupon_code` VARCHAR(80) NULL DEFAULT NULL AFTER `coupon_discount`;
