<?php

namespace App\Http\Controllers\Payment;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

use App\Http\Controllers\Api\V2\Seller\SellerPackageController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPackageController;
use App\Http\Controllers\WalletController;
use GuzzleHttp\Client;
use App\Models\BusinessSetting;
use Session;
use DB;
use Illuminate\Http\Request;
use Schema;
use App\Models\User;
use App\Models\Currency;
use App\Models\Order;
use Illuminate\Support\Facades\Storage;

class PayumoneyController extends Controller
{
    public function pay()
    {   
        $paymentType = Session::get('payment_type');
        //$paymentData = Session::get('payment_data');
        //dd($paymentData);

        if ($paymentType == 'cart_payment') {
            return view('frontend.payumoney.cart_payment');
        } elseif ($paymentType == 'order_re_payment') {
            return view('frontend.payumoney.order_re_payment');
        } elseif ($paymentType == 'wallet_payment') {
            return view('frontend.payumoney.wallet_payment');
        }elseif ($paymentType == 'customer_package_payment') {
            return view('frontend.payumoney.customer_package_payment_vogue');
        } elseif ($paymentType == 'seller_package_payment') {
            return view('frontend.payumoney.seller_package_payment_vogue');
        }
    }

    public function paymentSuccess(Request $request)
    {
        if($this->validateHash($request->all()) && $request->status == 'success'){

            // A valid success POST can be sent again (the customer sees it in the browser);
            // each PayU payment completes one order / top-up only.
            $payuId = (string) ($request->mihpayid ?: $request->txnid);
            if ($payuId === '' || !Cache::add('payu_payment:' . $payuId, 1, now()->addDays(30)) || $this->alreadyRecorded($payuId)) {
                Log::warning('PayU success callback repeated', ['mihpayid' => $request->mihpayid, 'txnid' => $request->txnid]);
                flash(translate('This payment was already processed.'))->warning();
                return redirect()->route('home');
            }

            // Get data from response
            $payment_detalis = json_encode($request->all());
            $user_id = $request->udf1;
            $paymentType = $request->udf2;
            $combined_order_id = $request->udf4;
            $paymentData = ['order_id' => $request->udf4, 'payment_method' => $request->udf5, 'amount' => $request->amount];
            if ($paymentType == 'wallet_payment' && is_numeric($request->udf4)) {
                $paymentData['credit_payment_id'] = (int) $request->udf4;
            }

            // currency data
            $currency_data = null;
            if(isset($request->udf3) && !empty($request->udf3)){
                $currency_data = Currency::where('code', $request->udf3)->first();
            }

            //Login user if session loosed
            $user = auth()->user();
            if (!$user) {
                $user = User::find($user_id);
                if ($user) {
                    auth()->login($user);
                }
            }         

            if ($currency_data) {
                $request->session()->put('currency_code', $currency_data->code);
                $request->session()->put('currency_symbol', $currency_data->symbol);
                $request->session()->put('currency_exchange_rate', $currency_data->exchange_rate);
            }
            
            if ($paymentType == 'cart_payment') {
                return (new CheckoutController)->checkout_done($combined_order_id, $payment_detalis);
            } elseif ($paymentType == 'order_re_payment') {
                return (new CheckoutController)->orderRePaymentDone($paymentData, $payment_detalis);
            } elseif ($paymentType == 'wallet_payment') {
                return (new WalletController)->wallet_payment_done($paymentData, $payment_detalis);
            }elseif ($paymentType == 'customer_package_payment') { //payment intergartion pending
                return (new CustomerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
            } elseif ($paymentType == 'seller_package_payment') { //payment intergartion pending
                return (new SellerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
            }            
        } else {
            flash(translate('Payment Failed'))->error();
            return redirect()->route('home');
        }
    }

    public function paymentFailure(Request $request)
    {
        //dd($request->all());
        flash(translate('Payment Failed'))->error();
        return redirect()->route('home');
    }

    public function paymentWebhook(Request $request)
    {
        // Anyone can post here: only keep what carries a valid PayU hash.
        if (!$request->filled('hash') || !$this->validateHash($request->all())) {
            return response('ignored', 200);
        }

        //create file
        $fileContent = [
            'headers' => $request->headers->all(),
            'postData' => $request->all(),
        ];        
        Storage::disk('payu')->put(time().'-webhook.txt', json_encode($fileContent));

        return true;

        if($this->validateHash($request->all()) && $request->status == 'success') {
            // Get data from response
            $payment_detalis = json_encode($request->all());
            $user_id = $request->udf1;
            $paymentType = $request->udf2;
            $combined_order_id = $request->udf4;
            $paymentData = ['order_id' => $request->udf4, 'payment_method' => $request->udf5, 'amount' => $request->amount];
            
            if ($paymentType == 'cart_payment') {
                $order = Order::where('combined_order_id', $combined_order_id)->first();
                if(isset($order) && $order->payment_status == 'unpaid'){
                    return (new CheckoutController)->checkout_done($combined_order_id, $payment_detalis);
                }    
            } elseif ($paymentType == 'order_re_payment') {
                $order = Order::findOrFail($paymentData['order_id']);
                if(isset($order) && $order->payment_status == 'unpaid'){
                    return (new CheckoutController)->orderRePaymentDone($paymentData, $payment_detalis);
                }
            } elseif ($paymentType == 'wallet_payment') {
                //return (new WalletController)->wallet_payment_done($paymentData, $payment_detalis);
            } elseif ($paymentType == 'customer_package_payment') { //payment intergartion pending
                //return (new CustomerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
            } elseif ($paymentType == 'seller_package_payment') { //payment intergartion pending
                //return (new SellerPackageController)->purchase_payment_done($paymentData, $payment_detalis);
            }            
        }
    } 

    /** Has this PayU payment already completed an order or wallet top-up? */
    private function alreadyRecorded(string $payuId): bool
    {
        // payment_details is the json_encode()d PayU response, so the id appears as "mihpayid":"<id>".
        $needle = '%' . addcslashes('"mihpayid":"' . $payuId . '"', '%_\\') . '%';

        return Order::where('payment_details', 'like', $needle)->exists()
            || \App\Models\Wallet::where('payment_details', 'like', $needle)->exists();
    }

    public function validateHash(array $data)
    {
        // Get the values from .env
        $salt = env('PAYUMONEY_SALT');
        $key = env('PAYUMONEY_KEY');

        // Junk posts answer "invalid" instead of a 500. Other fields may be empty
        // (Laravel turns "" into null), so they default to "" below.
        foreach (['status', 'txnid', 'amount', 'hash'] as $field) {
            if (!isset($data[$field]) || !is_scalar($data[$field])) {
                return false;
            }
        }
        if (empty($salt) || empty($key)) {
            return false;
        }
        
        // Get the values from the response data
        $status = $data['status'];
        $txnid = $data['txnid'];
        $amount = $data['amount'];
        $productinfo = (string) ($data['productinfo'] ?? '');
        $firstname = (string) ($data['firstname'] ?? '');
        $email = (string) ($data['email'] ?? '');
        $udf1 = (string) ($data['udf1'] ?? '');
        $udf2 = (string) ($data['udf2'] ?? '');
        $udf3 = (string) ($data['udf3'] ?? '');
        $udf4 = (string) ($data['udf4'] ?? '');
        $udf5 = (string) ($data['udf5'] ?? '');

        // Generate the hash sequence
        //sha512(SALT|status||||||udf5|udf4|udf3|udf2|udf1|email|firstname|productinfo|amount|txnid|key) -- this is hash making mechanism in response by docs 
        $retHashSeq = $salt.'|'.$status.'||||||'.$udf5.'|'.$udf4.'|'.$udf3.'|'.$udf2.'|'.$udf1.'|'.$email.'|'.$firstname.'|'.$productinfo.'|'.$amount.'|'.$txnid.'|'.$key;
    
        // Generate hash using SHA512
        $generatedHash = hash("sha512", $retHashSeq);

        // Compare the generated hash with the received hash
        if (hash_equals(strtolower($generatedHash), strtolower((string) $data['hash']))) {
            return true;
        } else {
            return false;
        }
    }    
    

}