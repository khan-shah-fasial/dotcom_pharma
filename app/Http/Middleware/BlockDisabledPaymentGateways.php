<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 for the URLs of payment gateways this shop doesn't use.
 *
 * The CMS ships callbacks for ~30 gateways. Many of them mark an order paid or top up a
 * wallet from what the request says, and they work whether or not the gateway has keys.
 * Only gateways listed in config/payment_gateways.php (PAYMENT_GATEWAYS, PAYMENT_GATEWAYS_API)
 * are reachable. Before adding one, check that its success/callback handler asks the gateway
 * (or checks a signature) before marking anything paid.
 */
class BlockDisabledPaymentGateways
{
    /** First path segment (after api/v2/ for the app API) => gateway name. */
    private const SEGMENTS = [
        'aamarpay' => 'aamarpay',
        'amarpay' => 'aamarpay',
        'authorizenet' => 'authorizenet',
        'bkash' => 'bkash',
        'checkout-payment-detail' => 'stripe',
        'dopay' => 'authorizenet',
        'flutterwave' => 'flutterwave',
        'instamojo' => 'instamojo',
        'iyzico' => 'iyzico',
        'khalti' => 'khalti',
        'lnmo' => 'mpesa',
        'mercadopago' => 'mercadopago',
        'mpesa' => 'mpesa',
        'myfatoorah' => 'myfatoorah',
        'nagad' => 'nagad',
        'ngenius' => 'ngenius',
        'notify' => 'payku',
        'payfast' => 'payfast',
        'payhere' => 'payhere',
        'payku' => 'payku',
        'paymob' => 'paymob',
        'paypal' => 'paypal',
        'paystack' => 'paystack',
        'paytm' => 'paytm',
        'payumoney' => 'payumoney',
        'phonepe' => 'phonepe',
        'rave' => 'flutterwave',
        'razorpay' => 'razorpay',
        'rozer' => 'razorpay',
        'sslcommerz' => 'sslcommerz',
        'stripe' => 'stripe',
        'tap' => 'tap',
        'toyyibpay' => 'toyyibpay',
        'toyyibpay-status' => 'toyyibpay',
        'toyyibpay-callback' => 'toyyibpay',
        'vogue-pay' => 'voguepay',
        'voguepay' => 'voguepay',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $segments = $request->segments();
        $isApi = ($segments[0] ?? null) === 'api';

        if ($isApi) {
            // api/v2/<gateway>/..., plus api/v2/online-pay/success, which marks anything paid.
            $segments = array_slice($segments, ($segments[1] ?? null) === 'v2' ? 2 : 1);

            if (($segments[0] ?? null) === 'online-pay' && ($segments[1] ?? null) === 'success') {
                if (!$this->allowed('online-pay', true)) {
                    return $this->notFound();
                }
            }
        }

        $gateway = self::SEGMENTS[$segments[0] ?? ''] ?? null;
        if ($gateway !== null && !$this->allowed($gateway, $isApi)) {
            return $this->notFound();
        }

        return $next($request);
    }

    /**
     * For code that picks Payment\<Option>Controller from a posted payment_option: is that
     * option a website gateway in PAYMENT_GATEWAYS, or one of the non-gateway options given?
     */
    public static function allowsWebOption(?string $option, array $alsoAllowed = ['wallet', 'cash_on_delivery']): bool
    {
        $option = strtolower(trim((string) $option));

        return $option !== '' && in_array($option, array_merge(config('payment_gateways.web', []), $alsoAllowed), true);
    }

    /** Plain 404: this runs before the session starts, so no themed error page. */
    private function notFound(): Response
    {
        return response('Not Found', 404, ['Content-Type' => 'text/plain']);
    }

    private function allowed(string $gateway, bool $api): bool
    {
        $list = config($api ? 'payment_gateways.api' : 'payment_gateways.web', []);

        return in_array($gateway, $list, true);
    }
}
