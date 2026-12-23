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
        self::$typeByUser = [];
    }

    /**
     * Part of every cached price key: price list, the pricing version, and the customer id
     * when that customer has Discount Master rows of their own (so nobody else sees them).
     */
    public static function cacheScope(): string
    {
        $user = self::pricingUser();
        $scope = (getCurrentUserRole() ?? 'guest') . '_pv' . self::version() . (legacy_discounts_apply() ? '' : '_dm');
        if ($user && self::customerHasOwnDiscounts((int) $user->id)) {
            $scope .= '_u' . (int) $user->id;
        }

        return $scope;
    }

    // ----- Discount Master ----------------------------------------------------------

    private static function activeRows()
    {
        if (self::$discountRows !== null) {
            return self::$discountRows;
        }
        if (!Schema::hasTable('discount_masters')) {
            return self::$discountRows = collect();
        }

        $today = now()->toDateString();

        return self::$discountRows = DiscountMaster::query()
            ->where('status', 1)
            ->whereIn('discount_type', ['productwise', 'batchwise'])
            ->where(function ($q) use ($today) {
                $q->whereNull('from_date')->orWhereDate('from_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('to_date')->orWhereDate('to_date', '>=', $today);
            })
            ->orderByDesc('id')
            ->get();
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
    public static function offersForProduct($product): array
    {
        $offers = [];
        foreach (self::activeRows() as $row) {
            $sheet = $row->sheetPayload();
            $scopeRole = trim((string) ($sheet['scope_role'] ?? ''));
            $variants = [];
            foreach ($product->stocks as $stock) {
                foreach ($stock->batches->isEmpty() ? [null] : $stock->batches as $batch) {
                    if (self::covers($row, $product, $stock, $batch, (int) $row->customer_id, $scopeRole)) {
                        $label = trim((string) $stock->variant) ?: translate('This product');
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
            if ($row->discount_type !== 'batchwise' && count($variants) > 1 && count($variants) === $product->stocks->count()) {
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
                $offers[] = [
                    'id' => (int) $row->id,
                    'code' => (string) $row->discount_code,
                    'type' => $row->discountTypeLabel(),
                    'applies_to' => implode(', ', $variants),
                    'price_list' => $role === '' ? translate('All') : (DiscountMaster::ROLE_KEYS[$role] ?? $role),
                    'customer' => $row->customer_id ? $row->customerDisplayName() : '',
                    'quantity' => $to > 0 ? ($from + 0) . ' - ' . ($to + 0) : (max(1, $from) + 0) . '+',
                    'discount' => $isPercent ? ($value + 0) . '%' : single_price($value),
                    'dates' => (optional($row->from_date)->format('d-m-Y') ?: '-') . ' ' . translate('to') . ' ' . (optional($row->to_date)->format('d-m-Y') ?: '-'),
                ];
            }
        }

        return $offers;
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

    private static function schemePills($stocks, $product): array
    {
        if (!Schema::hasTable('discount_masters')) {
            return [];
        }
        $today = now()->toDateString();
        $rows = DiscountMaster::query()->where('status', 1)->where('discount_type', 'schemewise')
            ->where(fn ($q) => $q->whereNull('from_date')->orWhereDate('from_date', '<=', $today))
            ->where(fn ($q) => $q->whereNull('to_date')->orWhereDate('to_date', '>=', $today))
            ->get();
        $user = self::pricingUser();
        $role = getCurrentUserRole() ?: 'customer';
        $pills = [];

        foreach ($rows as $row) {
            foreach ($stocks as $stock) {
                if (!self::covers($row, $product, $stock, null, $user ? (int) $user->id : 0, $role)) {
                    continue;
                }
                $variant = trim((string) $stock->variant);
                foreach ((array) ($row->sheetPayload()['roles'] ?? []) as $list) {
                    if (!in_array((string) ($list['role_key'] ?? ''), ['', $role], true)) {
                        continue;
                    }
                    foreach ((array) ($list['slabs'] ?? []) as $slab) {
                        $buy = (float) ($slab['qty'] ?? 0);
                        $free = (float) ($slab['free_qty'] ?? 0);
                        if ($buy > 0 && $free > 0) {
                            $text = translate('Scheme') . ' ' . $buy . '+' . $free . ' ' . translate('free');
                            $pills[$variant . '|' . $text] = ['variant' => $variant, 'type' => 'scheme', 'text' => $text];
                        }
                    }
                }
            }
        }

        return $pills;
    }

    /** Whether a row's product, category, group or expiry scope includes this lot, for the customer being priced. */
    public static function rowCovers(DiscountMaster $row, $product, $stock, $batch): bool
    {
        return self::covers($row, $product, $stock, $batch, (int) (self::pricingUser()->id ?? 0), getCurrentUserRole() ?: 'customer');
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

    /** Copy a Batch Master row's MRP and price lists onto the live lot the shop sells from. */
    public static function pushBatchMasterToLot(BatchMaster $master): bool
    {
        if (!Schema::hasTable('product_batches') || $master->removed_at || !$master->status) {
            return false;
        }

        $lot = null;
        if ($master->source_product_batch_id) {
            $lot = \App\Models\ProductBatch::query()
                ->where('id', $master->source_product_batch_id)
                ->where('product_stock_id', $master->product_stock_id)
                ->first();
        }
        if (!$lot) {
            $code = strtoupper(trim((string) $master->batch_code));
            if ($code === '') {
                return false;
            }
            $lot = \App\Models\ProductBatch::query()
                ->where('product_stock_id', $master->product_stock_id)
                ->whereRaw('UPPER(TRIM(batch)) = ?', [$code])
                ->orderByDesc('id')
                ->first();
        }
        if (!$lot) {
            return false;
        }

        $current = is_array($lot->role_price) ? $lot->role_price : (json_decode((string) $lot->role_price, true) ?: []);
        $changed = false;
        foreach ($master->rolePrices() as $key => $price) {
            if (!in_array($key, self::PRICE_LISTS, true) || $price === null || (float) $price <= 0) {
                continue;
            }
            if (!isset($current[$key]) || abs((float) $current[$key] - (float) $price) > 0.00001) {
                $current[$key] = round((float) $price, 4);
                $changed = true;
            }
        }
        if ($changed) {
            $lot->role_price = json_encode($current);
        }
        if ($master->mrp_price !== null && (float) $master->mrp_price > 0
            && abs((float) $lot->mrp_price - (float) $master->mrp_price) > 0.00001) {
            $lot->mrp_price = $master->mrp_price;
            $changed = true;
        }

        if ($changed) {
            $lot->save();
        }

        return $changed;
    }
}
