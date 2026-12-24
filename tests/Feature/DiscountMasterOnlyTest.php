<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\DiscountMaster;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use App\Models\Wallet;
use App\Services\BillOffers;
use App\Services\CartPricing;
use App\Services\MasterPricing;
use App\Services\OrderPlacementService;
use App\Services\SchemeOffers;
use App\Services\WalletRewardService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Discount Master is the only source of discounts: schemes (free goods), points, coupons, card
 * prices, the cart and the mobile app all follow it, and the old places give nothing.
 */
class DiscountMasterOnlyTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;
    const STOCK = 2207;      // 100ml, minimum order 6
    const BATCH = 120;
    const CUSTOMER = 956;    // PTR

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
        if (!Schema::hasColumn('orders', 'points_earned') || !Schema::hasColumn('orders', 'coupon_code') || !OrderDetail::storesDiscountMaster()) {
            $this->markTestSkipped('Run the sqlupdates files for orders and order_details first.');
        }
        DB::table('discount_masters')->update(['status' => 0]);
        DB::table('carts')->where('user_id', self::CUSTOMER)->delete();
        MasterPricing::bumpVersion();
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('pricing_user');
        MasterPricing::bumpVersion();
        parent::tearDown();
    }

    private function offer(string $type, array $payload, array $extra = []): DiscountMaster
    {
        $row = new DiscountMaster();
        $row->forceFill($extra + [
            'discount_code' => 'QA-' . uniqid(), 'discount_type' => $type, 'status' => 1,
            'applied_on' => in_array($type, DiscountMaster::INVOICE_TYPES, true) ? 'invoice' : 'sku',
            'sheet_payload' => json_encode($payload),
        ])->save();

        return $row;
    }

    private function scheme(float $buy, float $free, array $extra = []): DiscountMaster
    {
        return $this->offer('schemewise', ['roles' => [['role_key' => '', 'slabs' => [['qty' => $buy, 'free_qty' => $free]]]]],
            $extra + ['product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK]);
    }

    private function input(array $extra = [], int $quantity = 6): array
    {
        $address = DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id');

        return $extra + [
            'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface',
            'transport_surface_mode' => 'road', 'transport_delivery_type' => 'door_delivery',
            'backend_add_order' => 1, 'customer_id' => self::CUSTOMER, 'company_id' => 1, 'document_type' => 'sales_invoice',
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_code_letter' => 'S',
            'order_date' => now()->format('Y-m-d'), 'order_time' => now()->format('H:i'),
            'billing_address_id' => $address, 'shipping_address_id' => $address, 'send_order_notification' => 0,
            'items' => [['product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH, 'variation' => '100ml', 'quantity' => $quantity]],
        ];
    }

    private function preview(array $extra = [], int $quantity = 6): array
    {
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());

        return app(OrderPlacementService::class)->summarizeBackendRequest(Request::create('/', 'POST', $this->input($extra, $quantity)));
    }

    private function place(array $extra = [], int $quantity = 6): Order
    {
        $last = (int) Order::max('id');
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->post(route('orders.store'), $this->input($extra, $quantity));
        $order = Order::where('id', '>', $last)->where('user_id', self::CUSTOMER)->first();
        $this->assertNotNull($order, json_encode(session('flash_notification')));

        return $order;
    }

    /** The customer's own rate for the sample lot today, as the website charges it. */
    private function rate(int $quantity = 6): array
    {
        app()->instance('pricing_user', User::find(self::CUSTOMER));
        $stock = ProductStock::with('batches')->find(self::STOCK);
        $resolved = resolvePrice(Product::find(self::PRODUCT), $stock, ProductBatch::find(self::BATCH), $quantity);
        app()->forgetInstance('pricing_user');

        return $resolved;
    }

    private function cartLine(float $rate, int $quantity = 6): Cart
    {
        $stock = ProductStock::find(self::STOCK);
        $cart = new Cart();
        $cart->forceFill([
            'owner_id' => $stock->product->user_id, 'user_id' => self::CUSTOMER, 'product_id' => self::PRODUCT, 'variation' => $stock->variant,
            'batch_id' => self::BATCH, 'price' => $rate, 'before_productandbatch_discount' => $rate, 'sale_price' => $rate, 'tax' => 0,
            'quantity' => $quantity, 'status' => 1, 'is_scheme' => 0, 'shipping_cost' => 0, 'discount' => 0,
            'address_id' => DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id'),
        ])->save();

        return $cart;
    }

    public function test_free_goods_come_from_the_scheme_offer_once_per_bill_and_not_from_the_old_field(): void
    {
        // The old "scheme" number on the size no longer gives anything.
        DB::table('product_stocks')->where('id', self::STOCK)->update(['scheme' => 5]);
        $this->assertSame(0, (int) $this->preview()['scheme_quantity']);

        $this->scheme(6, 1);
        $this->assertSame(1, (int) $this->preview([], 6)['scheme_quantity']);
        $this->assertSame(1, (int) $this->preview([], 18)['scheme_quantity'], 'Free goods are given once per bill, not for every 6.');

        $order = $this->place([], 12);
        $free = $order->orderDetails->where('is_scheme', 1);
        $this->assertSame(1, (int) $free->sum('quantity'));
        $this->assertSame('schemewise', $free->first()->discount_master_type);
        $this->assertEqualsWithDelta(0, (float) $free->first()->price, 0.001);
    }

    public function test_a_bigger_slab_gives_more_and_other_customers_get_nothing(): void
    {
        $this->offer('schemewise', ['roles' => [['role_key' => 'ptr', 'slabs' => [['qty' => 6, 'free_qty' => 1], ['qty' => 30, 'free_qty' => 7]]]]],
            ['product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK]);
        $this->assertSame(7, (int) $this->preview([], 36)['scheme_quantity']);
        $this->assertSame(1, (int) $this->preview([], 12)['scheme_quantity']);

        DB::table('discount_masters')->update(['status' => 0]);
        MasterPricing::bumpVersion();
        $this->scheme(6, 1, ['customer_id' => self::CUSTOMER + 1]);
        $this->assertSame(0, (int) $this->preview()['scheme_quantity']);
    }

    public function test_scheme_can_give_another_product_free_and_the_cart_shows_it(): void
    {
        $other = ProductStock::where('product_id', '!=', self::PRODUCT)->where('is_hidden', 0)
            ->whereHas('batches', fn ($q) => $q->where('qty', '>', 50)->where(fn ($q) => $q->whereNull('product_exp_date')->orWhere('product_exp_date', '>', now()->addYear())))
            ->first();
        if (!$other) {
            $this->markTestSkipped('No second product with stock in this database.');
        }
        $this->scheme(6, 2, ['scheme_product_is_same' => 0, 'scheme_product_stock_id' => $other->id]);

        $order = $this->place();
        $free = $order->orderDetails->where('is_scheme', 1);
        $this->assertSame(2, (int) $free->sum('quantity'));
        $this->assertSame((int) $other->product_id, (int) $free->first()->product_id);

        // The customer's cart shows the same free goods.
        $this->actingAs(User::find(self::CUSTOMER));
        $paid = $this->cartLine($this->rate()['sale_price']);
        $this->assertTrue(SchemeOffers::syncCart($paid));
        $freeLines = Cart::where('user_id', self::CUSTOMER)->where('is_scheme', 1)->get();
        $this->assertSame(2, (int) $freeLines->sum('quantity'));
        $this->assertSame((int) $other->product_id, (int) $freeLines->first()->product_id);

        // Buying less than the scheme needs takes the free goods away again.
        $paid->update(['quantity' => 5]);
        SchemeOffers::syncCart($paid);
        $this->assertSame(0, Cart::where('user_id', self::CUSTOMER)->where('is_scheme', 1)->count());
    }

    public function test_points_are_fixed_on_the_order_and_paid_into_the_wallet_once_when_it_is_paid(): void
    {
        $this->offer('pointwise', ['amounts' => [['from' => 1, 'to' => 1000000, 'value_type' => 'flat', 'amount' => 10]]]);
        $this->assertEqualsWithDelta(0, BillOffers::points([]), 0.001);

        $order = $this->place();
        $this->assertEqualsWithDelta(10, (float) $order->points_earned, 0.001);
        $balance = (float) User::find(self::CUSTOMER)->balance;

        // Nothing is paid while the order is unpaid.
        app(WalletRewardService::class)->creditPoints($order);
        $this->assertEqualsWithDelta($balance, (float) User::find(self::CUSTOMER)->balance, 0.001);

        // Stopping the offer later does not take back what the order earned.
        DB::table('discount_masters')->update(['status' => 0]);
        $order->payment_status = 'paid';
        $order->save();
        app(WalletRewardService::class)->creditPoints($order);
        app(WalletRewardService::class)->creditPoints($order->fresh());
        $this->assertEqualsWithDelta($balance + 10, (float) User::find(self::CUSTOMER)->balance, 0.001);
        $this->assertSame(1, Wallet::where(['reference_type' => 'order', 'reference_id' => $order->id, 'transaction_type' => 'discount_points'])->count());
        $this->assertStringContainsString('10.00', html_entity_decode(strip_tags(
            substr($html = view('backend.invoices.invoice2', ['order' => $order->fresh(), 'font_family' => "'Roboto'", 'direction' => 'ltr', 'text_align' => 'left', 'not_text_align' => 'right'])->render(), strpos($html, 'Total Points Earn'), 60)
        )));
    }

    public function test_codes_from_the_old_coupons_page_are_refused_everywhere(): void
    {
        $coupon = new Coupon();
        $coupon->forceFill([
            'user_id' => User::where('user_type', 'admin')->value('id'), 'type' => 'cart_base', 'code' => 'OLDCODEQA',
            'details' => json_encode(['min_buy' => 1, 'max_discount' => 100000]), 'discount' => 10, 'discount_type' => 'percent',
            'start_date' => strtotime('-1 day'), 'end_date' => strtotime('+30 days'), 'status' => 1,
        ])->save();

        $preview = $this->preview(['coupon_code' => 'OLDCODEQA']);
        $this->assertEqualsWithDelta(0, $preview['coupon_discount'], 0.001);
        $this->assertNotEmpty($preview['coupon_error']);

        $cart = $this->cartLine($this->rate()['sale_price']);
        $this->actingAs(User::find(self::CUSTOMER))->post(route('checkout.apply_coupon_code'), ['code' => 'OLDCODEQA', 'proceed' => 0])
            ->assertOk()->assertJsonPath('response_message.response', 'danger');
        $this->assertEqualsWithDelta(0, (float) $cart->fresh()->discount, 0.001);

        // An old code already sitting on a cart comes off the next time the cart is looked at.
        $cart->update(['discount' => 25, 'coupon_code' => 'OLDCODEQA', 'coupon_applied' => 1]);
        CartPricing::refresh(Cart::where('user_id', self::CUSTOMER)->get());
        $this->assertEqualsWithDelta(0, (float) $cart->fresh()->discount, 0.001);
        $this->assertSame(0, (int) $cart->fresh()->coupon_applied);

        // The Coupons page lists Discount Master coupons only.
        $this->offer('couponwise', ['amounts' => [['from' => 100, 'to' => 100000, 'value_type' => 'flat', 'amount' => 50]]], ['coupon_code' => 'DMCODEQA']);
        $page = $this->get(route('coupons.all'))->assertOk()->getContent();
        $this->assertStringContainsString('DMCODEQA', $page);
        $this->assertStringNotContainsString('OLDCODEQA', $page);
    }

    public function test_a_cart_line_follows_todays_offer_not_the_rate_saved_when_it_was_added(): void
    {
        $plain = $this->rate()['sale_price'];
        $this->actingAs(User::find(self::CUSTOMER));

        // Saved with an offer that has since ended: charged the full rate.
        $cart = $this->cartLine(1.00);
        $this->assertTrue(CartPricing::refresh(Cart::where('user_id', self::CUSTOMER)->get()));
        $this->assertEqualsWithDelta($plain, (float) $cart->fresh()->sale_price, 0.001);

        // A new offer is given without adding the product again.
        $offer = $this->offer('productwise', ['roles' => [['role_key' => '', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 10]]]]],
            ['product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK]);
        $this->assertTrue(CartPricing::refresh(Cart::where('user_id', self::CUSTOMER)->get()));
        $this->assertEqualsWithDelta($plain * 0.9, (float) $cart->fresh()->sale_price, 0.001);
        $this->assertFalse(CartPricing::refresh(Cart::where('user_id', self::CUSTOMER)->get()), 'Nothing changes when the cart is already on today\'s rate.');

        // The order is written at today's rate even if the saved line is stale.
        $cart->update(['sale_price' => 1, 'before_productandbatch_discount' => 1, 'price' => 1]);
        $request = Request::create('/', 'POST', ['payment_option' => 'cash_on_delivery', 'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface', 'transport_surface_mode' => 'road']);
        $order = app(OrderPlacementService::class)->placeFromCarts(User::find(self::CUSTOMER), Cart::where('user_id', self::CUSTOMER)->get(), $request)->orders->first();
        $line = $order->orderDetails->firstWhere('is_scheme', 0);
        $this->assertEqualsWithDelta($plain * 0.9, (float) $line->sale_price, 0.001);
        $this->assertSame((int) $offer->id, (int) $line->discount_master_id);
    }

    public function test_a_database_that_keeps_two_decimals_in_the_cart_does_not_send_checkout_round_in_circles(): void
    {
        // An offer that leaves a rate with a third decimal, so 2-decimal storage has to round it.
        foreach ([7, 3, 13, 11] as $percent) {
            DB::table('discount_masters')->update(['status' => 0]);
            $this->offer('productwise', ['roles' => [['role_key' => '', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => $percent]]]]],
                ['product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK]);
            $rate = $this->rate()['sale_price'];
            if (abs(round($rate, 3) - round($rate, 2)) >= 0.001) {
                break;
            }
        }
        $this->assertGreaterThanOrEqual(0.001, abs(round($rate, 3) - round($rate, 2)), 'No sample rate with a third decimal.');
        $this->actingAs(User::find(self::CUSTOMER));
        $cart = $this->cartLine(round($rate, 2));

        // Stand in for a server whose cart columns are still 2-decimal (cart_three_decimals.sql not run).
        Cart::saving(function (Cart $line) {
            foreach (['price', 'before_productandbatch_discount', 'sale_price', 'tax'] as $column) {
                $line->{$column} = round((float) $line->{$column}, 2);
            }
        });
        try {
            $carts = fn () => Cart::where('user_id', self::CUSTOMER)->get();
            CartPricing::refresh($carts(), false, false); // settles the line on the rounded figures
            $this->assertFalse(CartPricing::refresh($carts(), false, false), 'The stored rate did not move, so nothing changed.');
            $this->assertFalse(CartPricing::refresh($carts(), false, false));
            $this->assertEqualsWithDelta(round($rate, 2), (float) $cart->fresh()->sale_price, 0.0001);

            // A real change is still noticed on such a database.
            DB::table('discount_masters')->update(['status' => 0]);
            MasterPricing::bumpVersion();
            $this->assertTrue(CartPricing::refresh($carts(), false, false));
            $this->assertFalse(CartPricing::refresh($carts(), false, false));
        } finally {
            Cart::getEventDispatcher()->forget('eloquent.saving: ' . Cart::class);
        }
    }

    public function test_cards_and_sorting_show_the_offer_and_no_crossed_out_price_without_one(): void
    {
        $this->actingAs(User::find(self::CUSTOMER));
        $product = Product::with('taxes')->find(self::PRODUCT);
        $stock = ProductStock::with('batches')->find(self::STOCK);

        $pair = listing_price_pair($product, $stock);
        $this->assertEqualsWithDelta($pair['before'], $pair['sale'], 0.0001, 'No offer: the before and after price are the same.');
        $this->assertEqualsWithDelta(home_base_price($product, false), home_discounted_base_price($product, false), 0.0001);
        $this->assertSame(0.0, (float) discount_in_percentage($product));
        $this->assertArrayNotHasKey(self::PRODUCT, MasterPricing::percentByProduct());

        $this->offer('productwise', ['roles' => [['role_key' => 'ptr', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 10]]]]],
            ['product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK]);
        $offered = listing_price_pair($product, $stock);
        $this->assertEqualsWithDelta($pair['before'], $offered['before'], 0.0001);
        $this->assertEqualsWithDelta($pair['sale'] * 0.9, $offered['sale'], 0.002);
        $this->assertEqualsWithDelta(10, MasterPricing::percentByProduct()[self::PRODUCT] ?? 0, 0.001);

        // Search suggestions load a few columns only; they must price like the card, not from the product row.
        $partial = Product::query()->select(['id', 'name', 'slug', 'unit_price', 'role_price', 'mrp_price', 'variant_product', 'auction_product', 'wholesale_product', 'digital', 'min_qty', 'category_id', 'group_id', 'user_id'])->find(self::PRODUCT);
        $this->assertEqualsWithDelta(home_discounted_base_price($product, false), home_discounted_base_price($partial, false), 0.0001);
    }

    public function test_the_mobile_app_prices_the_signed_in_customer_like_the_website(): void
    {
        $this->offer('productwise', ['roles' => [['role_key' => 'ptr', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 10]]]]],
            ['product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK]);
        $this->offer('couponwise', ['amounts' => [['from' => 1, 'to' => 1000000, 'value_type' => 'flat', 'amount' => 20]]], ['coupon_code' => 'APPCODEQA']);
        $this->offer('amount_wise', ['amounts' => [['from' => 1, 'to' => 1000000, 'value_type' => 'percent', 'percent' => 5]]]);
        $customer = User::find(self::CUSTOMER);
        $rate = $this->rate();
        $product = Product::with('taxes')->find(self::PRODUCT);
        // A real bearer token, as the app sends it: actingAs() would hide a missing sign-in.
        $tokenId = DB::table('personal_access_tokens')->insertGetId([
            'tokenable_type' => User::class, 'tokenable_id' => self::CUSTOMER, 'name' => 'qa',
            'token' => hash('sha256', $plain = str_repeat('q', 40)), 'abilities' => '["*"]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $headers = ['System-Key' => (string) config('app.system_key'), 'Authorization' => 'Bearer ' . $tokenId . '|' . $plain];

        $price = $this->withHeaders($headers)->postJson('/api/v2/products/variant/price', ['slug' => $product->slug, 'variants' => '100ml', 'quantity' => 6])
            ->assertOk()->assertJsonPath('result', true)->json('data');
        $this->assertSame(single_price(listing_price_with_tax($product, $rate['sale_price'])), $price['unit_price']);
        $this->assertTrue($price['has_discount']);
        $this->assertEqualsWithDelta(10, $price['discount_percent'], 0.01);
        $this->assertSame(self::BATCH, (int) $price['selected_batch_id']);

        // Added without a lot: it sits on the lot and the customer's own rate, not the guest rate.
        \Illuminate\Support\Facades\Cache::forever('app-activation', 'yes'); // skip the app licence call to an outside site
        $added = $this->withHeaders($headers)->postJson('/api/v2/carts/add', ['id' => self::PRODUCT, 'variant' => '100ml', 'user_id' => self::CUSTOMER, 'quantity' => 6, 'cost_matrix' => 'qa'])->assertOk();
        $this->assertTrue($added->json('result'), (string) $added->getContent());
        $cart = Cart::where('user_id', self::CUSTOMER)->where('is_scheme', 0)->firstOrFail();
        $this->assertSame(self::BATCH, (int) $cart->batch_id);
        $this->assertEqualsWithDelta($rate['sale_price'], (float) $cart->sale_price, 0.001);

        // Old codes are refused, Discount Master codes work, and the total takes the Amountwise offer off.
        $this->withHeaders($headers)->postJson('/api/v2/coupon-apply', ['user_id' => self::CUSTOMER, 'coupon_code' => 'NO-SUCH-CODE'])->assertJsonPath('result', false);
        $this->withHeaders($headers)->postJson('/api/v2/coupon-apply', ['user_id' => self::CUSTOMER, 'coupon_code' => 'APPCODEQA'])->assertJsonPath('result', true);
        $this->assertEqualsWithDelta(20, (float) $cart->fresh()->discount, 0.001);

        $summary = $this->withHeaders($headers)->postJson('/api/v2/cart-summary', ['user_id' => self::CUSTOMER])->assertOk()->json();
        $goods = round($rate['sale_price'], 3) * 6;
        $tax = (float) $cart->fresh()->tax * 6;
        $this->assertEqualsWithDelta(convert_price($goods + $tax - 20 - $goods * 0.05), (float) $summary['grand_total_value'], 0.01);
        $this->assertSame('APPCODEQA', $summary['coupon_code']);

        $codes = collect($this->withHeaders($headers)->getJson('/api/v2/coupon-list')->assertOk()->json('data'))->pluck('code');
        $this->assertTrue($codes->contains('APPCODEQA'));

        // The order the app places carries the same offers as a website order.
        $this->offer('pointwise', ['amounts' => [['from' => 1, 'to' => 1000000, 'value_type' => 'flat', 'amount' => 7]]]);
        Cart::where('user_id', self::CUSTOMER)->update(['address_id' => DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id'), 'shipping_type' => 'home_delivery']);
        $last = (int) Order::max('id');
        $placed = $this->withHeaders($headers)->postJson('/api/v2/order/store', ['payment_type' => 'cash_on_delivery'])->assertOk();
        $this->assertTrue($placed->json('result'), (string) $placed->getContent());
        $order = Order::where('id', '>', $last)->where('user_id', self::CUSTOMER)->firstOrFail();
        $this->assertEqualsWithDelta($goods * 0.05, (float) $order->amountwise_discount, 0.01);
        $this->assertEqualsWithDelta(20, (float) $order->coupon_discount, 0.001);
        $this->assertSame('APPCODEQA', $order->coupon_code);
        $this->assertEqualsWithDelta(7, (float) $order->points_earned, 0.001);
        $this->assertEqualsWithDelta($goods + $tax - 20 - $goods * 0.05, (float) $order->grand_total, 0.01);
        $this->assertSame('productwise', $order->orderDetails->firstWhere('is_scheme', 0)->discount_master_type);
    }
}
