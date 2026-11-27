<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Group;
use App\Models\Product;
use App\Models\TaxMaster;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Category / Group / Brand / Company masters: form validation and
 * "still in use" delete guards. Runs against the local DB inside a
 * transaction, so nothing it writes is kept.
 */
class ProductMasterGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables([
            'HTTP_HOST' => '127.0.0.1:8000',
            'SERVER_NAME' => '127.0.0.1',
            'SERVER_PORT' => '8000',
        ]);
    }

    private function admin(): User
    {
        $admin = User::where('user_type', 'admin')->first();
        $this->assertNotNull($admin, 'An admin user is required for this test.');

        return $admin;
    }

    private function lastFlash(): string
    {
        $messages = collect(session('flash_notification', collect()))->toArray();
        $last = end($messages);

        return is_array($last) ? (string) ($last['message'] ?? '') : (string) optional($last)->message;
    }

    private function categoryPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'QA Sync Category',
            'parent_id' => '0',
            'order_level' => '',
            'digital' => 0,
            'lang' => env('DEFAULT_LANGUAGE', 'en'),
        ], $overrides);
    }

    public function test_master_forms_render_with_name_limit(): void
    {
        $lang = env('DEFAULT_LANGUAGE', 'en');
        $category = Category::firstOrFail();
        $brand = Brand::firstOrFail();
        $pages = [
            route('categories.create'),
            route('categories.edit', ['id' => $category->id, 'lang' => $lang]),
            route('groups.create'),
            route('brands.create'),
            route('brands.edit', ['id' => $brand->id, 'lang' => $lang]),
        ];

        foreach ($pages as $url) {
            $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('maxlength="50"', false);
        }
    }

    public function test_category_name_is_required_and_capped_at_50(): void
    {
        $before = Category::count();

        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload(['name' => '  ']));
        $this->assertStringContainsString('name is required', $this->lastFlash());

        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload(['name' => str_repeat('A', 51)]));
        $this->assertStringContainsString('at most 50', $this->lastFlash());

        $this->assertSame($before, Category::count());
    }

    public function test_category_rejects_duplicate_sibling_name_and_self_parent(): void
    {
        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload());
        $category = Category::where('name', 'QA Sync Category')->firstOrFail();
        $this->assertMatchesRegularExpression('/^qa-sync-category-[a-z0-9]{5}$/i', $category->slug);

        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload(['name' => 'qa sync category ']));
        $this->assertStringContainsString('already exists under the same parent', $this->lastFlash());
        $this->assertSame(1, Category::where('name', 'QA Sync Category')->count());

        $this->actingAs($this->admin())->put(route('categories.update', $category->id), $this->categoryPayload(['parent_id' => $category->id]));
        $this->assertStringContainsString('cannot be placed under itself', $this->lastFlash());
    }

    public function test_category_update_rejects_slug_used_by_another_category(): void
    {
        $other = Category::whereNotNull('slug')->where('slug', '!=', '')->firstOrFail();
        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload());
        $category = Category::where('name', 'QA Sync Category')->firstOrFail();

        $this->actingAs($this->admin())->put(route('categories.update', $category->id), $this->categoryPayload(['slug' => strtoupper($other->slug)]));
        $this->assertStringContainsString('slug is already used', $this->lastFlash());

        $this->actingAs($this->admin())->put(route('categories.update', $category->id), $this->categoryPayload(['slug' => ' My QA slug!! ']));
        $this->assertSame('my-qa-slug', $category->fresh()->slug);
    }

    public function test_category_in_use_is_not_deleted_but_unused_one_is(): void
    {
        $used = Product::where('category_id', '>', 0)->value('category_id');
        $this->actingAs($this->admin())->get(route('categories.destroy', $used));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Category::find($used));

        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload());
        $fresh = Category::where('name', 'QA Sync Category')->firstOrFail();
        $this->actingAs($this->admin())->get(route('categories.destroy', $fresh->id));
        $this->assertNull(Category::find($fresh->id));
    }

    public function test_category_named_in_a_tax_rule_is_not_deleted(): void
    {
        $this->actingAs($this->admin())->post(route('categories.store'), $this->categoryPayload());
        $category = Category::where('name', 'QA Sync Category')->firstOrFail();

        DB::table('tax_masters')->insert([
            'kind' => 'taxable',
            'tax_code' => 'QA-SYNC-T1',
            'applied_on_category' => TaxMaster::encodeAppliedItems([['id' => $category->id, 'label' => $category->name]]),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(1, TaxMaster::countAppliedTo('category', $category->id));
        $this->assertSame(0, TaxMaster::countAppliedTo('category', $category->id . '0'));

        $this->actingAs($this->admin())->get(route('categories.destroy', $category->id));
        $this->assertStringContainsString('tax master rows', $this->lastFlash());
        $this->assertNotNull(Category::find($category->id));
    }

    public function test_group_validation_and_delete_guard(): void
    {
        $payload = ['name' => 'QA Sync Group', 'parent_id' => '0', 'digital' => 0, 'lang' => env('DEFAULT_LANGUAGE', 'en')];

        $this->actingAs($this->admin())->post(route('groups.store'), array_merge($payload, ['name' => str_repeat('G', 51)]));
        $this->assertStringContainsString('at most 50', $this->lastFlash());

        // A missing parent_id used to crash on $parent->level.
        $this->actingAs($this->admin())->post(route('groups.store'), array_diff_key($payload, ['parent_id' => 1]));
        $group = Group::where('name', 'QA Sync Group')->firstOrFail();
        $this->assertSame(0, (int) $group->parent_id);

        $product = Product::firstOrFail();
        DB::table('product_groups')->insert(['product_id' => $product->id, 'group_id' => $group->id]);

        $this->actingAs($this->admin())->get(route('groups.destroy', $group->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Group::find($group->id));

        DB::table('product_groups')->where('group_id', $group->id)->delete();
        $this->actingAs($this->admin())->get(route('groups.destroy', $group->id));
        $this->assertNull(Group::find($group->id));
    }

    public function test_brand_duplicate_name_and_delete_guard(): void
    {
        $existing = Brand::firstOrFail();
        $before = Brand::count();

        $this->actingAs($this->admin())->post(route('brands.store'), ['name' => ' ' . strtoupper($existing->name) . ' ']);
        $this->assertStringContainsString('already exists', $this->lastFlash());
        $this->assertSame($before, Brand::count());

        $usedBrand = Product::where('brand_id', '>', 0)->value('brand_id');
        $productCount = Product::where('brand_id', $usedBrand)->count();
        $this->actingAs($this->admin())->get(route('brands.destroy', $usedBrand));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Brand::find($usedBrand));
        $this->assertSame($productCount, Product::where('brand_id', $usedBrand)->count());
    }

    public function test_company_used_only_as_product_manufacturer_is_not_deleted(): void
    {
        $companyId = DB::table('companies')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))->from('products')
                    ->whereRaw("FIND_IN_SET(companies.id, REPLACE(REPLACE(REPLACE(products.manufactured_by_ids, '[', ''), ']', ''), '\"', ''))");
            })
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('products')->whereColumn('products.marketed_by_id', 'companies.id'))
            ->value('id');

        if (!$companyId) {
            $this->markTestSkipped('No manufacturer-only company in this database.');
        }

        $this->actingAs($this->admin())->delete(route('companies.destroy', $companyId));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Company::find($companyId));
    }
}
