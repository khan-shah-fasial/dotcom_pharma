<?php

namespace App\Support;

/**
 * Writes the keys the admin settings pages are allowed to change in .env.
 *
 * Before this, the settings handlers wrote any key named in types[] and only
 * trimmed the value, so a newline in the value added extra lines: staff could
 * set APP_DEBUG, APP_KEY, PAYMENT_GATEWAYS, MOBILE_API_ENABLED, DB_* and so on.
 */
class EnvFile
{
    /** Keys the admin pages post (resources/views ... name="types[]"). */
    public const ADMIN_KEYS = [
        'AAMARPAY_SIGNATURE_KEY', 'AAMARPAY_STORE_ID', 'AUTH_KEY', 'AWS_ACCESS_KEY_ID', 'AWS_BUCKET',
        'AWS_DEFAULT_REGION', 'AWS_SECRET_ACCESS_KEY', 'AWS_URL', 'BACKBLAZE_ACCESS_KEY_ID', 'BACKBLAZE_BUCKET',
        'BACKBLAZE_DEFAULT_REGION', 'BACKBLAZE_ENDPOINT', 'BACKBLAZE_SECRET_ACCESS_KEY', 'BACKBLAZE_URL',
        'BKASH_CHECKOUT_APP_KEY', 'BKASH_CHECKOUT_APP_SECRET', 'BKASH_CHECKOUT_PASSWORD', 'BKASH_CHECKOUT_USER_NAME',
        'CACHE_DRIVER', 'CAPTCHA_KEY', 'DEFAULT_LANGUAGE', 'ENTITY_ID', 'FACEBOOK_APP_ID', 'FACEBOOK_CLIENT_ID',
        'FACEBOOK_CLIENT_SECRET', 'FACEBOOK_PAGE_ID', 'FACEBOOK_PIXEL_ID', 'FCM_SERVER_KEY', 'GOOGLE_CLIENT_ID',
        'GOOGLE_CLIENT_SECRET', 'IM_API_KEY', 'IM_AUTH_TOKEN', 'IYZICO_API_KEY', 'IYZICO_CURRENCY_CODE',
        'IYZICO_SECRET_KEY', 'LANGUAGE', 'MAILGUN_DOMAIN', 'MAILGUN_SECRET', 'MAIL_DRIVER', 'MAIL_ENCRYPTION',
        'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME', 'MAIL_HOST', 'MAIL_PASSWORD', 'MAIL_PORT', 'MAIL_USERNAME',
        'MAP_API_KEY', 'MERCADOPAGO_ACCESS', 'MERCADOPAGO_CURRENCY', 'MERCADOPAGO_KEY', 'MERCHANT_EMAIL',
        'MERCHANT_LOGIN_ID', 'MERCHANT_TRANSACTION_KEY', 'MESSGAE_FROM', 'MIMO_PASSWORD', 'MIMO_SENDER_ID',
        'MIMO_USERNAME', 'MIM_API_KEY', 'MIM_SENDER_ID', 'MIM_USER_NAME', 'MSEGAT_API_KEY', 'MSEGAT_USERNAME',
        'MSEGAT_USER_SENDER', 'NAGAD_MERCHANT_ID', 'NAGAD_MERCHANT_NUMBER', 'NAGAD_MERCHANT_PRIVATE_KEY',
        'NAGAD_MODE', 'NAGAD_PG_PUBLIC_KEY', 'NEXMO_KEY', 'NEXMO_SECRET', 'NEXMO_SENDER_ID', 'NGENIUS_API_KEY',
        'NGENIUS_CURRENCY', 'NGENIUS_OUTLET_ID', 'PAYHERE_CURRENCY', 'PAYHERE_MERCHANT_ID', 'PAYHERE_SECRET',
        'PAYKU_BASE_URL', 'PAYKU_PRIVATE_TOKEN', 'PAYKU_PUBLIC_TOKEN', 'PAYMOB_API_KEY', 'PAYMOB_HMAC',
        'PAYMOB_IFRAME_ID', 'PAYMOB_INTEGRATION_ID', 'PAYPAL_CLIENT_ID', 'PAYPAL_CLIENT_SECRET',
        'PAYSTACK_CURRENCY_CODE', 'PAYSTACK_PUBLIC_KEY', 'PAYSTACK_SECRET_KEY', 'PAYUMONEY_KEY', 'PAYUMONEY_SALT',
        'RAZOR_KEY', 'RAZOR_SECRET', 'RECAPTCHA_SECRET_KEY', 'REDIS_HOST', 'REDIS_PASSWORD', 'REDIS_PORT', 'ROUTE',
        'SENDER_ID', 'SESSION_DRIVER', 'SIGN_IN_WITH_APPLE_CLIENT_ID', 'SIGN_IN_WITH_APPLE_CLIENT_SECRET',
        'SIGN_IN_WITH_APPLE_LOGIN', 'SIGN_IN_WITH_APPLE_REDIRECT', 'SPARROW_TOKEN', 'SSLCZ_STORE_ID',
        'SSLCZ_STORE_PASSWD', 'SSL_SMS_API_TOKEN', 'SSL_SMS_SID', 'SSL_SMS_URL', 'STRIPE_KEY', 'STRIPE_SECRET',
        'TAP_MERCHANT_ID', 'TAP_SECRET_KEY', 'TRACKING_ID', 'TWILIO_AUTH_TOKEN', 'TWILIO_SID', 'TWILLO_TYPE',
        'TWITTER_CLIENT_ID', 'TWITTER_CLIENT_SECRET', 'VALID_TWILLO_NUMBER', 'VOGUE_MERCHANT_ID', 'ZENDER_APIKEY',
        'ZENDER_DEVICE', 'ZENDER_GATEWAY', 'ZENDER_SERVICE', 'ZENDER_SIM', 'ZENDER_SITEURL', 'ZENDER_WHATSAPP',
        // Written by the settings code itself, not from types[]
        'APP_NAME', 'APP_TIMEZONE', 'APP_URL', 'FORCE_HTTPS', 'FILESYSTEM_DRIVER',
    ];

    public static function allowed(string $key): bool
    {
        return in_array($key, self::ADMIN_KEYS, true);
    }

    /** Value as it will be stored: one line, no newlines, quotes or backslashes that could end the string. */
    public static function clean($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        $value = str_replace(["\r", "\n", "\0", '"', '\\'], '', $value);
        return trim($value);
    }

    /**
     * Set KEY="value". Refuses keys not in ADMIN_KEYS. Returns false when refused.
     */
    public static function set(string $key, $value, ?string $path = null): bool
    {
        if (!self::allowed($key)) {
            return false;
        }
        if (env('DEMO_MODE') == 'On') {
            return true;
        }

        $path = $path ?: base_path('.env');
        if (!file_exists($path)) {
            return false;
        }

        $line = $key . '="' . self::clean($value) . '"';
        $contents = file_get_contents($path);
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

        if (preg_match($pattern, $contents)) {
            $contents = preg_replace_callback($pattern, fn () => $line, $contents, 1);
        } else {
            $contents = rtrim($contents, "\r\n") . "\r\n" . $line . "\r\n";
        }

        return file_put_contents($path, $contents, LOCK_EX) !== false;
    }
}
