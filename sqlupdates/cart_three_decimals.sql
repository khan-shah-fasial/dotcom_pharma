-- Cart amounts at the same precision as orders (2026-12-01, branch sabir/cart-3-decimals)
--
-- Why: the storefront builds the order from the cart, and the cart stored price
-- and tax with only 2 decimals, while admin Add Order works them out at 3
-- (price) and 6 (per-unit tax) and order_details keeps 3. So the same product
-- and qty came out a few paise higher on the website, e.g. SULPHADOT x6:
-- website 794.640, Add Order 794.594.
--
-- After this: prices are kept to 3 decimals and per-unit tax to 6 (the line tax
-- is rounded to 3 when the order is written), so both give 794.594.
--
-- Safe to run more than once. Only widens columns, so no data is lost.
-- Cart lines already in a cart keep their 2-decimal values until the customer
-- changes the quantity or re-adds the item; new cart lines get the full precision.

ALTER TABLE `carts`
  MODIFY `price` DECIMAL(20,3) NULL DEFAULT '0.000',
  MODIFY `before_productandbatch_discount` DECIMAL(20,3) NULL DEFAULT NULL,
  MODIFY `mrp_price` DECIMAL(20,3) NULL DEFAULT NULL,
  MODIFY `sale_price` DECIMAL(20,3) NULL DEFAULT NULL,
  MODIFY `tax` DECIMAL(20,6) NULL DEFAULT '0.000000';

-- Check:
-- SHOW COLUMNS FROM `carts` WHERE Field IN ('price','before_productandbatch_discount','mrp_price','sale_price','tax');
