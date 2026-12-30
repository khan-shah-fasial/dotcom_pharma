<?php

namespace Tests\Feature;

use App\Models\HsnMaster;
use App\Models\Product;
use App\Models\TaxMaster;
use App\Models\User;
use App\Services\MasterTax;
use App\Utility\CartUtility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A product's tax comes from its HSN code: Tax Master first, then HSN Master. The old "Vat & TAX" box is
 * gone from the product form; what it saved is kept and used only while no master has a rate.
 */
class MasterTaxTest extends TestCase
{
    use DatabaseTransactions;

    private const HSN = '99887766';

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        if (!TaxMaster::hsnColumnsReady() || !HsnMaster::tableReady()) {
            $this->markTestSkipped('The tax masters are not in this database.');
        }
        TaxMaster::where('hsn_code', self::HSN)->delete();
        HsnMaster::where('hsn_code', self::HSN)->delete();
        MasterTax::changed();
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    /** A product with an old saved tax of 7%. */
    private function product(?string $hsn = self::HSN): Product
    {
        $id = DB::table('products')->where('digital', 0)->where('published', 1)->orderBy('id')->value('id');
        DB::table('products')->where('id', $id)->update(['product_hsn' => $hsn]);
        DB::table('product_taxes')->where('product_id', $id)->delete();
        DB::table('product_taxes')->insert(['product_id' => $id, 'tax_id' => DB::table('taxes')->value('id'), 'tax' => 7, 'tax_type' => 'percent']);

        return Product::findOrFail($id);
    }

    private function hsn(?float $rate, int $status = 1): HsnMaster
    {
        return HsnMaster::create(['hsn_code' => self::HSN, 'taxable' => 1, 'tax_type' => 'taxable', 'tax_percent' => $rate, 'status' => $status]);
    }

    public function test_the_masters_decide_the_tax_and_the_old_one_is_only_a_fallback(): void
    {
        $product = $this->product();
        $this->assertEqualsWithDelta(7, CartUtility::tax_calculation($product, 100), 0.0001, 'no master rate yet');

        $hsn = $this->hsn(null);
        $this->assertEqualsWithDelta(7, CartUtility::tax_calculation($product, 100), 0.0001, 'master row without a rate');

        $hsn->update(['tax_percent' => 12]);
        $this->assertEqualsWithDelta(12, CartUtility::tax_calculation($product, 100), 0.0001, 'HSN Master');

        $tax = TaxMaster::create(['kind' => 'taxable', 'tax_code' => 'QA18', 'hsn_code' => self::HSN, 'purchase_tax' => 5, 'sale_tax' => 18, 'sale_same_as_purchase' => 0, 'status' => 1]);
        $this->assertEqualsWithDelta(18, CartUtility::tax_calculation($product, 100), 0.0001, 'Tax Master wins, sale rate');

        $tax->update(['status' => 0]);
        $hsn->update(['status' => 0]);
        $this->assertEqualsWithDelta(7, CartUtility::tax_calculation($product, 100), 0.0001, 'masters switched off');

        $this->assertSame(1, DB::table('product_taxes')->where('product_id', $product->id)->where('tax', 7)->count());
    }

    public function test_a_zero_rate_in_the_master_is_a_real_rate(): void
    {
        $this->hsn(0);
        $this->assertEqualsWithDelta(0, CartUtility::tax_calculation($this->product(), 100), 0.0001);
    }

    public function test_dots_and_spaces_in_the_code_still_match(): void
    {
        $this->hsn(12);
        foreach (['9988.77.66', '9988 77 66'] as $typed) {
            $this->assertEqualsWithDelta(12, CartUtility::tax_calculation($this->product($typed), 100), 0.0001, $typed);
        }
    }

    public function test_the_shop_price_follows_a_master_change_at_once(): void
    {
        $product = $this->product();
        $hsn = $this->hsn(0);
        $before = (float) home_price($product, false);
        $hsn->update(['tax_percent' => 18]);
        $this->assertEqualsWithDelta($before * 1.18, (float) home_price($product, false), 0.01);
    }

    public function test_reports_use_the_same_rate_as_the_shop(): void
    {
        $this->product();
        $rates = DB::table('products')->selectRaw('id, ' . MasterTax::sqlPercent() . ' as rate')->pluck('rate', 'id');
        foreach (Product::orderBy('id')->limit(150)->get() as $product) {
            $this->assertEqualsWithDelta($product->taxes->sum('tax'), (float) $rates[$product->id], 0.0001, 'product ' . $product->id);
        }
    }

    public function test_the_forms_have_no_tax_box_and_keep_the_hsn_section(): void
    {
        $product = $this->product();
        foreach ([route('products.create'), route('products.admin.edit', ['id' => $product->id, 'lang' => 'en'])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('name="tax_id[]"', $html);
            $this->assertStringNotContainsString('name="tax[]"', $html);
            $this->assertStringContainsString('name="product_hsn"', $html);
        }
        $this->assertStringContainsString('id="product_tax_charged"', $html);
        $this->assertStringNotContainsString('saved tax', $html);
        foreach (['create', 'edit'] as $form) {
            $source = file_get_contents(resource_path("views/seller/product/products/{$form}.blade.php"));
            $this->assertStringNotContainsString('tax_id[]', $source);
            $this->assertStringContainsString('products._hsn_tax', $source);
        }
    }

    public function test_the_form_is_told_the_rate_and_where_it_comes_from(): void
    {
        $this->hsn(12);
        $this->getJson(route('products.tax_master_lookup', ['hsn' => self::HSN]))
            ->assertOk()->assertJson(['found' => true, 'display_tax_percent' => '12', 'source' => 'HSN Master']);
        $this->getJson(route('products.tax_master_lookup', ['hsn' => '11112222333']))->assertOk()->assertJson(['found' => false]);
    }

    public function test_copying_a_product_copies_the_old_tax_not_the_master_rate(): void
    {
        $this->hsn(12);
        $product = $this->product();
        $last = (int) DB::table('products')->max('id');
        $this->get(route('products.duplicate', ['id' => $product->id, 'type' => 'All']))->assertRedirect();
        $copy = DB::table('products')->where('id', '>', $last)->value('id');
        $this->assertNotNull($copy);
        $this->assertSame([7.0], DB::table('product_taxes')->where('product_id', $copy)->pluck('tax')->map(fn ($t) => (float) $t)->all());
    }
}
