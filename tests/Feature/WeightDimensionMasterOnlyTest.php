<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\ProductStockService;
use App\Support\ShipmentPackage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Weight, size, pack and minimum order quantity come from the Weight And Dimension Master only.
 * The product form shows them as text, has no box for them and never saves them; nothing is borrowed from the product;
 * an order keeps the net weight and volume it was placed with. Runs on the local DB in a transaction.
 */
class WeightDimensionMasterOnlyTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;
    const STOCK = 2207;      // 100ml
    const BATCH = 120;
    const CUSTOMER = 956;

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
    }

    /** Put known values in the master for the sample size. */
    private function master(array $values): void
    {
        DB::table('product_stocks')->where('id', self::STOCK)->update($values);
    }

    /** What the browser would post from this form: name => value pairs, in page order. */
    private function fields(string $html, string $scope): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($dom);
        $pairs = [];
        foreach ($xpath->query($scope . '//*[self::input or self::select or self::textarea][@name]') as $field) {
            if ($field->hasAttribute('disabled')) {
                continue;
            }
            $type = strtolower($field->getAttribute('type'));
            if (in_array($type, ['checkbox', 'radio'], true) && !$field->hasAttribute('checked')) {
                continue;
            }
            if ($type === 'file') {
                continue;
            }
            if ($field->nodeName === 'select') {
                foreach ($xpath->query('.//option[@selected]', $field) as $option) {
                    $pairs[] = urlencode($field->getAttribute('name')) . '=' . urlencode($option->getAttribute('value'));
                }
                continue;
            }
            $value = $field->nodeName === 'textarea' ? $field->textContent : $field->getAttribute('value');
            $pairs[] = urlencode($field->getAttribute('name')) . '=' . urlencode($value);
        }
        parse_str(implode('&', $pairs), $form);

        return $form;
    }

    public function test_product_edit_shows_the_master_values_view_only_and_saving_never_changes_them(): void
    {
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
        $saved = [
            'weight' => 123.456, 'length' => 11.5, 'width' => 7.25, 'height' => 4.5, 'min_qty' => 7, 'count' => '9',
            'qty_per_piece' => 1, 'qty_per_buffer_box' => 10, 'total_qty_per_case' => 90, 'weight_buffer_box' => 1300.5, 'weight_case' => 11900.25,
            'buffer_length' => 21, 'buffer_width' => 22, 'buffer_height' => 23, 'case_length' => 41, 'case_width' => 42, 'case_height' => 43,
        ];
        $this->master($saved);
        $product = Product::findOrFail(self::PRODUCT);
        $stock = ProductStock::findOrFail(self::STOCK);
        $key = str_replace('.', '_', $stock->variant);

        $page = $this->get(route('products.admin.edit', ['id' => $product->id, 'lang' => env('DEFAULT_LANGUAGE', 'en')]))->assertOk();
        $form = $this->fields($page->getContent(), "//form[@id='choice_form']");
        $form['tags'] = [json_encode(array_map(fn ($tag) => ['value' => $tag], array_filter(explode(',', (string) $product->tags))))];
        $form['category_ids'] = $product->categories->pluck('id')->push($product->category_id)->unique()->values()->all();
        $form['category_id'] = $product->category_id;
        $table = $this->post(route('products.sku_combination_edit'), $form + ['id' => $product->id])->assertOk()->getContent();

        // Shown as text only: no box for any of them, and nothing the browser could post.
        $this->assertStringContainsString('dimension-master-note', $table);
        $this->assertStringNotContainsString('data-dimension-master', $table, 'A weight or size box is still on the product form.');
        $this->assertStringContainsString('123.456', $table);
        $this->assertMatchesRegularExpression('/41(\.0+)? × 42(\.0+)? × 43(\.0+)?/u', $table);
        foreach (ProductStockService::DIMENSION_MASTER_FIELDS as $field) {
            $this->assertStringNotContainsString('name="' . $field . '_', $table, $field . ' is still an input on the product form.');
        }

        // Even a hand-made post with these fields changes nothing.
        $forged = [];
        foreach (ProductStockService::DIMENSION_MASTER_FIELDS as $field) {
            $forged[$field . '_' . $key] = 999;
            $forged[$field] = 999;
        }
        $this->post(route('products.update', $product->id), array_replace($form, $this->fields($table, '/'), $forged))->assertSessionHasNoErrors();

        $after = (array) DB::table('product_stocks')->where('id', self::STOCK)->first(array_keys($saved));
        foreach ($saved as $field => $value) {
            $this->assertEquals($value, $after[$field], $field . ' was changed by the product form.');
        }
    }

    public function test_the_product_page_shows_the_size_weight_and_borrows_nothing_from_the_product(): void
    {
        $this->actingAs(User::findOrFail(self::CUSTOMER));
        DB::table('products')->where('id', self::PRODUCT)->update(['product_weight_vol' => '999g', 'weight' => 99]);
        $quote = fn () => $this->post(route('products.variant_price'), [
            'id' => self::PRODUCT, 'quantity' => 6, 'batch_id' => self::BATCH, 'attribute_id_10' => '100ml',
        ])->assertOk()->json();

        $this->master(['weight' => null]);
        $this->assertNull($quote()['weight_volume'], 'A size with no weight must not show the product\'s weight text.');

        $this->master(['weight' => 250]);
        $this->assertSame('250 g', $quote()['weight_volume']);
    }

    public function test_shipping_weight_and_totals_read_the_master_and_ignore_placeholders(): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update(['weight' => 99]); // the old weight box, in kg
        $product = fn () => Product::findOrFail(self::PRODUCT);

        $this->master(['weight' => 500, 'length' => 10, 'width' => 5, 'height' => 4]);
        DB::table('product_stock_dimensions')->where('product_stock_id', self::STOCK)->delete();
        $this->assertEqualsWithDelta(3.0, ShipmentPackage::lineWeightKg($product(), '100ml', 6), 0.0001, '6 pieces of 500 g, not 6 x 99 kg.');

        // Gross weight in the master is what a parcel weighs.
        DB::table('product_stock_dimensions')->insert(['product_stock_id' => self::STOCK, 'piece_gross' => 600, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertEqualsWithDelta(3.6, ShipmentPackage::lineWeightKg($product(), '100ml', 6), 0.0001);

        $stock = ShipmentPackage::stockFor($product(), '100ml');
        $this->assertSame(self::STOCK, (int) $stock->id);
        $this->assertNull(ShipmentPackage::stockFor($product(), 'no-such-size'), 'Another size is never used in its place.');
        $totals = ShipmentPackage::netTotals([[$stock, 6]]);
        $this->assertEqualsWithDelta(3.0, $totals['net_weight_kg'], 0.0001);
        $this->assertEqualsWithDelta(0.0012, $totals['volume_cbm'], 0.000001);

        // A placeholder weight (under 2 g) and the 1 x 1 x 1 placeholder size count as not entered.
        $this->master(['weight' => 0.04, 'length' => 1, 'width' => 1, 'height' => 1]);
        $this->assertSame(['net_weight_kg' => null, 'volume_cbm' => null], ShipmentPackage::netTotals([[ShipmentPackage::stockFor($product(), '100ml'), 6]]));
    }

    private function place(array $extra = []): Order
    {
        $address = DB::table('addresses')->where('user_id', self::CUSTOMER)->orderByDesc('set_default')->value('id');
        $last = (int) Order::max('id');
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail())->post(route('orders.store'), $extra + [
            'shipping_method' => 'local', 'local_delivery_partner_id' => 1, 'fod_mode' => 'surface',
            'transport_surface_mode' => 'road', 'transport_delivery_type' => 'door_delivery',
            'backend_add_order' => 1, 'customer_id' => self::CUSTOMER, 'company_id' => 1, 'document_type' => 'sales_invoice',
            'payment_type' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_code_letter' => 'S',
            'order_date' => now()->format('Y-m-d'), 'order_time' => now()->format('H:i'),
            'billing_address_id' => $address, 'shipping_address_id' => $address, 'send_order_notification' => 0,
            'items' => [['product_id' => self::PRODUCT, 'stock_id' => self::STOCK, 'batch_id' => self::BATCH, 'variation' => '100ml', 'quantity' => 6]],
        ]);
        $order = Order::where('id', '>', $last)->where('user_id', self::CUSTOMER)->first();
        $this->assertNotNull($order, json_encode(session('flash_notification')));

        return $order;
    }

    private function invoiceLine(Order $order, string $label): string
    {
        $html = view('backend.invoices.invoice2', ['order' => $order->fresh(), 'font_family' => "'Roboto'", 'direction' => 'ltr', 'text_align' => 'left', 'not_text_align' => 'right'])->render();
        $text = html_entity_decode(strip_tags(substr($html, strpos($html, $label), 120)));

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    public function test_an_order_keeps_the_net_weight_and_volume_it_was_placed_with(): void
    {
        $this->master(['weight' => 250, 'length' => 10, 'width' => 5, 'height' => 4]);
        $order = $this->place();
        $this->assertEqualsWithDelta(1.5, (float) $order->net_weight_kg, 0.0001);
        $this->assertEqualsWithDelta(0.0012, (float) $order->total_volume_cbm, 0.000001);
        $this->assertStringContainsString('Net Weight: 1.5 KG', $this->invoiceLine($order, 'Net Weight'));

        // The master is edited afterwards: the issued invoice does not move.
        $this->master(['weight' => 900, 'length' => 50, 'width' => 50, 'height' => 50]);
        $this->assertStringContainsString('Net Weight: 1.5 KG', $this->invoiceLine($order, 'Net Weight'));
        $this->assertStringContainsString('0.0012 CBM', $this->invoiceLine($order, 'Total Volume'));

        // What staff type on Add Order is the real parcel and is kept as typed.
        $typed = $this->place(['net_weight_kg' => 9.5]);
        $this->assertEqualsWithDelta(9.5, (float) $typed->net_weight_kg, 0.0001);

        // A size with nothing in the master saves nothing rather than a borrowed figure.
        DB::table('products')->where('id', self::PRODUCT)->update(['weight' => 99]);
        $this->master(['weight' => null, 'length' => null, 'width' => null, 'height' => null]);
        $blank = $this->place();
        $this->assertNull($blank->net_weight_kg);
        $this->assertNull($blank->total_volume_cbm);
        $this->assertStringContainsString('Net Weight: —', $this->invoiceLine($blank, 'Net Weight'));
    }
}
