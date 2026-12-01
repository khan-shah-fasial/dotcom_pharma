-- READ-ONLY REPORT (changes nothing). Master sync testing, 2026-11-27.
-- Customers whose GST number isn't a real GSTIN, or whose GSTIN state code
-- (first two digits) doesn't match their business state. The business state decides CGST + SGST vs IGST on orders and
-- invoices, so for these customers the tax split is wrong until someone fixes
-- either the GSTIN or the state in Account Master. Placeholders such as "29"
-- (50 customers locally), "B2CS" (72) and "B2C" (4) print on invoices as if
-- they were GST numbers; unregistered buyers should have the field blank.
-- New saves are now validated (App\Support\GstState::gstinProblem).

SELECT
    u.id AS user_id,
    u.name,
    UPPER(REPLACE(d.gst_no, ' ', '')) AS gstin,
    LEFT(UPPER(REPLACE(d.gst_no, ' ', '')), 2) AS gstin_state_code,
    g.state_name AS gstin_state,
    s.name AS business_state,
    CASE
        WHEN NOT (UPPER(REPLACE(d.gst_no, ' ', '')) REGEXP '^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$') THEN 'not a GSTIN (placeholder like 29 / B2CS, or typo)'
        WHEN g.state_name IS NULL THEN 'GSTIN has no valid state code'
        WHEN s.id IS NULL THEN 'no business state set'
        ELSE 'GSTIN state and business state differ'
    END AS problem
FROM user_details d
JOIN users u ON u.id = d.user_id
LEFT JOIN states s ON s.id = d.state_id_business
LEFT JOIN (
    SELECT '00' AS code, '' AS state_name UNION ALL SELECT * FROM (VALUES
    ('01', 'Jammu and Kashmir'),
    ('02', 'Himachal Pradesh'),
    ('03', 'Punjab'),
    ('04', 'Chandigarh'),
    ('05', 'Uttarakhand'),
    ('06', 'Haryana'),
    ('07', 'Delhi'),
    ('08', 'Rajasthan'),
    ('09', 'Uttar Pradesh'),
    ('10', 'Bihar'),
    ('11', 'Sikkim'),
    ('12', 'Arunachal Pradesh'),
    ('13', 'Nagaland'),
    ('14', 'Manipur'),
    ('15', 'Mizoram'),
    ('16', 'Tripura'),
    ('17', 'Meghalaya'),
    ('18', 'Assam'),
    ('19', 'West Bengal'),
    ('20', 'Jharkhand'),
    ('21', 'Odisha'),
    ('22', 'Chhattisgarh'),
    ('23', 'Madhya Pradesh'),
    ('24', 'Gujarat'),
    ('25', 'Daman and Diu'),
    ('26', 'Dadra and Nagar Haveli'),
    ('27', 'Maharashtra'),
    ('28', 'Andhra Pradesh'),
    ('29', 'Karnataka'),
    ('30', 'Goa'),
    ('31', 'Lakshadweep'),
    ('32', 'Kerala'),
    ('33', 'Tamil Nadu'),
    ('34', 'Puducherry'),
    ('35', 'Andaman and Nicobar Islands'),
    ('36', 'Telangana'),
    ('37', 'Andhra Pradesh'),
    ('38', 'Ladakh'),
    ('97', 'Other Territory')
    ) AS codes
) g ON g.code = LEFT(UPPER(REPLACE(d.gst_no, ' ', '')), 2) AND g.code <> '00'
    AND UPPER(REPLACE(d.gst_no, ' ', '')) REGEXP '^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$'
WHERE COALESCE(d.gst_no, '') <> ''
  AND (
        g.state_name IS NULL
     OR s.id IS NULL
     OR LOWER(REPLACE(REPLACE(s.name, 'Pondicherry', 'Puducherry'), '&', 'and')) <> LOWER(g.state_name)
  )
  AND NOT (LOWER(s.name) = 'andhra pradesh' AND g.code IN ('28', '37'))
ORDER BY problem, business_state, u.id;
