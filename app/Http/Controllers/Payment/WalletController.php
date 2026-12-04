<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\Controller;
use App\Models\CombinedOrder;
use App\Models\CustomerPackage;
use App\Models\Order;
use Session;
use Auth;

class WalletController extends Controller
{
    public function pay(){
        if(Session::has('payment_type')){
            $paymentType = Session::get('payment_type');
            $paymentData = Session::get('payment_data');
            $user = Auth::user();

            if($paymentType == 'cart_payment'){
                $combined_order = CombinedOrder::findOrFail(Session::get('combined_order_id'));
                if ($combined_order->user_id == $user->id && self::debit($user, \App\Models\CreditUse::amountDueNow($combined_order))) {
                    return (new CheckoutController)->checkout_done($combined_order->id, null);
                }
                flash(translate("You don't have enough wallet balance. Your order is saved as unpaid: pay it from your orders page."))->warning();
                return redirect()->route('purchase_history.index');
            }
            elseif($paymentType == 'order_re_payment'){
                $order = Order::where('user_id', $user->id)->findOrFail($paymentData['order_id']);
                if ($order->payment_status != 'paid' && self::debit($user, \App\Models\CreditUse::amountDueNow($order))) {
                    return (new CheckoutController)->orderRePaymentDone($paymentData);
                }
                flash(translate("You don't have enough wallet balance."))->warning();
                return redirect()->route('purchase_history.details', encrypt($order->id));
            }
            elseif ($paymentType == 'customer_package_payment') {
                $customer_package = CustomerPackage::findOrFail($paymentData['customer_package_id']);
                $amount = $customer_package->amount;
                if (self::debit($user, $amount)) {
                    return (new CustomerPackageController)->purchase_payment_done($paymentData);
                }
                flash(translate("You don't have enough wallet balance."))->error();
                return redirect()->route('customer_packages_list_show');
            }
        }
    }

    /**
     * Take $amount from the wallet in one conditional UPDATE, so two requests at
     * the same moment can't both spend the same balance. False if it doesn't cover it.
     */
    public static function debit($user, $amount): bool
    {
        $amount = round((float) $amount, 2);
        if ($amount < 0) {
            return false;
        }
        $taken = \App\Models\User::whereKey($user->id)
            ->where('balance', '>=', $amount)
            ->decrement('balance', $amount);
        if ($taken) {
            $user->balance = \App\Models\User::whereKey($user->id)->value('balance');
        }
        return $taken === 1;
    }
}
