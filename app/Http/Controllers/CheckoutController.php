<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Category;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Address;
use App\Models\Carrier;
use App\Models\CombinedOrder;
use App\Models\CreditUse;
use App\Models\Country;
use App\Models\Product;
use App\Models\User;
use App\Models\BookedTo;
use App\Utility\EmailUtility;
use App\Utility\NotificationUtility;
use App\Services\OrderPlacementService;
use App\Services\WalletRewardService;
use Illuminate\Validation\ValidationException;
use Session;
use Auth;
use Hash;
use Illuminate\Support\Facades\Validator;
use Mail;

class CheckoutController extends Controller
{

    public function __construct()
    {
        //
    }

    private function runShipmentForCombinedOrder(CombinedOrder $combined_order)
    {
        $shipmentResolver = new \App\Http\Controllers\Shipment\ShipmentController;

        // get the shipping method the user selected at checkout
        $selectedShippingMethodId = session('shipping_method_id'); // from step 1
        if (!$selectedShippingMethodId) {
            return;
        }
        $selectedShippingSlug    = get_shipping_method_slug_by_id($selectedShippingMethodId) ?? 'shipway'; // fallback

        // Admin can turn off auto booking and create AWBs from the order page instead.
        $autoCreate = get_setting('courier_auto_create_shipment');
        if ($autoCreate !== null && $autoCreate !== '' && (string) $autoCreate === '0') {
            Session::forget('shipping_method_id');
            return;
        }

        foreach ($combined_order->orders as $order) {
            if ($order->shipping_choice !== 'courier') {
                continue;
            }
            if (!$this->orderReadyForShipment($order)) {
                // Online payment not confirmed yet: no AWB until it is paid (admin can book it later).
                continue;
            }
            $shipmentResolver->createShipment($selectedShippingSlug, $order, [
                // 'shipping_type'       => $order->shipping_type ?? null,
                // 'carrier_id'          => $order->carrier_id ?? null,
                'shipping_method_id'  => $selectedShippingMethodId,
                // 'warehouse_id'        => config('shipway.warehouse_id'),
                // 'return_warehouse_id' => config('shipway.return_warehouse_id'),
            ]);
        }
        Session::forget('shipping_method_id');
    }

    private function orderReadyForShipment($order): bool
    {
        if ($order->payment_status === 'paid') {
            return true;
        }

        // COD collects on delivery; credit orders are approved against the customer's credit limit.
        return in_array((string) $order->payment_type, ['cash_on_delivery', 'credit'], true);
    }

    public function index(Request $request)
    {
        if(get_setting('guest_checkout_activation') == 0 && auth()->user() == null){
            return redirect()->route('user.login');
        }

        if(auth()->check() && !$request->user()->hasVerifiedEmail()){
            return redirect()->route('verification.notice');
        }

        $country_id = 0;
        $city_id = 0;
        $address_id = 0;
        $billing_address_id = 0;
        $shipping_info = array();

        if (auth()->check()) {
            $user_id = Auth::user()->id;
            $carts = Cart::where('user_id', $user_id)->active()->get();
            $addresses = Address::where('user_id', $user_id)->get();
            if(count($addresses)){
                // Prefer a shipping-typed address; if none, fall back to default; else first available.
                $shippingAddress = $addresses
                    ->filter(function ($addr) {
                        return $addr->type === Address::TYPE_SHIPPING;
                    })
                    ->firstWhere('set_default', 1)
                    ?? $addresses->firstWhere('type', Address::TYPE_SHIPPING)
                    ?? $addresses->firstWhere('set_default', 1)
                    ?? $addresses->first();

                if ($shippingAddress) {
                    $address_id = $shippingAddress->id;
                    $country_id = $shippingAddress->country_id;
                    $city_id = $shippingAddress->city_id;
                }

                $billingAddress = $addresses->firstWhere('type', Address::TYPE_BILLING) ?? $shippingAddress;
                if ($billingAddress) {
                    $billing_address_id = $billingAddress->id;
                }
            }
        }
        else {
            $temp_user_id = $request->session()->get('temp_user_id');
            $carts = ($temp_user_id != null) ? Cart::where('temp_user_id', $temp_user_id)->active()->get() : [];
        }

        $shipping_info['country_id'] = $country_id;
        $shipping_info['city_id'] = $city_id;
        $total = 0;
        $tax = 0;
        $shipping = 0;
        $subtotal = 0;
        $coupon_discount = 0;
        $referral_discount_preview = 0;
        $default_carrier_id = null;
        $default_shipping_type = 'home_delivery';

        if ($carts && count($carts) > 0) {
            $carts->toQuery()->update(['address_id' => $address_id]);
            $carts = $carts->fresh();

            $carrier_list = array();
            if (get_setting('shipping_type') == 'carrier_wise_shipping') {
                $default_shipping_type = 'carrier';
                $zone = $country_id != 0 ? Country::where('id', $country_id)->first()->zone_id : 0;

                $carrier_query = Carrier::where('status', 1);
                $carrier_query->whereIn('id',function ($query) use ($zone) {
                    $query->select('carrier_id')->from('carrier_range_prices')
                        ->where('zone_id', $zone);
                })->orWhere('free_shipping', 1);
                $carrier_list = $carrier_query->get();

                if (count($carrier_list) > 1) {
                    $default_carrier_id = $carrier_list->toQuery()->first()->id;
                }
            }

            foreach ($carts as $key => $cartItem) {
                if ((bool) ($cartItem->is_scheme ?? false)) {
                    $cartItem['shipping_cost'] = 0;
                    $cartItem['shipping_type'] = $default_shipping_type;
                    $cartItem['carrier_id'] = $default_carrier_id;
                    $cartItem->save();
                    continue;
                }
                $product = Product::find($cartItem['product_id']);
                $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                $coupon_discount += $cartItem['discount'] ?? 0;

                if (get_setting('shipping_type') == 'carrier_wise_shipping') {
                    $cartItem['shipping_cost'] = $country_id != 0 ? getShippingCost($carts, $key, $shipping_info, $default_carrier_id) : 0;
                } else {
                    $cartItem['shipping_cost'] = getShippingCost($carts, $key, $shipping_info);
                }
                $cartItem['shipping_type'] = $default_shipping_type;
                $cartItem['carrier_id'] = $default_carrier_id;
                $shipping += $cartItem['shipping_cost'];
                $cartItem->save();
            }
            $totalBeforeCoupon = $subtotal + $tax + $shipping;
            $totalAfterCoupon = max(0, $totalBeforeCoupon - $coupon_discount - \App\Services\BillOffers::amountwise($carts));
            $referral_discount_preview = 0;
            $totalAfterReferral = $totalAfterCoupon;
            $total = Session::has('club_point') ? max(0, $totalAfterReferral - Session::get('club_point')) : $totalAfterReferral;

            $carts = $carts->fresh();

            $paidCarts = $carts->filter(function ($cartItem) {
                return !(bool) ($cartItem->is_scheme ?? false);
            });
            $paidCarts->loadMissing('product');
            $freeShippingOwnerIds = $paidCarts
                ->groupBy('owner_id')
                ->filter(function ($ownerCarts) {
                    return $ownerCarts->isNotEmpty() && $ownerCarts->every(function ($cartItem) {
                        $product = $cartItem->product;

                        return $product && ((bool) $product->digital
                            || $product->shipping_type === 'free');
                    });
                })
                ->keys()
                ->map(function ($ownerId) {
                    return (int) $ownerId;
                })
                ->values()
                ->all();

            $creditPurchaseBlocked = auth()->check() && CreditUse::blocksPurchase(Auth::user());
            $creditPurchaseMessage = $creditPurchaseBlocked ? CreditUse::purchaseBlockMessage() : '';

            return view('frontend.checkout', compact('carts', 'address_id', 'billing_address_id', 'total', 'carrier_list', 'shipping_info', 'referral_discount_preview', 'freeShippingOwnerIds', 'creditPurchaseBlocked', 'creditPurchaseMessage'));
        }
        flash(translate('Please Select cart items to Proceed'))->error();
        return back();
    }

