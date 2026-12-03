<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Go-live round 2: PayU replay, rate limits on paid lookups / OTP.
 */
class GoLiveRound2Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000', 'REMOTE_ADDR' => '10.9.8.' . random_int(1, 250)]);
    }

    /** A PayU response as PayU would sign it (response hash order from PayU's docs). */
    private function payuResponse(array $fields): array
    {
        $salt = (string) env('PAYUMONEY_SALT');
        $key = (string) env('PAYUMONEY_KEY');
        $f = $fields + ['udf1' => '', 'udf2' => '', 'udf3' => '', 'udf4' => '', 'udf5' => '', 'email' => '', 'firstname' => '', 'productinfo' => ''];
        $seq = $salt . '|' . $f['status'] . '||||||' . $f['udf5'] . '|' . $f['udf4'] . '|' . $f['udf3'] . '|' . $f['udf2'] . '|' . $f['udf1']
            . '|' . $f['email'] . '|' . $f['firstname'] . '|' . $f['productinfo'] . '|' . $f['amount'] . '|' . $f['txnid'] . '|' . $key;
        $f['hash'] = hash('sha512', $seq);
        $f['key'] = $key;

        return $f;
    }

    public function test_a_replayed_payu_wallet_top_up_credits_once(): void
    {
        if (!env('PAYUMONEY_SALT') || !env('PAYUMONEY_KEY')) {
            $this->markTestSkipped('PayU test key/salt not set in .env');
        }
        $user = User::where('user_type', 'customer')->first();
        if (!$user) {
            $this->markTestSkipped('No customer in this database.');
        }
        config(['payment_gateways.web' => ['payumoney']]);

        $before = (float) $user->fresh()->balance;
        $post = $this->payuResponse([
            'status' => 'success',
            'txnid' => 'GOLIVE' . uniqid(),
            'mihpayid' => (string) random_int(10 ** 11, 10 ** 12),
            'amount' => '100.00',
            'udf1' => (string) $user->id,
            'udf2' => 'wallet_payment',
            'udf5' => 'payumoney',
            'firstname' => 'Test',
            'productinfo' => 'Wallet',
        ]);

        $this->post('/payumoney/success', $post);
        $this->assertEqualsWithDelta($before + 100, (float) $user->fresh()->balance, 0.001, 'first callback did not credit');

        // Same signed response again (from the browser history / dev tools): no second credit.
        $this->post('/payumoney/success', $post);
        $this->assertEqualsWithDelta($before + 100, (float) $user->fresh()->balance, 0.001, 'replayed callback credited again');
        $this->assertSame(1, DB::table('wallets')->where('user_id', $user->id)->where('payment_details', 'like', '%' . $post['mihpayid'] . '%')->count());
    }

    public function test_payu_success_with_a_bad_hash_changes_nothing(): void
    {
        $user = User::where('user_type', 'customer')->first();
        if (!$user) {
            $this->markTestSkipped('No customer in this database.');
        }
        config(['payment_gateways.web' => ['payumoney']]);
        $before = (float) $user->fresh()->balance;

        $this->post('/payumoney/success', [
            'status' => 'success', 'txnid' => 'X', 'mihpayid' => '1', 'amount' => '99999',
            'udf1' => (string) $user->id, 'udf2' => 'wallet_payment', 'hash' => 'forged',
        ])->assertRedirect(route('home'));

        $this->post('/payumoney/success', ['status' => 'success'])->assertRedirect(route('home')); // junk: no 500
        $this->assertEqualsWithDelta($before, (float) $user->fresh()->balance, 0.001);
        $this->assertGuest();
    }

    public function test_paid_lookups_are_rate_limited(): void
    {
        $limited = false;
        for ($i = 0; $i < 25; $i++) {
            if ($this->get('/utilities/ifsc-lookup?ifsc=BAD')->status() === 429) {
                $limited = true;
                break;
            }
        }
        $this->assertTrue($limited, 'IFSC lookup was never limited in 25 calls');
    }

    public function test_otp_sending_is_rate_limited(): void
    {
        $limited = false;
        for ($i = 0; $i < 8; $i++) {
            if ($this->post('/users/login-via-otp', ['phone' => '9000000000'])->status() === 429) {
                $limited = true;
                break;
            }
        }
        $this->assertTrue($limited, 'OTP sending was never limited in 8 calls');
    }

    public function test_mobile_api_is_off_unless_switched_on(): void
    {
        // phpunit.xml switches it on so the API tests run; the default must be off.
        $this->assertFalse((bool) (require base_path('config/app.php'))['mobile_api'] && env('MOBILE_API_ENABLED') === null);
        $config = file_get_contents(base_path('config/app.php'));
        $this->assertStringContainsString("env('MOBILE_API_ENABLED', false)", $config);
    }
}
