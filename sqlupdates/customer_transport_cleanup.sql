-- Customer default transport / Booked To clean-up (master sync testing, 2026-11-27).
-- Transport and Booked To delete are now blocked while in use. This clears the
-- defaults left behind by earlier deletes, so checkout and Add Order stop
-- pre-filling a transport or branch that no longer exists. Safe to re-run.
--
-- Optional preview before running:
--   SELECT d.user_id, d.transport_id, d.booked_to_id FROM user_details d
--   LEFT JOIN transports t ON t.id = d.transport_id
--   LEFT JOIN booked_to b ON b.id = d.booked_to_id
--   WHERE (d.transport_id > 0 AND t.id IS NULL)
--      OR (d.booked_to_id > 0 AND b.id IS NULL)
--      OR (d.transport_id > 0 AND b.id IS NOT NULL AND b.transport_id <> d.transport_id);

-- 1. Default Booked To that no longer exists (36 customers locally).
UPDATE `user_details` d
LEFT JOIN `booked_to` b ON b.`id` = d.`booked_to_id`
SET d.`booked_to_id` = NULL
WHERE d.`booked_to_id` > 0 AND b.`id` IS NULL;

-- 2. Default transport that no longer exists (68 customers locally). Its
--    Booked To branch can't belong to a live transport either, so clear both.
UPDATE `user_details` d
LEFT JOIN `transports` t ON t.`id` = d.`transport_id`
SET d.`transport_id` = NULL, d.`booked_to_id` = NULL
WHERE d.`transport_id` > 0 AND t.`id` IS NULL;

-- 3. Booked To branch that belongs to a different transport than the
--    customer's own: keep the transport, drop the branch. 66 customers had a
--    mismatch locally, but most are already cleared by step 2 (1 left).
UPDATE `user_details` d
JOIN `booked_to` b ON b.`id` = d.`booked_to_id`
SET d.`booked_to_id` = NULL
WHERE d.`transport_id` > 0 AND b.`transport_id` <> d.`transport_id`;
