<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\CouponCollection;
use App\Http\Resources\V2\ProductMiniCollection;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    /** What a Discount Master coupon would take off the signed-in customer's cart. Nothing is saved. */
    public function apply(Request $request)
    {
        $offer = \App\Services\BillOffers::coupon($request->code);
        $lines = $offer && auth()->user() ? Cart::where('user_id', auth()->user()->id)->active()->where('is_scheme', 0)->get() : collect();
        $discount = $offer ? array_sum(\App\Services\BillOffers::couponAllocations($offer, $lines)) : 0;

        return response()->json($discount > 0
            ? ['success' => true, 'discount' => (float) $discount, 'message' => translate('Coupon code applied successfully')]
            : ['success' => false, 'message' => translate('The coupon is invalid')]);
    }

    /** Coupons are Discount Master Couponwise offers only: the ones this customer may use today. */
    public function couponList()
    {
        return response()->json([
            'data' => \App\Services\BillOffers::coupons()->map(function ($row) {
                $slabs = \App\Services\BillOffers::describe($row);
                $best = end($slabs) ?: ['from' => 0, 'to' => 0, 'value' => ''];

                return [
                    'id' => (int) $row->id,
                    'user_type' => 'admin',
                    'shop_id' => '',
                    'shop_name' => translate(get_setting('website_name')),
                    'shop_slug' => '',
                    'coupon_type' => 'cart_base',
                    'code' => trim((string) $row->coupon_code),
                    'discount' => $best['value'],
                    'coupon_product_details' => [],
                    'coupon_discount_details' => ['min_buy' => single_price($slabs[0]['from'] ?? 0), 'max_discount' => null],
                    'discount_type' => str_ends_with((string) $best['value'], '%') ? 'percent' : 'amount',
                    'start_date' => optional($row->from_date)->timestamp,
                    'end_date' => optional($row->to_date)->timestamp,
                    'slabs' => $slabs,
                ];
            })->values(),
            'success' => true,
            'status' => 200,
        ]);
    }

    public function getCouponProducts($id)
    {
        $coupon = Coupon::where('id', $id)->first();
        if($coupon->type == 'product_base'){
            $products = json_decode($coupon->details);
            $coupon_products = [];
            foreach($products as $product) {
                array_push($coupon_products, $product->product_id);
            }
            $products = get_multiple_products($coupon_products);
            return new ProductMiniCollection($products);

        }
        return $this->failed(translate('Something went wrong'));
    }

}
