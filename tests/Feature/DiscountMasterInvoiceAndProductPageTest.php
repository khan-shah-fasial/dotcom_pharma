<?php

namespace Tests\Feature;

use App\Models\DiscountMaster;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\User;
use App\Services\MasterPricing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A Discount Master offer reaches the product page, the Add Order preview, the saved order and the
 * printed invoice with the same amounts and the right label. Local DB, rolled back.
 */
class DiscountMasterInvoiceAndProductPageTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as private beginRealTransaction;
    }

    const PRODUCT = 253;   // SULPHADOT
    const STOCK = 2207;    // 100ml
    const BATCH = 120;
    const CUSTOMER = 956;  // PTR, Maharashtra

    /** Without the new columns yet, work on a temporary copy of the table (gone with the connection). */
    public function beginDatabaseTransaction()
    {
        $this->setStatic(OrderDetail::class, 'storesDiscountMaster', null);
        if (!Schema::hasColumn('order_details', 'discount_master_type')) {
            $create = ((array) DB::selectOne('SHOW CREATE TABLE order_details'))['Create Table'];
            $create = preg_replace('/,\s*CONSTRAINT [^\n]*FOREIGN KEY[^\n]*?(?=,?\n)/', '', $create);
            DB::statement(preg_replace('/^CREATE TABLE `order_details` \(/',
                'CREATE TEMPORARY TABLE `order_details` (`discount_master_id` BIGINT UNSIGNED NULL, `discount_master_type` VARCHAR(20) NULL,', $create));
            $this->setStatic(OrderDetail::class, 'storesDiscountMaster', true);
        }
        $this->beginRealTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        Mail::fake();
        Notification::fake();
        DB::table('sms_templates')->update(['status' => 0]);
        if (!User::find(self::CUSTOMER) || !DB::table('product_batches')->where('id', self::BATCH)->where('qty', '>', 50)->exists()) {
            $this->markTestSkipped('Sample customer or lot not in this database.');
        }
        DB::table('discount_masters')->update(['status' => 0]);
        $this->setStatic(MasterPricing::class, 'discountRows', null);
    }

    protected function tearDown(): void
    {
        $this->setStatic(MasterPricing::class, 'discountRows', null);
        $this->setStatic(OrderDetail::class, 'storesDiscountMaster', null);
        parent::tearDown();
    }

    private function setStatic(string $class, string $name, $value): void
    {
        $prop = new \ReflectionProperty($class, $name);
        $prop->setAccessible(true);
        $prop->setValue(null, $value);
    }

    private function offer(string $type, float $percent, int $fromQty): DiscountMaster
    {
        $row = new DiscountMaster();
        $row->forceFill([
            'discount_code' => 'QA-INV-1', 'discount_type' => $type, 'applied_on' => 'product', 'status' => 1,
            'product_id' => self::PRODUCT, 'product_stock_id' => self::STOCK,
            'batch_id' => $type === 'batchwise' ? self::BATCH : null,
            'role_key' => 'ptr', 'qty_slab_from' => $fromQty, 'value_type' => 'percent', 'value_percent' => $percent,
        ])->save();
        $this->setStatic(MasterPricing::class, 'discountRows', null);

        return $row;
    }

    private function placeOrder(int $qty, array $item = []): OrderDetail
    {
        $addressId = DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id');
        $last = (int) Order::max('id');
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->post(route('orders.store'), [
            'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface',
            'transport_surface_mode' => 'road', 'transport_delivery_type' => 'door_delivery',
            'backend_add_order' => 1, 'customer_id' => self::CUSTOMER, 'company_id' => 1, 'document_type' => 'sales_invoice',
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_code_letter' => 'S',
            'order_date' => now()->format('Y-m-d'), 'order_time' => now()->format('H:i'),
            'billing_address_id' => $addressId, 'shipping_address_id' => $addressId, 'send_order_notification' => 0,
            'items' => [$item + ['product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH, 'variation' => '100ml', 'quantity' => $qty]],
        ]);
        $order = Order::where('id', '>', $last)->where('user_id', self::CUSTOMER)->first();
        $this->assertNotNull($order, json_encode(session('flash_notification')) . json_encode(session('errors')?->all()));

        return OrderDetail::where('order_id', $order->id)->where('is_scheme', 0)->firstOrFail();
    }

    /** The money printed next to a label on the invoice. */
    private function printed(OrderDetail $line, string $label): float
    {
        $text = html_entity_decode(strip_tags(view('backend.invoices.invoice2', [
            'order' => Order::findOrFail($line->order_id), 'font_family' => "'Roboto'", 'direction' => 'ltr',
            'text_align' => 'left', 'not_text_align' => 'right',
        ])->render()));
        $this->assertSame(1, preg_match('/' . preg_quote($label, '/') . '[^0-9]*([\d,]+\.\d+)/u', $text, $m), $label);

        return (float) str_replace(',', '', $m[1]);
    }

    /** @return array<string, array{string, string, string}> */
    public static function types(): array
    {
        return [
            'productwise' => ['productwise', 'Less: Productwise Discount', 'Less: Batchwise Discount'],
            'batchwise' => ['batchwise', 'Less: Batchwise Discount', 'Less: Productwise Discount'],
        ];
    }

    /** @dataProvider types */
    public function test_invoice_prints_the_offer_that_was_charged(string $type, string $label, string $other): void
    {
        $offer = $this->offer($type, 10, 6);
        $line = $this->placeOrder(6);
        $rate = (float) $line->before_productandbatch_discount;

        $this->assertGreaterThan(0, $rate);
        $this->assertEqualsWithDelta($rate * 0.9, (float) $line->sale_price, 0.001);
        $this->assertSame([(int) $offer->id, $type], [(int) $line->discount_master_id, $line->discount_master_type]);
        $charged = ($rate - (float) $line->sale_price) * 6;
        $this->assertEqualsWithDelta($charged, $this->printed($line, $label), 0.01);
        $this->assertEqualsWithDelta(0, $this->printed($line, $other), 0.001);

        // The offer is removed later: the invoice stays the same.
        $offer->delete();
        $this->setStatic(MasterPricing::class, 'discountRows', null);
        $this->assertEqualsWithDelta($charged, $this->printed($line, $label), 0.01);
        $this->assertEqualsWithDelta(0, $this->printed($line, $other), 0.001);
    }

    /**
     * The Add Order screen: the price box for one product, and the totals table.
     *
     * @dataProvider types
     */
    public function test_add_order_preview_shows_the_offer(string $type): void
    {
        $this->offer($type, 10, 6);
        $item = ['product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH, 'variation' => '100ml', 'quantity' => 6];
        $base = ['customer_id' => self::CUSTOMER, 'company_id' => 1, 'document_type' => 'sales_invoice'];
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
        $service = app(\App\Services\OrderPlacementService::class);

        $quote = $service->quoteBackendLine(\Illuminate\Http\Request::create('/', 'POST', $base + $item));
        $rate = (float) $quote['before_productandbatch_discount'];
        $this->assertGreaterThan(0, $rate);
        $this->assertEqualsWithDelta($rate * 0.9, (float) $quote['sale_price'], 0.001);

        $summary = $service->summarizeBackendRequest(\Illuminate\Http\Request::create('/', 'POST', $base + ['items' => [$item]]));
        $off = round($rate * 0.1 * 6, 2);
        $this->assertEqualsWithDelta($type === 'productwise' ? $off : 0, (float) $summary['productwise_discount'], 0.02);
        $this->assertEqualsWithDelta($type === 'batchwise' ? $off : 0, (float) $summary['batchwise_discount'], 0.02);
    }

    public function test_quantity_below_the_offer_gets_no_discount(): void
    {
        $this->offer('batchwise', 10, 12);
        $line = $this->placeOrder(6);

        $this->assertEqualsWithDelta((float) $line->before_productandbatch_discount, (float) $line->sale_price, 0.0001);
        $this->assertNull($line->discount_master_id);
        $this->assertEqualsWithDelta(0, $this->printed($line, 'Less: Batchwise Discount'), 0.001);
        $this->assertEqualsWithDelta(0, $this->printed($line, 'Less: Productwise Discount'), 0.001);
    }

    public function test_typed_rate_gets_the_offer_on_the_invoice(): void
    {
        $this->offer('batchwise', 10, 6);
        $line = $this->placeOrder(6, ['base_sale_price' => 200]);

        $this->assertEqualsWithDelta(180, (float) $line->sale_price, 0.001);
        $this->assertSame('batchwise', $line->discount_master_type);
        $this->assertEqualsWithDelta(120, $this->printed($line, 'Less: Batchwise Discount'), 0.01);
    }

    /** @dataProvider types */
    public function test_product_page_shows_the_offer_from_its_quantity(string $type): void
    {
        $this->offer($type, 10, 12);
        $this->actingAs(User::findOrFail(self::CUSTOMER));
        $quote = fn (int $qty) => $this->post(route('products.variant_price'), [
            'id' => self::PRODUCT, 'quantity' => $qty, 'batch_id' => self::BATCH, 'attribute_id_10' => '100ml',
        ])->assertOk()->json();

        $below = $quote(6);
        $this->assertEquals([0, 0], [$below['product_discount_percent'], $below['batch_discount_percent']]);
        $this->assertEqualsWithDelta($below['resolved_base_price'], $below['resolved_sale_price'], 0.0001);

        $with = $quote(12);
        $this->assertEquals($type === 'batchwise' ? [0, 10] : [10, 0], [$with['product_discount_percent'], $with['batch_discount_percent']]);
        $this->assertEqualsWithDelta($below['resolved_base_price'], $with['resolved_base_price'], 0.0001);
        $this->assertEqualsWithDelta($with['resolved_base_price'] * 0.9, $with['resolved_sale_price'], 0.001);

        $this->get(route('product', DB::table('products')->where('id', self::PRODUCT)->value('slug')))->assertOk()
            ->assertSee('combined-discount-badge', false)->assertSee("$('#combined-discount-badge').toggleClass", false);
    }
}
