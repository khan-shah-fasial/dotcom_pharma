<?php

namespace App\Services;

use App\Models\BatchMaster;
use App\Models\DiscountMaster;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Pricing rules that come from the masters:
 *  - Account Master customer type  -> which price list (pts/ptr/ptd/gov/expo/customer) a customer sees
 *  - Discount Master (productwise / batchwise rows) -> discount on the role rate
 *  - a pricing "version" bumped on every Batch / Discount Master change, so cached prices are rebuilt
 */
class MasterPricing
{
    /** Starting price list for each Account Master customer type. Staff can change it in Price Settings. */
    public const DEFAULT_TYPE_PRICE_LIST = [
        'Manufacturer' => 'pts',
        'Third Party Manufacturer' => 'pts',
        'C & F Agent' => 'pts',
        'Authorised Distributor' => 'ptd',
        'Distributor' => 'ptd',
        'Wholesaler' => 'ptd',
        'Undercutter' => 'ptd',
        'Retailer' => 'ptr',
        'Hospital' => 'ptr',
        'Clinic' => 'ptr',
        'Doctor' => 'ptr',
        'Practiner' => 'ptr',
        'Govt.Supplier' => 'gov',
        'Broker' => 'ptr',
        'Mediater' => 'ptr',
        'Supplier/Vendor' => 'ptr',
        'Self User' => 'customer',
        'Farmer' => 'customer',
        'Dairy' => 'ptr',
        'NGO' => 'gov',
        'Milk Federation' => 'gov',
        'Govt.Institutes' => 'gov',
        'Medical College' => 'gov',
        'R & D Center' => 'ptr',
    ];

    public const PRICE_LISTS = ['pts', 'ptr', 'ptd', 'gov', 'expo', 'customer'];

    private const VERSION_KEY = 'master_pricing_version';

    private static array $typeByUser = [];
    private static ?Collection $discountRows = null;
    private static ?string $discountRowsDay = null;

    public static function settingKey(string $customerType): string
    {
        return 'price_list_for_' . Str::slug($customerType, '_');
    }

    /** The price list set for a customer type, or null when the type is empty/unknown or set to "use role". */
    public static function priceListForType(?string $customerType): ?string
    {
        $customerType = trim((string) $customerType);
        if ($customerType === '') {
            return null;
        }

        $saved = get_setting(self::settingKey($customerType));
        if ($saved !== null && $saved !== '') {
            return in_array($saved, self::PRICE_LISTS, true) ? $saved : null;
        }

        return self::DEFAULT_TYPE_PRICE_LIST[$customerType] ?? null;
    }

    public static function customerTypeOf($user): ?string
    {
        if (!$user || !isset($user->id)) {
            return null;
        }
        $id = (int) $user->id;
        if (!array_key_exists($id, self::$typeByUser)) {
            self::$typeByUser[$id] = Schema::hasTable('user_details')
                ? DB::table('user_details')->where('user_id', $id)->value('customer_type')
                : null;
        }

        return self::$typeByUser[$id];
    }

    /** Price list for a user: Account Master customer type first, then the role set at approval. */
    public static function roleFor($user): ?string
    {
        if (!$user) {
            return null;
        }
        if (($user->user_type ?? null) === 'customer') {
            $fromType = self::priceListForType(self::customerTypeOf($user));
            if ($fromType !== null) {
                return $fromType;
            }
        }

        return ($user->user_subtype ?? null) ?: ($user->user_type ?? null);
    }

    public static function pricingUser()
    {
        return app()->bound('pricing_user') ? app('pricing_user') : Auth::user();
    }

    // ----- cache scope ---------------------------------------------------------------

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    /** Call after any change that moves a price: Batch Master, Discount Master, a customer's type. */
    public static function bumpVersion(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
        self::$discountRows = null;
        self::$discountRowsDay = null;
        self::$typeByUser = [];
    }

    /**
     * Part of every cached price key: price list, the pricing version, and the customer id
     * when that customer has Discount Master rows of their own (so nobody else sees them).
     */
    public static function cacheScope(): string
    {
        $user = self::pricingUser();
        // The day is in the key because offers start and end by date without anything being saved.
        $scope = (getCurrentUserRole() ?? 'guest') . '_pv' . self::version() . '_' . now()->format('ymd') . (legacy_discounts_apply() ? '' : '_dm');
        if ($user && self::customerHasOwnDiscounts((int) $user->id)) {
            $scope .= '_u' . (int) $user->id;
        }

        return $scope;
    }

    // ----- Discount Master ----------------------------------------------------------

    /**
     * Offers switched on and inside their dates today, newest first. Price offers unless other types
     * are asked for. $fresh reads the table again; bill offers use it so a coupon stopped a moment
     * ago is never honoured.
     */
    public static function activeRows(array $types = ['productwise', 'batchwise'], bool $fresh = false): Collection
    {
        // Read again on a new day (a long-running worker must not keep yesterday's offers).
        $stale = self::$discountRowsDay !== null && self::$discountRowsDay !== now()->toDateString();
        if ($fresh || self::$discountRows === null || $stale) {
            self::$discountRowsDay = $today = now()->toDateString();
            self::$discountRows = !Schema::hasTable('discount_masters') ? collect() : DiscountMaster::query()
                ->where('status', 1)
                ->where(function ($q) use ($today) {
                    $q->whereNull('from_date')->orWhereDate('from_date', '<=', $today);
                })
                ->where(function ($q) use ($today) {
                    $q->whereNull('to_date')->orWhereDate('to_date', '>=', $today);
                })
                ->orderByDesc('id')
                ->get();
        }

        return self::$discountRows->whereIn('discount_type', $types)->values();
    }