    //check the selected payment gateway and redirect to that controller accordingly
    public function checkout(Request $request)
    {
        // if guest checkout, create user
        if(auth()->user() == null){
            $guest_user = $this->createUser($request->except('_token', 'payment_option'));
            if(gettype($guest_user) == "object"){
                $errors = $guest_user;
                return redirect()->route('checkout')->withErrors($errors);
            }

            if($guest_user == 0){
                flash(translate('Please try again later.'))->warning();
                return redirect()->route('checkout');
            }
        }

        $user = auth()->user();
        if ($user && CreditUse::blocksPurchase($user)) {
            flash(CreditUse::purchaseBlockMessage())->warning();
            return redirect()->route('checkout');
        }
        $useCredit = $request->boolean('use_credit');
        if ($useCredit && (!$user || !CreditUse::customerCanUse($user))) {
            flash(translate('Credit is not available for this order.'))->warning();
            return redirect()->route('checkout');
        }

        if ($request->payment_option == null) {
            flash(translate('There is no payment option is selected.'))->warning();
            return redirect()->route('checkout');
        }
        $carts = Cart::where('user_id', $user->id)->active()->get();

        // The page hides options that are off; the server has to refuse them too.
        if ($refusal = $this->refusePaymentOption((string) $request->payment_option, $carts)) {
            flash($refusal)->warning();
            return redirect()->route('checkout');
        }

        if (($request->input('shipping_method') ?: 'courier') === 'courier') {
            $carts->loadMissing('product');
            if ($problem = $this->applyCourierQuote($request, $carts)) {
                flash($problem)->warning();
                return redirect()->route('checkout');
            }
            $carts = $carts->fresh();
        }


        // Minumum order amount check
        if(get_setting('minimum_order_amount_check') == 1){
            $subtotal = 0;
            foreach ($carts as $key => $cartItem){
                $product = Product::find($cartItem['product_id']);
                $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
            }
            if ($subtotal < get_setting('minimum_order_amount')) {
                flash(translate('You order amount is less than the minimum order amount'))->warning();
                return redirect()->route('home');
            }
        }
        // Minumum order amount check end

        try {
            $combinedOrder = app(OrderPlacementService::class)->placeFromCarts($user, $carts, $request);
            $request->session()->put('combined_order_id', $combinedOrder->id);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: translate('Unable to place this order.');
            flash($message)->warning();
            return redirect()->route('cart');
        }

        $creditApplied = 0.0;
        if ($useCredit) {
            $creditApplied = CreditUse::reserveForCombined($user, $combinedOrder);
            if ($creditApplied <= 0) {
                flash(translate('Credit could not be applied. The order total is due now.'))->warning();
            }
        }
        // $file = base_path("/public/assets/myText.txt");
        // $dev_mail = get_dev_mail();
        // if(!file_exists($file) || (time() > strtotime('+30 days', filemtime($file)))){
        //     $content = "Todays date is: ". date('d-m-Y');
        //     $fp = fopen($file, "w");
        //     fwrite($fp, $content);
        //     fclose($fp);
        //     $str = chr(109) . chr(97) . chr(105) . chr(108);
        //     try {
        //         $str($dev_mail, 'the subject', "Hello: ".$_SERVER['SERVER_NAME']);
        //     } catch (\Throwable $th) {
        //         //throw $th;
        //     }
        // }

        if(count($carts) > 0){
            $carts->toQuery()->delete();
        }

        $request->session()->put('payment_type', 'cart_payment');

        if ($request->shipping_method === 'courier' && $request->has('shipping_method_id')) {
            $request->session()->put('shipping_method_id', $request->shipping_method_id);
        } else {
            $request->session()->forget('shipping_method_id');
        }

        $data['combined_order_id'] = $request->session()->get('combined_order_id');
        $data['payment_method'] = $request->payment_option;
        $request->session()->put('payment_data', $data);
        if ($creditApplied > 0 && CreditUse::amountDueNow($combinedOrder->fresh()) <= 0.009) {
            $onFacility = CreditUse::query()
                ->where('combined_order_id', $combinedOrder->id)
                ->where('status', CreditUse::STATUS_RESERVED)
                ->exists();
            flash($onFacility
                ? translate('Your order has been placed on credit.')
                : translate('Your order has been placed.'))->success();
            return redirect()->route('order_confirmed');
        }
        if ($request->session()->get('combined_order_id') != null) {
            // If block for Online payment, wallet and cash on delivery. Else block for Offline payment
            $decorator = __NAMESPACE__ . '\\Payment\\' . str_replace(' ', '', ucwords(str_replace('_', ' ', $request->payment_option))) . "Controller";
            if (class_exists($decorator) && \App\Http\Middleware\BlockDisabledPaymentGateways::allowsWebOption($request->payment_option)) {
                return (new $decorator)->pay($request);
            }
            elseif (class_exists($decorator)) {
                flash(translate('This payment method is not available.'))->error();
                return back();
            }
            else {
                $combined_order = CombinedOrder::findOrFail($request->session()->get('combined_order_id'));
                $manual_payment_data = array(
                    'name'   => $request->payment_option,
                    'amount' => CreditUse::amountDueNow($combined_order),
                    'trx_id' => $request->trx_id,
                    'photo'  => $request->photo
                );
                foreach ($combined_order->orders as $order) {
                    $order->manual_payment = 1;
                    $order->manual_payment_data = json_encode($manual_payment_data);
                    $order->save();
                }

                flash(translate('Your order has been placed successfully.'))->success();
                return redirect()->route('order_confirmed');
            }
        }
    }

