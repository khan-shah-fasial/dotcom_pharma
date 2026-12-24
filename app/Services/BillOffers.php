<?php

namespace App\Services;

use App\Models\DiscountMaster;
use App\Models\ProductBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Discount Master offers on the whole bill: Amountwise (automatic), Couponwise (by code) and
 * Pointwise (points earned, paid into the wallet once the order is paid).
 * All are worked out on the goods value after product and batch discounts, before tax; the two
 * discounts add up. The customer is the one being priced (MasterPricing::pricingUser).
 */
class BillOffers
{
    /** The biggest Amountwise discount this bill qualifies for. Lines are cart rows. */
    public static function amountwise($lines): float
    {
        return round((float) self::paid($lines)
            ->groupBy(fn ($line) => (int) ($line['owner_id'] ?? 0)) // one order and invoice per seller
            ->sum(fn ($bill) => self::rows('amount_wise')->max(fn ($row) => self::discountOn($row, $bill)) ?? 0), 3);
    }

    /** The most points a Pointwise offer gives on this bill. 1 point is 1 rupee in the wallet. */
    public static function points($lines): float
    {
        return round((float) self::paid($lines)
            ->groupBy(fn ($line) => (int) ($line['owner_id'] ?? 0))
            ->sum(fn ($bill) => self::rows('pointwise')->max(fn ($row) => self::discountOn($row, $bill, false)) ?? 0), 3);
    }

    /** Running coupons this customer may use, for the Coupons page and the coupon box. */
    public static function coupons(): Collection
    {
        return self::rows('couponwise')->filter(fn ($row) => trim((string) $row->coupon_code) !== '')->values();
    }

    /** Lowest bill value a bill offer starts at, and its value as text ("5%" or a rupee amount), per slab. */
    public static function describe(DiscountMaster $row): array
    {
        return array_map(fn ($slab) => [
            'from' => $slab['from'],
            'to' => $slab['to'],
            'value' => $slab['percent'] !== null ? ($slab['percent'] + 0) . '%' : single_price($slab['amount']),
        ], self::slabs($row));
    }

    /** The running Couponwise offer with this code that this customer may use. */
    public static function coupon(?string $code): ?DiscountMaster
    {
        $code = mb_strtoupper(trim((string) $code));

        return $code === '' ? null : self::rows('couponwise')
            ->first(fn ($row) => mb_strtoupper(trim((string) $row->coupon_code)) === $code);
    }

    /** @return array<int, float> discount per cart row id; empty when the bill does not qualify */
    public static function couponAllocations(DiscountMaster $row, $lines): array
    {
        $covered = self::covered($row, self::paid($lines));
        $discount = round(self::discountOn($row, $covered), 2);

        return $discount > 0 ? allocate_coupon_discount_by_line_value($covered, $discount) : [];
    }

    /** Put the coupon on saved cart rows, or clear it when the bill no longer qualifies. */
    public static function applyCouponToCart(?string $code, $carts): float
    {
        $row = self::coupon($code);
        $allocations = $row ? self::couponAllocations($row, $carts) : [];
        foreach ($carts as $cart) {
            $discount = $allocations[(int) $cart->id] ?? 0;
            $cart->discount = $discount;
            $cart->coupon_code = $discount > 0 ? trim((string) $row->coupon_code) : null;
            $cart->coupon_applied = $discount > 0 ? 1 : 0;
            $cart->save();
        }

        return round(array_sum($allocations), 2);
    }

    private static function rows(string $type): Collection
    {
        $user = MasterPricing::pricingUser();
        $role = getCurrentUserRole() ?: 'customer';

        return MasterPricing::activeRows([$type], true)
            ->filter(function ($row) use ($user, $role) {
                $scopeRole = trim((string) ($row->sheetPayload()['scope_role'] ?? ''));

                return (!$row->customer_id || (int) $row->customer_id === (int) ($user->id ?? 0))
                    && ($scopeRole === '' || $scopeRole === $role);
            })->values();
    }

    private static function paid($lines): Collection
    {
        return collect($lines)->filter(fn ($line) => !(bool) ($line['is_scheme'] ?? false))->values();
    }

    private static function covered(DiscountMaster $row, Collection $lines): Collection
    {
        $sheet = $row->sheetPayload();
        $limited = $row->product_stock_id || $row->category_id || $row->group_id
            || !empty($sheet['near_expiry']) || array_filter((array) ($sheet['scope_products'] ?? []));

        return !$limited ? $lines : $lines->filter(function ($line) use ($row) {
            $product = get_single_product($line['product_id']);
            $stock = $product?->stocks->firstWhere('variant', $line['variation']);
            $batch = !empty($line['batch_id']) ? ProductBatch::find($line['batch_id']) : null;

            return $stock && MasterPricing::rowCovers($row, $product, $stock, $batch);
        })->values();
    }

    /** $capped: a rupee discount cannot be more than the goods; points are not capped. */
    private static function discountOn(DiscountMaster $row, Collection $lines, bool $capped = true): float
    {
        $total = (float) self::covered($row, $lines)->sum(fn ($line) => cart_coupon_line_value($line));
        $best = 0.0;
        foreach (self::slabs($row) as $slab) {
            if ($total <= 0 || $total < $slab['from'] || ($slab['to'] > 0 && $total > $slab['to'])) {
                continue;
            }
            $best = max($best, $slab['percent'] !== null
                ? $total * min(100, $slab['percent']) / 100
                : ($capped ? min($total, $slab['amount']) : $slab['amount']));
        }

        return $best;
    }

    /** @return array<int, array{from: float, to: float, percent: float|null, amount: float}> */
    private static function slabs(DiscountMaster $row): array
    {
        $amounts = array_filter((array) ($row->sheetPayload()['amounts'] ?? []), fn ($slab) => is_array($slab)
            && ((float) ($slab['percent'] ?? 0) > 0 || (float) ($slab['amount'] ?? 0) > 0));
        if ($amounts === []) {
            $amounts = [['from' => $row->qty_slab_from, 'to' => $row->qty_slab_to ?: $row->invoice_amount,
                'value_type' => $row->value_type, 'percent' => $row->value_percent, 'amount' => $row->value_amount]];
        }

        return array_map(fn ($slab) => [
            'from' => (float) ($slab['from'] ?? 0),
            'to' => (float) (($slab['to'] ?? null) ?: ($slab['slab'] ?? 0)),
            'percent' => ($slab['value_type'] ?? 'flat') === 'percent' ? (float) ($slab['percent'] ?? 0) : null,
            'amount' => (float) ($slab['amount'] ?? 0),
        ], array_values($amounts));
    }
}