    private static function customerHasOwnDiscounts(int $userId): bool
    {
        return self::activeRows()->contains(fn ($row) => (int) $row->customer_id === $userId);
    }

    /**
     * The lowest unit price any active Discount Master row gives on $baseRate (the role rate before
     * product/batch offers), or null when none applies.
     *
     * @return array{price: float, percent: float, discount_id: int, type: string}|null
     */
    public static function bestDiscount($product, $stock, $batch, int $qty, float $baseRate): ?array
    {
        if (!$product || !$stock || $baseRate <= 0) {
            return null;
        }

        $user = self::pricingUser();
        $userId = $user ? (int) $user->id : 0;
        $role = getCurrentUserRole() ?: 'customer';
        $best = null;

        foreach (self::activeRows() as $row) {
            if (!self::covers($row, $product, $stock, $batch, $userId, $role)) {
                continue;
            }
            $slab = self::slabFor($row, $role, $qty);
            if ($slab === null) {
                continue;
            }

            if (($slab['value_type'] ?? 'flat') === 'percent') {
                $percent = (float) ($slab['percent'] ?? 0);
                if ($percent <= 0) {
                    continue;
                }
                $price = $baseRate - ($baseRate * min(100, $percent) / 100);
            } else {
                $amount = (float) ($slab['amount'] ?? 0);
                if ($amount <= 0) {
                    continue;
                }
                $price = $baseRate - min($baseRate, $amount);
            }
            $price = max(0.0, $price);

            if ($best === null || $price < $best['price']) {
                $best = [
                    'price' => $price,
                    'percent' => (($baseRate - $price) / $baseRate) * 100,
                    'discount_id' => (int) $row->id,
                    'type' => (string) $row->discount_type,
                ];
            }
        }

        return $best;
    }

    /**
     * The Discount Master row behind a line already priced from $before down to $sale, or null when
     * the line has no discount or the rate was set some other way.
     *
     * @return array{price: float, percent: float, discount_id: int, type: string}|null
     */
    public static function appliedTo($product, $stock, $batch, int $qty, float $before, float $sale): ?array
    {
        if ($before - $sale <= 0.0005) {
            return null;
        }
        $best = self::bestDiscount($product, $stock, $batch, $qty, $before);

        return $best && abs($best['price'] - $sale) < 0.006 ? $best : null;
    }

    /**
     * Discount Master offers changing this product's price today, for the view-only list on the
     * product page. One line per price list and quantity slab.
     *
     * @return array<int, array<string, string|int>>
     */
    public static function offersForProduct($product, $onlyStock = null): array
    {
        $offers = [];
        $stocks = $onlyStock ? collect([$onlyStock]) : $product->stocks;
        foreach (self::activeRows() as $row) {
            $sheet = $row->sheetPayload();
            $scopeRole = trim((string) ($sheet['scope_role'] ?? ''));
            $variants = [];
            $codes = [];
            foreach ($stocks as $stock) {
                foreach ($stock->batches->isEmpty() ? [null] : $stock->batches as $batch) {
                    if (self::covers($row, $product, $stock, $batch, (int) $row->customer_id, $scopeRole)) {
                        $label = trim((string) $stock->variant) ?: translate('This product');
                        if ($row->discount_type === 'batchwise' && $batch) {
                            $codes[] = $batch->batch ?: '-';
                        }
                        $variants[] = $row->discount_type === 'batchwise' && $batch
                            ? $label . ' (' . translate('Batch') . ' ' . ($batch->batch ?: '-') . ')'
                            : $label;
                    }
                }
            }
            if ($variants === []) {
                continue;
            }
            $variants = array_values(array_unique($variants));
            if ($row->discount_type !== 'batchwise' && count($variants) > 1 && count($variants) === $stocks->count()) {
                $variants = [translate('All variants')];
            }

            foreach (self::slabsOf($row) as $slab) {
                $isPercent = ($slab['value_type'] ?? 'flat') === 'percent';
                $value = (float) ($slab[$isPercent ? 'percent' : 'amount'] ?? 0);
                if ($value <= 0) {
                    continue;
                }
                $role = $slab['role'] ?: $scopeRole;
                $from = (float) ($slab['qty'] ?? 0);
                $to = (float) ($slab['qty_to'] ?? 0);
                $offers[] = self::offerLine($row, $role, [
                    'applies_to' => implode(', ', $variants),
                    'batch' => implode(', ', array_unique($codes)),
                    'quantity' => $to > 0 ? ($from + 0) . ' - ' . ($to + 0) : (max(1, $from) + 0) . '+',
                    'discount' => $isPercent ? ($value + 0) . '%' : single_price($value),
                ]);
            }
        }

        return $offers;
    }

