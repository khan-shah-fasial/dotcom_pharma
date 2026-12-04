<?php

namespace Tests\Unit;

use App\Support\EnvFile;
use PHPUnit\Framework\TestCase;

/**
 * Go-live round 3, parts that need no database: the .env writer and the
 * sanitiser for customer-written ticket text.
 */
class GoLiveRound3UnitTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($this->file, "APP_DEBUG=false\r\nMAIL_HOST=\"old.example\"\r\nPAYMENT_GATEWAYS=\"payumoney,razorpay\"\r\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_keys_the_settings_pages_do_not_own_are_refused(): void
    {
        foreach (['APP_DEBUG', 'APP_KEY', 'PAYMENT_GATEWAYS', 'MOBILE_API_ENABLED', 'DB_HOST', 'CRON_TOKEN', 'OTP_TEST_CODE', 'TRUSTED_PROXIES'] as $key) {
            $this->assertFalse(EnvFile::set($key, 'x', $this->file), "$key should be refused");
        }
        $this->assertStringContainsString('APP_DEBUG=false', file_get_contents($this->file));
        $this->assertStringContainsString('PAYMENT_GATEWAYS="payumoney,razorpay"', file_get_contents($this->file));
    }

    public function test_a_newline_in_the_value_cannot_add_lines(): void
    {
        $this->assertTrue(EnvFile::set('MAIL_HOST', "smtp.example\"\nAPP_DEBUG=true\nPAYMENT_GATEWAYS=all", $this->file));

        $env = file_get_contents($this->file);
        $this->assertStringContainsString('MAIL_HOST="smtp.exampleAPP_DEBUG=truePAYMENT_GATEWAYS=all"', $env);
        $this->assertSame(1, preg_match_all('/^APP_DEBUG=/m', $env));
        $this->assertStringContainsString('APP_DEBUG=false', $env);
        $this->assertSame(1, preg_match_all('/^PAYMENT_GATEWAYS=/m', $env));
    }

    public function test_an_allowed_key_is_replaced_in_place_or_appended(): void
    {
        EnvFile::set('MAIL_HOST', 'smtp.new', $this->file);
        EnvFile::set('MAIL_PORT', '587', $this->file);

        $env = file_get_contents($this->file);
        $this->assertSame(1, preg_match_all('/^MAIL_HOST=/m', $env));
        $this->assertStringContainsString('MAIL_HOST="smtp.new"', $env);
        $this->assertStringContainsString('MAIL_PORT="587"', $env);
    }

    public function test_ticket_html_keeps_formatting_but_loses_script(): void
    {
        $out = safe_rich_text('<p onclick="x()">Hi <b style="a">there</b></p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:x">l</a><ul><li>one</li></ul>');

        $this->assertSame('<p>Hi <b>there</b></p>alert(1)l<ul><li>one</li></ul>', $out);
        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringNotContainsString('onerror', $out);
        $this->assertStringNotContainsString('<img', $out);
    }
}
