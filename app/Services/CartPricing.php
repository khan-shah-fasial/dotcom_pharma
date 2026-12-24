<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use App\Utility\CartUtility;

/**
 * Keeps a saved cart on today's Discount Master prices. A cart line stores the rate it had when it
 * was added, so without this an offer that has ended is still charged and a new one is not given.
 */
class CartPricing
{
    /**
     * Re-price the paid lines, re-check the coupon on them and rebuild the free scheme lines.
     * The customer priced is MasterPricing::pricingUser().
     *
     * @param bool $withCoupon false leaves the coupon alone, so the order can refuse one that has stopped
     * @return bool whether any rate changed (the caller should load the cart again)
     */
    public static function refresh($carts, bool $withSchemes = true, bool $withCoupon = true): bool
    {
        $paid = collect($carts)->filter(fn ($cart) => $cart instanceof Cart && !$cart->is_scheme)->values();
        if ($paid->isEmpty()) {
            return false;
        }

        $changed = false;
        foreach ($paid as $cart) {
            $product = Product::with('taxes')->find($cart->product_id);
            if (!$product || $product->digital || $product->auction_product) {
                continue;
            }
            $stock = $product->stocks()
                ->when($cart->id_variant, fn ($q) => $q->where('id_variant', $cart->id_variant), fn ($q) => $q->where('variant', (string) $cart->variation))
                ->with('batches')
                ->first();
            if (!$stock) {
                continue;
            }

            $batch = $cart->batch_id ? $stock->batches->firstWhere('id', (int) $cart->batch_id) : null;
            $resolved = resolvePrice($product, $stock, $batch, max(1, (int) $cart->quantity));
            $sale = (float) $resolved['sale_price'];
            $before = (float) $resolved['before_productandbatch_discount'];
            if (abs($sale - (float) $cart->sale_price) < 0.0005 && abs($before - (float) $cart->before_productandbatch_discount) < 0.0005) {
                continue;
            }

            $savedSale = (float) $cart->sale_price;
            $savedBefore = (float) $cart->before_productandbatch_discount;
            $cart->price = (float) $resolved['price'];
            $cart->before_productandbatch_discount = $before;
            $cart->sale_price = $sale;
            $cart->tax = CartUtility::tax_calculation($product, $sale);
            $cart->save();

            // "Changed" means what the cart holds is different now. A database whose cart columns keep
            // fewer decimals than the rate stores the same rounded figure again; calling that a change
            // would send the customer back from checkout every time (seen on live, 2026-12-24).
            $cart->refresh();
            if (abs((float) $cart->sale_price - $savedSale) >= 0.0005 || abs((float) $cart->before_productandbatch_discount - $savedBefore) >= 0.0005) {
                $changed = true;
            }
        }

        // The coupon is shared out by line value, so it follows the rates. A code that is not a
        // running Discount Master coupon comes off here.
        $code = optional($paid->first(fn ($cart) => (int) $cart->coupon_applied === 1 && !empty($cart->coupon_code)))->coupon_code;
        if ($code && $withCoupon) {
            $selected = $paid->filter(fn ($cart) => (int) ($cart->status ?? 1) === 1)->values();
            $before = round((float) $paid->sum('discount'), 2);
            foreach ($paid->reject(fn ($cart) => (int) ($cart->status ?? 1) === 1) as $cart) {
                $cart->discount = 0;
                $cart->coupon_code = null;
                $cart->coupon_applied = 0;
                $cart->save();
            }
            $changed = abs(BillOffers::applyCouponToCart($code, $selected) - $before) > 0.004 || $changed;
        }

        if ($withSchemes) {
            SchemeOffers::syncCart($paid->first());
        }

        return $changed;
    }
}