    /**
     * Every Discount Master offer on one size today, free goods and bill offers included, for the box on
     * its card in the product form. Same lines as offersForProduct().
     */
    public static function offersForStock($product, $stock): array
    {
        $offers = self::offersForProduct($product, $stock);
        foreach (self::activeRows(['schemewise']) as $row) {
            $sheet = $row->sheetPayload();
            $scopeRole = trim((string) ($sheet['scope_role'] ?? ''));
            if (!self::covers($row, $product, $stock, null, (int) $row->customer_id, $scopeRole)) {
                continue;
            }
            $label = trim((string) $stock->variant) ?: translate('This product');
            $codes = '';
            if ($row->batch_id || array_filter((array) ($sheet['batch_ids'] ?? []))) {
                $lots = $stock->batches->filter(fn ($batch) => self::matchesBatch($row, $sheet, $batch));
                if ($lots->isEmpty()) {
                    continue;
                }
                $codes = $lots->map(fn ($batch) => $batch->batch ?: '-')->implode(', ');
                $label .= ' (' . translate('Batch') . ' ' . $codes . ')';
            }
            foreach (self::slabsOf($row) as $slab) {
                $buy = (float) ($slab['qty'] ?? 0);
                $free = (int) floor((float) ($slab['free_qty'] ?? 0));
                if ($buy <= 0 || $free <= 0) {
                    continue;
                }
                $role = $slab['role'] ?: $scopeRole;
                $offers[] = self::offerLine($row, $role, [
                    'applies_to' => $label,
                    'batch' => $codes,
                    'quantity' => ($buy + 0) . '+',
                    'discount' => translate('Buy') . ' ' . ($buy + 0) . ', ' . translate('get') . ' ' . $free . ' ' . translate('free'),
                ]);
            }
        }

        return array_merge($offers, BillOffers::forStock($product, $stock));
    }

    /** What offersForStock() lists for one lot of the size, without the offers on the whole bill. */
    public static function offersForLot($product, $stock, $lot): array
    {
        $only = clone $stock;
        $only->setRelation('batches', $stock->batches->where('id', $lot->id)->values());

        return array_values(array_filter(
            self::offersForStock($product, $only),
            fn ($offer) => in_array($offer['kind'], ['productwise', 'batchwise', 'schemewise'], true)
        ));
    }

    /**
     * Every Discount Master offer on the product today, variant by variant, for the main list of the
     * product form. Variants with exactly the same offers share one group. Offers on the whole bill
     * are the same for all of them, so they are listed once.
     *
     * @return array{groups: array<int, array{variants: string[], offers: array}>, bill: array, none: string[]}
     */
    public static function discountsByVariant($product): array
    {
        $order = array_flip(['productwise', 'batchwise', 'schemewise', 'amount_wise', 'couponwise', 'pointwise']);
        $list = ['groups' => [], 'bill' => [], 'none' => []];
        foreach ($product->stocks as $stock) {
            $name = str_replace('_', ' ', trim((string) $stock->variant)) ?: translate('This product');
            $own = [];
            foreach (self::joinPriceLists(self::offersForStock($product, $stock)) as $offer) {
                if ($offer['whole_bill'] ?? false) {
                    $list['bill'][$offer['id'] . '|' . $offer['quantity'] . '|' . $offer['discount']] = $offer;
                } else {
                    unset($offer['applies_to']); // the group says which variant
                    $own[] = $offer;
                }
            }
            if ($own === []) {
                $list['none'][] = $name;
                continue;
            }
            usort($own, fn ($a, $b) => [$order[$a['kind']] ?? 9, $b['id']] <=> [$order[$b['kind']] ?? 9, $a['id']]);
            $key = md5(json_encode($own));
            $list['groups'][$key]['variants'][] = $name;
            $list['groups'][$key]['offers'] = $own;
        }
        $list['groups'] = array_values($list['groups']);
        $list['bill'] = array_values($list['bill']);

        return $list;
    }

    /** The same discount for several price lists as one line that names them together. */
    public static function joinPriceLists(array $offers): array
    {
        return collect($offers)
            ->groupBy(fn ($offer) => implode('|', [$offer['id'], $offer['discount'], $offer['quantity']]))
            ->map(fn ($same) => ['price_list' => $same->pluck('price_list')->unique()->implode(', ')] + $same->first())
            ->values()->all();
    }

    /** One line of the staff's view-only discount lists. */
    public static function offerLine(DiscountMaster $row, string $role, array $line): array
    {
        return $line + [
            'id' => (int) $row->id,
            'code' => (string) $row->discount_code,
            'kind' => (string) $row->discount_type,
            'type' => $row->discountTypeLabel(),
            'batch' => '',
            'price_list' => $role === '' ? translate('All') : (DiscountMaster::ROLE_KEYS[$role] ?? $role),
            'customer' => $row->customer_id ? $row->customerDisplayName() : '',
            'starts' => optional($row->from_date)->format('d-m-Y') ?: '',
            'ends' => optional($row->to_date)->format('d-m-Y') ?: '',
            'dates' => (optional($row->from_date)->format('d-m-Y') ?: '-') . ' ' . translate('to') . ' ' . (optional($row->to_date)->format('d-m-Y') ?: '-'),
        ];
    }

