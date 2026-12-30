<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The box to type a name on the product form shows, and is saved, only while Not In List is picked. */
class NotInListBoxTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    /** @return array<string, bool> box id => showing */
    private function boxes(string $html): array
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $showing = [];
        foreach (['product_name_manual', 'marketed_by_name', 'manufactured_by_manual', 'import_by_manual'] as $id) {
            $box = $dom->getElementById($id);
            $this->assertNotNull($box, $id);
            $showing[$id] = !in_array('d-none', explode(' ', $box->getAttribute('class')), true);
        }

        return $showing;
    }

    private function saved(array $form): array
    {
        $method = new \ReflectionMethod(ProductService::class, 'applyCompanyAttribution');
        $method->setAccessible(true);

        return $method->invoke(app(ProductService::class), $form + ['product_company_fields' => '1']);
    }

    public function test_a_new_product_shows_no_box(): void
    {
        $html = $this->get(route('products.create'))->assertOk()->getContent();
        $this->assertSame([], array_keys(array_filter($this->boxes($html))));
        $this->assertSame(4, substr_count($html, '<option value="__not_in_list__" >') + substr_count($html, '<option value="__not_in_list__">'));
    }

    public function test_a_saved_product_shows_only_the_boxes_it_uses(): void
    {
        $product = Product::where('digital', 0)->where('auction_product', 0)->firstOrFail();
        $company = Company::firstOrFail();
        $edit = fn () => $this->boxes($this->get(route('products.admin.edit', ['id' => $product->id, 'lang' => 'en']))->assertOk()->getContent());

        DB::table('products')->where('id', $product->id)->update(['marketed_by_id' => $company->id, 'marketed_by_name' => null,
            'manufactured_by_ids' => json_encode([$company->id]), 'manufactured_by_names' => '[]', 'import_by_ids' => '[]', 'import_by_names' => null]);
        $this->assertSame([false, false, false], array_values(array_slice($edit(), 1)));

        DB::table('products')->where('id', $product->id)->update(['manufactured_by_names' => '["Typed Maker"]']);
        $this->assertSame([false, true, false], array_values(array_slice($edit(), 1)));
    }

    public function test_typed_names_are_saved_only_with_not_in_list(): void
    {
        $data = $this->saved(['marketed_by_id' => '__not_in_list__', 'marketed_by_name' => 'Typed',
            'manufactured_by_ids' => ['5', '__not_in_list__'], 'manufactured_by_manual' => 'One, Two', 'import_by_ids' => ['__not_in_list__'], 'import_by_manual' => 'Three']);
        $this->assertSame(['Typed', '[5]', '["One","Two"]', '[]', '["Three"]'],
            [$data['marketed_by_name'], $data['manufactured_by_ids'], $data['manufactured_by_names'], $data['import_by_ids'], $data['import_by_names']]);

        $data = $this->saved(['marketed_by_id' => '', 'marketed_by_name' => 'Hidden', 'manufactured_by_ids' => ['5'],
            'manufactured_by_manual' => 'Hidden', 'import_by_manual' => 'Hidden']);
        $this->assertNull($data['marketed_by_name']);
        $this->assertSame(['[5]', '[]', '[]'], [$data['manufactured_by_ids'], $data['manufactured_by_names'], $data['import_by_names']]);
    }
}
