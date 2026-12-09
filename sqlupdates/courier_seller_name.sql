-- Delhivery shipments: seller name printed on labels/invoices was another site's ("Pharm Vet Easy").
-- Only changes the old seeded value; a name already edited in Admin > Courier APIs is left alone.
UPDATE `business_settings` SET `value` = 'DOTCOM PHARMA'
WHERE `type` = 'delhivery_seller_name' AND `value` = 'Pharm Vet Easy';
