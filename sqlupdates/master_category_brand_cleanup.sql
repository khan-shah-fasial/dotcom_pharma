-- Category / Group master clean-up (master sync testing, 2026-11-27).
-- The code now blocks deleting a category or group that is still in use.
-- This script clears the leftovers from earlier deletes, once.
-- Safe to run more than once.

-- 1. Product <-> category links whose category or product no longer exists.
--    Local DB had 9 rows for deleted category 39 and 8 for deleted products.
DELETE pc FROM `product_categories` pc
LEFT JOIN `categories` c ON c.`id` = pc.`category_id`
LEFT JOIN `products` p ON p.`id` = pc.`product_id`
WHERE c.`id` IS NULL OR p.`id` IS NULL;

-- 2. Same for product <-> group links.
DELETE pg FROM `product_groups` pg
LEFT JOIN `groups` g ON g.`id` = pg.`group_id`
LEFT JOIN `products` p ON p.`id` = pg.`product_id`
WHERE g.`id` IS NULL OR p.`id` IS NULL;

-- 3. A product's main category must also be in its category links, or
--    listing filters that read the links miss it (product 276 locally).
INSERT INTO `product_categories` (`product_id`, `category_id`)
SELECT p.`id`, p.`category_id`
FROM `products` p
JOIN `categories` c ON c.`id` = p.`category_id`
WHERE NOT EXISTS (
    SELECT 1 FROM `product_categories` pc
    WHERE pc.`product_id` = p.`id` AND pc.`category_id` = p.`category_id`
);

-- 4. Duplicate category slugs: /category/<slug> always opened the first one,
--    so the others could never be reached by URL (e.g. "surgicals" for
--    Veterinary > Surgicals #101 and Human > Surgicals #120).
--    The lowest id keeps the slug; the others get "-<id>" appended,
--    e.g. Human > Surgicals becomes /category/surgicals-120.
UPDATE `categories` c
JOIN (
    SELECT `slug`, MIN(`id`) AS keep_id
    FROM `categories`
    WHERE `slug` IS NOT NULL AND `slug` <> ''
    GROUP BY `slug`
    HAVING COUNT(*) > 1
) d ON d.`slug` = c.`slug` AND c.`id` <> d.keep_id
SET c.`slug` = CONCAT(c.`slug`, '-', c.`id`);

-- 5. Same rule for groups and brands (none locally, kept for live data).
UPDATE `groups` g
JOIN (
    SELECT `slug`, MIN(`id`) AS keep_id
    FROM `groups`
    WHERE `slug` IS NOT NULL AND `slug` <> ''
    GROUP BY `slug`
    HAVING COUNT(*) > 1
) d ON d.`slug` = g.`slug` AND g.`id` <> d.keep_id
SET g.`slug` = CONCAT(g.`slug`, '-', g.`id`);

UPDATE `brands` b
JOIN (
    SELECT `slug`, MIN(`id`) AS keep_id
    FROM `brands`
    WHERE `slug` IS NOT NULL AND `slug` <> ''
    GROUP BY `slug`
    HAVING COUNT(*) > 1
) d ON d.`slug` = b.`slug` AND b.`id` <> d.keep_id
SET b.`slug` = CONCAT(b.`slug`, '-', b.`id`);