    /**
     * The price lists Batch / Lot Master holds for one size, one line per lot, for the view-only
     * table in the product form. A price the master left blank (or at 0) is null, never a guess.
     *
     * @return array<int, array{batch: string, expired: bool, mrp: ?float, prices: array<string, ?float>}>
     */
    public static function priceTable($stock): array
    {
        $price = fn ($value) => is_numeric($value) && (float) $value > 0 ? (float) $value : null;
        $table = [];
        foreach ($stock->batches->sortBy('id') as $batch) {
            $saved = is_string($batch->role_price) ? json_decode($batch->role_price, true) : $batch->role_price;
            $prices = [];
            foreach (self::PRICE_LISTS as $list) {
                $prices[$list] = $price(((array) $saved)[$list] ?? null);
            }
            $table[] = [
                'batch' => trim((string) $batch->batch),
                'expired' => is_batch_expired($batch),
                'mrp' => $price($batch->mrp_price),
                'prices' => $prices,
            ];
        }

        return $table;
    }

    /**
     * Short offer labels for the customer's product page, one per size and offer, so every offer
     * shows without switching size. Product and batch ones are what this customer is charged.
     *
     * @return array<int, array{variant: string, type: string, text: string}>
     */
    public static function offerPills($product, bool $withSchemes = false): array
    {
        $pills = [];
        $stocks = $product->stocks->filter(fn ($stock) => !($stock->is_hidden ?? false));

        foreach ($stocks as $stock) {
            $variant = trim((string) $stock->variant);
            $qty = max(1, (int) ($stock->min_qty ?? $product->min_qty ?? 1));
            $batches = valid_batches_for_stock($stock);
            foreach ($batches->isEmpty() ? [null] : $batches as $batch) {
                $price = resolvePrice($product, $stock, $batch, $qty);
                if (empty($price['discount_master_id'])) {
                    continue;
                }
                $type = $price['has_batch_offer'] ? 'batch' : 'product';
                $text = translate($type === 'batch' ? 'Batch' : 'Product') . ' ' . round($price['discount_percent'], 2) . '%';
                $pills[$variant . '|' . $text] = compact('variant', 'type', 'text');
            }
        }

        return array_values($withSchemes ? $pills + self::schemePills($stocks, $product) : $pills);
    }

    /**
     * Every offer the customer being priced can get, per size: the bulk ones too, not only what the
     * smallest order gets. Follows the same rules as bestDiscount(), scheme() and BillOffers, and
     * never names a price list. For showing only.
     *
     * @return array<int, array<int, array{kind: string, text: string, when: string}>> stock id => offers
     */
    public static function customerOffers($product): array
    {
        if ($product->auction_product ?? false) {
            return [];
        }
        $userId = (int) (self::pricingUser()->id ?? 0);
        $role = getCurrentUserRole() ?: 'customer';
        $stocks = $product->stocks->filter(fn ($stock) => !($stock->is_hidden ?? false));
        $billOffers = BillOffers::forSizes($product, $stocks);
        $rows = self::activeRows(['productwise', 'batchwise', 'schemewise'])
            ->sortBy(fn ($row) => array_search($row->discount_type, ['productwise', 'batchwise', 'schemewise'], true));
        $all = [];

        foreach ($stocks as $stock) {
            $offers = [];
            $minQty = max(1, (int) ($stock->min_qty ?? $product->min_qty ?? 1));
            $lots = valid_batches_for_stock($stock);

            foreach ($rows as $row) {
                $isScheme = $row->discount_type === 'schemewise';
                $sheet = $row->sheetPayload();
                if ($isScheme) {
                    if (!self::covers($row, $product, $stock, null, $userId, $role)) {
                        continue;
                    }
                    $lotsOnly = $row->batch_id || array_filter((array) ($sheet['batch_ids'] ?? []));
                    $covered = $lotsOnly ? $lots->filter(fn ($lot) => self::matchesBatch($row, $sheet, $lot)) : $lots;
                } else {
                    $covered = ($lots->isEmpty() ? collect([null]) : $lots)
                        ->filter(fn ($lot) => self::covers($row, $product, $stock, $lot, $userId, $role));
                    $lotsOnly = $row->discount_type === 'batchwise' || $covered->count() < $lots->count();
                }
                if ($covered->isEmpty() && ($lotsOnly || !$isScheme)) {
                    continue;
                }
                $lotNames = $lotsOnly ? $covered->filter()->map(fn ($lot) => trim((string) $lot->batch))->filter()->unique()->implode(', ') : '';

                $last = null;
                foreach (self::reachableSlabs($row, $role, $minQty) as $slab) {
                    $text = $isScheme ? self::freeGoodsText($row, $slab, $stock) : self::priceOffText($slab);
                    // The same offer repeated for a bigger quantity says nothing new.
                    if ($text === null || $text === $last) {
                        continue;
                    }
                    $last = $slab['until'] > 0 ? null : $text;
                    $when = $slab['until'] > 0
                        ? translate('Buy') . ' ' . $slab['start'] . ' - ' . $slab['until']
                        : translate('Buy') . ' ' . $slab['start'] . ' ' . translate('or more');
                    $when .= $lotNames !== '' ? ' · ' . translate('Batch') . ' ' . $lotNames : '';
                    $offers[$row->discount_type . '|' . $text . '|' . $when] = ['kind' => (string) $row->discount_type, 'text' => $text, 'when' => $when];
                }
            }
            $all[(int) $stock->id] = array_merge(array_values($offers), $billOffers[(int) $stock->id] ?? []);
        }

        return $all;
    }

