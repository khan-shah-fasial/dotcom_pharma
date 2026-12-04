<?php

namespace App\Services;

use App\Models\SmsTemplate;
use Illuminate\Support\Facades\Log;

/**
 * One-time codes for OTP login, registration (phone / email) and phone change.
 *
 * Every flow used to hard-code '123456' and send nothing, so anyone who knew a phone number
 * could sign in as that customer. Codes are now random and sent by SMS (provider chosen in
 * Admin > OTP Configuration, DLT template "phone_number_verification") or by email.
 *
 * Staging without an SMS account: set OTP_TEST_CODE=123456 (6 digits). It is ignored when
 * APP_ENV=production, so a forgotten value can't reopen the hole on the live site.
 */
class OtpCode
{
    public static function generate(): string
    {
        return self::testCode() ?? (string) random_int(100000, 999999);
    }

    /** The fixed staging code, or null in production / when unset. */
    public static function testCode(): ?string
    {
        if (app()->environment('production')) {
            return null;
        }
        $code = trim((string) env('OTP_TEST_CODE', ''));

        return preg_match('/^\d{6}$/', $code) ? $code : null;
    }

    /** Send $code to a phone stored as "+91-98xxxxxxx" / "91-98xxxxxxx". False when it could not be sent. */
    public static function sendSms(?string $phone, string $code): bool
    {
        if (self::testCode() === $code) {
            Log::info('OTP not sent: OTP_TEST_CODE in use', ['phone' => self::mask($phone)]);
            return true;
        }

        // Same format as every other SMS (SmsUtility): "+9198…", dashes removed. Each
        // provider class was written for it (Fast2sms strips "+91", Twilio needs "+").
        $to = str_replace(['-', ' '], '', (string) $phone);
        if (strlen(preg_replace('/\D+/', '', $to)) < 10) {
            return false;
        }

        try {
            $template = SmsTemplate::where('identifier', 'phone_number_verification')->first();
            if (!$template) {
                Log::error('OTP SMS template "phone_number_verification" is missing');
                return false;
            }
            $body = str_replace(['[[code]]', '[[site_name]]'], [$code, (string) env('APP_NAME')], (string) $template->sms_body);
            $result = (new SendSmsService())->sendSMS($to, env('APP_NAME'), $body, $template->template_id);

            return self::providerAccepted($result, $phone);
        } catch (\Throwable $e) {
            Log::error('OTP SMS failed', ['phone' => self::mask($phone), 'error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Whether the SMS provider took the message. Providers return different things:
     * false on a failed call; Nexmo/Vonage a JSON body whose messages[].status is "0"
     * when accepted. Anything else (several providers return nothing) counts as sent.
     */
    private static function providerAccepted($result, ?string $phone): bool
    {
        if ($result === false) {
            Log::error('OTP SMS: provider call failed', ['phone' => self::mask($phone)]);
            return false;
        }
        if (is_string($result) && ($json = json_decode($result, true)) && isset($json['messages'][0]['status'])) {
            if ((string) $json['messages'][0]['status'] !== '0') {
                Log::error('OTP SMS rejected by provider', [
                    'phone' => self::mask($phone),
                    'status' => $json['messages'][0]['status'],
                    'error' => $json['messages'][0]['error-text'] ?? null,
                ]);
                return false;
            }
        }
        return true;
    }

    public static function sendEmail(?string $email, string $code): bool
    {
        if (self::testCode() === $code) {
            Log::info('OTP email not sent: OTP_TEST_CODE in use');
            return true;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            $site = (string) (get_setting('site_name') ?: env('APP_NAME'));
            $subject = $site . ' verification code';
            $body = '<p>Your ' . e($site) . ' verification code is <strong>' . e($code) . '</strong>.</p>'
                . '<p>It expires in a few minutes. If you did not ask for it, ignore this email.</p>';
            sendEmail($email, $subject, $body);

            return true;
        } catch (\Throwable $e) {
            Log::error('OTP email failed', ['error' => $e->getMessage()]);
            return false;
        }
    }

    private static function mask(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) > 4 ? str_repeat('*', strlen($digits) - 4) . substr($digits, -4) : '****';
    }
}
