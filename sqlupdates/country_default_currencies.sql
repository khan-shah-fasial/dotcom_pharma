-- Countries with no Default Currency (Shipping Countries page) get their own one, so the shop's
-- country picker can switch to it.
--
-- Fills blanks only: a country that already has a currency is left as it is.
-- Uses only currencies that are in the Currency list and switched on. A country whose currency is not
-- there stays blank; add the currency and run this again to fill it. Safe to run more than once.
-- After running it: php artisan cache:forget active_countries

UPDATE `countries` c
JOIN (
    SELECT 'CC' AS country_code, 'AUD' AS currency_code UNION ALL
    SELECT 'CX', 'AUD' UNION ALL
    SELECT 'HM', 'AUD' UNION ALL
    SELECT 'XA', 'AUD' UNION ALL
    SELECT 'CA', 'CAD' UNION ALL
    SELECT 'CD', 'CDF' UNION ALL
    SELECT 'CF', 'XAF' UNION ALL
    SELECT 'CG', 'XAF' UNION ALL
    SELECT 'CM', 'XAF' UNION ALL
    SELECT 'GA', 'XAF' UNION ALL
    SELECT 'GQ', 'XAF' UNION ALL
    SELECT 'TD', 'XAF' UNION ALL
    SELECT 'CI', 'XOF' UNION ALL
    SELECT 'GW', 'XOF' UNION ALL
    SELECT 'CK', 'NZD' UNION ALL
    SELECT 'CL', 'CLP' UNION ALL
    SELECT 'CN', 'CNY' UNION ALL
    SELECT 'CO', 'COP' UNION ALL
    SELECT 'CR', 'CRC' UNION ALL
    SELECT 'CU', 'CUP' UNION ALL
    SELECT 'CV', 'CVE' UNION ALL
    SELECT 'CY', 'EUR' UNION ALL
    SELECT 'DE', 'EUR' UNION ALL
    SELECT 'EE', 'EUR' UNION ALL
    SELECT 'FI', 'EUR' UNION ALL
    SELECT 'FR', 'EUR' UNION ALL
    SELECT 'GF', 'EUR' UNION ALL
    SELECT 'GP', 'EUR' UNION ALL
    SELECT 'GR', 'EUR' UNION ALL
    SELECT 'HR', 'EUR' UNION ALL
    SELECT 'IE', 'EUR' UNION ALL
    SELECT 'IT', 'EUR' UNION ALL
    SELECT 'LV', 'EUR' UNION ALL
    SELECT 'TF', 'EUR' UNION ALL
    SELECT 'CZ', 'CZK' UNION ALL
    SELECT 'DJ', 'DJF' UNION ALL
    SELECT 'DK', 'DKK' UNION ALL
    SELECT 'FO', 'DKK' UNION ALL
    SELECT 'GL', 'DKK' UNION ALL
    SELECT 'DM', 'XCD' UNION ALL
    SELECT 'GD', 'XCD' UNION ALL
    SELECT 'DO', 'DOP' UNION ALL
    SELECT 'EC', 'USD' UNION ALL
    SELECT 'GU', 'USD' UNION ALL
    SELECT 'SV', 'USD' UNION ALL
    SELECT 'TP', 'USD' UNION ALL
    SELECT 'EG', 'EGP' UNION ALL
    SELECT 'ER', 'ERN' UNION ALL
    SELECT 'ET', 'ETB' UNION ALL
    SELECT 'FJ', 'FJD' UNION ALL
    SELECT 'FK', 'FKP' UNION ALL
    SELECT 'GE', 'GEL' UNION ALL
    SELECT 'GH', 'GHS' UNION ALL
    SELECT 'GI', 'GIP' UNION ALL
    SELECT 'GM', 'GMD' UNION ALL
    SELECT 'GN', 'GNF' UNION ALL
    SELECT 'GT', 'GTQ' UNION ALL
    SELECT 'GY', 'GYD' UNION ALL
    SELECT 'HK', 'HKD' UNION ALL
    SELECT 'HN', 'HNL' UNION ALL
    SELECT 'HT', 'HTG' UNION ALL
    SELECT 'HU', 'HUF' UNION ALL
    SELECT 'ID', 'IDR' UNION ALL
    SELECT 'IL', 'ILS' UNION ALL
    SELECT 'IQ', 'IQD' UNION ALL
    SELECT 'IR', 'IRR' UNION ALL
    SELECT 'IS', 'ISK' UNION ALL
    SELECT 'JM', 'JMD' UNION ALL
    SELECT 'JO', 'JOD' UNION ALL
    SELECT 'JP', 'JPY' UNION ALL
    SELECT 'KE', 'KES' UNION ALL
    SELECT 'KG', 'KGS' UNION ALL
    SELECT 'KM', 'KMF' UNION ALL
    SELECT 'KP', 'KPW' UNION ALL
    SELECT 'KR', 'KRW' UNION ALL
    SELECT 'KW', 'KWD' UNION ALL
    SELECT 'KY', 'KYD' UNION ALL
    SELECT 'KZ', 'KZT' UNION ALL
    SELECT 'LA', 'LAK' UNION ALL
    SELECT 'LB', 'LBP' UNION ALL
    SELECT 'PF', 'XPF' UNION ALL
    SELECT 'SO', 'SOS' UNION ALL
    SELECT 'XJ', 'GBP' UNION ALL
    SELECT 'XU', 'GBP'
) wanted ON CONVERT(wanted.country_code USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(c.code USING utf8mb4) COLLATE utf8mb4_general_ci
JOIN (
    SELECT code, MAX(id) AS id FROM `currencies` WHERE status = 1 GROUP BY code
) cur ON CONVERT(cur.code USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(wanted.currency_code USING utf8mb4) COLLATE utf8mb4_general_ci
SET c.default_currency_id = cur.id
WHERE c.default_currency_id IS NULL;
