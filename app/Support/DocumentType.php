<?php

namespace App\Support;

class DocumentType
{
    public const TYPES = [
        'quotation' => 'Quotation',
        'performa_invoice' => 'Performa Invoice',
        'order_entry' => 'Order Entry',
        'sales_invoice' => 'Sales Invoice',
        'bill_of_supply' => 'Bill of Supply',
        'e_invoice' => 'E-Invoice',
        'commercial_invoice' => 'Commercial Invoice',
        'international_invoice' => 'International Invoice',
        'sales_return' => 'Sales Return',
        'inquiry' => 'Inquiry',
        'counter_offer' => 'Counter Offer',
        // Purchase Entry has its own Quotation: it never moves stock. The Sales one keeps its own rule.
        'purchase_quotation' => 'Quotation',
        'purchase_order' => 'Purchase Order',
        'purchase_invoice' => 'Purchase Invoice',
        'purchase_return' => 'Purchase Return',
    ];

    /*
     * Rules per invoice type. Sales side: client sheet "Correction Required Very Urgently
     * 27-10-2026". Purchase side: the same rules mirrored (Purchase Order like Order, Purchase
     * Invoice like Sales, Purchase Return like Sales Return, with stock moving the other way).
     */

    /** Raised before goods move: stock is not touched, and Reverse Charges, Packed / Checked / Billing By, EWB and the Dispatched Details are not asked for. */
    public const BEFORE_GOODS_TYPES = [
        'performa_invoice', 'order_entry',
        'inquiry', 'counter_offer', 'purchase_quotation', 'purchase_order',
    ];

    /** Goods move: LR No. and Date, Carrier Pvt. Mark, Attached File Name and Attachment are asked for on Edit, once dispatched. */
    public const GOODS_TYPES = [
        'sales_invoice', 'bill_of_supply', 'sales_return',
        'purchase_invoice', 'purchase_return',
    ];

    /** Goods come in: stock goes up. */
    public const STOCK_PLUS_TYPES = ['sales_return', 'purchase_invoice'];

    /** Title of the number box. A type not listed keeps "Order No." with "Order Date" and "Order Time". */
    public const NUMBER_HEADINGS = [
        'performa_invoice' => 'Performa Invoice No',
        'sales_invoice' => 'Sales Invoice No',
        'bill_of_supply' => 'Bill Of Supply No',
        'sales_return' => 'Sales Return No',
        'inquiry' => 'Inquiry No',
        'counter_offer' => 'Counter Offer No',
        'purchase_quotation' => 'Quotation No',
        'purchase_order' => 'Purchase Order No',
        'purchase_invoice' => 'Purchase Invoice No',
        'purchase_return' => 'Purchase Return No',
    ];

    public const ENTRIES = [
        'sales' => [
            'title' => 'Sales Entry',
            'types' => [
                'bill_of_supply',
                'e_invoice',
                'order_entry',
                'performa_invoice',
                'sales_invoice',
                'sales_return',
                'quotation',
                'commercial_invoice',
                'international_invoice',
            ],
        ],
        'sales_return' => [
            'title' => 'Sales Return',
            'types' => ['sales_return'],
        ],
        'purchase' => [
            'title' => 'Purchase Entry',
            'types' => [
                'inquiry',
                'counter_offer',
                'purchase_quotation',
                'purchase_order',
                'purchase_invoice',
            ],
        ],
        'purchase_return' => [
            'title' => 'Purchase Return',
            'types' => ['purchase_return'],
        ],
    ];

    public const SALES_TYPES_BY_MARKET = [
        InvoiceType::DOMESTIC => [
            'bill_of_supply' => 'Bill Of Supply',
            'e_invoice' => 'E-Invoice',
            'order_entry' => 'Order',
            'performa_invoice' => 'Performa',
            'sales_invoice' => 'Sales',
            'sales_return' => 'Sales Return',
            'quotation' => 'Quotation',
        ],
        InvoiceType::INTERNATIONAL => [
            'commercial_invoice' => 'Commercial Invoice',
            'e_invoice' => 'E-Invoice',
            'order_entry' => 'Order',
            'performa_invoice' => 'Performa',
            'international_invoice' => 'International Invoice',
            'sales_return' => 'Sales Return',
            'quotation' => 'Quotation',
        ],
    ];

    public const DEFAULT_SALES_TYPE_BY_MARKET = [
        InvoiceType::DOMESTIC => 'performa_invoice',
        InvoiceType::INTERNATIONAL => 'quotation',
    ];

    public const ALIASES = [
        'order' => 'order_entry',
        'order entry' => 'order_entry',
        'performa' => 'performa_invoice',
        'performa invoice' => 'performa_invoice',
        'proforma' => 'performa_invoice',
        'proforma invoice' => 'performa_invoice',
        'sales' => 'sales_invoice',
        'sales invoice' => 'sales_invoice',
        'bill of supply' => 'bill_of_supply',
        'e-invoice' => 'e_invoice',
        'e invoice' => 'e_invoice',
        'commercial invoice' => 'commercial_invoice',
        'international invoice' => 'international_invoice',
        'sales return' => 'sales_return',
        'quotation' => 'quotation',
        'purchase' => 'purchase_invoice',
    ];

