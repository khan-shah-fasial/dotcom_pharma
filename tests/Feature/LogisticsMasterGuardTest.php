<?php

namespace Tests\Feature;

use App\Models\BookedTo;
use App\Models\City;
use App\Models\LocalDeliveryPartner;
use App\Models\State;
use App\Models\Transport;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Transport / Booked To / Delivery Partner / State / City delete guards and
 * the app coupon API owner check. Runs against the local DB inside a
 * transaction, so nothing it writes is kept.
 */
class LogisticsMasterGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables([
            'HTTP_HOST' => '127.0.0.1:8000',
            'SERVER_NAME' => '127.0.0.1',
            'SERVER_PORT' => '8000',
        ]);
        // The app sends this shared key on every API call; it doesn't identify the user.
        $this->withHeaders(['System-Key' => (string) config('app.system_key')]);
    }

    private function admin(): User
    {
        $admin = User::where('user_type', 'admin')->first();
        $this->assertNotNull($admin, 'An admin user is required for this test.');

        return $admin;
    }

    private function lastFlash(): string
    {
        $messages = collect(session('flash_notification', collect()))->toArray();
        $last = end($messages);

        return is_array($last) ? (string) ($last['message'] ?? '') : (string) optional($last)->message;
    }

    public function test_transport_used_by_a_customer_is_not_deleted(): void
    {
        $transport = Transport::create(['name' => 'QA Sync Transport', 'mode' => 'road', 'status' => 'active']);
        $detailId = DB::table('user_details')->value('id');
        DB::table('user_details')->where('id', $detailId)->update(['transport_id' => $transport->id, 'booked_to_id' => null]);

        $this->actingAs($this->admin())->get(route('transports.destroy', $transport->id));
        $this->assertStringContainsString('customers (default transport)', $this->lastFlash());
        $this->assertNotNull(Transport::find($transport->id));

        DB::table('user_details')->where('id', $detailId)->update(['transport_id' => null]);
        $this->actingAs($this->admin())->get(route('transports.destroy', $transport->id));
        $this->assertNull(Transport::find($transport->id));
    }

    public function test_booked_to_used_by_a_customer_is_not_deleted(): void
    {
        $transport = Transport::create(['name' => 'QA Sync Transport', 'mode' => 'road', 'status' => 'active']);
        $branch = BookedTo::create(['transport_id' => $transport->id, 'name' => 'QA Sync Branch', 'status' => 'active']);
        $detailId = DB::table('user_details')->value('id');
        DB::table('user_details')->where('id', $detailId)->update(['transport_id' => $transport->id, 'booked_to_id' => $branch->id]);

        $this->actingAs($this->admin())->get(route('booked-to.destroy', $branch->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(BookedTo::find($branch->id));

        DB::table('user_details')->where('id', $detailId)->update(['booked_to_id' => null]);
        $this->actingAs($this->admin())->get(route('booked-to.destroy', $branch->id));
        $this->assertNull(BookedTo::find($branch->id));
    }

    public function test_delivery_partner_on_an_order_is_not_deleted(): void
    {
        $partnerId = DB::table('orders')->where('local_delivery_partner_id', '>', 0)->value('local_delivery_partner_id');
        if (!$partnerId) {
            $this->markTestSkipped('No order with a local delivery partner.');
        }

        $this->actingAs($this->admin())->get(route('local-delivery-partners.destroy', $partnerId));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(LocalDeliveryPartner::find($partnerId));
    }

    public function test_state_and_city_in_use_are_not_deleted(): void
    {
        $maharashtra = State::where('name', 'Maharashtra')->firstOrFail();
        $this->actingAs($this->admin())->delete(route('states.destroy', $maharashtra->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(State::find($maharashtra->id));

        $cityId = DB::table('addresses')->whereIn('city_id', City::query()->select('id'))->value('city_id');
        $this->actingAs($this->admin())->get(route('cities.destroy', $cityId));
        $this->assertStringContainsString('addresses', $this->lastFlash());
        $this->assertNotNull(City::find($cityId));
    }

    public function test_unused_state_can_still_be_deleted(): void
    {
        $stateId = DB::table('states')->insertGetId(['name' => 'QA Sync State', 'country_id' => 101, 'status' => 1]);
        $this->actingAs($this->admin())->delete(route('states.destroy', $stateId));
        $this->assertNull(State::find($stateId));
    }

    public function test_coupon_api_rejects_another_users_cart(): void
    {
        $customers = User::where('user_type', 'customer')->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $customers);

        // No token, someone else's user_id: refused before any cart is touched.
        $this->postJson('/api/v2/coupon-apply', ['user_id' => $customers[0]->id, 'coupon_code' => 'ANY'])
            ->assertStatus(401)->assertJson(['result' => false]);
        $this->postJson('/api/v2/coupon-remove', ['user_id' => $customers[0]->id])
            ->assertStatus(401);

        // Logged in as customer 2, asking for customer 1's cart: refused.
        $this->actingAs($customers[1], 'sanctum')
            ->postJson('/api/v2/coupon-apply', ['user_id' => $customers[0]->id, 'coupon_code' => 'ANY'])
            ->assertStatus(401);

        // Own cart: passes the owner check and reaches the coupon lookup.
        $this->actingAs($customers[1], 'sanctum')
            ->postJson('/api/v2/coupon-apply', ['user_id' => $customers[1]->id, 'coupon_code' => 'NO-SUCH-COUPON-QA'])
            ->assertOk()->assertJson(['result' => false, 'message' => 'Invalid coupon code!']);
    }

    public function test_coupon_api_welcome_coupon_uses_the_users_own_expiry(): void
    {
        $coupon = DB::table('coupons')->where('type', 'welcome_base')->where('status', 1)->first();
        if (!$coupon) {
            $this->markTestSkipped('No active welcome coupon.');
        }
        $customer = User::where('user_type', 'customer')
            ->whereNotIn('id', DB::table('user_coupons')->select('user_id'))
            ->firstOrFail();

        // No welcome coupon assigned to this user: not theirs to use.
        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v2/coupon-apply', ['user_id' => $customer->id, 'coupon_code' => $coupon->code])
            ->assertOk()->assertJson(['result' => false, 'message' => 'Invalid coupon code!']);

        DB::table('user_coupons')->insert([
            'user_id' => $customer->id,
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'min_buy' => 0,
            'validation_days' => 7,
            'discount' => 10,
            'discount_type' => 'percent',
            'expiry_date' => strtotime('+7 days'),
        ]);
        DB::table('carts')->where('user_id', $customer->id)->delete();

        // Assigned and in date: no longer "Coupon expired!" (empty cart is the only blocker).
        $response = $this->actingAs($customer->fresh(), 'sanctum')
            ->postJson('/api/v2/coupon-apply', ['user_id' => $customer->id, 'coupon_code' => $coupon->code]);
        $response->assertOk();
        $this->assertNotSame('Coupon expired!', $response->json('message'));
    }
}
