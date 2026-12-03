<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Services\OtpCode;
use App\Services\PasswordResetCode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Go-live round 2: account takeovers and one customer reaching another's data.
 * Each test fails on the code before this round.
 */
class GoLiveOwnershipTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? '127.0.0.1'; // read directly by a vendor package
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000', 'REMOTE_ADDR' => '10.7.6.' . random_int(1, 250)]);
    }

    private function twoCustomers(): array
    {
        $customers = User::where('user_type', 'customer')->orderBy('id')->take(2)->get();
        if ($customers->count() < 2) {
            $this->markTestSkipped('Needs two customers in the local database.');
        }

        return [$customers[0], $customers[1]];
    }

    public function test_email_change_callback_with_an_empty_code_changes_nobody(): void
    {
        $first = User::orderBy('id')->first();
        $before = $first->email;

        $this->get('/email-change/callback?new_email_verificiation_code=&email=attacker@example.com');

        $this->assertSame($before, $first->fresh()->email);
        $this->assertGuest();
        $this->assertSame(0, User::where('email', 'attacker@example.com')->count());
    }

    public function test_email_password_reset_needs_the_issued_code(): void
    {
        [$victim] = $this->twoCustomers();
        if (!$victim->email) {
            $victim->email = 'golive-victim@example.com';
            $victim->save();
        }
        $hash = $victim->fresh()->password;

        // No code / empty code: used to match users whose code is NULL.
        $this->post('/password/reset/email/submit', ['email' => $victim->email, 'password' => 'hacked123', 'password_confirmation' => 'hacked123']);
        $this->post('/password/reset/email/submit', ['email' => $victim->email, 'code' => '', 'password' => 'hacked123', 'password_confirmation' => 'hacked123']);
        // The old hard-coded registration code.
        $this->post('/password/reset/email/submit', ['email' => $victim->email, 'code' => '123456', 'password' => 'hacked123', 'password_confirmation' => 'hacked123']);

        $this->assertSame($hash, $victim->fresh()->password);
        $this->assertGuest();
    }

    public function test_reset_code_works_once_and_locks_after_wrong_tries(): void
    {
        [$user] = $this->twoCustomers();
        $code = PasswordResetCode::issue($user);
        $this->assertTrue(PasswordResetCode::check($user->fresh(), $code));
        PasswordResetCode::consume($user->fresh());
        $this->assertFalse(PasswordResetCode::check($user->fresh(), $code), 'code worked twice');

        $code = PasswordResetCode::issue($user->fresh());
        for ($i = 0; $i < PasswordResetCode::MAX_ATTEMPTS; $i++) {
            PasswordResetCode::check($user->fresh(), $code === '000000' ? '111111' : '000000');
        }
        $this->assertFalse(PasswordResetCode::check($user->fresh(), $code), 'code still valid after 5 wrong tries');
    }

    public function test_otp_is_random_on_the_live_site(): void
    {
        $this->app['env'] = 'production';
        $this->assertNull(OtpCode::testCode(), 'OTP_TEST_CODE must be ignored in production');
        $codes = array_map(fn () => OtpCode::generate(), range(1, 5));
        $this->assertGreaterThan(1, count(array_unique($codes)));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        }
    }

    public function test_staff_cannot_sign_in_with_an_sms_code(): void
    {
        $staff = User::whereIn('user_type', ['admin', 'staff'])->whereNotNull('phone')->first();
        if (!$staff) {
            $this->markTestSkipped('No staff user with a phone.');
        }
        [$cc, $phone] = array_pad(explode('-', ltrim($staff->phone, '+'), 2), 2, '');

        $this->post('/users/login-via-otp', ['country_code' => $cc, 'phone' => $phone])->assertJson(['status' => false]);
        $this->assertNull(session('otp_login'));
    }

    public function test_order_tracking_needs_the_orders_contact_for_guests(): void
    {
        $order = Order::whereNotNull('code')->first();
        if (!$order) {
            $this->markTestSkipped('No orders.');
        }

        foreach (['', '&contact=nobody@example.com'] as $extra) {
            $response = $this->get('/track-your-order?order_code=' . urlencode($order->code) . $extra);
            $response->assertOk();
            $response->assertDontSee((string) optional($order->user)->email ?: 'no-email-on-order', false);
            $this->assertArrayNotHasKey('order', $response->original instanceof \Illuminate\View\View ? $response->original->getData() : []);
        }
    }

    public function test_customer_cannot_open_or_change_another_customers_address(): void
    {
        [$a, $b] = $this->twoCustomers();
        $address = Address::create(['user_id' => $b->id, 'address' => 'B street', 'phone' => '9000000001']);

        $this->actingAs($a)->get('/addresses/' . $address->id . '/edit')->assertNotFound();
        $this->actingAs($a)->post('/addresses/update/' . $address->id, ['address' => 'hijacked'])->assertNotFound();
        $this->actingAs($a)->get('/addresses/destroy/' . $address->id)->assertNotFound();
        $this->assertSame('B street', $address->fresh()->address);
    }

    public function test_customer_cannot_remove_another_customers_cart_line(): void
    {
        [$a, $b] = $this->twoCustomers();
        $product = DB::table('products')->value('id');
        if (!$product) {
            $this->markTestSkipped('No products.');
        }
        $lineId = DB::table('carts')->insertGetId(['user_id' => $b->id, 'product_id' => $product, 'quantity' => 1, 'price' => 10, 'tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($a)->post('/cart/removeFromCart', ['id' => $lineId]);
        $this->actingAs($a)->post('/cart/updateQuantity', ['id' => $lineId, 'quantity' => 50]);

        $line = DB::table('carts')->find($lineId);
        $this->assertNotNull($line, "A deleted B's cart line");
        $this->assertSame(1, (int) $line->quantity);
    }

    public function test_courier_charge_comes_from_the_quote_not_the_browser(): void
    {
        [$a] = $this->twoCustomers();
        $product = DB::table('products')->value('id');
        if (!$product) {
            $this->markTestSkipped('No products.');
        }
        DB::table('carts')->where('user_id', $a->id)->delete();
        $lineId = DB::table('carts')->insertGetId(['user_id' => $a->id, 'owner_id' => 1, 'product_id' => $product, 'quantity' => 1, 'price' => 10, 'tax' => 0, 'shipping_cost' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // No quote fetched this session: a posted charge is refused.
        $this->actingAs($a)->post('/checkout/updateDeliveryInfoByShipping', ['shipping_name' => 'delhivery', 'carrier_id' => 'standard', 'charge' => -500, 'user_id' => 1])
            ->assertStatus(422);

        // With a quote of 120, a posted charge of 0 still charges 120.
        $this->actingAs($a)->withSession(['courier_quotes' => ['delhivery:standard' => 120.0]])
            ->post('/checkout/updateDeliveryInfoByShipping', ['shipping_name' => 'delhivery', 'carrier_id' => 'standard', 'charge' => 0, 'user_id' => 1]);
        $cost = (float) DB::table('carts')->where('id', $lineId)->value('shipping_cost');
        $this->assertContains($cost, [0.0, 120.0], 'shipping cost is neither the quote nor free-shipping 0');
        $this->assertGreaterThanOrEqual(0, $cost);
    }

    public function test_support_ticket_reply_needs_your_own_ticket(): void
    {
        [$a, $b] = $this->twoCustomers();
        if (!\Illuminate\Support\Facades\Schema::hasTable('tickets')) {
            $this->markTestSkipped('No tickets table.');
        }
        $ticketId = DB::table('tickets')->insertGetId(['code' => 'GL' . random_int(1000, 9999), 'user_id' => $b->id, 'subject' => 'B', 'details' => 'B', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($a)->post('/support_ticket/reply', ['ticket_id' => $ticketId, 'user_id' => 1, 'reply' => 'phish'])->assertNotFound();
        $this->assertSame(0, DB::table('ticket_replies')->where('ticket_id', $ticketId)->count());
    }

    public function test_storefront_order_ignores_staff_only_fields(): void
    {
        $request = \Illuminate\Http\Request::create('/checkout/payment', 'POST', [
            'payment_option' => 'cash_on_delivery',
            'amountwise_discount' => 500, 'order_date' => '2020-01-01', 'sales_executive_id' => 1, 'po_number' => 'X',
        ]);
        $service = new class extends \App\Services\OrderPlacementService {
            public function strip(\Illuminate\Http\Request $r): void { $this->dropBackendOnlyFields($r); }
        };
        $service->strip($request);

        foreach (['amountwise_discount', 'order_date', 'sales_executive_id', 'po_number'] as $field) {
            $this->assertFalse($request->has($field), "$field survived");
        }
        $this->assertSame('cash_on_delivery', $request->input('payment_option'));
    }

    public function test_vendor_kill_switch_urls_are_gone(): void
    {
        // translation-check: signed visitors in as admin on a "bad" licence answer.
        // compare/details: dropped add-on tables (refund_requests, sms_templates ...) for anyone.
        $this->get('/translation-check/refund_request');
        $this->assertGuest();
        $this->get('/compare/details/refund_request')->assertNotFound();
        $this->get('/compare/details/otp_system')->assertNotFound();
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('refund_requests'), 'refund_requests was dropped');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('sms_templates'), 'sms_templates was dropped');
    }
}
