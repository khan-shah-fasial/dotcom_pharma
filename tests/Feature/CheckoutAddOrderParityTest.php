<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The storefront checkout and admin Add Order (as a Sales Invoice) must charge
 * the same for the same customer, product, lot and qty. Both are driven through
 * their real routes inside a rolled-back transaction.
 *
 * Needs sqlupdates/cart_three_decimals.sql: with 2-decimal cart columns the
 * storefront came out a few paise higher (794.640 vs 794.594).
 */
class CheckoutAddOrderParityTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;   // SULPHADOT
    const STOCK = 2207;    // 100ml
    const BATCH = 120;
    const QTY = 6;
    // Same shipping on both sides: local delivery partner, surface/road.
    const SHIP = ['shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface', 'transport_surface_mode' => 'road', 'transport_delivery_type' => 'door_delivery'];

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        Mail::fake();
        Notification::fake();
        DB::table('sms_templates')->update(['status' => 0]);
    }

    private function stockNow(): array
    {
        return ['lot_qty' => (float) ProductBatch::find(self::BATCH)->qty, 'stock_qty' => (float) ProductStock::find(self::STOCK)->qty];
    }

    private function storefront(User $c): array
    {
        $before = $this->stockNow();
        DB::table('carts')->where('user_id', $c->id)->delete();
        $addressId = DB::table('addresses')->where('user_id', $c->id)->orderByDesc('set_default')->value('id');

        $this->actingAs($c);
        $r = $this->post(route('cart.addToCart'), [
            'id' => self::PRODUCT, 'quantity' => self::QTY, 'batch_id' => self::BATCH, 'attribute_id_10' => '100ml',
        ]);
        $cart = DB::table('carts')->where('user_id', $c->id)->get();
        if ($cart->isEmpty()) {
            return ['error' => 'add to cart failed: ' . substr(strip_tags((string) $r->getContent()), 0, 300)];
        }
        $this->post(route('checkout.store_shipping_infostore'), ['address_id' => $addressId]);
        $this->post(route('checkout.store_delivery_info'), ['shipping_type_' . DB::table('products')->where('id', self::PRODUCT)->value('user_id') => 'home_delivery']);
        $cartRow = (array) DB::table('carts')->where('user_id', $c->id)->first();
        $r = $this->post(route('payment.checkout'), array_merge(self::SHIP, ['payment_option' => 'cash_on_delivery']));

        $order = Order::where('user_id', $c->id)->latest('id')->first();
        if (!$order || $order->created_at < now()->subMinute()) {
            return ['error' => 'no order: ' . json_encode(session('flash_notification')) . ' ' . $r->headers->get('Location')];
        }

        return $this->snapshot($order, $before, $cartRow);
    }

    private function admin(User $c): array
    {
        $before = $this->stockNow();
        $addressId = DB::table('addresses')->where('user_id', $c->id)->orderByDesc('set_default')->value('id');
        $admin = User::where('user_type', 'admin')->firstOrFail();

        $r = $this->actingAs($admin)->from(route('orders.create'))->post(route('orders.store'), self::SHIP + [
            'backend_add_order' => 1,
            'customer_id' => $c->id,
            'company_id' => 1,
            'document_type' => 'sales_invoice',
            'payment_type' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
            'order_code_letter' => 'S',
            'order_date' => now()->format('Y-m-d'),
            'order_time' => now()->format('H:i'),
            'billing_address_id' => $addressId,
            'shipping_address_id' => $addressId,
            'send_order_notification' => 0,
            'items' => [[
                'product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH,
                'variation' => '100ml', 'quantity' => self::QTY,
            ]],
        ]);
        $order = Order::where('user_id', $c->id)->latest('id')->first();
        if (!$order || $order->created_at < now()->subMinute()) {
            return ['error' => 'no order: ' . json_encode(session('errors')?->all()) . ' ' . json_encode(session('flash_notification'))];
        }

        return $this->snapshot($order, $before, null);
    }

    private function snapshot(Order $order, array $before, ?array $cartRow): array
    {
        $after = $this->stockNow();
        $o = $order->fresh()->getAttributes();
        $lines = DB::table('order_details')->where('order_id', $order->id)->get()->map(fn ($l) => (array) $l)->all();

        return [
            'order' => $o,
            'lines' => $lines,
            'stock' => ['lot_used' => $before['lot_qty'] - $after['lot_qty'], 'stock_used' => $before['stock_qty'] - $after['stock_qty']],
            'cart' => $cartRow,
        ];
    }

    private function assertSameOrder(User $c): void
    {
        $s = $this->storefront($c);
        $a = $this->admin($c);
        $this->assertArrayNotHasKey('error', $s, 'storefront: ' . ($s['error'] ?? ''));
        $this->assertArrayNotHasKey('error', $a, 'add order: ' . ($a['error'] ?? ''));

        $label = "customer {$c->id}, qty " . self::QTY;
        $this->assertEqualsWithDelta((float) $a['order']['grand_total'], (float) $s['order']['grand_total'], 0.0001, "$label: grand total");
        $this->assertCount(count($a['lines']), $s['lines'], "$label: line count");
        foreach (['price', 'sale_price', 'tax', 'discount_amount', 'mrp_price', 'quantity', 'batch_id', 'shipping_cost'] as $field) {
            $this->assertEquals((string) $a['lines'][0][$field], (string) $s['lines'][0][$field], "$label: line $field");
        }
        $this->assertEquals($a['stock'], $s['stock'], "$label: stock taken");
    }

    public function test_storefront_and_add_order_charge_the_same(): void
    {
        $scale = DB::selectOne("SELECT NUMERIC_SCALE s FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'carts' AND column_name = 'tax'");
        if ((int) ($scale->s ?? 0) < 6) {
            $this->markTestSkipped('Run sqlupdates/cart_three_decimals.sql first (carts.tax still has ' . (int) ($scale->s ?? 0) . ' decimals).');
        }

        foreach ([3151, 956, 3367] as $id) {   // B2C Maharashtra, PTR Maharashtra, B2C Gujarat
            $customer = User::find($id);
            if (!$customer) {
                $this->markTestSkipped("Customer $id not in this database.");
            }
            $this->assertSameOrder($customer);
        }
    }
}
