<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Country;
use App\Models\SeriesMaster;
use App\Models\User;
use App\Models\Zone;
use App\Notifications\LowStockAdminNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Master sync fix round 7: low-stock alert without a logged-in user (F52),
 * leftover resource routes (F53), Add Order series check (F43), carrier and
 * zone delete guards. Runs against the local DB inside a rolled-back transaction.
 */
class MasterSyncRound7Test extends TestCase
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

    public function test_low_stock_alert_is_saved_with_no_logged_in_user(): void
    {
        Auth::logout();
        $admin = $this->admin();
        $typeId = (int) DB::table('notification_types')->value('id');

        $admin->notify(new LowStockAdminNotification([
            'notification_type_id' => $typeId,
            'product_id' => 1,
            'product_name' => 'QA low stock',
            'stock_count' => 1,
            'low_stock_quantity' => 5,
        ]));

        $row = DB::table('notifications')
            ->where('notifiable_id', $admin->id)
            ->where('type', LowStockAdminNotification::class)
            ->latest('created_at')
            ->first();
        $this->assertNotNull($row);
        $this->assertSame(User::class, $row->notifiable_type);
        $this->assertTrue($admin->notifications()->where('id', $row->id)->exists());
    }

    public function test_resource_pages_without_a_controller_method_are_not_registered(): void
    {
        foreach (['carriers.show', 'transports.show', 'local-delivery-partners.show', 'zones.show', 'cities.show',
                  'measurement-points.create', 'measurement-points.edit'] as $name) {
            $this->assertFalse(Route::has($name), "$name should not be registered");
        }
        // The ones the screens use are still there.
        foreach (['carriers.edit', 'transports.edit', 'zones.edit', 'cities.edit', 'measurement-points.show', 'measurement-points.index'] as $name) {
            $this->assertTrue(Route::has($name), "$name should still be registered");
        }

        // Used to be a 500. The address still takes PUT/DELETE, so a GET is now "method not allowed".
        $status = $this->actingAs($this->admin())->get('/admin/zones/1')->getStatusCode();
        $this->assertContains($status, [404, 405]);
    }

    public function test_add_order_rejects_a_series_that_is_not_active(): void
    {
        $series = SeriesMaster::create(['name' => 'QA Sync Series', 'code' => 'QZZ', 'status' => 0]);
        $customerId = app(\App\Services\OrderPlacementService::class)->approvedCustomerQuery()->value('id');

        $this->assertNotContains('QZZ', SeriesMaster::activeCodes());

        $post = fn (string $code) => $this->actingAs($this->admin())
            ->from(route('orders.create'))
            ->post(route('orders.store'), [
                'backend_add_order' => 1,
                'customer_id' => $customerId,
                'document_type' => 'order',
                'order_code_letter' => $code,
            ]);

        $post('QZZ')->assertSessionHasErrors(['order_code_letter']);

        $series->update(['status' => 1]);
        $this->assertContains('QZZ', SeriesMaster::activeCodes());
        $post('QZZ')->assertSessionDoesntHaveErrors(['order_code_letter']);
        // Codes are compared after clean-up, so "E-INV" in the master matches "EINV".
        $this->assertContains(SeriesMaster::normalizeCode('E-INV'), SeriesMaster::activeCodes());
    }

    public function test_carrier_used_by_an_order_is_not_deleted(): void
    {
        $carrier = new Carrier();
        $carrier->name = 'QA Sync Carrier';
        $carrier->transit_time = '1';
        $carrier->status = 0;
        $carrier->free_shipping = 0;
        $carrier->save();

        $orderId = DB::table('orders')->value('id');
        $oldCarrier = DB::table('orders')->where('id', $orderId)->value('carrier_id');
        DB::table('orders')->where('id', $orderId)->update(['carrier_id' => $carrier->id]);

        $this->actingAs($this->admin())->get(route('carriers.destroy', $carrier->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Carrier::find($carrier->id));

        DB::table('orders')->where('id', $orderId)->update(['carrier_id' => $oldCarrier]);
        $this->actingAs($this->admin())->get(route('carriers.destroy', $carrier->id));
        $this->assertNull(Carrier::find($carrier->id));
    }

    public function test_zone_with_countries_is_not_deleted(): void
    {
        $zone = new Zone();
        $zone->name = 'QA Sync Zone ' . Str::random(4);
        $zone->status = 1;
        $zone->save();

        $country = Country::where('zone_id', 0)->first();
        $country->zone_id = $zone->id;
        $country->save();

        $this->actingAs($this->admin())->get(route('zones.destroy', $zone->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Zone::find($zone->id));
        $this->assertSame($zone->id, (int) $country->fresh()->zone_id);

        $country->zone_id = 0;
        $country->save();
        $this->actingAs($this->admin())->get(route('zones.destroy', $zone->id));
        $this->assertNull(Zone::find($zone->id));
    }
}
