<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\DiscountMaster;
use App\Models\Order;
use App\Models\User;
use App\Services\BillOffers;
use App\Services\MasterPricing;
use App\Services\OrderPlacementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Amountwise and Couponwise offers: same amount on the Add Order preview, the saved order, the invoice and the cart. */
class BillOffersTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;
    const STOCK = 2207;
    const BATCH = 120;
    const CUSTOMER = 956; // PTR

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = '127.0.0.1';
        Mail::fake();
        Notification::fake();
        DB::table('sms_templates')->update(['status' => 0]);
        if (!User::find(self::CUSTOMER) || !DB::table('product_batches')->where('id', self::BATCH)->where('qty', '>', 50)->exists()) {
            $this->markTestSkipped('Sample customer or lot not in this database.');
        }
        if (!Schema::hasColumn('orders', 'coupon_code')) {
            $this->markTestSkipped('Run sqlupdates/orders_coupon_code.sql first.');
        }
        DB::table('discount_masters')->update(['status' => 0]);
        $this->clearRows();
    }

    protected function tearDown(): void
    {
        $this->clearRows();
        parent::tearDown();
    }

    private function clearRows(): void
    {
        $prop = new \ReflectionProperty(MasterPricing::class, 'discountRows');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    private function offer(string $type, array $slabs, array $extra = []): DiscountMaster
    {
        $row = new DiscountMaster();
        $row->forceFill($extra + [
            'discount_code' => 'QA-' . uniqid(), 'discount_type' => $type, 'applied_on' => 'invoice', 'status' => 1,
            'coupon_code' => $type === 'couponwise' ? 'QACODE' : null,
            'sheet_payload' => json_encode(['amounts' => $slabs]),
        ])->save();

        return $row;
    }

    private function percent(float $percent, float $from = 1, float $to = 1000000): array
    {
        return [['from' => $from, 'to' => $to, 'value_type' => 'percent', 'percent' => $percent]];
    }

    private function flat(float $amount, float $from = 1, float $to = 1000000): array
    {
        return [['from' => $from, 'to' => $to, 'value_type' => 'flat', 'amount' => $amount]];
    }

    private function input(array $extra = []): array
    {
        $address = DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id');

        return $extra + [
            'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface',
            'transport_surface_mode' => 'road', 'transport_delivery_type' => 'door_delivery',
            'backend_add_order' => 1, 'customer_id' => self::CUSTOMER, 'company_id' => 1, 'document_type' => 'sales_invoice',
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_code_letter' => 'S',
            'order_date' => now()->format('Y-m-d'), 'order_time' => now()->format('H:i'),
            'billing_address_id' => $address, 'shipping_address_id' => $address, 'send_order_notification' => 0,
            'items' => [['product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH, 'variation' => '100ml', 'quantity' => 6]],
        ];
    }

    private function preview(array $extra = []): array
    {
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());

        return app(OrderPlacementService::class)->summarizeBackendRequest(Request::create('/', 'POST', $this->input($extra)));
    }

    private function place(array $extra = []): Order
    {
        $last = (int) Order::max('id');
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->post(route('orders.store'), $this->input($extra));
        $order = Order::where('id', '>', $last)->where('user_id', self::CUSTOMER)->first();
        $this->assertNotNull($order, json_encode(session('errors')?->all()));

        return $order;
    }

    private function printed(Order $order, string $label): float
    {
        $text = html_entity_decode(strip_tags(view('backend.invoices.invoice2', [
            'order' => $order->fresh(), 'font_family' => "'Roboto'", 'direction' => 'ltr', 'text_align' => 'left', 'not_text_align' => 'right',
        ])->render()));
        $this->assertSame(1, preg_match('/' . preg_quote($label, '/') . '[^0-9]*([\d,]+\.\d+)/u', $text, $m), $label);

        return (float) str_replace(',', '', $m[1]);
    }

    public function test_product_amountwise_and_coupon_add_up_everywhere(): void
    {
        $this->offer('productwise', [], ['applied_on' => 'sku', 'product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK,
            'role_key' => 'ptr', 'qty_slab_from' => 1, 'value_type' => 'percent', 'value_percent' => 10, 'sheet_payload' => null]);
        $this->offer('amount_wise', $this->percent(5));
        $this->offer('couponwise', $this->flat(20));
        $this->clearRows();

        $preview = $this->preview(['coupon_code' => ' qacode ']);
        $goods = (float) $preview['net_product_subtotal'];
        $this->assertGreaterThan(20, $goods);
        $this->assertEqualsWithDelta($goods * 0.05, $preview['amountwise_discount'], 0.001);
        $this->assertEqualsWithDelta(20, $preview['coupon_discount'], 0.001);
        $this->assertNull($preview['coupon_error']);

        $order = $this->place(['coupon_code' => 'QACODE']);
        $this->assertEqualsWithDelta($goods * 0.05, (float) $order->amountwise_discount, 0.001);
        $this->assertEqualsWithDelta(20, (float) $order->coupon_discount, 0.001);
        $this->assertSame('QACODE', $order->coupon_code);
        $this->assertEqualsWithDelta((float) $preview['grand_total'], (float) $order->grand_total, 0.002);

        $this->assertGreaterThan(0, $this->printed($order, 'Less: Productwise Discount'));
        $this->assertEqualsWithDelta((float) $order->amountwise_discount, $this->printed($order, 'Less: Amountwise Discount'), 0.001);
        $this->assertEqualsWithDelta(20, $this->printed($order, 'Less: Coupon Discount'), 0.001);
        $this->assertEqualsWithDelta(0, $this->printed($order, 'Less: Additional Discount'), 0.001);
        $this->assertEqualsWithDelta((float) $order->grand_total, $this->printed($order, 'Grand Total Payable'), 0.002);
    }

    /** Client sheet 27-10-2026: the five discounts are listed one by one, and one shows only when the bill has it. */
    public function test_each_discount_is_listed_on_its_own_and_only_when_the_bill_has_it(): void
    {
        $this->offer('productwise', [], ['applied_on' => 'sku', 'product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK,
            'role_key' => 'ptr', 'qty_slab_from' => 1, 'value_type' => 'percent', 'value_percent' => 10, 'sheet_payload' => null]);
        $this->offer('couponwise', $this->flat(20));
        $this->clearRows();

        // Preview used by the Add Order screen.
        $withCoupon = $this->preview(['coupon_code' => 'QACODE']);
        $this->assertGreaterThan(0, $withCoupon['productwise_discount']);
        $this->assertEqualsWithDelta(0, $withCoupon['batchwise_discount'], 0.001);
        $this->assertEqualsWithDelta(20, $withCoupon['coupon_code_discount'], 0.001);
        $this->assertEqualsWithDelta(0, $withCoupon['additional_discount_amount'], 0.001);

        $typed = ['additional_discount_enabled' => 1, 'additional_discount' => 15, 'additional_discount_type' => 'amount'];
        $withAdditional = $this->preview($typed);
        $this->assertEqualsWithDelta(0, $withAdditional['coupon_code_discount'], 0.001);
        $this->assertEqualsWithDelta(15, $withAdditional['additional_discount_amount'], 0.001);
        $this->assertEqualsWithDelta(15, $withAdditional['coupon_discount'], 0.001);

        // Saved orders: same split on the edit screen and the order page.
        $couponOrder = $this->place(['coupon_code' => 'QACODE']);
        $split = $couponOrder->fresh()->discountBreakdown();
        $this->assertEqualsWithDelta($withCoupon['productwise_discount'], $split['productwise'], 0.01);
        $this->assertEqualsWithDelta(0, $split['batchwise'], 0.001);
        $this->assertEqualsWithDelta(20, $split['coupon'], 0.001);
        $this->assertEqualsWithDelta(0, $split['additional'], 0.001);

        $additionalOrder = $this->place($typed);
        $split = $additionalOrder->fresh()->discountBreakdown();
        $this->assertEqualsWithDelta(0, $split['coupon'], 0.001);
        $this->assertEqualsWithDelta(15, $split['additional'], 0.001);

        $edit = (string) $this->get(route('orders.edit', $couponOrder->id))->assertOk()->getContent();
        $this->assertStringContainsString('id="edit-discount-productwise"', $edit);
        $this->assertStringContainsString('id="edit-discount-coupon"', $edit);
        $this->assertStringNotContainsString('id="edit-discount-batchwise"', $edit);
        $this->assertStringNotContainsString('id="edit-discount-additional"', $edit);

        $edit = (string) $this->get(route('orders.edit', $additionalOrder->id))->assertOk()->getContent();
        $this->assertStringContainsString('id="edit-discount-additional"', $edit);
        $this->assertStringNotContainsString('id="edit-discount-coupon"', $edit);

        $page = (string) $this->get(route('all_orders.show', encrypt($additionalOrder->id)))->assertOk()->getContent();
        $this->assertStringContainsString('Less: Productwise Discount', $page);
        $this->assertStringContainsString('Less: Additional Discount', $page);
        $this->assertStringNotContainsString('Less: Coupon Discount', $page);
        $this->assertStringNotContainsString('Less: Batchwise Discount', $page);
        $this->assertStringNotContainsString('Less: Amountwise Discount', $page);

        $create = (string) $this->get(route('orders.create', ['entry' => 'sales']))->assertOk()->getContent();
        foreach (['summary-productwise', 'summary-batchwise', 'summary-amountwise', 'summary-coupon', 'summary-additional',
            'discount-field-productwise', 'discount-field-batchwise'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $create);
        }
    }

    public function test_bill_outside_the_range_gets_nothing(): void
    {
        $this->offer('amount_wise', $this->percent(5, 500000));
        $this->offer('couponwise', $this->flat(20, 500000));

        $preview = $this->preview(['coupon_code' => 'QACODE']);
        $this->assertEqualsWithDelta(0, $preview['amountwise_discount'], 0.001);
        $this->assertEqualsWithDelta(0, $preview['coupon_discount'], 0.001);
        $this->assertNotEmpty($preview['coupon_error']);
    }

    public function test_offers_for_another_customer_or_price_list_or_date_are_ignored(): void
    {
        $this->offer('amount_wise', $this->percent(5), ['customer_id' => 3151]);
        $this->offer('amount_wise', [], ['sheet_payload' => json_encode(['amounts' => $this->percent(6), 'scope_role' => 'pts'])]);
        $this->offer('amount_wise', $this->percent(7), ['to_date' => now()->subDay()->toDateString()]);
        $this->assertEqualsWithDelta(0, $this->preview()['amountwise_discount'], 0.001);
    }

    public function test_the_better_of_two_amountwise_offers_wins_and_a_typed_value_overrides(): void
    {
        $this->offer('amount_wise', $this->percent(5));
        $this->offer('amount_wise', $this->percent(8));
        $preview = $this->preview();
        $this->assertEqualsWithDelta($preview['net_product_subtotal'] * 0.08, $preview['amountwise_discount'], 0.001);

        $order = $this->place(['amountwise_discount' => 3]);
        $this->assertEqualsWithDelta(3, (float) $order->amountwise_discount, 0.001);
        $this->assertEqualsWithDelta($this->printed($order, 'Grand Total Payable'), (float) $order->grand_total, 0.002);
    }

    public function test_wrong_code_is_refused_on_add_order(): void
    {
        $last = (int) Order::max('id');
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())
            ->post(route('orders.store'), $this->input(['coupon_code' => 'NO-SUCH-CODE']));
        $this->assertStringContainsString('Invalid coupon code', json_encode(session('flash_notification')));
        $this->assertSame($last, (int) Order::max('id'));
    }

    public function test_customer_can_use_the_code_in_the_cart_and_order_with_it(): void
    {
        $this->offer('couponwise', $this->flat(20));
        $this->offer('amount_wise', $this->percent(5));
        $customer = User::find(self::CUSTOMER);
        DB::table('carts')->where('user_id', self::CUSTOMER)->delete();
        $stock = \App\Models\ProductStock::find(self::STOCK);
        // The cart is always charged today's rate, so the line starts on it (a stale rate is re-priced).
        app()->instance('pricing_user', $customer);
        $rate = round(resolvePrice($stock->product, $stock, \App\Models\ProductBatch::find(self::BATCH), 6)['sale_price'], 3);
        app()->forgetInstance('pricing_user');
        $unitTax = \App\Utility\CartUtility::tax_calculation($stock->product, $rate);
        $goods = $rate * 6;
        $expected = round($goods + round($unitTax * 6, 3) - $goods * 0.05 - 20, 3);
        $cart = new Cart();
        $cart->forceFill([
            'owner_id' => $stock->product->user_id, 'user_id' => self::CUSTOMER, 'product_id' => self::PRODUCT, 'variation' => $stock->variant,
            'batch_id' => self::BATCH, 'price' => $rate, 'before_productandbatch_discount' => $rate, 'sale_price' => $rate, 'tax' => $unitTax,
            'quantity' => 6, 'status' => 1, 'is_scheme' => 0, 'shipping_cost' => 0, 'discount' => 0,
        ])->save();

        $html = $this->actingAs($customer)->post(route('checkout.apply_coupon_code'), ['code' => 'qacode', 'proceed' => 0])
            ->assertOk()->assertJsonPath('response_message.response', 'success')->json('html');
        $this->assertEqualsWithDelta(20, (float) $cart->fresh()->discount, 0.001);
        $this->assertStringContainsString('cart-amountwise-discount', $html);
        // goods + tax - 5% bill offer - 20 coupon
        $this->assertStringContainsString(number_format($expected, 2), html_entity_decode(strip_tags(substr($html, strpos($html, 'cart-total')))));

        $request = fn () => Request::create('/', 'POST', ['payment_option' => 'cash_on_delivery', 'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface', 'transport_surface_mode' => 'road']);
        $carts = fn () => Cart::where('user_id', self::CUSTOMER)->get();

        // Offer switched off after it was put on the cart: the order is refused, not charged at the old price.
        DiscountMaster::where('discount_type', 'couponwise')->update(['status' => 0]);
        try {
            app(OrderPlacementService::class)->placeFromCarts($customer, $carts(), $request());
            $this->fail('A stopped coupon was accepted.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('coupon_code', $exception->errors());
        }

        DiscountMaster::where('discount_type', 'couponwise')->update(['status' => 1]);
        $order = app(OrderPlacementService::class)->placeFromCarts($customer, $carts(), $request())->orders->first();
        $this->assertEqualsWithDelta($expected, (float) $order->grand_total, 0.01);
        $this->assertSame('QACODE', $order->coupon_code);
    }
}
