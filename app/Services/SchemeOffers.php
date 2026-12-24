<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Free goods in the cart from Discount Master Schemewise offers (MasterPricing::scheme).
 * The free cart lines are for showing the customer what they get; the order works the free
 * goods out again from the paid lines (OrderPlacementService::prepareSchemeAllocations).
 */
class SchemeOffers
{
    /**
     * Free goods the cart would hold if $paidCart had this quantity and lot.
     *
     * @return array{scheme_qty: int, allocation: array{success: bool, allocations: array, missing_qty: int}}
     */
    public static function preview(Cart $paidCart, int $newQty, $newBatchId): array
    {
        $paid = self::paidLines($paidCart)->reject(fn ($line) => $paidCart->exists && (int) $line->id === (int) $paidCart->id);
        $line = $paidCart->replicate();
        $line->quantity = $newQty;
        $line->batch_id = $newBatchId;
        $plan = self::plan($paid->push($line))[self::groupKey($line)] ?? null;

        return [
            'scheme_qty' => (int) ($plan['scheme']['free_qty'] ?? 0),
            'allocation' => $plan['allocation'] ?? ['success' => true, 'allocations' => [], 'missing_qty' => 0],
        ];
    }

    /** Rebuild every free line of the cart this line belongs to. False when free stock has run short. */
    public static function syncCart(Cart $anyLine): bool
    {
        $owner = self::owner($anyLine);
        if ($owner === []) {
            return true;
        }
        Cart::where($owner)->where('is_scheme', 1)->delete();

        $complete = true;
        foreach (self::plan(self::paidLines($anyLine)) as $plan) {
            if (!$plan['allocation']['success']) {
                $complete = false;
                continue;
            }
            $paid = $plan['lines']->first();
            $freeStock = $plan['scheme']['free_stock'];
            $same = $plan['scheme']['same'];

            foreach ($plan['allocation']['allocations'] as $row) {
                $free = Cart::firstOrNew($owner + [
                    'product_id' => $freeStock->product_id,
                    'variation' => $same ? $paid->variation : $freeStock->variant,
                    'id_variant' => $same ? $paid->id_variant : $freeStock->id_variant,
                    'batch_id' => $row['batch_id'],
                    'is_scheme' => 1,
                ]);
                $free->quantity = (int) $free->quantity + (int) $row['quantity'];
                $free->owner_id = optional($freeStock->product)->user_id ?? $paid->owner_id;
                $free->price = 0;
                $free->before_productandbatch_discount = 0;
                $free->mrp_price = 0;
                $free->sale_price = 0;
                $free->tax = 0;
                $free->shipping_cost = 0;
                $free->discount = 0;
                $free->coupon_code = '';
                $free->coupon_applied = 0;
                $free->status = $plan['lines']->contains(fn ($line) => (int) ($line->status ?? 1) === 1) ? 1 : 0;
                $free->address_id = $paid->address_id ?? 0;
                $free->product_referral_code = null;
                $free->save();
            }
        }

        return $complete;
    }

    private static function owner(Cart $cart): array
    {
        if ($cart->user_id) {
            return ['user_id' => $cart->user_id];
        }

        return $cart->temp_user_id ? ['temp_user_id' => $cart->temp_user_id] : [];
    }

    private static function paidLines(Cart $cart): Collection
    {
        $owner = self::owner($cart);

        return $owner === [] ? collect() : Cart::where($owner)->where('is_scheme', 0)->get()->toBase();
    }

    private static function groupKey($line): string
    {
        return (int) $line->product_id . '|' . ($line->id_variant ? 'id:' . $line->id_variant : (string) $line->variation);
    }

    /** One entry for each size in the cart that earns free goods, with the lots they come from. */
    private static function plan(Collection $paid): array
    {
        $reserved = [];
        foreach ($paid as $line) {
            if ($line->batch_id) {
                $reserved[(int) $line->batch_id] = ($reserved[(int) $line->batch_id] ?? 0) + (int) $line->quantity;
            }
        }

        $plans = [];
        foreach ($paid->groupBy(fn ($line) => self::groupKey($line)) as $key => $lines) {
            $first = $lines->first();
            $product = Product::find($first->product_id);
            $stock = !$product || $product->digital ? null : $product->stocks()
                ->when($first->id_variant, fn ($q) => $q->where('id_variant', $first->id_variant), fn ($q) => $q->where('variant', (string) $first->variation))
                ->with('batches')
                ->first();
            $scheme = $stock ? MasterPricing::scheme($product, $stock, $lines) : null;
            if (!$scheme) {
                continue;
            }

            $allocation = allocate_scheme_free_batches($scheme['free_stock'], $scheme['free_qty'], $reserved);
            foreach ($allocation['allocations'] as $row) {
                $reserved[(int) $row['batch_id']] = ($reserved[(int) $row['batch_id']] ?? 0) + (int) $row['quantity'];
            }
            $plans[$key] = compact('scheme', 'allocation', 'lines');
        }

        return $plans;
    }
}