    /**
     * The slabs of a row this customer's order can land on, smallest first, with the quantity each
     * starts at ('start', never under the smallest order) and ends at ('until', 0 = no end).
     */
    private static function reachableSlabs(DiscountMaster $row, string $role, int $minQty): array
    {
        $found = [];
        foreach (self::slabsOf($row) as $slab) {
            $start = max($minQty, (int) ceil((float) ($slab['qty'] ?? 0)));
            // Another slab may win at this quantity; only the one that is charged is shown.
            if (!in_array($slab['role'], ['', $role], true) || self::slabFor($row, $role, $start) !== $slab) {
                continue;
            }
            $found[] = $slab + ['start' => $start, 'until' => (int) floor((float) ($slab['qty_to'] ?? 0))];
        }
        usort($found, fn ($a, $b) => $a['start'] <=> $b['start']);

        return $found;
    }

    /** A price as the shop writes it, without a ".000" ending: for offer texts, not for amounts charged. */
    public static function shortMoney(float $value): string
    {
        $decimals = (int) price_decimal_places();
        if ($decimals < 1) {
            return single_price($value);
        }
        $point = get_setting('decimal_separator') == 1 ? '.' : ',';

        return preg_replace('/' . preg_quote($point . str_repeat('0', $decimals), '/') . '(?!\d)/u', '', single_price($value), 1);
    }

    private static function priceOffText(array $slab): ?string
    {
        $isPercent = ($slab['value_type'] ?? 'flat') === 'percent';
        $value = (float) ($slab[$isPercent ? 'percent' : 'amount'] ?? 0);
        if ($value <= 0) {
            return null;
        }

        return $isPercent ? (min(100, $value) + 0) . '% ' . translate('off') : self::shortMoney($value) . ' ' . translate('off each');
    }

    private static function freeGoodsText(DiscountMaster $row, array $slab, $stock): ?string
    {
        $free = (int) floor((float) ($slab['free_qty'] ?? 0));
        if ($free <= 0 || (float) ($slab['qty'] ?? 0) <= 0) {
            return null;
        }
        $name = '';
        if ($row->scheme_product_is_same === false && $row->scheme_product_stock_id && (int) $row->scheme_product_stock_id !== (int) $stock->id) {
            $other = \App\Models\ProductStock::with('product')->find($row->scheme_product_stock_id);
            if (!$other) {
                return null;
            }
            $name = ' ' . trim(optional($other->product)->getTranslation('name') . ' ' . $other->variant);
        }

        return ucfirst(translate('Get')) . ' ' . $free . $name . ' ' . translate('free');
    }

    /** The Schemewise offers on one size as text, e.g. "Scheme 6+1 free"; empty when there is none. */
    public static function schemeText($product, $stock): string
    {
        return implode(', ', array_column(self::schemePills(collect([$stock]), $product), 'text'));
    }

    private static function schemePills($stocks, $product): array
    {
        $user = self::pricingUser();
        $role = getCurrentUserRole() ?: 'customer';
        $pills = [];

        foreach (self::activeRows(['schemewise']) as $row) {
            foreach ($stocks as $stock) {
                if (!self::covers($row, $product, $stock, null, $user ? (int) $user->id : 0, $role)) {
                    continue;
                }
                $variant = trim((string) $stock->variant);
                foreach (self::slabsOf($row) as $slab) {
                    $buy = (float) ($slab['qty'] ?? 0);
                    $free = floor((float) ($slab['free_qty'] ?? 0));
                    if (in_array($slab['role'], ['', $role], true) && $buy > 0 && $free > 0) {
                        $text = translate('Scheme') . ' ' . ($buy + 0) . '+' . ($free + 0) . ' ' . translate('free');
                        $pills[$variant . '|' . $text] = ['variant' => $variant, 'type' => 'scheme', 'text' => $text];
                    }
                }
            }
        }

        return $pills;
    }