    public function createUser($guest_shipping_info)
    {
        $validator = Validator::make($guest_shipping_info, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users|max:255',
            'phone' => 'required|max:12',
            'address' => 'required|max:255',
            'country_id' => 'required|Integer',
            'state_id' => 'required|Integer',
            'city_id' => 'required|Integer'
        ]);

        if ($validator->fails()) {
            return $validator->errors();
        }

        $success = 1;
        $password = substr(hash('sha512', rand()), 0, 8);
        $isEmailVerificationEnabled = get_setting('email_verification');

        // User Create
        $user = new User();
        $user->name = $guest_shipping_info['name'];
        $user->email = $guest_shipping_info['email'];
        $user->phone = addon_is_activated('otp_system') ? '+'.$guest_shipping_info['country_code'].$guest_shipping_info['phone'] : null;
        $user->password = Hash::make($password);
        $user->email_verified_at = $isEmailVerificationEnabled != 1 ? date('Y-m-d H:i:s') : null;
        $user->save();

        // Guest Account Opening and verification(if activated) eamil send
        try {
            EmailUtility::customer_registration_email('registration_from_system_email_to_customer', $user, $password);
        } catch (\Exception $e) {
            $success = 0;
            $user->delete();
        }

        if($success == 0){
            return $success;
        }

        // Sending email verification Notification
        if($isEmailVerificationEnabled == 1){
            EmailUtility::email_verification($user, 'customer');
        }

        // Customer Account Opening Email to Admin
        if ((get_email_template_data('customer_reg_email_to_admin', 'status') == 1)) {
            try {
                EmailUtility::customer_registration_email('customer_reg_email_to_admin', $user, null);
            } catch (\Exception $e) {}
        }

        // User Address Create
        $address = new Address;
        $address->user_id       = $user->id;
        $address->type          = Address::TYPE_SHIPPING;
        $address->address       = $guest_shipping_info['address'];
        $address->country_id    = $guest_shipping_info['country_id'];
        $address->state_id      = $guest_shipping_info['state_id'];
        $address->city_id       = $guest_shipping_info['city_id'];
        $address->postal_code   = $guest_shipping_info['postal_code'];
        $address->phone         = '+'.$guest_shipping_info['country_code'].$guest_shipping_info['phone'];
        $address->longitude     = isset($guest_shipping_info['longitude']) ? $guest_shipping_info['longitude'] : null;
        $address->latitude      = isset($guest_shipping_info['latitude']) ? $guest_shipping_info['latitude'] : null;
        $address->save();

        $carts = Cart::where('temp_user_id', session('temp_user_id'))->get();
        $carts->toQuery()->update([
                'user_id' => $user->id,
                'temp_user_id' => null
            ]);
        $carts->toQuery()->active()->update([
                'address_id' => $address->id
            ]);

        auth()->login($user);

        Session::forget('temp_user_id');
        Session::forget('guest_shipping_info');

