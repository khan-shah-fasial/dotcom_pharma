<?php


namespace App\Http\Controllers\Api\V2;


use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Http\Request;
use App\Models\Cart;
use App\Models\Product;

class CheckoutController
{
    public function apply_coupon_code(Request $request)
    {
        $owner = $this->cartOwner($request);
        if (isset($owner['error'])) {
            return $owner['error'];
        }
        $user = $owner['user'];
        $user_id = $owner['user_id'];
        $temp_user_id = $owner['temp_user_id'];

        $coupon = Coupon::where('code', $request->coupon_code)->first();
        if ($coupon == null) {
            return response()->json([
                'result' => false,
                'message' => translate('Invalid coupon code!')
            ]);
        }

        // Welcome coupons have no start/end date of their own: they belong to a
        // logged-in user and expire on that user's assigned date (same as web).
        $userCoupon = null;
        if ($coupon->type == 'welcome_base') {
            $userCoupon = $user ? $user->userCoupon : null;
            if (!$userCoupon) {
                return response()->json([
                    'result' => false,
                    'message' => translate('Invalid coupon code!')
                ]);
            }
        }

        $cart_items     = ($user_id != null) ?
                            Cart::where('user_id', $user_id)->where('owner_id', $coupon->user_id)->active()->get():
                            Cart::where('temp_user_id', $temp_user_id)->where('owner_id', $coupon->user_id)->active()->get();

        if ($cart_items->isEmpty()) {
            return response()->json([
                'result' => false,
                'message' => translate('This coupon is not applicable to your cart products!')
            ]);
        }

        $in_range = $coupon->type == 'welcome_base'
            ? $userCoupon->expiry_date >= strtotime(date('d-m-Y H:i:s'))
            : strtotime(date('d-m-Y')) >= $coupon->start_date && strtotime(date('d-m-Y')) <= $coupon->end_date;

        if (!$in_range) {
            return response()->json([
                'result' => false,
                'message' => translate('Coupon expired!')
            ]);
        }

        // check if user already used this coupon
        if($user_id != null){
            $is_used = CouponUsage::where('user_id', $user_id)->where('coupon_id', $coupon->id)->first() != null;
            if ($is_used) {
                return response()->json([
                    'result' => false,
                    'message' => translate('You already used this coupon!')
                ]);
            }
        }

        $coupon_details = json_decode($coupon->details);


        $couponResult = coupon_cart_discount_allocations($coupon, $cart_items, $coupon_details, $userCoupon);
        $coupon_discount = $couponResult['discount'];
        $couponAllocations = $couponResult['allocations'];

        if($coupon_discount>0){
            $cart_query = $user_id != null ? Cart::where('user_id', $user_id) : Cart::where('temp_user_id', $temp_user_id);
            $cart_query->where('owner_id', $coupon->user_id)->active()->update([
                'discount' => 0,
                'coupon_code' => null,
                'coupon_applied' => 0
            ]);

            foreach ($cart_items as $cartItem) {
                $lineDiscount = $couponAllocations[(int) $cartItem->id] ?? 0;
                if ($lineDiscount <= 0) {
                    continue;
                }

                $cartItem->discount = $lineDiscount;
                $cartItem->coupon_code = $request->coupon_code;
                $cartItem->coupon_applied = 1;
                $cartItem->save();
            }


            return response()->json([
                'result' => true,
                'message' => translate('Coupon Applied')
            ]);
        }else{
            return response()->json([
                'result' => false,
                'message' => ($couponResult['excluded_discounted_items_count'] ?? 0) > 0
                    ? translate('Coupon discount is not applied to products that already have product or batch discounts.')
                    : translate('This coupon is not applicable to your cart products!')
            ]);
        }

    }


    public function remove_coupon_code(Request $request)
    {
        $owner = $this->cartOwner($request);
        if (isset($owner['error'])) {
            return $owner['error'];
        }

        $cart_query = $owner['user_id'] != null
            ? Cart::where('user_id', $owner['user_id'])
            : Cart::where('temp_user_id', $owner['temp_user_id']);
        $cart_query->update([
            'discount' => 0.00,
            'coupon_code' => "",
            'coupon_applied' => 0
        ]);

        return response()->json([
            'result' => true,
            'message' => translate('Coupon Removed')
        ]);
    }

    /**
     * Whose cart this call may touch. The routes have no auth middleware (guests
     * use temp_user_id), and user_id used to be trusted from the request body, so
     * anyone could change another customer's coupon. A user_id now has to match
     * the logged-in token; guests can only act on their own temp_user_id.
     */
    private function cartOwner(Request $request): array
    {
        $authUser = auth('sanctum')->user();
        $requestedUserId = $request->input('user_id');

        if ($requestedUserId !== null && $requestedUserId !== '' && (int) $requestedUserId > 0) {
            if (!$authUser || (int) $authUser->id !== (int) $requestedUserId) {
                return ['error' => response()->json([
                    'result' => false,
                    'message' => translate('Please log in again to use coupons.')
                ], 401)];
            }

            return ['user' => $authUser, 'user_id' => (int) $authUser->id, 'temp_user_id' => null];
        }

        if ($authUser) {
            return ['user' => $authUser, 'user_id' => (int) $authUser->id, 'temp_user_id' => null];
        }

        $tempUserId = trim((string) $request->input('temp_user_id', ''));
        if ($tempUserId === '') {
            return ['error' => response()->json([
                'result' => false,
                'message' => translate('Cart not found.')
            ], 422)];
        }

        return ['user' => null, 'user_id' => null, 'temp_user_id' => $tempUserId];
    }
}
