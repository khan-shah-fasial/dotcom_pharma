<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\DbNotification;
use App\Notifications\WalletRewardCredited;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The wallet gift reward on a paid order must not depend on the message that tells the customer.
 * It used to: the notification could not be saved, the reward was undone and Add Order said
 * "Unable to create order" although the order was saved.
 */
class WalletGiftRewardTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;
    const STOCK = 2207;
    const BATCH = 120;
    const CUSTOMER = 956;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = '127.0.0.1';
        Mail::fake();
        DB::table('sms_templates')->update(['status' => 0]);
        if (!User::find(self::CUSTOMER) || !DB::table('product_batches')->where('id', self::BATCH)->where('qty', '>', 100)->exists()) {
            $this->markTestSkipped('Sample customer or lot not in this database.');
        }
        if ((int) get_setting('gift_reward_enabled') !== 1 || empty(get_gift_reward_tiers())) {
            $this->markTestSkipped('Wallet gift rewards are switched off in this database.');
        }
    }

    public function test_a_paid_add_order_still_pays_the_reward_when_the_customer_cannot_be_notified(): void
    {
        // Only the reward message fails; every other notification is let through untouched.
        Notification::shouldReceive('send')->andReturnUsing(function ($notifiables, $notification) {
            if ($notification instanceof WalletRewardCredited) {
                throw new \RuntimeException('Notification could not be saved.');
            }
        });
        $address = DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id');
        $balance = (float) User::find(self::CUSTOMER)->balance;
        $last = (int) Order::max('id');

        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->post(route('orders.store'), [
            'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface',
            'transport_surface_mode' => 'road', 'transport_delivery_type' => 'door_delivery',
            'backend_add_order' => 1, 'customer_id' => self::CUSTOMER, 'company_id' => 1, 'document_type' => 'sales_invoice',
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'paid', 'order_code_letter' => 'S',
            'order_date' => now()->format('Y-m-d'), 'order_time' => now()->format('H:i'),
            'billing_address_id' => $address, 'shipping_address_id' => $address, 'send_order_notification' => 0,
            'items' => [['product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH, 'variation' => '100ml', 'quantity' => 60]],
        ]);

        $order = Order::where('id', '>', $last)->where('user_id', self::CUSTOMER)->first();
        $this->assertNotNull($order, json_encode(session('flash_notification')));
        $this->assertStringNotContainsString('Unable to create order', json_encode(session('flash_notification')));

        $tier = collect(get_gift_reward_tiers())->first(fn ($tier) => (float) $order->grand_total >= (float) $tier['min']);
        $this->assertNotNull($tier, 'The sample order is too small for any reward tier.');
        $this->assertNotNull($order->gift_reward_applied_at);
        $this->assertEqualsWithDelta((float) $tier['reward'], (float) Wallet::where(['reference_type' => 'order', 'reference_id' => $order->id, 'transaction_type' => 'gift_reward'])->value('amount'), 0.001);
        $this->assertEqualsWithDelta($balance + (float) $tier['reward'] + (float) $order->points_earned, (float) User::find(self::CUSTOMER)->balance, 0.001);
    }

    public function test_the_bell_entry_is_only_saved_when_its_notification_type_exists(): void
    {
        $notification = new WalletRewardCredited(10, 1);

        $notification->data['notification_type_id'] = null;
        $this->assertSame(['mail'], $notification->via(null));

        $notification->data['notification_type_id'] = 5;
        $this->assertSame([DbNotification::class, 'mail'], $notification->via(null));
    }
}
