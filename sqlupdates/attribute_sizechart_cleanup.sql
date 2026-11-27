-- Attribute / Size Chart clean-up (master sync testing, 2026-11-27).
-- Attribute, value, color, warranty, note and measurement point delete are now
-- blocked while in use. This clears what earlier deletes left behind. Safe to re-run.

-- 1. Attribute values whose attribute was deleted (6 locally: attributes 25 and 26,
--    incl. garbled date values like '2027?03?15'). Nothing can pick them any more.
DELETE v FROM `attribute_values` v
LEFT JOIN `attributes` a ON a.`id` = v.`attribute_id`
WHERE a.`id` IS NULL;

-- 2. Category filter links to a deleted attribute or category.
DELETE ac FROM `attribute_category` ac
LEFT JOIN `attributes` a ON a.`id` = ac.`attribute_id`
LEFT JOIN `categories` c ON c.`id` = ac.`category_id`
WHERE a.`id` IS NULL OR c.`id` IS NULL;

-- 3. Size charts for categories that no longer exist (locally the two test
--    charts "test" and "test medium" on deleted categories 1 and 2), with their rows.
DELETE d FROM `size_chart_details` d
JOIN `size_charts` s ON s.`id` = d.`size_chart_id`
LEFT JOIN `categories` c ON c.`id` = s.`category_id`
WHERE c.`id` IS NULL;

DELETE s FROM `size_charts` s
LEFT JOIN `categories` c ON c.`id` = s.`category_id`
WHERE c.`id` IS NULL;

-- 4. Size chart rows pointing at a deleted chart, measurement point or attribute value.
DELETE d FROM `size_chart_details` d
LEFT JOIN `size_charts` s ON s.`id` = d.`size_chart_id`
LEFT JOIN `measurement_points` m ON m.`id` = d.`measurement_point_id`
LEFT JOIN `attribute_values` v ON v.`id` = d.`attribute_value_id`
WHERE s.`id` IS NULL OR m.`id` IS NULL OR (d.`attribute_value_id` IS NOT NULL AND v.`id` IS NULL);

-- Not changed here: 25 duplicate values inside the same attribute (e.g. two
-- "Ballpoint 2.50mm" on attribute 10). Products and variants point at one id
-- or the other, so merging needs a per-pair choice. List them with:
--   SELECT attribute_id, LOWER(TRIM(value)) v, GROUP_CONCAT(id) ids
--   FROM attribute_values GROUP BY attribute_id, v HAVING COUNT(*) > 1;
