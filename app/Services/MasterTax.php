<?php

namespace App\Services;

use App\Models\HsnMaster;
use App\Models\Product;
use App\Models\ProductTax;
use App\Models\TaxMaster;

/**
 * The tax a product is charged, from its HSN code: Tax Master first, then HSN Master.
 * The old "Vat & TAX" box is gone from the product form. What was saved there (product_taxes) is kept
 * and is still charged only while neither master has a rate for the product's code.
 */
class MasterTax
{
    /** The master row for an HSN code, as the product form shows it. "source" is null when it has no rate. */
    public static function lookup(?string $hsn): ?array
    {
        $digits = HsnMaster::digits($hsn);
        if ($digits === '') {
            return null;
        }

        $memo = self::memo();
        if (!$memo->offsetExists($digits)) {
            $row = TaxMaster::lookupByHsn($digits);
            $source = 'Tax Master';
            if (!$row) {
                $row = HsnMaster::lookupByHsn($digits);
                $source = 'HSN Master';
            }
            if ($row) {
                $row['source'] = ($row['display_tax_percent'] ?? '') === '' ? null : $source;
            }
            $memo[$digits] = $row;
        }

        return $memo[$digits];
    }

    /** The sale rate in percent, or null when no master has one. */
    public static function percent(?string $hsn): ?float
    {
        $row = self::lookup($hsn);

        return $row && $row['source'] ? (float) $row['display_tax_percent'] : null;
    }

    /** The tax rows every price, cart and order sum reads as $product->taxes. */
    public static function rowsFor(Product $product)
    {
        $saved = $product->getRelationValue('taxes');
        $hsn = array_key_exists('product_hsn', $product->getAttributes()) || !$product->exists
            ? $product->getAttributes()['product_hsn'] ?? null
            : Product::query()->withoutEagerLoads()->whereKey($product->getKey())->value('product_hsn');
        $percent = self::percent($hsn);
        if ($percent === null) {
            return $saved;
        }

        return $saved->make([(new ProductTax())->forceFill([
            'product_id' => $product->getKey(),
            'tax_id' => optional($saved->first())->tax_id,
            'tax' => $percent,
            'tax_type' => 'percent',
        ])]);
    }

    /** The same rate inside a report query that has the products table. */
    public static function sqlPercent(): string
    {
        $code = "REPLACE(REPLACE(REPLACE(CONVERT(products.product_hsn USING utf8mb4), '.', ''), '-', ''), ' ', '') COLLATE utf8mb4_unicode_ci";
        $parts = [];
        if (TaxMaster::hsnColumnsReady()) {
            $parts[] = "(SELECT IF(tm.sale_same_as_purchase, tm.purchase_tax, tm.sale_tax) FROM tax_masters tm WHERE tm.status = 1 AND tm.hsn_code <> ''"
                . " AND REPLACE(REPLACE(REPLACE(tm.hsn_code, '.', ''), '-', ''), ' ', '') = {$code} ORDER BY tm.updated_at DESC, tm.id DESC LIMIT 1)";
        }
        if (HsnMaster::tableReady()) {
            $parts[] = "(SELECT hm.tax_percent FROM hsn_masters hm WHERE hm.status = 1 AND hm.hsn_code = {$code} LIMIT 1)";
        }
        $parts[] = "(SELECT SUM(product_taxes.tax) FROM product_taxes WHERE product_taxes.product_id = products.id AND product_taxes.tax_type = 'percent')";

        return 'COALESCE(' . implode(', ', $parts) . ', 0)';
    }

    /** A master was changed: read it again, and drop every cached price. */
    public static function changed(): void
    {
        self::memo()->exchangeArray([]);
        MasterPricing::bumpVersion();
    }

    private static function memo(): \ArrayObject
    {
        return app()->bound('master-tax-memo') ? app('master-tax-memo') : app()->instance('master-tax-memo', new \ArrayObject());
    }
}
