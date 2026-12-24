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

        // Coupons are Discount Master Couponwise offers only; codes from the old Coupons page do nothing.
        if (!\App\Services\BillOffers::coupon($request->coupon_code)) {
            return response()->json([
                'result' => false,
                'message' => translate('Invalid coupon code!')
            ]);
        }

        $cart_items = ($user_id != null)
            ? Cart::where('user_id', $user_id)->active()->where('is_scheme', 0)->get()
            : Cart::where('temp_user_id', $temp_user_id)->active()->where('is_scheme', 0)->get();
        $applied = $cart_items->isEmpty() ? 0 : \App\Services\BillOffers::applyCouponToCart($request->coupon_code, $cart_items);

        return response()->json([
            'result' => $applied > 0,
            'message' => $applied > 0
                ? translate('Coupon Applied')
                : translate('The bill total is outside the range for this coupon.')
        ]);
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