    /**
     * Free goods a Schemewise offer gives on one size, for the customer being priced. Given once per
     * bill: the slab the bought quantity reaches, not once for every multiple of it.
     *
     * @param iterable $paidLines the paid lines of this size, each with batch_id and quantity
     * @return array{free_qty: int, buy_qty: float, discount_id: int, discount_code: string, free_stock: \App\Models\ProductStock, same: bool}|null
     */
    public static function scheme($product, $stock, $paidLines): ?array
    {
        if (!$product || !$stock || ($product->auction_product ?? false)) {
            return null;
        }
        $user = self::pricingUser();
        $userId = $user ? (int) $user->id : 0;
        $role = getCurrentUserRole() ?: 'customer';
        $lines = collect($paidLines);
        $best = null;

        foreach (self::activeRows(['schemewise']) as $row) {
            if (!self::covers($row, $product, $stock, null, $userId, $role)) {
                continue;
            }
            $sheet = $row->sheetPayload();
            $lotsOnly = $row->batch_id || array_filter((array) ($sheet['batch_ids'] ?? []));
            $qty = (int) $lines->sum(function ($line) use ($row, $sheet, $stock, $lotsOnly) {
                $batchId = (int) data_get($line, 'batch_id', 0);
                if ($lotsOnly && !self::matchesBatch($row, $sheet, $batchId ? $stock->batches->firstWhere('id', $batchId) : null)) {
                    return 0;
                }

                return (int) data_get($line, 'quantity', 0);
            });
            $slab = self::slabFor($row, $role, $qty);
            $free = (int) floor((float) ($slab['free_qty'] ?? 0));
            if ($slab === null || $free <= 0 || (float) ($slab['qty'] ?? 0) <= 0 || ($best && $free <= $best['free_qty'])) {
                continue;
            }

            $freeStock = $row->scheme_product_is_same === false && $row->scheme_product_stock_id
                ? \App\Models\ProductStock::with(['batches', 'product'])->find($row->scheme_product_stock_id)
                : $stock;
            if (!$freeStock) {
                continue;
            }
            $best = [
                'free_qty' => $free,
                'buy_qty' => (float) $slab['qty'],
                'discount_id' => (int) $row->id,
                'discount_code' => (string) $row->discount_code,
                'free_stock' => $freeStock,
                'same' => (int) $freeStock->id === (int) $stock->id,
            ];
        }

        return $best;
    }

    /**
     * Rough best offer percent for each product, for the customer being priced. Only for putting
     * listings in "biggest discount first" order; the price itself always comes from bestDiscount().
     *
     * @return array<int|string, float> product id => percent; key '*' is an offer on every product
     */
    public static function percentByProduct(): array
    {
        return Cache::remember('dm_percent_by_product_' . self::cacheScope(), now()->addHour(), function () {
            $user = self::pricingUser();
            $userId = $user ? (int) $user->id : 0;
            $role = getCurrentUserRole() ?: 'customer';
            $percents = [];

            foreach (self::activeRows() as $row) {
                $sheet = $row->sheetPayload();
                $scopeRole = trim((string) ($sheet['scope_role'] ?? ''));
                if (($row->customer_id && (int) $row->customer_id !== $userId) || ($scopeRole !== '' && $scopeRole !== $role)) {
                    continue;
                }
                $percent = 0.0;
                foreach (self::slabsOf($row) as $slab) {
                    if (!in_array($slab['role'], ['', $role], true)) {
                        continue;
                    }
                    $rate = (float) ($slab['rate'] ?? $row->rate ?? 0);
                    $percent = max($percent, ($slab['value_type'] ?? 'flat') === 'percent'
                        ? (float) ($slab['percent'] ?? 0)
                        : ($rate > 0 ? (float) ($slab['amount'] ?? 0) / $rate * 100 : 0.0));
                }
                if ($percent <= 0) {
                    continue;
                }

                $same = !empty($sheet['same_discount']);
                $scope = array_map('intval', array_filter((array) ($sheet['scope_products'] ?? [])));
                $ids = [];
                if ($row->product_id) {
                    $ids[] = (int) $row->product_id;
                } elseif ($row->product_stock_id) {
                    $scope[] = (int) $row->product_stock_id;
                }
                if ($scope !== [] && ($same || !$row->product_id)) {
                    $ids = array_merge($ids, DB::table('product_stocks')->whereIn('id', $scope)->pluck('product_id')->all());
                }
                if ($row->category_id) {
                    $ids = array_merge($ids, DB::table('products')->where('category_id', $row->category_id)->pluck('id')->all());
                }
                if ($row->group_id && Schema::hasColumn('products', 'group_id')) {
                    $ids = array_merge($ids, DB::table('products')->where('group_id', $row->group_id)->pluck('id')->all());
                }
                if ($ids === [] && $same && empty($sheet['near_expiry'])) {
                    $ids = ['*'];
                }
                foreach ($ids as $id) {
                    $percents[$id] = max($percents[$id] ?? 0.0, min(100.0, $percent));
                }
            }

            return $percents;
        });
    }

    /** Whether a row's product, category, group or expiry scope includes this lot, for the customer being priced. */
    public static function rowCovers(DiscountMaster $row, $product, $stock, $batch): bool
    {
        return self::covers($row, $product, $stock, $batch, (int) (self::pricingUser()->id ?? 0), getCurrentUserRole() ?: 'customer');
    }

    /** Whether a row's scope includes this lot for whichever customer and price list the row is for. */
    public static function rowReaches(DiscountMaster $row, $product, $stock, $batch): bool
    {
        return self::covers($row, $product, $stock, $batch, (int) $row->customer_id, trim((string) ($row->sheetPayload()['scope_role'] ?? '')));
    }

