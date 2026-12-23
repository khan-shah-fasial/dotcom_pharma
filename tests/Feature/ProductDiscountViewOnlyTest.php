<?php

namespace Tests\Feature;

use App\Models\DiscountMaster;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use App\Services\MasterPricing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Discounts on the product page are view only: Discount Master sets them. The older ones saved on
 * the product and lot must survive a save. Runs on the local DB inside a transaction.
 */
class ProductDiscountViewOnlyTest extends TestCase
{
    use DatabaseTransactions;

    private const REMOVED = ['name="flash_discount', 'name="discount', 'name="date_range"', '[discount', 'toggleBatchDiscountFields', 'batchDiscount'];

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
        $this->resetOffers();
    }

    protected function tearDown(): void
    {
        $this->resetOffers();
        parent::tearDown();
    }

    private function resetOffers(): void
    {
        $rows = new \ReflectionProperty(MasterPricing::class, 'discountRows');
        $rows->setAccessible(true);
        $rows->setValue(null, null);
    }

    private function batchOnSale(): ProductBatch
    {
        return ProductBatch::where('qty', '>', 0)->whereNotNull('batch')
            ->whereHas('stock.product', fn ($q) => $q->where('digital', 0)->where('auction_product', 0)->where('variant_product', 1))
            ->orderBy('id')->firstOrFail();
    }

    /** What the browser would post from this form: name => value pairs, in page order. */
    private function fields(string $html, string $scope): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($dom);
        $pairs = [];
        foreach ($xpath->query($scope . '//*[self::input or self::select or self::textarea][@name][not(@disabled)]') as $node) {
            $name = $node->getAttribute('name');
            $type = strtolower($node->getAttribute('type'));
            if (in_array($type, ['checkbox', 'radio'], true) && !$node->hasAttribute('checked')) {
                continue;
            }
            if ($node->nodeName === 'select') {
                $options = $xpath->query('.//option[@selected]', $node);
                if ($options->length === 0 && !$node->hasAttribute('multiple')) {
                    $options = $xpath->query('(.//option)[1]', $node);
                }
                foreach ($options as $option) {
                    $pairs[] = [$name, $option->getAttribute('value')];
                }
                continue;
            }
            $pairs[] = [$name, $node->nodeName === 'textarea' ? $node->textContent : ($node->hasAttribute('value') ? $node->getAttribute('value') : (in_array($type, ['checkbox', 'radio'], true) ? 'on' : ''))];
        }
        parse_str(implode('&', array_map(fn ($p) => rawurlencode($p[0]) . '=' . rawurlencode($p[1]), $pairs)), $data);

        return $data;
    }

    public function test_add_screen_has_no_discount_inputs(): void
    {
        $html = $this->get(route('products.create'))->assertOk()->assertSee('discount-view-only', false)->getContent();
        foreach (self::REMOVED as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
    }

    public function test_edit_screen_lists_discount_master_offers_and_saving_keeps_old_discounts(): void
    {
        $batch = $this->batchOnSale();
        $product = Product::findOrFail($batch->product_id);
        DB::table('products')->where('id', $product->id)->update([
            'discount' => 7.5, 'discount_type' => 'percent', 'discount_start_date' => 1700000000, 'discount_end_date' => 4000000000,
        ]);
        DB::table('product_batches')->where('id', $batch->id)->update([
            'discount' => 4, 'discount_type' => 'percent', 'discount_active' => 1, 'discount_start_date' => 1700000001, 'discount_end_date' => 4000000001,
        ]);
        $offer = new DiscountMaster();
        $offer->forceFill([
            'discount_code' => 'QA-VIEW-1', 'discount_type' => 'productwise', 'applied_on' => 'product', 'status' => 1,
            'product_id' => $product->id, 'product_stock_id' => $batch->product_stock_id,
            'role_key' => 'pts', 'qty_slab_from' => 12, 'value_type' => 'percent', 'value_percent' => 6,
        ])->save();
        $this->resetOffers();
        $productColumns = ['discount', 'discount_type', 'discount_start_date', 'discount_end_date'];
        $batchColumns = [...$productColumns, 'discount_active'];
        $productBefore = DB::table('products')->where('id', $product->id)->first($productColumns);
        $batchBefore = DB::table('product_batches')->where('id', $batch->id)->first($batchColumns);

        $page = $this->get(route('products.admin.edit', ['id' => $product->id, 'lang' => env('DEFAULT_LANGUAGE', 'en')]))->assertOk();
        $page->assertSeeInOrder(['id="discount-view-only"', 'QA-VIEW-1', '12+', '6%', '7.5%', 'not used'], false);
        $form = $this->fields($page->getContent(), "//form[@id='choice_form']");
        // The tag editor and the category tree fill these in by script in the browser.
        $form['tags'] = [json_encode(array_map(fn ($tag) => ['value' => $tag], array_filter(explode(',', (string) $product->tags))))];
        $form['category_ids'] = $product->categories->pluck('id')->push($product->category_id)->unique()->values()->all();
        $form['category_id'] = $product->category_id;
        $table = $this->post(route('products.sku_combination_edit'), $form + ['id' => $product->id])->assertOk()->getContent();
        foreach (self::REMOVED as $gone) {
            $this->assertStringNotContainsString($gone, $page->getContent() . $table);
        }
        $rows = $this->fields($table, '/');
        $this->assertStringContainsString('"id":"' . $batch->id . '"', json_encode($rows['batches'] ?? []));

        $qtyKey = null;
        foreach ($rows['batches'] as $variant => $lots) {
            foreach ($lots as $index => $lot) {
                if ((int) ($lot['id'] ?? 0) === (int) $batch->id) {
                    $rows['batches'][$variant][$index]['qty'] = $batch->qty + 1;
                    $qtyKey = $variant;
                }
            }
        }
        $this->assertNotNull($qtyKey);
        $this->post(route('products.update', $product->id), array_replace($form, $rows))->assertSessionHasNoErrors();

        $this->assertSame($batch->qty + 1, (int) DB::table('product_batches')->where('id', $batch->id)->value('qty'), 'The form was really saved.');
        $this->assertEquals($productBefore, DB::table('products')->where('id', $product->id)->first($productColumns));
        $this->assertEquals($batchBefore, DB::table('product_batches')->where('id', $batch->id)->first($batchColumns));
    }
}
