<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyConfiguration;

/**
 * GST place-of-supply helpers: GSTIN checks, GST state codes, and whether a
 * sale is intra-state (CGST + SGST) or inter-state (IGST).
 *
 * The seller state used to be hard-coded as "Maharashtra" in two places
 * (order totals and the invoice). It now comes from the billing company,
 * then Company Configuration, and only then falls back to Maharashtra.
 */
class GstState
{
    public const FALLBACK_SELLER_STATE = 'Maharashtra';

    /** GST state codes (first two digits of a GSTIN). */
    public const CODES = [
        '01' => 'Jammu and Kashmir',
        '02' => 'Himachal Pradesh',
        '03' => 'Punjab',
        '04' => 'Chandigarh',
        '05' => 'Uttarakhand',
        '06' => 'Haryana',
        '07' => 'Delhi',
        '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh',
        '10' => 'Bihar',
        '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland',
        '14' => 'Manipur',
        '15' => 'Mizoram',
        '16' => 'Tripura',
        '17' => 'Meghalaya',
        '18' => 'Assam',
        '19' => 'West Bengal',
        '20' => 'Jharkhand',
        '21' => 'Odisha',
        '22' => 'Chhattisgarh',
        '23' => 'Madhya Pradesh',
        '24' => 'Gujarat',
        '25' => 'Daman and Diu',
        '26' => 'Dadra and Nagar Haveli',
        '27' => 'Maharashtra',
        '28' => 'Andhra Pradesh',
        '29' => 'Karnataka',
        '30' => 'Goa',
        '31' => 'Lakshadweep',
        '32' => 'Kerala',
        '33' => 'Tamil Nadu',
        '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana',
        '37' => 'Andhra Pradesh',
        '38' => 'Ladakh',
        '97' => 'Other Territory',
    ];

    /** Other spellings seen in the states table or in user input. */
    private const ALIASES = [
        'pondicherry' => 'puducherry',
        'orissa' => 'odisha',
        'new delhi' => 'delhi',
        'nct of delhi' => 'delhi',
        'jammu & kashmir' => 'jammu and kashmir',
        'andaman & nicobar islands' => 'andaman and nicobar islands',
        'dadra and nagar haveli and daman and diu' => 'dadra and nagar haveli',
        'uttaranchal' => 'uttarakhand',
    ];

    private const CHECKSUM_CHARS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public static function normalizeGstin(?string $gstin): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $gstin) ?? '');
    }

    /** 15-character GSTIN: 2-digit state, PAN, entity no., 'Z', check character. */
    public static function hasGstinShape(?string $gstin): bool
    {
        return (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', self::normalizeGstin($gstin));
    }

    public static function checksumMatches(?string $gstin): bool
    {
        $gstin = self::normalizeGstin($gstin);
        if (strlen($gstin) !== 15) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $value = strpos(self::CHECKSUM_CHARS, $gstin[$i]);
            if ($value === false) {
                return false;
            }
            $product = $value * (($i % 2) + 1);
            $sum += intdiv($product, 36) + ($product % 36);
        }
        $check = self::CHECKSUM_CHARS[(36 - ($sum % 36)) % 36];

        return $gstin[14] === $check;
    }

    public static function isValidGstin(?string $gstin): bool
    {
        return self::hasGstinShape($gstin)
            && isset(self::CODES[substr(self::normalizeGstin($gstin), 0, 2)])
            && self::checksumMatches($gstin);
    }

    public static function codeFromGstin(?string $gstin): ?string
    {
        $gstin = self::normalizeGstin($gstin);
        if (!self::hasGstinShape($gstin)) {
            return null;
        }
        $code = substr($gstin, 0, 2);

        return isset(self::CODES[$code]) ? $code : null;
    }

    public static function normalizeStateName(?string $name): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $name) ?? ''));

        return self::ALIASES[$key] ?? $key;
    }

    /** All GST codes that belong to a state name (Andhra Pradesh has two). */
    public static function codesForStateName(?string $name): array
    {
        $key = self::normalizeStateName($name);
        if ($key === '') {
            return [];
        }

        // PHP turns keys like '27' into ints; codes are compared as 2-digit strings.
        return array_map(
            fn ($code) => str_pad((string) $code, 2, '0', STR_PAD_LEFT),
            array_keys(array_filter(self::CODES, fn ($state) => self::normalizeStateName($state) === $key))
        );
    }

    public static function sameState(?string $a, ?string $b): bool
    {
        $a = self::normalizeStateName($a);
        $b = self::normalizeStateName($b);

        return $a !== '' && $a === $b;
    }

    /**
     * Our own state for this sale: the billing company picked on the order,
     * else Company Configuration, else the company named DOTCOM PHARMA,
     * else Maharashtra (the old hard-coded value).
     */
    public static function sellerStateName(?Company $billingCompany = null): string
    {
        $name = optional($billingCompany?->state)->name;
        if ($name) {
            return $name;
        }

        try {
            $config = CompanyConfiguration::current();
            $name = optional($config?->state)->name;
            if ($name) {
                return $name;
            }

            $house = Company::with('state')
                ->whereRaw('UPPER(TRIM(company_name)) = ?', [strtoupper(CompanyConfiguration::BILLING_NAME)])
                ->first();
            $name = optional($house?->state)->name;
            if ($name) {
                return $name;
            }
        } catch (\Throwable $e) {
            // Tables not ready: keep the old behaviour.
        }

        return self::FALLBACK_SELLER_STATE;
    }

    /** State name for a states.id (or a name typed in place of an id). */
    public static function stateNameById($stateId): ?string
    {
        if ($stateId === null || $stateId === '') {
            return null;
        }
        if (!is_numeric($stateId)) {
            return trim((string) $stateId) ?: null;
        }

        return \App\Models\State::whereKey((int) $stateId)->value('name');
    }

    public static function isIntraState(?string $customerState, ?string $sellerState): bool
    {
        return self::sameState($customerState, $sellerState);
    }

    /**
     * Problem with a customer's GSTIN against their business state, or null.
     * Blank GSTIN is fine (not every customer is registered).
     */
    public static function gstinProblem(?string $gstin, ?string $businessStateName): ?string
    {
        $gstin = self::normalizeGstin($gstin);
        if ($gstin === '') {
            return null;
        }
        if (!self::hasGstinShape($gstin) || !isset(self::CODES[substr($gstin, 0, 2)])) {
            return translate('GST number must be 15 characters like 27ABCDE1234F1Z5 (2-digit state code, PAN, entity number, Z, check character).');
        }
        if (!self::checksumMatches($gstin)) {
            return translate('GST number check character does not match. Please re-check the GST number.');
        }

        $code = substr($gstin, 0, 2);
        if ($businessStateName !== null && trim($businessStateName) !== '' && !in_array($code, self::codesForStateName($businessStateName), true)) {
            return translate('GST number is registered in') . ' ' . self::CODES[$code] . ' (' . $code . '), '
                . translate('but the business state is') . ' ' . trim($businessStateName) . '. '
                . translate('The state decides CGST + SGST or IGST, so they must match.');
        }

        return null;
    }
}
