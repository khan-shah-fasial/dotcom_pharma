<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\CombinedOrder;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\SellerPackageController;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;
use Session;


class RazorpayController extends Controller
{
    public function pay(Request $request)
    {
        $payment_track = array();
        $api = new Api(env('RAZOR_KEY'), env('RAZOR_SECRET'));
        if (Session::has('payment_type')) {
            $paymentType = Session::get('payment_type');
            $paymentData = Session::get('payment_data');

            if ($paymentType == 'cart_payment') {

                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                $res = $api->order->create(array('receipt' => '123', 'amount' => (int) round(\App\Models\CreditUse::amountDueNow($combined_order) * 100), 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                $this->remember($res, $paymentType, $paymentData, $combined_order->id);

                return view('frontend.razor_wallet.order_payment_Razorpay', compact('combined_order', 'res'));
            } elseif ($paymentType == 'order_re_payment') {
                $order = Order::findOrFail($paymentData['order_id']);
                $res = $api->order->create(array('receipt' => '123', 'amount' => (int) round(\App\Models\CreditUse::amountDueNow($order) * 100), 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                $this->remember($res, $paymentType, $paymentData);

                return view('frontend.razor_wallet.order_re_payment_Razorpay', compact('res'));
            } elseif ($paymentType == 'wallet_payment') {

                $res = $api->order->create(array('receipt' => '123', 'amount' => (int) round($paymentData['amount'] * 100), 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));
                $this->remember($res, $paymentType, $paymentData);
                return view('frontend.razor_wallet.wallet_payment_Razorpay', compact('res'));
            } elseif ($paymentType == 'customer_package_payment') {

                $customer_package = \App\Models\CustomerPackage::findOrFail($paymentData['customer_package_id']);
                $res = $api->order->create(array('receipt' => '123', 'amount' => $customer_package->amount * 100, 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                $this->remember($res, $paymentType, $paymentData);

                return view('frontend.razor_wallet.customer_package_payment_Razorpay', compact('res'));
            } elseif ($paymentType == 'seller_package_payment') {

                $seller_package = \App\Models\SellerPackage::findOrFail($paymentData['seller_package_id']);
                $res = $api->order->create(array('receipt' => '123', 'amount' => $seller_package->amount * 100, 'currency' => 'INR', 'notes' => array('key1' => 'value3', 'key2' => 'value2')));

                $this->remember($res, $paymentType, $paymentData);

                return view('frontend.razor_wallet.seller_package_payment_Razorpay', compact('res'));
            }
        }
    }

    /**
     * Razorpay's callback after the customer pays.
     *
     * Trust nothing the browser sends except the three Razorpay ids: the signature must check
     * out against our secret, the payment must belong to the Razorpay order this site created,
     * and the amount must be what that order was created for. Who to sign in and what is being
     * paid for come from what pay() stored for that order, never from the payment's notes.
     */
    public function payment(Request $request)
    {
        $orderId = (string) $request->input('razorpay_order_id', '');
        $paymentId = (string) $request->input('razorpay_payment_id', '');
        $signature = (string) $request->input('razorpay_signature', '');

        if ($orderId === '' || $paymentId === '' || $signature === '') {
            return $this->failed(translate('Payment was not completed.'));
        }

        $pending = Cache::get($this->cacheKey($orderId));
        if (!is_array($pending)) {
            return $this->failed(translate('This payment has expired or was already processed. If money was taken, please contact us with payment id') . ' ' . e($paymentId));
        }

        $api = new Api(env('RAZOR_KEY'), env('RAZOR_SECRET'));

        try {
            $api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $signature,
            ]);

            $payment = $api->payment->fetch($paymentId);

            if ((string) $payment['order_id'] !== $orderId || (int) $payment['amount'] !== (int) $pending['amount']) {
                Log::warning('Razorpay payment does not match its order', [
                    'razorpay_order_id' => $orderId,
                    'razorpay_payment_id' => $paymentId,
                    'expected_amount' => $pending['amount'],
                    'paid_amount' => $payment['amount'],
                ]);
                return $this->failed(translate('Payment amount does not match the order.'));
            }

            if ($payment['status'] === 'authorized') {
                $payment = $payment->capture(['amount' => $payment['amount'], 'currency' => $payment['currency']]);
            }

            if ($payment['status'] !== 'captured') {
                return $this->failed(translate('Payment was not completed.'));
            }
        } catch (\Throwable $e) {
            Log::error('Razorpay payment check failed', [
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);
            return $this->failed(translate('Payment could not be verified.'));
        }

        // One use per Razorpay order: a second submit of the same ids does nothing.
        if (!Cache::pull($this->cacheKey($orderId))) {
            return $this->failed(translate('This payment was already processed.'));
        }

        // The browser can come back without its session (SameSite cookies on the redirect),
        // so sign the customer back in and restore what was being paid for, from pay().
        if (!empty($pending['user_id']) && Auth::id() !== (int) $pending['user_id']) {
            $user = User::find((int) $pending['user_id']);
            if ($user) {
                Auth::login($user);
            }
        }
        Session::put('payment_type', $pending['payment_type']);
        Session::put('payment_data', $pending['payment_data']);
        if (!empty($pending['combined_order_id'])) {
            Session::put('combined_order_id', $pending['combined_order_id']);
        }

        $payment_detalis = json_encode([
            'id' => $payment['id'],
            'method' => $payment['method'],
            'amount' => $payment['amount'],
            'currency' => $payment['currency'],
        ]);

        $paymentType = $pending['payment_type'];
        $paymentData = $pending['payment_data'];

        if ($paymentType == 'cart_payment') {
            return (new CheckoutController)->checkout_done($pending['combined_order_id'], $payment_detalis);
        } elseif ($paymentType == 'order_re_payment') {
            return (new CheckoutController)->orderRePaymentDone($paymentData, $payment_detalis);
        } elseif ($paymentType == 'wallet_payment') {
            if (is_array($paymentData) && !empty($paymentData['credit_payment_id'])) {
                // Credit payments check the amount Razorpay charged (paise), not the amount saved in the session.
                $paymentData['amount'] = round(((float) $payment['amount']) / 100, 2);
            }
            return (new WalletController)->wallet_payment_done($paymentData, $payment_detalis);
        } elseif ($paymentType == 'customer_package_payment') {
            return (new CustomerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
        } elseif ($paymentType == 'seller_package_payment') {
            return (new SellerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
        }

        return $this->failed(translate('Payment was not completed.'));
    }

    /** Keep what pay() was charging for, keyed by the Razorpay order id, for payment() to check. */
    private function remember($res, string $paymentType, $paymentData, $combinedOrderId = null): void
    {
        Cache::put($this->cacheKey((string) $res['id']), [
            'user_id' => Auth::id(),
            'payment_type' => $paymentType,
            'payment_data' => $paymentData,
            'combined_order_id' => $combinedOrderId,
            'amount' => (int) $res['amount'],
        ], now()->addHours(6));
    }

    private function cacheKey(string $orderId): string
    {
        return 'razorpay_order:' . $orderId;
    }

    private function failed(string $message)
    {
        \App\Models\CreditUse::releaseUnpaidPortalHold();
        flash($message)->error();
        return redirect()->route('home');
    }
}
