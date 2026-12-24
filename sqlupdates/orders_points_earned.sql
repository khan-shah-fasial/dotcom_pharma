-- Points an order earns from a Discount Master Pointwise offer. Fixed when the order is placed and
-- added to the customer's wallet (1 point = 1 rupee) once the order is paid. The invoice prints it
-- as "Total Points Earn".
--
-- Structure only: adds one column, no rows are changed. Same change as
-- database/migrations/2026_12_24_000001_add_points_earned_to_orders.php (use one or the other).
--
-- Run once. If it says "Duplicate column name", it has already been run.

ALTER TABLE `orders`
  ADD COLUMN `points_earned` DECIMAL(20,3) NOT NULL DEFAULT 0 AFTER `amountwise_discount`;
