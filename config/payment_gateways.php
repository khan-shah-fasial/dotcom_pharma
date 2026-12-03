<?php

$list = static function (?string $value): array {
    return array_values(array_filter(array_map(
        static fn ($name) => strtolower(trim($name)),
        explode(',', (string) $value)
    )));
};

return [
    /*
     | Gateways whose website URLs (pay, callback, success, webhook) are reachable.
     | Every other gateway's URLs answer 404 (App\Http\Middleware\BlockDisabledPaymentGateways).
     | Checked before adding: payumoney (response hash), razorpay (signature + amount + one use).
     */
    'web' => $list(env('PAYMENT_GATEWAYS', 'payumoney,razorpay')),

    /*
     | Gateways reachable through the mobile app API (api/v2/...). Empty by default: the app's
     | "success" endpoints mark orders paid from the request without asking the gateway.
     | Fix the handler before listing a gateway here.
     */
    'api' => $list(env('PAYMENT_GATEWAYS_API', '')),
];