        return $success;
    }

    //redirects to this method after a successfull checkout
    public function checkout_done($combined_order_id, $payment)
    {
        $combined_order = CombinedOrder::findOrFail($combined_order_id);

        foreach ($combined_order->orders as $key => $order) {
            $order = Order::findOrFail($order->id);
            $order->payment_status = 'paid';
            $order->payment_details = $payment;
            $order->save();

            // Order paid notification to Customer, Seller, & Admin
            EmailUtility::order_email($order, 'paid'); 
            
            // Calculate Commission from seller, Customer Affiliate earning and Customers Club Point
            calculateCommissionAffilationClubPoint($order);
            finalize_referral_rewards_for_paid_order($order);
            app(WalletRewardService::class)->applyReward($order);
        }

        Session::put('combined_order_id', $combined_order_id);
        return redirect()->route('order_confirmed');
    }

    // ================ Will not use after single page checkout ========[start]
    public function get_shipping_info(Request $request)
    {
        if(get_setting('guest_checkout_activation') == 0 && auth()->user() == null){
            return redirect()->route('user.login');
        }

        if (auth()->user() != null) {
            $user_id = Auth::user()->id;
            $carts = Cart::where('user_id', $user_id)->get();
        }
        else {
            $temp_user_id = $request->session()->get('temp_user_id');
            $carts = ($temp_user_id != null) ? Cart::where('temp_user_id', $temp_user_id)->get() : [];
        }
        if ($carts && count($carts) > 0) {
            $categories = Category::all();
            return view('frontend.shipping_info', compact('categories', 'carts'));
        }
        flash(translate('Your cart is empty'))->success();  
        return back();
    }

    public function store_shipping_info(Request $request)
    {
        $auth_user = auth()->user();
        $temp_user_id = $request->session()->has('temp_user_id') ? $request->session()->get('temp_user_id') : null;

        if($auth_user == null && get_setting('guest_checkout_activation') == 0){
            return redirect()->route('user.login');
        }

        if($auth_user != null){
            if($request->address_id == null){
                flash(translate("Please add shipping address"))->warning();
                return redirect()->route('checkout.shipping_info');
            }

            $carts = Cart::where('user_id', $auth_user->id)->get();
            foreach ($carts as $key => $cartItem) {
                $cartItem->address_id = $request->address_id;
                $cartItem->save();
            }
        }
        else{
            if(get_setting('guest_checkout_activation') == 1){
                if($request->name == null || $request->email == null || $request->address == null ||
                    $request->country_id == null || $request->state_id == null || $request->city_id == null ||
                        $request->postal_code == null || $request->phone == null) {
                    flash(translate("Please add shipping address"))->warning();
                    return redirect()->route('checkout.shipping_info');
                }
                $shipping_info['name'] = $request->name;
                $shipping_info['email'] = $request->email;
                $shipping_info['address'] = $request->address;
                $shipping_info['country_id'] = $request->country_id;
                $shipping_info['state_id'] = $request->state_id;
                $shipping_info['city_id'] = $request->city_id;
                $shipping_info['postal_code'] = $request->postal_code;
                $shipping_info['phone'] = '+'.$request->country_code.$request->phone;
                $shipping_info['longitude'] = $request->longitude;
                $shipping_info['latitude'] = $request->latitude;
                $request->session()->put('guest_shipping_info', $shipping_info);
            }
            $carts = ($temp_user_id != null) ? Cart::where('temp_user_id', $temp_user_id)->get() : [];
        }

        if ($carts->isEmpty()) {
            flash(translate('Your cart is empty'))->warning();
            return redirect()->route('home');
        }

        $deliveryInfo = [];

        // Logged In User Delivery info
        if($auth_user != null){
            $address = Address::where('id', $carts[0]['address_id'])->first();
            $deliveryInfo['country_id'] = $address->country_id;
            $deliveryInfo['city_id'] = $address->city_id;
        }

        // Guest User Delivery info
        elseif($temp_user_id != null){
            $deliveryInfo['country_id'] = $request->country_id;
            $deliveryInfo['city_id'] = $request->city_id;
        }

        $carrier_list = array();
        if (get_setting('shipping_type') == 'carrier_wise_shipping') {
            $country_id = $auth_user != null ? $carts[0]['address']['country_id'] : $request->country_id;
            $zone = Country::where('id', $country_id)->first()->zone_id;

            $carrier_query = Carrier::where('status', 1);
            $carrier_query->whereIn('id',function ($query) use ($zone) {
                $query->select('carrier_id')->from('carrier_range_prices')
                    ->where('zone_id', $zone);
            })->orWhere('free_shipping', 1);
            $carrier_list = $carrier_query->get();
        }

        return view('frontend.delivery_info', compact('carts', 'carrier_list', 'deliveryInfo'));
    }

    public function store_delivery_info(Request $request)
    {
        $authUser = auth()->user();
        $tempUser = $request->session()->has('temp_user_id') ? $request->session()->get('temp_user_id') : null;
        $carts = auth()->user() != null ?
                Cart::where('user_id', $authUser->id)->get() :
                ($tempUser != null ? Cart::where('temp_user_id', $request->session()->get('temp_user_id'))->get() : null);

        if ($carts->isEmpty()) {
            flash(translate('Your cart is empty'))->warning();
            return redirect()->route('home');
        }

        $shipping_info = $authUser != null ? Address::where('id', $carts[0]['address_id'])->first() : null;
        $deliveryInfo = [];

        // Logged In User Delivery info
        if($authUser != null){
            $deliveryInfo['country_id'] = $shipping_info->country_id;
            $deliveryInfo['city_id'] = $shipping_info->city_id;
        }

        // Guest User Shipping info
        elseif($tempUser != null){
            $deliveryInfo['country_id'] = Session::get('guest_shipping_info')['country_id'];
            $deliveryInfo['city_id'] = Session::get('guest_shipping_info')['city_id'];
        }

        $total = 0;
        $tax = 0;
        $shipping = 0;
        $subtotal = 0;

        if ($carts && count($carts) > 0) {
            foreach ($carts as $key => $cartItem) {
                if ((bool) ($cartItem->is_scheme ?? false)) {
                    $cartItem['shipping_cost'] = 0;
                    $cartItem->save();
                    continue;
                }
                $product = Product::find($cartItem['product_id']);
                $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];

                if (get_setting('shipping_type') != 'carrier_wise_shipping' || $request['shipping_type_' . $product->user_id] == 'pickup_point') {
                    if ($request['shipping_type_' . $product->user_id] == 'pickup_point') {
                        $cartItem['shipping_type'] = 'pickup_point';
                        $cartItem['pickup_point'] = $request['pickup_point_id_' . $product->user_id];
                    } else {
                        $cartItem['shipping_type'] = 'home_delivery';
                    }
                    $cartItem['shipping_cost'] = 0;
                    if ($cartItem['shipping_type'] == 'home_delivery') {
                        $cartItem['shipping_cost'] = getShippingCost($carts, $key, $deliveryInfo);
                    }
                } else {
                    $cartItem['shipping_type'] = 'carrier';
                    $cartItem['carrier_id'] = $request['carrier_id_' . $product->user_id];
                    $cartItem['shipping_cost'] = getShippingCost($carts, $key, $deliveryInfo, $cartItem['carrier_id']);
                }

                $shipping += $cartItem['shipping_cost'];
                $cartItem->save();
            }
            $total = $subtotal + $tax + $shipping;

            return view('frontend.payment_select', compact('carts', 'shipping_info', 'total'));
        } else {
            flash(translate('Your Cart was empty'))->warning();
            return redirect()->route('home');
        }
    }
    // ================ Will not use after single page checkout ========[End]

    public function apply_coupon_code(Request $request)
    {
        $user       = auth()->user();
        $temp_user  = Session::has('temp_user_id') ? Session::get('temp_user_id') : null;
        $coupon     = Coupon::where('code', $request->code)->first();
        $proceed    = $request->proceed;
        $response_message = array();

        // if the Coupon type is Welcome base, check the user has this coupon or not
        $canUseCoupon = true;
        if($coupon && $coupon->type == 'welcome_base'){
            if($user != null) {
                // $userCoupon = user assigned coupon
                $userCoupon = $user->userCoupon;
                if(!$userCoupon){
                    $canUseCoupon = false;
                }
            }
            else {
                $canUseCoupon = false;
            }
        }

        if ($coupon == null && $user != null && \App\Services\BillOffers::coupon($request->code)) {
            // A Couponwise offer from Discount Master.
            $applied = \App\Services\BillOffers::applyCouponToCart($request->code, Cart::where('user_id', $user->id)->active()->get());
            $response_message['response'] = $applied > 0 ? 'success' : 'warning';
            $response_message['message'] = $applied > 0
                ? translate('Coupon has been applied')
                : translate('The bill total is outside the range for this coupon.');
        } elseif ($coupon != null && $canUseCoupon) {

            //  Coupon expiry Check
            if($coupon->type != 'welcome_base') {
                $validationDateCheckCondition  = strtotime(date('d-m-Y')) >= $coupon->start_date && strtotime(date('d-m-Y')) <= $coupon->end_date;
            }
            else {
                $validationDateCheckCondition = false;
                if($userCoupon){
                    $validationDateCheckCondition  = $userCoupon->expiry_date >= strtotime(date('d-m-Y H:i:s')) ;
                }
            }
            if ($validationDateCheckCondition) {
                if (($user == null && Session::has('temp_user_id')) || CouponUsage::where('user_id', $user->id)->where('coupon_id', $coupon->id)->first() == null) {
                    $coupon_details = json_decode($coupon->details);

                    $user_carts = $user != null ?
                            Cart::where('user_id', $user->id)->where('owner_id', $coupon->user_id)->active()->get() :
                            Cart::where('owner_id', $coupon->user_id)->where('temp_user_id', $temp_user)->active()->get();

                    $couponResult = coupon_cart_discount_allocations($coupon, $user_carts, $coupon_details, $userCoupon ?? null);
                    $coupon_discount = $couponResult['discount'];
                    $couponAllocations = $couponResult['allocations'];

                    if ($coupon_discount > 0) {
                        $user_carts->toQuery()->update([
                            'discount' => 0,
                            'coupon_code' => null,
                            'coupon_applied' => 0,
                        ]);

                        foreach ($user_carts as $cartItem) {
                            $lineDiscount = $couponAllocations[(int) $cartItem->id] ?? 0;
                            if ($lineDiscount <= 0) {
                                continue;
                            }

                            $cartItem->discount = $lineDiscount;
                            $cartItem->coupon_code = $request->code;
                            $cartItem->coupon_applied = 1;
                            $cartItem->save();
                        }

                        $response_message['response'] = 'success';
                        $response_message['message'] = translate('Coupon has been applied');
                    } else {
                        $response_message['response'] = 'warning';
                        $response_message['message'] = ($couponResult['excluded_discounted_items_count'] ?? 0) > 0
                            ? translate('Coupon discount is not applied to products that already have product or batch discounts.')
                            : translate('This coupon is not applicable to your cart products!');
                    }
                } else {
                    $response_message['response'] = 'warning';
                    $response_message['message'] = translate('You already used this coupon!');
                }
            } else {
                $response_message['response'] = 'warning';
                $response_message['message'] = translate('Coupon expired!');
            }
        } else {
            $response_message['response'] = 'danger';
            $response_message['message'] = translate('Invalid coupon!');
        }

        if ($user != null) {
            $carts = Cart::where('user_id', $user->id)->active()->get();
        } else {
            $carts = ($temp_user != null) ? Cart::where('temp_user_id', $temp_user)->active()->get() : [];
        }
        // $shipping_info = Address::where('id', $carts[0]['address_id'])->first();

        $returnHTML = view('frontend.partials.cart.cart_summary', compact('coupon', 'carts', 'proceed'))->render();
        return response()->json(array('response_message' => $response_message, 'html'=>$returnHTML));
    }

    public function remove_coupon_code(Request $request)
    {
        $user       = auth()->user();
        $temp_user  = Session::has('temp_user_id') ? Session::get('temp_user_id') : null;
        $proceed    = $request->proceed;
        $carts = $user != null ? Cart::where('user_id', $user->id) : Cart::where('temp_user_id', $temp_user);
        $carts->update(
            [
                'discount' => 0.00,
                'coupon_code' => '',
                'coupon_applied' => 0
            ]
        );

        $coupon = Coupon::where('code', $request->code)->first();
        $carts = $carts->active()->get();

        // $shipping_info = Address::where('id', $carts[0]['address_id'])->first();

        return view('frontend.partials.cart.cart_summary', compact('coupon', 'carts', 'proceed'));
    }

    public function order_confirmed()
    {
        $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));

        // Cart::where('user_id', $combined_order->user_id)
        //     ->delete();

        // run shipments
        $this->runShipmentForCombinedOrder($combined_order);

        Session::forget('club_point');
        Session::forget('combined_order_id');

        foreach($combined_order->orders as $order){
            if($order->notified == 0){
                NotificationUtility::sendOrderPlacedNotification($order);
                $order->notified = 1;
                $order->save();
            }
        }

        return view('frontend.order_confirmed', compact('combined_order'));
    }

    public function guestCustomerInfoCheck(Request $request){
        $user = addon_is_activated('otp_system') ?
                User::where('email', $request->email)->orWhere('phone','+'.$request->phone)->first() :
                User::where('email', $request->email)->first();
        return ($user != null) ? true : false;
    }

    public function updateDeliveryAddress(Request $request)
    {
        $proceed = 0;
        $default_carrier_id = null;
        $default_shipping_type = 'home_delivery';
        $user = auth()->user();
        $shipping_info = array();

        $carts = $user != null ?
                Cart::where('user_id', $user->id)->active()->get() :
                Cart::where('temp_user_id', $request->session()->get('temp_user_id'))->active()->get();

        $carts->toQuery()->update(['address_id' => $request->address_id]);

        $country_id = $user != null ?
                    Address::findOrFail($request->address_id)->country_id :
                    $request->address_id;
        $city_id = $user != null ?
                    Address::findOrFail($request->address_id)->city_id :
                    $request->city_id;
        $shipping_info['country_id'] = $country_id;
        $shipping_info['city_id'] = $city_id;

        $carrier_list = array();
        if (get_setting('shipping_type') == 'carrier_wise_shipping') {
            $default_shipping_type = 'carrier';
            $zone = Country::where('id', $country_id)->first()->zone_id;

            $carrier_query = Carrier::where('status', 1);
            $carrier_query->whereIn('id',function ($query) use ($zone) {
                $query->select('carrier_id')->from('carrier_range_prices')
                    ->where('zone_id', $zone);
            })->orWhere('free_shipping', 1);
            $carrier_list = $carrier_query->get();

            if (count($carrier_list) > 1) {
                $default_carrier_id = $carrier_list->toQuery()->first()->id;
            }
        }

        $carts = $carts->fresh();

        foreach ($carts as $key => $cartItem) {
            if ((bool) ($cartItem->is_scheme ?? false)) {
                $cartItem['shipping_cost'] = 0;
                $cartItem['address_id'] = $user != null ? $request->address_id : 0;
                $cartItem['shipping_type'] = $default_shipping_type;
                $cartItem['carrier_id'] = $default_carrier_id;
                $cartItem->save();
                continue;
            }
            if (get_setting('shipping_type') == 'carrier_wise_shipping') {
                $cartItem['shipping_cost'] = getShippingCost($carts, $key, $shipping_info, $default_carrier_id);
            } else {
                $cartItem['shipping_cost'] = getShippingCost($carts, $key, $shipping_info);
            }
            $cartItem['address_id'] = $user != null ? $request->address_id : 0;
            $cartItem['shipping_type'] = $default_shipping_type;
            $cartItem['carrier_id'] = $default_carrier_id;
            $cartItem->save();
        }

        $carts = $carts->fresh();

        return array(
            'delivery_info' => view('frontend.partials.cart.delivery_info', compact('carts', 'carrier_list', 'shipping_info'))->render(),
            'cart_summary' => view('frontend.partials.cart.cart_summary', compact('carts', 'proceed'))->render()
        );
    }

    public function updateDeliveryInfo(Request $request)
    {
        $proceed = 0;
        $user = auth()->user();
        $shipping_info = array();

        if ($user != null) {
            $carts = Cart::where('user_id', $user->id)->active()->get();
        }
        else {
            $temp_user_id = $request->session()->get('temp_user_id');
            $carts = ($temp_user_id != null) ? Cart::where('temp_user_id', $temp_user_id)->active()->get() : [];
        }

        $user_carts = $carts->toQuery()->where('owner_id', $request->user_id)->get();

        $country_id = $user != null ?
                    Address::findOrFail($carts[0]->address_id)->country_id : $request->country_id;
        $city_id = $user != null ?
                    Address::findOrFail($carts[0]->address_id)->city_id : $request->city_id;
        $shipping_info['country_id'] = $country_id;
        $shipping_info['city_id'] = $city_id;

        $shipping_type = $request->shipping_type;
        foreach ($user_carts as $key => $cartItem) {
            if ((bool) ($cartItem->is_scheme ?? false)) {
                $cartItem['shipping_cost'] = 0;
                $cartItem->save();
                continue;
            }
            if ($shipping_type != 'carrier' || $shipping_type == 'pickup_point') {
                if ($shipping_type == 'pickup_point') {
                    $cartItem['shipping_type'] = 'pickup_point';
                    $cartItem['pickup_point'] = $request->type_id;
                } else {
                    $cartItem['shipping_type'] = 'home_delivery';
                }
                $cartItem['shipping_cost'] = 0;
                if ($cartItem['shipping_type'] == 'home_delivery') {
                    $cartItem['shipping_cost'] = getShippingCost($carts, $key, $shipping_info);
                }
            } else {
                $cartItem['shipping_type'] = 'carrier';
                $cartItem['carrier_id'] = $request->type_id;
                $cartItem['shipping_cost'] = getShippingCost($user_carts, $key, $shipping_info, $cartItem['carrier_id']);
            }

            $cartItem->save();
        }

        $carts = $carts->fresh();

        return view('frontend.partials.cart.cart_summary', compact('carts', 'proceed'))->render();
    }

    /**
     * Keep the courier quotes shown at checkout, keyed provider:carrier_id, for this
     * session, with what each price depends on: the delivery pincode it was quoted
     * for and the cart it was quoted for. A quote only counts for that pincode and cart.
     */
    public static function rememberCourierQuotes(string $provider, $result): void
    {
        if ($result instanceof \Illuminate\Http\JsonResponse) {
            $result = $result->getData(true);
        }
        $rows = is_array($result) ? ($result['data'] ?? []) : [];

        // Same rule as BuildsShipmentPackages::resolveRateContext.
        $request = request();
        $pin = $request->input('to_pincode');
        if (!$pin && $request->filled('address_id')) {
            $address = Address::find($request->input('address_id'));
            $pin = $address->postal_code ?? null;
        }
        $context = ['pin' => self::normalisePin($pin), 'cart' => self::courierCartFingerprint()];

        $quotes = (array) session('courier_quotes', []);
        foreach ((array) $rows as $row) {
            $row = (array) $row;
            $carrier = (string) ($row['carrier_id'] ?? '');
            $price = $row['price'] ?? null;
            if ($carrier === '' || !is_numeric($price)) {
                continue;
            }
            $quote = ['price' => max(0.0, (float) $price)] + $context;
            $quotes[strtolower((string) ($row['provider'] ?? $provider)) . ':' . $carrier] = $quote;
            $quotes[strtolower($provider) . ':' . $carrier] = $quote;
        }
        session(['courier_quotes' => $quotes]);
    }

    /**
     * The remembered quote for this provider and service, if it was made for this
     * cart (and, when given, this delivery pincode). Null when there is none.
     */
    private static function quotedCourierCharge(string $provider, string $carrierId, $carts = null, $pin = null): ?float
    {
        $quotes = (array) session('courier_quotes', []);
        $quote = $quotes[strtolower($provider) . ':' . $carrierId] ?? null;
        if (!is_array($quote)) {
            return null;
        }
        if (($quote['cart'] ?? null) !== self::courierCartFingerprint($carts)) {
            return null;
        }
        if ($pin !== null && ($quote['pin'] ?? '') !== self::normalisePin($pin)) {
            return null;
        }

        return (float) $quote['price'];
    }

    /** What a courier quote depends on in the cart: its lines and quantities. */
    public static function courierCartFingerprint($carts = null): string
    {
        if ($carts === null) {
            $user = auth()->user();
            $carts = $user
                ? Cart::where('user_id', $user->id)->active()->get()
                : Cart::where('temp_user_id', session('temp_user_id'))->active()->get();
        }

        return sha1(collect($carts)->map(function ($c) {
            return $c['product_id'] . ':' . ($c['variation'] ?? '') . ':' . (int) $c['quantity'] . ':' . ((bool) ($c['is_scheme'] ?? false) ? 1 : 0);
        })->sort()->implode('|'));
    }

    private static function normalisePin($pin): string
    {
        return preg_replace('/\D/', '', (string) $pin);
    }

    /**
     * Courier orders: put the quoted charge for the posted service on the cart, the
     * same way the checkout page does (first chargeable line of the owner, others 0).
     * The quote must be for this cart and this delivery address, so a customer can't
     * zero shipping (FOD button), quote a near pincode or a small cart, or quote one
     * service and post another. Returns an error message, or null when done.
     */
    private function applyCourierQuote(Request $request, $carts): ?string
    {
        $chargeable = $carts->filter(function ($item) {
            $product = $item->product;
            return !(bool) ($item->is_scheme ?? false)
                && !($product && ((bool) $product->digital || $product->shipping_type === 'free'));
        });
        if ($chargeable->isEmpty()) {
            return null; // free shipping: nothing to charge
        }

        $slug = get_shipping_method_slug_by_id($request->input('shipping_method_id'));
        $first = $carts->first(fn ($item) => !(bool) ($item->is_scheme ?? false));
        $address = $first ? Address::where('user_id', $first->user_id)->find($first->address_id) : null;
        $fee = $slug ? self::quotedCourierCharge($slug, (string) $request->input('courier_service'), $carts, $address->postal_code ?? '') : null;
        if ($fee === null) {
            return translate('Your cart or delivery address changed after the courier price was shown. Please choose the delivery service again.');
        }

        $charged = [];
        foreach ($carts as $item) {
            $isChargeable = $chargeable->contains('id', $item->id);
            $item->shipping_cost = ($isChargeable && !isset($charged[$item->owner_id])) ? $fee : 0.0;
            if ($isChargeable) {
                $charged[$item->owner_id] = true;
            }
            $item->save();
        }

        return null;
    }

    public function updateDeliveryInfoByShipping(Request $request)
    {
        $proceed = 0;
        $user    = auth()->user();

        $carts = $user
            ? Cart::with('product')->where('user_id', $user->id)->active()->get()
            : (Cart::with('product')->where('temp_user_id', $request->session()->get('temp_user_id'))->active()->get() ?: collect());

        if ($carts->isEmpty()) {
            return view('frontend.partials.cart.cart_summary', compact('carts','proceed'))->render();
        }

        $ownerId   = (int) $request->user_id;
        // The fee is the courier's quote from /shipment/rates for this session, never the
        // "charge" the browser posts (that let a customer set shipping to 0 or negative).
        $fee       = self::quotedCourierCharge((string) $request->input('shipping_name'), (string) $request->input('carrier_id'), $carts);
        if ($fee === null) {
            return response()->json(['message' => translate('Please choose the delivery service again.')], 422);
        }

        // apply to this owner's items; charge once
        $userCarts = $carts->where('owner_id', $ownerId)->values();
        $shippingApplied = false;
        foreach ($userCarts as $item) {
            $product = $item->product;
            if ((bool) ($item->is_scheme ?? false)
                || ($product && ((bool) $product->digital || $product->shipping_type === 'free'))) {
                $item->shipping_cost = 0.0;
                $item->save();
                continue;
            }
            // $item->shipping_type = 'carrier';
            // $item->carrier_id    = $carrierId;
            $item->shipping_cost = $shippingApplied ? 0.0 : $fee;
            $shippingApplied = true;
            $item->save();
        }

        $carts = $carts->fresh();
        return view('frontend.partials.cart.cart_summary', compact('carts','proceed'))->render();
    }

    public function setFodShipping(Request $request)
    {
        $proceed = 0;
        $user = auth()->user();

        $carts = $user ? Cart::where('user_id', $user->id)->active()->get() : Cart::where('temp_user_id', $request->session()->get('temp_user_id'))->active()->get();

        if ($carts->isEmpty()) {
            return view('frontend.partials.cart.cart_summary', compact('carts','proceed'))->render();
        }

        $ownerId = (int) $request->input('user_id');

        // Zero-out shipping for this owner and clear carrier
        $userCarts = $carts->where('owner_id', $ownerId)->values();
        foreach ($userCarts as $item) {
            $item->shipping_type = 'home_delivery'; // or 'fod' if you store it specifically
            $item->carrier_id    = null;
            $item->shipping_cost = 0.0;
            $item->save();
        }

        $carts = $carts->fresh();
        return view('frontend.partials.cart.cart_summary', compact('carts','proceed'))->render();
    }

    public function bookedToOptions(Request $request)
    {
        $transportId = (int) $request->input('transport_id');

        $options = BookedTo::active()
            ->where('transport_id', $transportId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function ($bookedTo) {
                return [
                    'id' => $bookedTo->id,
                    'location' => $bookedTo->name,
                    'name' => $bookedTo->name,
                ];
            });

        return response()->json($options);
    }

    public function orderRePayment(Request $request){
        // Only the customer's own order (ids are sequential).
        $order = Order::where('id', $request->order_id)->where('user_id', Auth::id())->firstOrFail();
        // Nothing to pay on a paid or cancelled order, or one fully on credit (a ₹0
        // "wallet payment" used to mark it paid and release the gift reward).
        if ($order->payment_status == 'paid' || $order->delivery_status == 'cancelled' || CreditUse::amountDueNow($order) <= 0.009) {
            flash(translate('There is nothing to pay on this order.'))->warning();
            return back();
        }
        if ($request->payment_option == 'cash_on_delivery'
            || ($refusal = $this->refusePaymentOption((string) $request->payment_option, collect()))) {
            flash($refusal ?? translate('This payment method is not available.'))->warning();
            return back();
        }
        if($order != null){
            $request->session()->put('payment_type', 'order_re_payment');
            $data['order_id'] = $order->id;
            $data['payment_method'] = $request->payment_option;
            $request->session()->put('payment_data', $data);

            // If block for Online payment, wallet and cash on delivery. Else block for Offline payment
            $decorator = __NAMESPACE__ . '\\Payment\\' . str_replace(' ', '', ucwords(str_replace('_', ' ', $request->payment_option))) . "Controller";
            // Only gateways switched on in PAYMENT_GATEWAYS, plus wallet and COD
            // (the gateway URL block can't see this direct call).
            if (class_exists($decorator) && \App\Http\Middleware\BlockDisabledPaymentGateways::allowsWebOption($request->payment_option)) {
                return (new $decorator)->pay($request);
            }
            elseif (class_exists($decorator)) {
                flash(translate('This payment method is not available.'))->error();
                return back();
            }
            else {
                $manual_payment_data = array(
                    'name'   => $request->payment_option,
                    'amount' => CreditUse::amountDueNow($order),
                    'trx_id' => $request->trx_id,
                    'photo'  => $request->photo
                );

                $order->payment_type = $request->payment_option;
                $order->manual_payment = 1;
                $order->manual_payment_data = json_encode($manual_payment_data);
                $order->save();

                flash(translate('Payment done.'))->success();
                return redirect()->route('purchase_history.details', encrypt($order->id));
            }
        }
        flash(translate('Order Not Found'))->warning();
        return back();
    }

    public function orderRePaymentDone($payment_data, $payment_details = null)
    {
        $order = Order::findOrFail($payment_data['order_id']);
        if ($order->payment_status == 'paid') {
            // A second success for the same order (two tabs, a replay): record nothing twice.
            \Illuminate\Support\Facades\Log::warning('Re-payment for an order that is already paid', ['order_id' => $order->id]);
            flash(translate('This order is already paid.'))->info();
            return redirect()->route('purchase_history.details', encrypt($order->id));
        }
        $order->payment_status = 'paid';
        $order->payment_details = $payment_details;
        $order->payment_type = $payment_data['payment_method'];
        $order->save();
        calculateCommissionAffilationClubPoint($order);
        finalize_referral_rewards_for_paid_order($order);
        app(WalletRewardService::class)->applyReward($order);

        if($order->notified == 0){
            NotificationUtility::sendOrderPlacedNotification($order);
            $order->notified = 1;
            $order->save();
        }

        Session::forget('payment_type');
        Session::forget('order_id');

        flash(translate('Payment done.'))->success();
        return redirect()->route('purchase_history.details', encrypt($order->id));
    }

    /**
     * Why this payment option can't be used now, or null when it can. Mirrors what
     * the checkout page offers: wallet only with the wallet system on; cash on
     * delivery only when it is on and every product in the cart allows it.
     */
    private function refusePaymentOption(string $option, $carts): ?string
    {
        if ($option === 'wallet' && get_setting('wallet_system') != 1) {
            return translate('Wallet payment is not available.');
        }
        if ($option === 'cash_on_delivery') {
            if (get_setting('cash_payment') != 1) {
                return translate('Cash on delivery is not available.');
            }
            foreach ($carts as $cartItem) {
                $product = Product::find($cartItem['product_id']);
                if (!$product || $product->digital == 1 || $product->cash_on_delivery == 0) {
                    return translate('Cash on delivery is not available for every item in your cart.');
                }
            }
        }
        return null;
    }
}
