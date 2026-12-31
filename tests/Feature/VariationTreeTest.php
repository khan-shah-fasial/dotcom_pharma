<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Cart;
use App\Models\DiscountMaster;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\MasterPricing;
use App\Services\VariationTree;
use App\Support\ShipmentPackage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * A product's variations are a tree: every branch has its own values and depth, and a size nobody
 * added is never offered. Runs on the local DB inside a transaction.
 */
class VariationTreeTest extends TestCase
{
    use DatabaseTransactions;

    private array $attributes = [];
    private array $values = [];

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());

        foreach (['Kind' => ['A1', 'A2'], 'Size' => ['S', 'M', 'L'], 'Finish' => ['Matt', 'Gloss 2.5']] as $name => $values) {
            $attribute = new Attribute();
            $attribute->name = 'QA ' . $name;
            $attribute->save();
            $this->attributes[$name] = $attribute;
            foreach ($values as $value) {
                $row = new AttributeValue();
                $row->attribute_id = $attribute->id;
                $row->value = $value;
                $row->save();
                $this->values[$value] = $row;
            }
        }
    }

    /** ['Kind' => ['A1' => ['Size' => ['S' => null]], 'A2' => 123]] => a tree node; a number is a saved size id. */
    private function tree(array|int|null $spec): array
    {
        if (!is_array($spec)) {
            return ['stock_id' => $spec, 'attribute' => null, 'options' => []];
        }
        $name = array_key_first($spec);
        $options = [];
        foreach ($spec[$name] as $value => $below) {
            $options[] = ['value' => (string) $this->values[$value]->id] + $this->tree($below);
        }

        return ['stock_id' => null, 'attribute' => (string) $this->attributes[$name]->id, 'options' => $options];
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

    private function editForm(Product $product): array
    {
        $page = $this->get(route('products.admin.edit', ['id' => $product->id, 'lang' => env('DEFAULT_LANGUAGE', 'en')]))->assertOk();
        $form = $this->fields($page->getContent(), "//form[@id='choice_form']");
        $form['tags'] = [json_encode(array_map(fn ($tag) => ['value' => $tag], array_filter(explode(',', (string) $product->tags))))];
        $form['category_ids'] = [$product->category_id];
        $form['category_id'] = $product->category_id;

        return $form;
    }

    private function cards(array $form, ?Product $product = null): string
    {
        return $this->post(route($product ? 'products.sku_combination_edit' : 'products.sku_combination'), $form)->assertOk()->getContent();
    }

    /** Add a product through the real form, with a SKU on every new size. */
    private function addProduct(array $spec): Product
    {
        $page = $this->get(route('products.create'))->assertOk()->getContent();
        $form = $this->fields($page, "//form[@id='choice_form']");
        $this->assertSame('', $form['variation_tree'], 'A new product starts with no variations.');
        $category = Product::where('digital', 0)->whereNotNull('category_id')->value('category_id');
        $form = array_replace($form, [
            'name' => 'QA Tree ' . uniqid(),
            'unit_price' => 0,
            'tags' => [null],
            'category_id' => $category,
            'category_ids' => [$category],
            'button' => 'publish',
            'variation_tree' => json_encode($this->tree($spec)),
        ]);
        $rows = $this->fields($this->cards($form), '/');
        $number = 0;
        foreach ($rows as $key => $value) {
            if (str_starts_with($key, 'sku_')) {
                $rows[$key] = 'QA-TREE-' . ++$number;
            }
        }
        $this->post(route('products.store'), $form + $rows)->assertSessionHasNoErrors()->assertRedirect(route('products.admin'));

        return Product::where('name', $form['name'])->firstOrFail();
    }

    private function save(Product $product, array $root, array $extra = []): void
    {
        $form = array_replace($this->editForm($product), ['variation_tree' => json_encode($root)]);
        $rows = array_replace($this->fields($this->cards($form, $product), '/'), $extra);
        $this->post(route('products.update', $product->id), array_replace($form, $rows))->assertSessionHasNoErrors();
        $this->resetPricing();
    }

    private function addLot(ProductStock $stock, array $data = []): ProductBatch
    {
        $batch = new ProductBatch();
        $batch->forceFill($data + [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'batch' => 'QA-LOT-' . $stock->id, 'qty' => 40,
            'mrp_price' => 120, 'product_exp_date' => now()->addYear()->toDateString(),
            'role_price' => json_encode(['pts' => 50, 'ptr' => 60, 'ptd' => 0, 'gov' => 70, 'expo' => 80, 'customer' => 100]),
        ])->save();

        return $batch;
    }

    private function resetPricing(): void
    {
        MasterPricing::bumpVersion();
        foreach (['discountRows', 'discountRowsDay'] as $name) {
            $property = new \ReflectionProperty(MasterPricing::class, $name);
            $property->setAccessible(true);
            $property->setValue(null, null);
        }
    }

    private const UNEVEN = ['Kind' => [
        'A1' => ['Size' => ['S' => null, 'M' => null, 'L' => null]],
        'A2' => ['Size' => ['S' => null, 'M' => null]],
    ]];

    public function test_a_size_that_was_not_added_does_not_exist_anywhere(): void
    {
        $product = $this->addProduct(self::UNEVEN);

        $this->assertSame(['A1-L', 'A1-M', 'A1-S', 'A2-M', 'A2-S'], $product->stocks->pluck('variant')->sort()->values()->all());
        $this->assertSame(1, (int) $product->variant_product);
        $this->assertSame([
            ['attribute_id' => (string) $this->attributes['Kind']->id, 'values' => ['A1', 'A2']],
            ['attribute_id' => (string) $this->attributes['Size']->id, 'values' => ['S', 'M', 'L']],
        ], json_decode($product->choice_options, true), 'Search and filters still see every value once.');

        // On sale: the shop offers the five sizes and prices each by its id.
        $product->forceFill(['published' => 1])->save();
        $product->stocks->each(fn ($stock) => $this->addLot($stock));
        $steps = array_map(fn ($size) => implode('/', array_column($size['steps'], 'value')), VariationTree::shopSizes($product->fresh()));
        $this->assertSame(['A1/S', 'A1/M', 'A1/L', 'A2/S', 'A2/M'], $steps);
        $this->get(route('product', $product->slug))->assertOk()->assertSee('data-variation-picker', false);
        $this->post(route('cart.showCartModal'), ['id' => $product->id])->assertOk()->assertSee('data-variation-picker', false);

        $stock = $product->stocks->firstWhere('variant', 'A2-M');
        $price = $this->post(route('products.variant_price'), ['id' => $product->id, 'quantity' => 1, 'product_stock_id' => $stock->id])->assertOk();
        $price->assertJson(['variation' => 'A2-M', 'sku' => $stock->sku, 'in_stock' => 1]);

        // The false size, asked for by hand the old way.
        $this->post(route('products.variant_price'), [
            'id' => $product->id, 'quantity' => 1,
            'attribute_id_' . $this->attributes['Kind']->id => 'A2', 'attribute_id_' . $this->attributes['Size']->id => 'L',
        ])->assertOk()->assertJson(['in_stock' => 0, 'quantity' => 0]);
    }

    public function test_branches_can_have_different_attributes_and_depth(): void
    {
        $product = $this->addProduct(['Kind' => [
            'A1' => ['Finish' => ['Matt' => ['Size' => ['S' => null, 'L' => null]], 'Gloss 2.5' => null]],
            'A2' => ['Size' => ['M' => ['Finish' => ['Matt' => null]]]],
        ]]);

        $this->assertSame(['A1-Gloss2.5', 'A1-Matt-L', 'A1-Matt-S', 'A2-M-Matt'], $product->stocks->pluck('variant')->sort()->values()->all());
        $this->assertNotContains('', $product->stocks->pluck('sku')->map(fn ($sku) => (string) $sku)->all());

        // Reading the sizes back gives the same tree, and saving it again changes nothing.
        $before = DB::table('product_stocks')->where('product_id', $product->id)->orderBy('id')->get(['id', 'variant', 'id_variant', 'sku', 'is_hidden', 'image'])->all();
        $this->save($product, ['trees' => VariationTree::fromProduct($product)['trees']]);
        $this->assertEquals($before, DB::table('product_stocks')->where('product_id', $product->id)->orderBy('id')->get(['id', 'variant', 'id_variant', 'sku', 'is_hidden', 'image'])->all());
    }

    public function test_adding_a_level_moves_the_saved_size_with_its_stock_and_carts(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => null, 'A2' => null]]);
        $stock = $product->stocks->firstWhere('variant', 'A1');
        $other = $product->stocks->firstWhere('variant', 'A2');
        $lot = $this->addLot($stock);
        $user = User::where('user_type', 'customer')->firstOrFail();
        $cart = Cart::create(['user_id' => $user->id, 'product_id' => $product->id, 'variation' => 'A1', 'id_variant' => $stock->id_variant, 'batch_id' => $lot->id, 'quantity' => 2, 'price' => 1]);
        $otherCart = Cart::create(['user_id' => $user->id, 'product_id' => $product->id, 'variation' => 'A2', 'id_variant' => $other->id_variant, 'quantity' => 1, 'price' => 1]);

        $root = $this->tree(['Kind' => ['A1' => ['Size' => ['S' => null, 'M' => $stock->id]], 'A2' => $other->id]]);
        $form = array_replace($this->editForm($product), ['variation_tree' => json_encode($root)]);
        $rows = $this->fields($this->cards($form, $product), '/');
        $new = collect(array_keys($rows))->first(fn ($key) => str_starts_with($key, 'sku_n'));
        $this->save($product, $root, [$new => 'QA-TREE-NEW']);

        $after = $stock->fresh();
        $this->assertSame('A1-M', $after->variant);
        $this->assertSame($stock->id_variant . '-' . $this->values['M']->id, $after->id_variant);
        $this->assertSame($stock->sku, $after->sku);
        $this->assertSame($stock->id, (int) $lot->fresh()->product_stock_id);
        $this->assertSame(['A1-M', 'A1-S', 'A2'], ProductStock::where('product_id', $product->id)->pluck('variant')->sort()->values()->all());
        $this->assertSame(['A1-M', $after->id_variant], [$cart->fresh()->variation, $cart->fresh()->id_variant]);
        $this->assertSame('A2', $otherCart->fresh()->variation);

        // An order placed before the change still finds its size, by its lot.
        $line = (new OrderDetail())->forceFill(['product_id' => $product->id, 'variation' => 'A1', 'quantity' => 1, 'batch_id' => $lot->id]);
        $this->assertSame($stock->id, ShipmentPackage::stockForLine($line)?->id);
    }

    public function test_what_does_not_fit_the_masters_or_the_saved_sizes_is_refused(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => null, 'A2' => null]]);
        $ids = $product->stocks->pluck('id', 'variant');
        $kind = (string) $this->attributes['Kind']->id;
        $leaf = fn ($value, $stockId = null) => ['value' => (string) $value, 'stock_id' => $stockId, 'attribute' => null, 'options' => []];
        $good = [$leaf($this->values['A1']->id, $ids['A1']), $leaf($this->values['A2']->id, $ids['A2'])];

        $bad = [
            'a value of another attribute' => [...$good, $leaf($this->values['S']->id)],
            'a value that does not exist' => [...$good, $leaf('typed by hand')],
            'the same value twice' => [...$good, $leaf($this->values['A1']->id)],
            'a saved size left out' => [$good[0]],
            'saved sizes swapped' => [$leaf($this->values['A1']->id, $ids['A2']), $leaf($this->values['A2']->id, $ids['A1'])],
            'an empty level' => [$good[0], ['attribute' => (string) $this->attributes['Size']->id, 'options' => [], 'stock_id' => $ids['A2'], 'value' => (string) $this->values['A2']->id]],
        ];
        foreach ($bad as $what => $options) {
            try {
                VariationTree::parse(json_encode(['stock_id' => null, 'attribute' => $kind, 'options' => $options]), $product->fresh());
                $this->fail('Accepted: ' . $what);
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }

        // A new size with no SKU: the save is refused whole.
        $form = array_replace($this->editForm($product), ['meta_title' => 'QA refused', 'variation_tree' => json_encode($this->tree(
            ['Kind' => ['A1' => ['Size' => ['S' => $ids['A1'], 'M' => null]], 'A2' => $ids['A2']]]
        ))]);
        $this->post(route('products.update', $product->id), $form);
        $this->assertNotSame('QA refused', $product->fresh()->meta_title);
        $this->assertSame(['A1', 'A2'], $product->fresh()->stocks->pluck('variant')->sort()->values()->all());
    }

    public function test_a_product_can_have_several_trees_and_use_an_attribute_again_lower_down(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => null, 'A2' => ['Size' => ['S' => null]]]]);
        $before = $product->stocks->keyBy('variant');
        $kept = ['Kind' => ['A1' => $before['A1']->id, 'A2' => ['Size' => ['S' => $before['A2-S']->id]]]];

        // A second tree, and "Finish" used again under itself.
        $second = ['Finish' => ['Matt' => ['Size' => ['L' => null]], 'Gloss 2.5' => ['Finish' => ['Matt' => null, 'Gloss 2.5' => null]]]];
        $trees = ['trees' => [$this->tree($kept), $this->tree($second)]];
        $form = array_replace($this->editForm($product), ['variation_tree' => json_encode($trees)]);
        $html = $this->cards($form, $product);
        $this->assertStringContainsString('QA Finish: Matt', $html);
        $skus = [];
        foreach (array_keys($this->fields($html, '/')) as $key) {
            if (str_starts_with($key, 'sku_n')) {
                $skus[$key] = 'QA-TREE2-' . count($skus);
            }
        }
        $this->assertCount(3, $skus);
        $this->save($product, $trees, $skus);

        $product = $product->fresh();
        $this->assertSame(['A1', 'A2-S', 'Gloss2.5-Gloss2.5', 'Gloss2.5-Matt', 'Matt-L'], $product->stocks->pluck('variant')->sort()->values()->all());
        $this->assertSame($before['A1']->sku, $before['A1']->fresh()->sku);

        // They read back as two trees with nothing left over, and saving again changes nothing.
        $read = VariationTree::fromProduct($product);
        $this->assertCount(2, $read['trees']);
        $this->assertSame([], $read['loose']);
        $rows = fn () => DB::table('product_stocks')->where('product_id', $product->id)->orderBy('id')->get(['id', 'variant', 'id_variant', 'sku', 'is_hidden'])->all();
        $saved = $rows();
        $this->save($product, ['trees' => $read['trees']]);
        $this->assertEquals($saved, $rows());

        // The shop asks for the tree first, and a level that uses an attribute again is its own group.
        $product->stocks->each(fn ($stock) => $this->addLot($stock));
        $product->forceFill(['published' => 1])->save();
        $sizes = collect(VariationTree::shopSizes($product->fresh()))->keyBy('stock_id');
        $this->assertSame(['QA Finish', 'QA Kind'], $sizes->map(fn ($size) => $size['steps'][0]['label'])->unique()->sort()->values()->all());
        foreach ($sizes as $size) {
            $keys = array_column($size['steps'], 'key');
            $this->assertSame($keys, array_unique($keys));
        }
        $this->get(route('product', $product->slug))->assertOk()->assertSee('variation_tree_start', false);
        $again = $product->stocks->firstWhere('variant', 'Gloss2.5-Matt');
        $this->post(route('products.variant_price'), ['id' => $product->id, 'quantity' => 1, 'product_stock_id' => $again->id])
            ->assertOk()->assertJson(['variation' => 'Gloss2.5-Matt', 'sku' => $again->sku, 'in_stock' => 1]);
        $this->post(route('cart.addToCart'), ['id' => $product->id, 'quantity' => 1, 'product_stock_id' => $again->id, 'batch_id' => $again->batches()->value('id')])->assertOk();
        $this->assertSame('Gloss2.5-Matt', Cart::where('product_id', $product->id)->latest('id')->value('variation'));

        // Refused: two trees with one start, an empty extra tree, and a saved tree left out.
        foreach ([[$this->tree($kept), $this->tree(['Kind' => ['A1' => null]])], [...$read['trees'], $this->tree(null)], [$read['trees'][0]]] as $bad) {
            try {
                VariationTree::parse(json_encode(['trees' => $bad]), $product);
                $this->fail('Accepted bad trees.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    /** The trees of this product without some values, as the form posts them after "Delete". */
    private function without(Product $product, array $ids): array
    {
        $drop = function (array $node) use (&$drop, $ids) {
            $node['options'] = array_values(array_filter(array_map($drop, $node['options']), fn ($option) => $option['attribute'] !== null || !in_array($option['stock_id'], $ids, true)));

            return $node;
        };

        return ['trees' => array_map($drop, VariationTree::fromProduct($product)['trees']), 'removed' => $ids];
    }

    private function discountOn(ProductStock $stock): int
    {
        return DB::table('discount_masters')->insertGetId([
            'applied_on' => 'sku', 'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'discount_type' => 'productwise',
            'discount_code' => 'QA-DEL', 'value_percent' => 5, 'value_type' => 'percent', 'qty_slab_from' => 1, 'role_key' => 'customer', 'status' => 1,
            'from_date' => now()->subDay()->toDateString(), 'to_date' => now()->addMonth()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_deleting_a_size_keeps_its_data_in_the_masters_and_it_can_come_back(): void
    {
        $product = $this->addProduct(self::UNEVEN);
        $used = $product->stocks->firstWhere('variant', 'A1-L');
        $unused = $product->stocks->firstWhere('variant', 'A1-M');
        $lot = $this->addLot($used);
        $discount = $this->discountOn($used);
        $master = DB::table('batch_masters')->insertGetId(['product_id' => $product->id, 'product_stock_id' => $used->id, 'batch_code' => 'QA-MASTER', 'qty' => 7, 'created_at' => now(), 'updated_at' => now()]);
        $product->forceFill(['published' => 1])->save();

        // The box: full name, SKU, where the data is, and that it stays.
        $box = $this->post(route('products.variation_delete'), ['id' => $product->id, 'stock_ids' => [$used->id]])->assertOk();
        $box->assertSee('QA Kind: A1 › QA Size: L')->assertSee($product->name)->assertSee($used->sku)->assertSee('QA-LOT-' . $used->id)->assertSee('40')
            ->assertSee('Stock not in Batch Master')->assertSee('QA-MASTER')
            ->assertSee('QA-DEL')->assertSee('data-answer="hide"', false)->assertSee('data-answer="delete"', false)->assertSee('data-answer="cancel"', false);
        $this->post(route('products.variation_delete'), ['id' => $product->id, 'stock_ids' => [$unused->id]])->assertOk()->assertDontSee('data-answer="hide"', false);

        // A size missing from the post without being asked for is still refused.
        $post = $this->without($product, [$used->id, $unused->id]);
        try {
            VariationTree::parse(json_encode(['trees' => $post['trees']]), $product->fresh());
            $this->fail('A size went missing without a question.');
        } catch (InvalidArgumentException) {
        }

        $this->save($product, $post);
        $product = $product->fresh();
        $this->assertNull(ProductStock::find($unused->id), 'Nothing used it, so it is gone.');
        $this->assertTrue($used->fresh()->isRemoved());
        $this->assertSame($used->sku, $used->fresh()->sku);
        $this->assertSame([40, $used->id], [(int) $lot->fresh()->qty, (int) $lot->fresh()->product_stock_id]);
        $this->assertSame($used->id, (int) DB::table('discount_masters')->where('id', $discount)->value('product_stock_id'));
        $this->assertNotContains('L', json_decode($product->choice_options, true)[1]['values'], 'Filters no longer list it.');
        $this->assertContains('M', json_decode($product->choice_options, true)[1]['values'], 'A2 still has M.');

        // Gone from the form and the shop; still named in the masters, and not offered for new entries.
        $this->assertNotContains($used->id, array_keys(VariationTree::fromProduct($product)['paths']));
        $this->assertNotContains($used->id, array_column(VariationTree::shopSizes($product), 'stock_id'));
        $this->assertFalse(VariationTree::requestedSize($product, new \Illuminate\Http\Request(['product_stock_id' => $used->id])));
        $this->assertStringContainsString('Removed', $used->fresh()->expandedVariantLabel());
        $this->assertEquals([$used->id, 7], [DB::table('batch_masters')->where('id', $master)->value('product_stock_id'), DB::table('batch_masters')->where('id', $master)->value('qty')]);
        $this->get(route('discount_masters.index', ['search' => 'QA-DEL']))->assertOk()->assertSee('[Removed]');
        $this->get(route('batch_masters.index', ['sku' => $used->sku]))->assertOk()->assertSee('QA-MASTER')->assertSee('[Removed]');
        foreach (['batch_masters', 'discount_masters', 'tax_masters'] as $master) {
            $route = collect(\Illuminate\Support\Facades\Route::getRoutes())->first(fn ($route) => str_starts_with((string) $route->getName(), $master . '.') && str_contains((string) $route->getActionName(), '@lookupStocks'));
            if ($route) {
                $found = $this->call(in_array('GET', $route->methods(), true) ? 'GET' : 'POST', '/' . $route->uri(), ['q' => $used->sku, 'product_id' => $product->id]);
                $this->assertNotContains($used->id, array_column((array) $found->json(), 'id'), $master);
            }
        }
        $this->get(route('products.admin.edit', ['id' => $product->id]))->assertOk()->assertSee('QA Kind: A1 \u203a QA Size: L', false)
            // The diagram has it too, with its SKU and stock.
            ->assertSee('id="variation-diagram"', false)->assertSee('"' . $used->id . '":{"sku":"' . $used->sku . '","pieces":40,"hidden":true', false);

        // The same value picked again is the old size back, with everything it had.
        $root = $this->tree(['Kind' => [
            'A1' => ['Size' => ['S' => $product->stocks->firstWhere('variant', 'A1-S')->id, 'L' => null]],
            'A2' => ['Size' => ['S' => $product->stocks->firstWhere('variant', 'A2-S')->id, 'M' => $product->stocks->firstWhere('variant', 'A2-M')->id]],
        ]]);
        $this->save($product, $root);
        $this->assertSame([0, $used->sku], [(int) DB::table('product_stocks')->where('id', $used->id)->value('is_hidden'), $used->fresh()->sku]);
        $this->assertSame(1, ProductStock::where('product_id', $product->id)->where('variant', 'A1-L')->count());
        $this->assertContains($used->id, array_column(VariationTree::shopSizes($product->fresh()), 'stock_id'));
    }

    public function test_taking_a_level_off_keeps_the_value_above_with_its_stock_and_carts(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => ['Size' => ['S' => null, 'M' => null]], 'A2' => null]]);
        [$small, $keep, $other] = array_map(fn ($name) => $product->stocks->firstWhere('variant', $name), ['A1-S', 'A1-M', 'A2']);
        $lot = $this->addLot($keep);
        $discount = $this->discountOn($keep);
        $user = User::where('user_type', 'customer')->firstOrFail();
        $cart = Cart::create(['user_id' => $user->id, 'product_id' => $product->id, 'variation' => 'A1-M', 'id_variant' => $keep->id_variant, 'batch_id' => $lot->id, 'quantity' => 2, 'price' => 1]);

        // The box says A1 stays and picks the size with the stock by itself.
        $this->post(route('products.variation_delete'), ['id' => $product->id, 'stock_ids' => [$small->id, $keep->id], 'level' => 1, 'depth' => 1])
            ->assertOk()->assertSee('data-keep="' . $keep->id . '"', false)->assertSee('data-go="[' . $small->id . ']"', false)->assertSee('QA Kind: A1');

        $this->save($product, $this->tree(['Kind' => ['A1' => $keep->id, 'A2' => $other->id]]) + ['removed' => [$small->id]]);
        $this->assertSame(['A1', 'A2'], ProductStock::where('product_id', $product->id)->pluck('variant')->sort()->values()->all());
        $after = $keep->fresh();
        $this->assertSame(['A1', (string) $this->values['A1']->id, $keep->sku], [$after->variant, $after->id_variant, $after->sku]);
        $this->assertSame($keep->id, (int) $lot->fresh()->product_stock_id);
        $this->assertSame($keep->id, (int) DB::table('discount_masters')->where('id', $discount)->value('product_stock_id'));
        $this->assertSame(['A1', $after->id_variant], [$cart->fresh()->variation, $cart->fresh()->id_variant]);
        $this->assertSame([(string) $this->attributes['Kind']->id], array_column(json_decode($product->fresh()->choice_options, true), 'attribute_id'), 'The wrong attribute is off the product.');
    }

    public function test_the_last_size_cannot_be_deleted_and_hiding_keeps_the_sku(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => null, 'A2' => null]]);
        $ids = $product->stocks->pluck('id')->map(fn ($id) => (int) $id)->all();
        $before = DB::table('product_stocks')->where('product_id', $product->id)->get()->all();
        $form = array_replace($this->editForm($product), ['variation_tree' => json_encode(['trees' => [$this->tree(null)], 'removed' => $ids])]);
        $this->post(route('products.update', $product->id), $form);
        $this->assertEquals($before, DB::table('product_stocks')->where('product_id', $product->id)->get()->all());

        $stock = $product->stocks->firstWhere('variant', 'A2');
        $this->save($product, ['trees' => VariationTree::fromProduct($product)['trees']], ['is_hidden_s' . $stock->id => 1]);
        $this->assertSame([1, $stock->sku], [(int) DB::table('product_stocks')->where('id', $stock->id)->value('is_hidden'), $stock->fresh()->sku]);
    }

    public function test_hidden_and_odd_sizes_stay_as_they_are(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => null, 'A2' => null]]);
        $hidden = $product->stocks->firstWhere('variant', 'A2');
        $hidden->forceFill(['is_hidden' => 1])->save();
        $odd = new ProductStock();
        $odd->forceFill(['product_id' => $product->id, 'variant' => 'A1-Gone', 'id_variant' => $this->values['A1']->id . '-999999999', 'sku' => 'QA-ODD', 'qty' => 5])->save();
        $oddBefore = (array) DB::table('product_stocks')->where('id', $odd->id)->first();

        $product = $product->fresh();
        $this->get(route('products.admin.edit', ['id' => $product->id]))->assertOk()->assertSee('id="variation-loose"', false)->assertSee('A1-Gone');

        // Saved before the size cards were on the page: nothing is un-hidden.
        $this->post(route('products.update', $product->id), array_replace($this->editForm($product), ['meta_title' => 'QA saved early']))->assertSessionHasNoErrors();
        $this->assertSame('QA saved early', $product->fresh()->meta_title);
        $this->assertSame(1, (int) $hidden->fresh()->is_hidden);

        $this->save($product, ['trees' => VariationTree::fromProduct($product)['trees']]);
        $this->assertSame(1, (int) $hidden->fresh()->is_hidden);
        $this->assertSame($oddBefore, (array) DB::table('product_stocks')->where('id', $odd->id)->first());
        $this->assertSame(3, ProductStock::where('product_id', $product->id)->count());

        $this->assertSame([$product->stocks->firstWhere('variant', 'A1')->id], array_column(VariationTree::shopSizes($product->fresh()), 'stock_id'));
        $this->assertFalse(VariationTree::requestedSize($product, new \Illuminate\Http\Request(['product_stock_id' => $hidden->id])));
    }

    public function test_each_size_shows_its_prices_and_discounts_or_says_there_are_none(): void
    {
        $product = $this->addProduct(['Kind' => ['A1' => null, 'A2' => null]]);
        $priced = $product->stocks->firstWhere('variant', 'A1');
        $bare = $product->stocks->firstWhere('variant', 'A2');
        $this->addLot($priced);
        $offer = new DiscountMaster();
        $offer->forceFill([
            'discount_code' => 'QA-TREE-OFFER', 'discount_type' => 'productwise', 'applied_on' => 'product', 'status' => 1,
            'product_id' => $product->id, 'product_stock_id' => $priced->id,
            'role_key' => 'pts', 'qty_slab_from' => 12, 'value_type' => 'percent', 'value_percent' => 6,
        ])->save();
        $this->resetPricing();

        $product = $product->fresh();
        $html = $this->cards($this->editForm($product), $product);
        $card = function (int $id) use ($html) {
            $at = strpos($html, 'id="size-body-s' . $id . '"');
            $end = strpos($html, 'id="size-body-', $at + 20);

            return $end === false ? substr($html, $at) : substr($html, $at, $end - $at);
        };

        $this->assertStringContainsString('size-price-table', $card($priced->id));
        $this->assertStringContainsString(single_price(60), $card($priced->id));
        $this->assertStringNotContainsString(single_price(0), $card($priced->id), 'A price the master left at 0 is shown as blank, not as free.');
        $this->assertStringNotContainsString('has not set prices', $card($priced->id));
        $this->assertStringContainsString('QA-TREE-OFFER', $card($priced->id));
        $this->assertStringContainsStringIgnoringCase('6% off', $card($priced->id));

        $this->assertStringContainsString('has not set prices', $card($bare->id));
        $this->assertStringContainsString('No discount on this variation', $card($bare->id));
        $this->assertStringNotContainsString('QA-TREE-OFFER', $card($bare->id));
    }

    public function test_every_saved_product_reads_back_as_the_same_sizes(): void
    {
        Product::with('stocks')->where('digital', 0)->chunkById(200, function ($products) {
            foreach ($products as $product) {
                $tree = VariationTree::fromProduct($product);
                $this->assertSame($product->stocks->count(), count($tree['paths']) + count($tree['loose']), 'Product ' . $product->id);
                foreach (VariationTree::parse(json_encode(['trees' => $tree['trees']]), $product) ?? [] as $leaf) {
                    $stock = $product->stocks->firstWhere('id', $leaf['stock_id']);
                    $this->assertNotNull($stock, 'Product ' . $product->id . ' would gain ' . $leaf['variant']);
                    $this->assertSame((string) $stock->variant, $leaf['variant']);
                }
            }
        });
    }
}
