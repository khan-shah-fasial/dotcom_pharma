<?php

namespace Tests\Feature;

use App\Models\DiscountMaster;
use App\Models\ProductBatch;
use App\Models\User;
use App\Services\MasterPricing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The product form shows every type of Discount Master offer: on the size, on its batch, and in the main list. */
class ProductFormAllDiscountsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
        DB::table('discount_masters')->update(['status' => 0]);
    }

    protected function tearDown(): void
    {
        MasterPricing::bumpVersion();
        parent::tearDown();
    }

    private function offer(string $type, array $data): void
    {
        (new DiscountMaster())->forceFill($data + ['discount_code' => 'QA-' . $type, 'discount_type' => $type, 'applied_on' => 'sku', 'status' => 1])->save();
    }

    public function test_every_type_shows_on_the_size_the_batch_and_the_main_list(): void
    {
        $lot = ProductBatch::where('qty', '>', 0)->where('batch', '!=', '')
            ->whereHas('stock.product', fn ($q) => $q->where('digital', 0)->where('auction_product', 0)->where('variant_product', 1))
            ->orderBy('id')->firstOrFail();
        $stock = $lot->stock;
        $size = ['product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'role_key' => 'pts', 'qty_slab_from' => 5];
        $this->offer('productwise', $size + ['value_type' => 'percent', 'value_percent' => 11]);
        $this->offer('batchwise', $size + ['batch_id' => $lot->id, 'value_type' => 'percent', 'value_percent' => 13]);
        $this->offer('schemewise', $size + ['batch_id' => $lot->id, 'scheme_free_qty' => 2, 'scheme_product_is_same' => 1,
            'sheet_payload' => json_encode(['roles' => [['role_key' => 'pts', 'slabs' => [['qty' => 10, 'free_qty' => 2]]]]])]);
        $bill = ['applied_on' => 'invoice', 'qty_slab_from' => 100, 'qty_slab_to' => 9000];
        $this->offer('amount_wise', $bill + ['value_type' => 'percent', 'value_percent' => 17]);
        $this->offer('couponwise', $bill + ['value_type' => 'flat', 'value_amount' => 50, 'coupon_code' => 'QACODE']);
        $this->offer('pointwise', $bill + ['value_type' => 'flat', 'value_amount' => 19]);

        $product = $stock->product->load('stocks.batches');
        $stock = $product->stocks->firstWhere('id', $stock->id);
        $kinds = ['productwise', 'batchwise', 'schemewise', 'amount_wise', 'couponwise', 'pointwise'];
        $this->assertEqualsCanonicalizing($kinds, array_column(MasterPricing::offersForStock($product, $stock), 'kind'));
        $list = MasterPricing::discountsByVariant($product);
        $this->assertCount(1, $list['groups']);
        $this->assertSame([str_replace('_', ' ', trim($stock->variant))], $list['groups'][0]['variants']);
        $this->assertSame(array_slice($kinds, 0, 3), array_column($list['groups'][0]['offers'], 'kind'));
        $this->assertSame(['', $lot->batch, $lot->batch], array_column($list['groups'][0]['offers'], 'batch'));
        $this->assertEqualsCanonicalizing(array_slice($kinds, 3), array_column($list['bill'], 'kind'));
        $this->assertCount($product->stocks->count() - 1, $list['none']);
        $this->assertEqualsCanonicalizing(array_slice($kinds, 0, 3), array_column(MasterPricing::offersForLot($product, $stock, $lot), 'kind'));

        $page = $this->get(route('products.admin.edit', ['id' => $product->id, 'lang' => 'en']))->assertOk();
        foreach ($kinds as $kind) {
            $page->assertSee('QA-' . $kind, false);
        }
        $tree = json_encode(['trees' => \App\Services\VariationTree::fromProduct($product)['trees']]);
        $cards = $this->post(route('products.sku_combination_edit'), ['id' => $product->id, 'variation_tree' => $tree])->assertOk();
        foreach ($kinds as $kind) {
            $cards->assertSee('size-offer-' . $kind, false);
        }
        $cards->assertSee('QACODE')->assertSee('data-lot-discounts="' . $lot->id . '"', false);
    }

    public function test_a_bill_offer_limited_to_another_size_does_not_show(): void
    {
        $lot = ProductBatch::whereHas('stock.product')->orderBy('id')->firstOrFail();
        $other = ProductBatch::whereHas('stock.product')->where('product_id', '!=', $lot->product_id)->firstOrFail();
        $this->offer('amount_wise', ['product_id' => $other->product_id, 'product_stock_id' => $other->product_stock_id, 'value_type' => 'percent', 'value_percent' => 9]);
        $this->assertSame([], MasterPricing::offersForStock($lot->stock->product, $lot->stock));
        $this->assertCount(1, MasterPricing::offersForStock($other->stock->product, $other->stock));
    }
}
