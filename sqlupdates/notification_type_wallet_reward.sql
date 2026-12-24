-- The "wallet reward credited" notification had no notification type, so saving it failed
-- ("notification_type_id cannot be null"). That stopped the wallet gift reward being paid and made
-- Add Order say "Unable to create order" although the order was saved.
--
-- Adds one notification type row. Safe to run more than once: it is added only if it is missing.
-- The text can be changed later from the admin panel (Notification Types). Keep [[amount]].

INSERT INTO `notification_types` (`user_type`, `type`, `name`, `image`, `default_text`, `status`, `created_at`, `updated_at`)
SELECT 'customer', 'wallet_reward_credited', 'Wallet Reward Credited', NULL,
    'A reward of [[amount]] has been added to your wallet.', 1, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `notification_types` WHERE `type` = 'wallet_reward_credited');
