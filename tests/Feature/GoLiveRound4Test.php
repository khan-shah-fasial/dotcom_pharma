<?php

namespace Tests\Feature;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Payment\WalletController;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Go-live round 4: refunds, wallet, payment options, re-payment, courier quote, OTP.
 */
class GoLiveRound4Test extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Vendor phone-home (GO_LIVE O1) reads the real $_SERVER on some renders.
        $_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000', 'REMOTE_ADDR' => '10.9.6.' . random_int(1, 250)]);
    }

    private function user(string $type = 'customer', array $attrs = []): User
    {
        $u = new User;
        $u->name = 'Round4 ' . $type;
        $u->email = 'round4.' . Str::random(10) . '@example.test';
        $u->user_type = $type;
        $u->password = Hash::make('secret123');
        $u->email_verified_at = now();
        foreach ($attrs as $k => $v) {
            $u->{$k} = $v;
        }
        $u->save();
        return $u;
    }

    /** A paid, delivered order line of $owner, of a refundable product. */
    private function deliveredLine(User $owner, float $price = 500.0): int
    {
        $product = Product::first();
        if (!$product) {
            $this->markTestSkipped('No product in this database.');
        }
        $product->refundable = 1;
        $product->save();

        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $owner->id, 'seller_id' => $product->user_id, 'shipping_type' => 'home_delivery',
            'date' => time(), 'grand_total' => $price, 'payment_status' => 'paid', 'delivery_status' => 'delivered',
            'payment_type' => 'cash_on_delivery', 'code' => 'R4-' . Str::random(8), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('order_details')->insertGetId([
            'order_id' => $orderId, 'product_id' => $product->id, 'seller_id' => $product->user_id, 'price' => $price,
            'tax' => 0, 'quantity' => 1, 'payment_status' => 'paid', 'delivery_status' => 'delivered',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_customer_cannot_request_a_refund_on_someone_elses_order(): void
    {
        $lineId = $this->deliveredLine($this->user());

        $this->actingAs($this->user())->post('/refund-request-send/' . $lineId, ['reason' => 'mine now']);

        $this->assertSame(0, DB::table('refund_requests')->where('order_detail_id', $lineId)->count());
    }

    public function test_the_owner_can_request_once_and_a_refund_is_paid_once(): void
    {
        $customer = $this->user();
        $lineId = $this->deliveredLine($customer, 500);

        $this->actingAs($customer)->post('/refund-request-send/' . $lineId, ['reason' => 'damaged']);
        $this->actingAs($customer->fresh())->post('/refund-request-send/' . $lineId, ['reason' => 'again']);
        $this->assertSame(1, DB::table('refund_requests')->where('order_detail_id', $lineId)->count(), 'one request per line');

        $refundId = DB::table('refund_requests')->where('order_detail_id', $lineId)->value('id');
        $owner = User::where('user_type', 'admin')->orderBy('id')->first();
        $before = (float) $customer->fresh()->balance;

        $this->actingAs($owner)->post('/admin/refund-request-pay', ['refund_id' => $refundId]);
        $this->actingAs($owner)->post('/admin/refund-request-pay', ['refund_id' => $refundId]);

        $this->assertEqualsWithDelta($before + 500, (float) $customer->fresh()->balance, 0.001, 'refund paid exactly once');
    }

    public function test_wallet_debit_never_goes_below_zero_or_spends_twice(): void
    {
        $user = $this->user('customer', ['balance' => 100]);

        $this->assertTrue(WalletController::debit($user, 80));
        $this->assertFalse(WalletController::debit($user, 80), 'second spend of the same balance');
        $this->assertFalse(WalletController::debit($user, -50), 'negative amount');
        $this->assertEqualsWithDelta(20, (float) $user->fresh()->balance, 0.001);
    }

    public function test_cash_on_delivery_and_wallet_are_refused_when_switched_off(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'cash_payment'], ['value' => '0']);
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_system'], ['value' => '0']);
        Cache::flush();

        $refuse = new \ReflectionMethod(CheckoutController::class, 'refusePaymentOption');
        $refuse->setAccessible(true);
        $c = new CheckoutController;

        $this->assertNotNull($refuse->invoke($c, 'cash_on_delivery', collect()));
        $this->assertNotNull($refuse->invoke($c, 'wallet', collect()));
        $this->assertNull($refuse->invoke($c, 'payumoney', collect()));
    }

    public function test_a_paid_order_cannot_be_paid_again(): void
    {
        $customer = $this->user('customer', ['balance' => 10000]);
        $lineId = $this->deliveredLine($customer, 700);
        $orderId = DB::table('order_details')->where('id', $lineId)->value('order_id');

        $this->actingAs($customer)->from('/purchase_history')->post('/order/re-payment', ['order_id' => $orderId, 'payment_option' => 'wallet']);

        $this->assertEqualsWithDelta(10000, (float) $customer->fresh()->balance, 0.001);
    }

    public function test_a_courier_quote_only_counts_for_the_cart_it_was_made_for(): void
    {
        $customer = $this->user();
        $this->actingAs($customer);
        $product = Product::first() ?: $this->markTestSkipped('No product.');
        DB::table('carts')->insert(['user_id' => $customer->id, 'owner_id' => $product->user_id, 'product_id' => $product->id,
            'quantity' => 1, 'price' => 100, 'created_at' => now(), 'updated_at' => now()]);

        app()->instance('request', Request::create('/shipment/rates', 'GET', ['to_pincode' => '400001']));
        CheckoutController::rememberCourierQuotes('shipway', ['data' => [['carrier_id' => '7', 'price' => 120, 'provider' => 'shipway']]]);

        $quoted = new \ReflectionMethod(CheckoutController::class, 'quotedCourierCharge');
        $quoted->setAccessible(true);
        $this->assertSame(120.0, $quoted->invoke(null, 'shipway', '7', null, '400 001'));
        $this->assertNull($quoted->invoke(null, 'shipway', '7', null, '110001'), 'other pincode');
        $this->assertNull($quoted->invoke(null, 'shipway', '8', null, '400001'), 'other service');

        DB::table('carts')->where('user_id', $customer->id)->update(['quantity' => 20]);
        $this->assertNull($quoted->invoke(null, 'shipway', '7', null, '400001'), 'cart changed after the quote');
    }

    public function test_staff_cannot_sign_in_with_an_otp(): void
    {
        $phone = '+91-98' . random_int(10000000, 99999999);
        $staff = $this->user('staff', ['phone' => $phone, 'otp_code' => '482913', 'otp_sent_time' => now()]);

        $this->post('/validate-otp-code', ['phone' => $phone, 'otp_code' => '482913']);
        $this->assertGuest();

        $this->post('/send-otp', ['country_code' => '91', 'phone' => substr($phone, 4)]);
        $this->assertSame('482913', (string) $staff->fresh()->otp_code, 'no new OTP sent to a staff number');
    }

    public function test_five_wrong_codes_void_the_otp(): void
    {
        $phone = '+91-97' . random_int(10000000, 99999999);
        $customer = $this->user('customer', ['phone' => $phone, 'otp_code' => '123987', 'otp_sent_time' => now()]);
        Cache::forget('otp_login_tries:' . sha1($phone));

        for ($i = 0; $i < 5; $i++) {
            $this->post('/validate-otp-code', ['phone' => $phone, 'otp_code' => '00000' . $i]);
        }
        $this->post('/validate-otp-code', ['phone' => $phone, 'otp_code' => '123987']);

        $this->assertGuest();
        $this->assertNull($customer->fresh()->otp_code);
    }

    public function test_registration_otp_steps_share_the_sms_limits(): void
    {
        $limiter = \Illuminate\Support\Facades\RateLimiter::limiter('registration');

        $send = Request::create('/create-account/verify-phone', 'POST', ['phone' => '9812345678']);
        $send->setRouteResolver(fn () => (new \Illuminate\Routing\Route('POST', 'create-account/{param}', []))->bind($send));
        $limits = $limiter($send);
        $keys = array_map(fn ($l) => $l->key, $limits);

        $this->assertContains('otp-send-h:' . $send->ip(), $keys);
        $this->assertContains('otp-send-to:' . sha1('9812345678'), $keys);
    }
}
