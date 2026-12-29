<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use App\Services\ProductStockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The product form no longer asks for batches, Scheme Free Qty, weights or sizes: Batch / Lot Master
 * and the Weight And Dimension Master have them. A product saves without them, and saving a product
 * keeps every lot it already has. Runs on the local DB inside a transaction.
 */
class ProductFormBatchMasterOnlyTest extends TestCase
{
    use DatabaseTransactions;

    /** Nothing in the size grid may carry these any more. */
    private const REMOVED = [
        'name="batches[', 'name="scheme_', 'addBatchRow', 'removeBatchRow', 'batch-non-batch',
        'batch-code-input', 'data-dimension-master', 'Scheme Free Qty', 'Add Batch',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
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

    /** The edit page of a product, as the browser would post it back, with its size grid. */
    private function editForm(Product $product): array
    {
        $page = $this->get(route('products.admin.edit', ['id' => $product->id, 'lang' => env('DEFAULT_LANGUAGE', 'en')]))->assertOk();
        $form = $this->fields($page->getContent(), "//form[@id='choice_form']");
        // The tag editor and the category tree fill these in by script in the browser.
        $form['tags'] = [json_encode(array_map(fn ($tag) => ['value' => $tag], array_filter(explode(',', (string) $product->tags))))];
        $form['category_ids'] = $product->categories->pluck('id')->push($product->category_id)->unique()->values()->all();
        $form['category_id'] = $product->category_id;
        $table = $this->post(route('products.sku_combination_edit'), $form + ['id' => $product->id])->assertOk()->getContent();

        return [$form, $table];
    }

    public function test_add_screen_size_grid_has_no_batch_weight_or_scheme_boxes(): void
    {
        $table = $this->post(route('products.sku_combination'), [
            'name' => 'QA Batch Master Only',
            'unit_price' => 0,
            'choice_no' => [1],
            'choice_options_1' => ['QA 10 ml', 'QA 20 ml'],
        ])->assertOk()->getContent();

        $this->assertStringContainsString('QA10ml', $table);
        $this->assertStringContainsString('batch-master-note', $table);
        $this->assertStringContainsString('dimension-master-note', $table);
        foreach (self::REMOVED as $gone) {
            $this->assertStringNotContainsString($gone, $table, $gone . ' is still on the add product form.');
        }
        foreach (ProductStockService::DIMENSION_MASTER_FIELDS as $field) {
            $this->assertStringNotContainsString('name="' . $field . '_', $table, $field . ' is still an input on the add product form.');
        }
        // What is left to fill for a size: its SKU, its photo and the hide switch.
        $this->assertSame(
            ['img_QA10ml', 'img_QA20ml', 'price_QA10ml', 'price_QA20ml', 'sku_QA10ml', 'sku_QA20ml'],
            collect(array_keys($this->fields($table, '/')))->sort()->values()->all()
        );
    }

    public function test_a_product_saves_without_batches_weights_or_scheme(): void
    {
        $source = Product::findOrFail($this->batchOnSale()->product_id);
        [$form] = $this->editForm($source);
        $attribute = (int) DB::table('attributes')->orderBy('id')->value('id');
        foreach (array_keys($form) as $key) {
            if (preg_match('/^(choice_options_|sku_|img_|price_|is_hidden_)/', $key)) {
                unset($form[$key]);
            }
        }
        // No tree in the post: the older choice lists still save (seller screens use them).
        unset($form['_method'], $form['id'], $form['lang'], $form['slug'], $form['variation_tree']);
        $name = 'QA Batch Master Only ' . uniqid();
        $post = array_replace($form, [
            'name' => $name,
            'unit_price' => 0,
            'choice_no' => [$attribute],
            'choice' => ['QA'],
            'choice_attributes' => [$attribute],
            'choice_options_' . $attribute => ['QA 10 ml', 'QA 20 ml'],
            'sku_QA10ml' => 'QA-BMO-10',
            'sku_QA20ml' => 'QA-BMO-20',
            'button' => 'publish',
        ]);

        $this->post(route('products.store'), $post)->assertSessionHasNoErrors()->assertRedirect(route('products.admin'));

        $product = Product::where('name', $name)->firstOrFail();
        $stocks = DB::table('product_stocks')->where('product_id', $product->id)->orderBy('sku')->get();
        $this->assertSame(['QA-BMO-10', 'QA-BMO-20'], $stocks->pluck('sku')->all());
        $this->assertSame([0, 0], $stocks->pluck('qty')->map(fn ($qty) => (int) $qty)->all(), 'A new size starts with no stock.');
        $this->assertSame([0, 0], $stocks->pluck('scheme')->map(fn ($scheme) => (int) $scheme)->all());
        $this->assertSame(0, DB::table('product_batches')->where('product_id', $product->id)->count(), 'The product form made a lot.');
        $this->assertSame(0, (int) $product->published, 'A product with no lot starts unpublished, as before.');
    }

    public function test_edit_screen_lists_lots_as_text_and_saving_keeps_them(): void
    {
        $batch = $this->batchOnSale();
        $product = Product::findOrFail($batch->product_id);
        $stock = DB::table('product_stocks')->where('id', $batch->product_stock_id)->first();
        DB::table('product_stocks')->where('id', $stock->id)->update(['scheme' => 3]);
        $lotsBefore = DB::table('product_batches')->where('product_id', $product->id)->orderBy('id')->get()->map(fn ($lot) => (array) $lot)->all();

        [$form, $table] = $this->editForm($product);

        $this->assertStringContainsString('batch-master-note', $table);
        $this->assertStringContainsString(e($batch->batch), $table, 'The saved lot is not listed.');
        foreach (self::REMOVED as $gone) {
            $this->assertStringNotContainsString($gone, $table, $gone . ' is still on the edit product form.');
        }
        $rows = $this->fields($table, '/');
        $this->assertArrayNotHasKey('batches', $rows);

        // A hand-made post with batch rows and a scheme changes nothing.
        $variantKey = strtolower(str_replace(['.', ' ', '-'], '_', (string) $stock->variant));
        $forged = [
            'batches' => [$variantKey => [
                ['id' => $batch->id, 'batch' => 'QA-FORGED', 'qty' => $batch->qty + 500, 'mrp_price' => 1, 'product_exp_date' => '2031-01', 'role_price' => '{"pts":1}'],
                ['batch' => 'QA-NEW-LOT', 'qty' => 99, 'mrp_price' => 1],
            ]],
            'scheme_' . str_replace('.', '_', (string) $stock->variant) => 77,
            'meta_title' => 'QA batch master only ' . $product->id,
        ];
        $this->post(route('products.update', $product->id), array_replace($form, $rows, $forged))->assertSessionHasNoErrors();

        $this->assertSame($forged['meta_title'], DB::table('products')->where('id', $product->id)->value('meta_title'), 'The form was really saved.');
        $lotsAfter = DB::table('product_batches')->where('product_id', $product->id)->orderBy('id')->get()->map(fn ($lot) => (array) $lot)->all();
        $this->assertEquals($lotsBefore, $lotsAfter, 'Saving the product changed its lots.');
        $this->assertSame(3, (int) DB::table('product_stocks')->where('id', $stock->id)->value('scheme'), 'Saving the product changed the scheme.');
        $this->assertSame((int) $stock->qty, (int) DB::table('product_stocks')->where('id', $stock->id)->value('qty'));
    }
}