    /**
     * Invoice type picked by default on Add Order. Entries with their own list
     * (Sales Return, Purchase, Purchase Return) start on the first type of that
     * list; Add Order and Sales Entry use the market default.
     */
    public static function defaultTypeFor(?string $entry, string $market = InvoiceType::DOMESTIC): string
    {
        if ($entry !== null && $entry !== 'sales' && isset(self::ENTRIES[$entry])) {
            return self::ENTRIES[$entry]['types'][0];
        }

        return self::DEFAULT_SALES_TYPE_BY_MARKET[$market] ?? 'performa_invoice';
    }

    public static function entry($value): ?string
    {
        $value = trim((string) $value);

        return array_key_exists($value, self::ENTRIES) ? $value : null;
    }

    public static function typesFor(?string $entry): array
    {
        if ($entry === null || !isset(self::ENTRIES[$entry])) {
            return self::TYPES;
        }

        $types = [];
        foreach (self::ENTRIES[$entry]['types'] as $key) {
            if (isset(self::TYPES[$key])) {
                $types[$key] = self::TYPES[$key];
            }
        }

        return $types;
    }

    public static function titleFor(?string $entry): string
    {
        return self::ENTRIES[$entry]['title'] ?? 'Add Order';
    }

    public static function store($type, $custom): array
    {
        $type = trim((string) $type);
        $custom = trim((string) $custom);

        if ($type === '__not_in_list__') {
            return [
                'document_type' => null,
                'document_type_custom' => $custom !== '' ? $custom : null,
            ];
        }

        if (array_key_exists($type, self::TYPES)) {
            return [
                'document_type' => $type,
                'document_type_custom' => null,
            ];
        }

        $labels = [];
        foreach (self::TYPES as $key => $label) {
            $labels[strtolower($label)] = $key;
        }
        foreach (self::ALIASES as $alias => $key) {
            $labels[strtolower($alias)] = $key;
        }
        if (isset($labels[strtolower($type)])) {
            return [
                'document_type' => $labels[strtolower($type)],
                'document_type_custom' => null,
            ];
        }

        if ($type !== '') {
            return [
                'document_type' => null,
                'document_type_custom' => $type,
            ];
        }

        return [
            'document_type' => null,
            'document_type_custom' => null,
        ];
    }

    public static function label($type, $custom): string
    {
        $custom = trim((string) $custom);
        if ($custom !== '') {
            return $custom;
        }

        // Older orders have no document type saved (null); show a dash instead of failing.
        $type = trim((string) $type);

        return self::TYPES[$type] ?? ($type !== '' ? $type : '—');
    }

    public static function selectableValues(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(self::TYPES),
            array_values(self::TYPES),
            array_values(self::SALES_TYPES_BY_MARKET[InvoiceType::DOMESTIC]),
            array_values(self::SALES_TYPES_BY_MARKET[InvoiceType::INTERNATIONAL]),
            \App\Models\SeriesMaster::invoiceTypeNames(),
            ['__not_in_list__']
        )));
    }

    public static function canonicalKey($type, $custom = null): ?string
    {
        $stored = self::store($type, $custom);

        return $stored['document_type'];
    }

    public static function stockEffect(?string $type, $custom = null): string
    {
        $key = self::canonicalKey($type, $custom);
        if (in_array($key, self::BEFORE_GOODS_TYPES, true)) {
            return 'none';
        }
        if (in_array($key, self::STOCK_PLUS_TYPES, true)) {
            return 'plus';
        }

        return 'minus';
    }

    /**
     * The rules the Add Order and Edit Order screens apply in the browser, for every listed type:
     * stock (none / plus / minus), the number box title, and the two groups above.
     */
    public static function screenRules(): array
    {
        $stock = [];
        foreach (array_keys(self::TYPES) as $key) {
            $stock[$key] = self::stockEffect($key);
        }

        return [
            'stock' => $stock,
            'numberHeadings' => array_map(fn ($heading) => translate($heading), self::NUMBER_HEADINGS),
            'beforeGoods' => self::BEFORE_GOODS_TYPES,
            'goods' => self::GOODS_TYPES,
        ];
    }

    public static function taxRule(?string $type, $custom = null): ?string
    {
        $key = self::canonicalKey($type, $custom);
        if ($key === 'sales_invoice') {
            return 'taxable_only';
        }
        if ($key === 'bill_of_supply') {
            return 'tax_free_only';
        }

        return null;
    }

    public static function numberHeading(?string $type, $custom = null): string
    {
        $key = self::canonicalKey($type, $custom);

        return self::NUMBER_HEADINGS[$key] ?? 'Order No.';
    }

    public static function dateHeading(?string $type, $custom = null): string
    {
        $key = self::canonicalKey($type, $custom);

        return isset(self::NUMBER_HEADINGS[$key]) ? 'Date' : 'Order Date';
    }

    public static function timeHeading(?string $type, $custom = null): string
    {
        $key = self::canonicalKey($type, $custom);

        return isset(self::NUMBER_HEADINGS[$key]) ? 'Time' : 'Order Time';
    }

    public static function seriesCode($type, $custom = null): string
    {
        return \App\Models\SeriesMaster::codeForInvoiceType($type, $custom);
    }

    public static function seriesCodesFor(array $documentTypes): array
    {
        $map = [];
        foreach ($documentTypes as $key => $label) {
            $map[$key] = self::seriesCode($key);
        }

        return $map;
    }
}