    private static function covers(DiscountMaster $row, $product, $stock, $batch, int $userId, string $role): bool
    {
        $sheet = $row->sheetPayload();

        if ($row->customer_id && (int) $row->customer_id !== $userId) {
            return false;
        }
        $scopeRole = trim((string) ($sheet['scope_role'] ?? ''));
        if ($scopeRole !== '' && $scopeRole !== $role) {
            return false;
        }

        $same = !empty($sheet['same_discount']);
        $direct = (int) $row->product_stock_id === (int) $stock->id;

        if ($direct) {
            if ($row->discount_type === 'batchwise') {
                return self::matchesBatch($row, $sheet, $batch);
            }

            return true;
        }
        if ($row->product_stock_id) {
            // Picked for another SKU; only "same discount" scope can widen it.
            if (!$same) {
                return false;
            }
        }

        $scope = array_map('intval', array_filter((array) ($sheet['scope_products'] ?? [])));
        if ($same && in_array((int) $stock->id, $scope, true)) {
            return true;
        }
        if ($row->category_id && (int) $product->category_id === (int) $row->category_id) {
            return true;
        }
        if ($row->group_id && (int) ($product->group_id ?? 0) === (int) $row->group_id) {
            return true;
        }
        if ($same && !empty($sheet['near_expiry'])) {
            $expiry = $batch ? batch_expiry_month_end($batch) : null;

            return $expiry && $expiry->isFuture() && $expiry->lte(now()->addDays(90));
        }

        // A "same discount" row with no other scope: every product (for that customer, if one is set).
        return $same && $scope === [] && !$row->category_id && !$row->group_id && !$row->product_stock_id;
    }

    private static function matchesBatch(DiscountMaster $row, array $sheet, $batch): bool
    {
        if (!$batch) {
            return false;
        }
        if ($row->batch_id && (int) $row->batch_id === (int) $batch->id) {
            return true;
        }

        $code = strtoupper(trim((string) ($batch->batch ?? '')));
        if ($code === '') {
            return false;
        }

        $masterIds = [];
        foreach ((array) ($sheet['batch_ids'] ?? []) as $id) {
            $id = (string) $id;
            if (strpos($id, 'bm-') === 0) {
                $masterIds[] = (int) substr($id, 3);
            } elseif ((int) $id === (int) $batch->id) {
                return true;
            }
        }
        if ($masterIds !== [] && BatchMaster::tableReady()) {
            $codes = BatchMaster::query()->whereIn('id', $masterIds)->pluck('batch_code')
                ->map(fn ($c) => strtoupper(trim((string) $c)))->all();
            if (in_array($code, $codes, true)) {
                return true;
            }
        }

        return false;
    }

    /** Every slab on the row, each with the price list it is for ('' = all). */
    private static function slabsOf(DiscountMaster $row): array
    {
        $roles = $row->sheetPayload()['roles'] ?? [];
        if (!is_array($roles) || $roles === []) {
            return [[
                'role' => trim((string) $row->role_key),
                'qty' => $row->qty_slab_from,
                'qty_to' => $row->qty_slab_to,
                'value_type' => $row->value_type,
                'amount' => $row->value_amount,
                'percent' => $row->value_percent,
            ]];
        }

        $slabs = [];
        foreach ($roles as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            foreach ((array) ($entry['slabs'] ?? []) as $slab) {
                if (is_array($slab)) {
                    $slabs[] = ['role' => trim((string) ($entry['role_key'] ?? ''))] + $slab;
                }
            }
        }

        return $slabs;
    }

    /** The slab for this price list and quantity: the highest "from qty" the order reaches. */
    private static function slabFor(DiscountMaster $row, string $role, int $qty): ?array
    {
        $slabs = array_filter(self::slabsOf($row), fn ($slab) => $slab['role'] === '' || $slab['role'] === $role);

        $picked = null;
        $pickedFrom = -1.0;
        foreach ($slabs as $slab) {
            $from = (float) ($slab['qty'] ?? 0);
            $to = $slab['qty_to'] ?? null;
            if ($qty < $from) {
                continue;
            }
            if ($to !== null && $to !== '' && (float) $to > 0 && $qty > (float) $to) {
                continue;
            }
            if ($from > $pickedFrom) {
                $picked = $slab;
                $pickedFrom = $from;
            }
        }

        return $picked;
    }

    // ----- Batch Master -> live lot ----------------------------------------------------

