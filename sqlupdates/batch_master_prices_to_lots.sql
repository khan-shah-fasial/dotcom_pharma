-- One-off: copy prices already saved in Batch Master onto the live lots the shop sells from.
-- From this release, saving a Batch Master row does this by itself; this catches up rows saved before.
--
-- Only active, not-removed Batch Master rows. When several rows point at the same lot, the newest wins.
-- A price list left empty in Batch Master keeps the lot's current price. MRP is copied when set.
--
-- PREVIEW first (what would change):
--   SELECT pb.id, pb.batch, pb.mrp_price, bm.mrp_price AS new_mrp, pb.role_price,
--          bm.price_pts, bm.price_ptr, bm.price_ptd, bm.price_gov, bm.price_expo, bm.price_customer
--   FROM product_batches pb
--   JOIN batch_masters bm ON bm.id = (
--       SELECT b2.id FROM batch_masters b2
--       WHERE b2.product_stock_id = pb.product_stock_id
--         AND b2.status = 1 AND b2.removed_at IS NULL
--         AND (b2.source_product_batch_id = pb.id
--              OR (b2.source_product_batch_id IS NULL AND UPPER(TRIM(b2.batch_code)) = UPPER(TRIM(pb.batch))))
--       ORDER BY b2.id DESC LIMIT 1);

UPDATE product_batches pb
JOIN batch_masters bm ON bm.id = (
    SELECT b2.id FROM batch_masters b2
    WHERE b2.product_stock_id = pb.product_stock_id
      AND b2.status = 1 AND b2.removed_at IS NULL
      AND (b2.source_product_batch_id = pb.id
           OR (b2.source_product_batch_id IS NULL AND UPPER(TRIM(b2.batch_code)) = UPPER(TRIM(pb.batch))))
    ORDER BY b2.id DESC LIMIT 1)
SET
  pb.role_price = JSON_SET(
      IF(JSON_VALID(pb.role_price), pb.role_price, '{}'),
      '$.pts',      IF(bm.price_pts      > 0, bm.price_pts,      JSON_EXTRACT(IF(JSON_VALID(pb.role_price), pb.role_price, '{}'), '$.pts')),
      '$.ptr',      IF(bm.price_ptr      > 0, bm.price_ptr,      JSON_EXTRACT(IF(JSON_VALID(pb.role_price), pb.role_price, '{}'), '$.ptr')),
      '$.ptd',      IF(bm.price_ptd      > 0, bm.price_ptd,      JSON_EXTRACT(IF(JSON_VALID(pb.role_price), pb.role_price, '{}'), '$.ptd')),
      '$.gov',      IF(bm.price_gov      > 0, bm.price_gov,      JSON_EXTRACT(IF(JSON_VALID(pb.role_price), pb.role_price, '{}'), '$.gov')),
      '$.expo',     IF(bm.price_expo     > 0, bm.price_expo,     JSON_EXTRACT(IF(JSON_VALID(pb.role_price), pb.role_price, '{}'), '$.expo')),
      '$.customer', IF(bm.price_customer > 0, bm.price_customer, JSON_EXTRACT(IF(JSON_VALID(pb.role_price), pb.role_price, '{}'), '$.customer'))
  ),
  pb.mrp_price = IF(bm.mrp_price > 0, bm.mrp_price, pb.mrp_price),
  pb.updated_at = NOW();

-- JSON_SET with a missing key writes JSON null; tidy those back out.
UPDATE product_batches
SET role_price = JSON_REMOVE(role_price, '$.pts')      WHERE JSON_VALID(role_price) AND JSON_TYPE(JSON_EXTRACT(role_price, '$.pts')) = 'NULL';
UPDATE product_batches
SET role_price = JSON_REMOVE(role_price, '$.ptr')      WHERE JSON_VALID(role_price) AND JSON_TYPE(JSON_EXTRACT(role_price, '$.ptr')) = 'NULL';
UPDATE product_batches
SET role_price = JSON_REMOVE(role_price, '$.ptd')      WHERE JSON_VALID(role_price) AND JSON_TYPE(JSON_EXTRACT(role_price, '$.ptd')) = 'NULL';
UPDATE product_batches
SET role_price = JSON_REMOVE(role_price, '$.gov')      WHERE JSON_VALID(role_price) AND JSON_TYPE(JSON_EXTRACT(role_price, '$.gov')) = 'NULL';
UPDATE product_batches
SET role_price = JSON_REMOVE(role_price, '$.expo')     WHERE JSON_VALID(role_price) AND JSON_TYPE(JSON_EXTRACT(role_price, '$.expo')) = 'NULL';
UPDATE product_batches
SET role_price = JSON_REMOVE(role_price, '$.customer') WHERE JSON_VALID(role_price) AND JSON_TYPE(JSON_EXTRACT(role_price, '$.customer')) = 'NULL';