    /**
     * Batch / Lot Master is where a lot is added and changed. Saving a row writes it to the lot the
     * shop sells from:
     * - a batch with no lot yet makes the lot: code, months, MRP, stock, COA and price lists;
     * - a batch that has a lot updates it. A blank month, MRP, price or COA in the master never
     *   wipes what the lot has.
     * Stock on a lot that already exists moves by what was typed over what the screen showed
     * ($master->lotQtyBaseline), so a sale made while the screen was open is kept. With no baseline
     * the lot's stock is left alone. The master row then shows the lot's stock.
     */
    public static function pushBatchMasterToLot(BatchMaster $master): bool
    {
        if (!Schema::hasTable('product_batches')) {
            return false;
        }
        // Switched off or deleted: the shop stops selling it.
        if ($master->removed_at || !$master->status) {
            return BatchMaster::extendedColumnsReady() && BatchLots::takeOffSale($master);
        }

        $stock = \App\Models\ProductStock::query()->find($master->product_stock_id);
        if (!$stock) {
            return false;
        }

        $code = trim((string) $master->batch_code);
        $lot = BatchLots::lotFor($master);
        // Switched back on, or added again after a delete: the quantity on the row goes back on sale.
        if ($lot && (int) $lot->qty <= 0 && (int) $master->source_product_batch_id === (int) $lot->id
            && $master->wasChanged(['status', 'removed_at'])) {
            $master->lotQtyBaseline = 0.0;
        }
        if (!$lot && $code === '') {
            return false;
        }

        $stockBefore = (int) \App\Models\ProductBatch::query()->where('product_stock_id', $stock->id)->sum('qty');
        $day = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->toDateString() : null;
        $created = false;
        $changed = false;

        if (!$lot) {
            $prices = array_fill_keys(self::PRICE_LISTS, 0);
            foreach ($master->rolePrices() as $key => $price) {
                if (in_array($key, self::PRICE_LISTS, true) && $price !== null && (float) $price > 0) {
                    $prices[$key] = round((float) $price, 4);
                }
            }
            $lot = new \App\Models\ProductBatch();
            $lot->product_id = $master->product_id ?: $stock->product_id;
            $lot->product_stock_id = $stock->id;
            $lot->batch = $code;
            $lot->qty = max(0, (int) round((float) $master->qty));
            $lot->mrp_price = $master->mrp_price;
            $lot->manufacturing_date = $day($master->manufacturing_date);
            $lot->product_exp_date = $day($master->expiry_date);
            $lot->coa = $master->coa ?: null;
            $lot->role_price = json_encode($prices);
            $created = true;
            $changed = true;
        } else {
            if ($code !== '' && strtoupper(trim((string) $lot->batch)) !== strtoupper($code)) {
                $lot->batch = $code;
                $changed = true;
            }

            $current = is_array($lot->role_price) ? $lot->role_price : (json_decode((string) $lot->role_price, true) ?: []);
            $pricesChanged = false;
            foreach ($master->rolePrices() as $key => $price) {
                if (!in_array($key, self::PRICE_LISTS, true) || $price === null || (float) $price <= 0) {
                    continue;
                }
                if (!isset($current[$key]) || abs((float) $current[$key] - (float) $price) > 0.00001) {
                    $current[$key] = round((float) $price, 4);
                    $pricesChanged = true;
                }
            }
            if ($pricesChanged) {
                $lot->role_price = json_encode($current);
                $changed = true;
            }
            if ($master->mrp_price !== null && (float) $master->mrp_price > 0
                && abs((float) $lot->mrp_price - (float) $master->mrp_price) > 0.00001) {
                $lot->mrp_price = $master->mrp_price;
                $changed = true;
            }

            $mfg = $day($master->manufacturing_date);
            if ($mfg !== null && $day($lot->manufacturing_date) !== $mfg) {
                $lot->manufacturing_date = $mfg;
                $changed = true;
            }
            $expiry = $day($master->expiry_date);
            if ($expiry !== null && $day($lot->product_exp_date) !== $expiry) {
                $lot->product_exp_date = $expiry;
                $changed = true;
            }
            if ($master->coa && (int) $lot->coa !== (int) $master->coa) {
                $lot->coa = (int) $master->coa;
                $changed = true;
            }

            if ($master->lotQtyBaseline !== null) {
                $move = (int) round((float) $master->qty - (float) $master->lotQtyBaseline);
                if ($move !== 0) {
                    $lot->qty = max(0, (int) $lot->qty + $move);
                    $changed = true;
                }
            }
        }

        if ($changed) {
            $lot->save();
        }

        // The row now belongs to this lot and shows the stock the lot really has.
        $master->lotQtyBaseline = null;
        $link = ['qty' => (float) $lot->qty];
        if (BatchMaster::extendedColumnsReady()) {
            $link['source_product_batch_id'] = $lot->id;
        }
        $master->forceFill($link);
        if ($master->isDirty()) {
            $master->saveQuietly();
        }

        if ($changed) {
            $lots = \App\Models\ProductBatch::query()->where('product_stock_id', $stock->id)->orderBy('id')->get();
            $stock->qty = (int) $lots->sum('qty');
            if ($created && $lots->count() === 1) {
                // First lot of a new size: the size carries its MRP, expiry and COA, as the product form used to set.
                $stock->mrp_price = $lot->mrp_price;
                $stock->product_exp_date = $lot->product_exp_date;
                $stock->coa = $lot->coa;
            }
            $stock->save();

            if ($stockBefore <= 0 && (int) $stock->qty > 0 && $stock->product) {
                try {
                    app(\App\Services\ProductStockService::class)->notifyRestocked(
                        $stock->product,
                        [trim((string) $stock->variant) !== '' ? $stock->variant : translate('Default')]
                    );
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }

        return $changed;
    }
}
