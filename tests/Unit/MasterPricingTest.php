<?php

namespace Tests\Unit;

use App\Models\BusinessSetting;
use App\Models\DiscountMaster;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\MasterPricing;
use Tests\TestCase;

/** No database: settings, discount rows and customer types are injected. */
class MasterPricingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->settings([]);
        $this->setStatic('discountRows', collect());
        $this->setStatic('typeByUser', []);
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('pricing_user');
        $this->setStatic('discountRows', null);
        $this->setStatic('typeByUser', []);
        parent::tearDown();
    }

    private function settings(array $values): void
    {
        $rows = collect($values)->map(function ($value, $type) {
            $s = new BusinessSetting();
            $s->type = $type;
            $s->value = $value;

            return $s;
        })->values();
        app()->instance('business_settings.loaded', $rows);
    }

    private function setStatic(string $name, $value): void
    {
        $prop = new \ReflectionProperty(MasterPricing::class, $name);
        $prop->setAccessible(true);
        $prop->setValue(null, $value);
    }

    private function customer(int $id, ?string $type, ?string $subtype = null): User
    {
        $user = new User();
        $user->id = $id;
        $user->user_type = 'customer';
        $user->user_subtype = $subtype;
        $types = (new \ReflectionProperty(MasterPricing::class, 'typeByUser'));
        $types->setAccessible(true);
        $map = $types->getValue();
        $map[$id] = $type;
        $types->setValue(null, $map);

        return $user;
    }

    private function discount(array $attrs, array $sheet = []): DiscountMaster
    {
        $row = new DiscountMaster();
        $row->forceFill(array_merge(['id' => 1, 'status' => 1], $attrs));
        $row->setRawAttributes(array_merge($row->getAttributes(), ['sheet_payload' => json_encode($sheet)]));

        return $row;
    }

    private function goods(): array
    {
        $product = new Product();
        $product->forceFill(['id' => 5, 'category_id' => 7, 'group_id' => 9]);
        $stock = new ProductStock();
        $stock->forceFill(['id' => 50, 'product_id' => 5]);
        $batch = new ProductBatch();
        $batch->forceFill(['id' => 500, 'product_stock_id' => 50, 'batch' => 'L1', 'product_exp_date' => now()->addYear()->toDateString()]);

        return [$product, $stock, $batch];
    }

    public function test_customer_type_picks_price_list_with_defaults(): void
    {
        $this->assertSame('ptr', MasterPricing::roleFor($this->customer(1, 'Retailer', 'pts')));
        $this->assertSame('ptd', MasterPricing::roleFor($this->customer(2, 'Distributor')));
        $this->assertSame('gov', MasterPricing::roleFor($this->customer(3, 'Govt.Institutes')));
    }

    public function test_setting_overrides_default_and_use_role_falls_back(): void
    {
        $this->settings([
            MasterPricing::settingKey('Retailer') => 'pts',
            MasterPricing::settingKey('Hospital') => 'role',
        ]);

        $this->assertSame('pts', MasterPricing::roleFor($this->customer(1, 'Retailer')));
        $this->assertSame('ptd', MasterPricing::roleFor($this->customer(2, 'Hospital', 'ptd')));
    }

    public function test_no_customer_type_keeps_approval_role(): void
    {
        $this->assertSame('ptr', MasterPricing::roleFor($this->customer(1, null, 'ptr')));
        $this->assertSame('customer', MasterPricing::roleFor($this->customer(2, '')));
        $this->assertSame('ptr', MasterPricing::roleFor($this->customer(3, 'Some custom type', 'ptr')));
    }

    public function test_productwise_percent_for_matching_role_and_slab(): void
    {
        [$product, $stock, $batch] = $this->goods();
        app()->instance('pricing_user', $this->customer(1, 'Retailer'));
        $this->setStatic('discountRows', collect([
            $this->discount(['discount_type' => 'productwise', 'product_stock_id' => 50], [
                'roles' => [
                    ['role_key' => 'ptr', 'slabs' => [
                        ['qty' => 1, 'value_type' => 'percent', 'percent' => 5],
                        ['qty' => 10, 'value_type' => 'percent', 'percent' => 10],
                    ]],
                    ['role_key' => 'pts', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 50]]],
                ],
            ]),
        ]));

        $this->assertEqualsWithDelta(95.0, MasterPricing::bestDiscount($product, $stock, $batch, 1, 100)['price'], 0.0001);
        $this->assertEqualsWithDelta(90.0, MasterPricing::bestDiscount($product, $stock, $batch, 12, 100)['price'], 0.0001);
    }

    public function test_other_role_customer_or_sku_gets_nothing(): void
    {
        [$product, $stock, $batch] = $this->goods();
        app()->instance('pricing_user', $this->customer(1, 'Retailer'));
        $this->setStatic('discountRows', collect([
            $this->discount(['id' => 1, 'discount_type' => 'productwise', 'product_stock_id' => 50],
                ['roles' => [['role_key' => 'pts', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 50]]]]]),
            $this->discount(['id' => 2, 'discount_type' => 'productwise', 'product_stock_id' => 51],
                ['roles' => [['role_key' => 'ptr', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 50]]]]]),
            $this->discount(['id' => 3, 'discount_type' => 'productwise', 'customer_id' => 99], [
                'same_discount' => true,
                'roles' => [['role_key' => '', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 50]]]],
            ]),
        ]));

        $this->assertNull(MasterPricing::bestDiscount($product, $stock, $batch, 1, 100));
    }

    public function test_batchwise_needs_the_lot_and_flat_amount_is_per_unit(): void
    {
        [$product, $stock, $batch] = $this->goods();
        app()->instance('pricing_user', $this->customer(1, 'Retailer'));
        $this->setStatic('discountRows', collect([
            $this->discount(['discount_type' => 'batchwise', 'product_stock_id' => 50, 'batch_id' => 500],
                ['roles' => [['role_key' => 'ptr', 'slabs' => [['qty' => 1, 'value_type' => 'flat', 'amount' => 12]]]]]),
        ]));

        $this->assertEqualsWithDelta(88.0, MasterPricing::bestDiscount($product, $stock, $batch, 3, 100)['price'], 0.0001);
        $this->assertNull(MasterPricing::bestDiscount($product, $stock, null, 3, 100));

        $otherLot = clone $batch;
        $otherLot->id = 501;
        $otherLot->batch = 'L2';
        $this->assertNull(MasterPricing::bestDiscount($product, $stock, $otherLot, 3, 100));
    }

    public function test_category_and_customer_rows_apply_and_lowest_wins(): void
    {
        [$product, $stock, $batch] = $this->goods();
        app()->instance('pricing_user', $this->customer(42, 'Retailer'));
        $this->setStatic('discountRows', collect([
            $this->discount(['id' => 1, 'discount_type' => 'productwise', 'category_id' => 7], [
                'same_discount' => true,
                'roles' => [['role_key' => 'ptr', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 4]]]],
            ]),
            $this->discount(['id' => 2, 'discount_type' => 'productwise', 'customer_id' => 42], [
                'same_discount' => true,
                'roles' => [['role_key' => '', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 8]]]],
            ]),
        ]));

        $best = MasterPricing::bestDiscount($product, $stock, $batch, 1, 200);
        $this->assertEqualsWithDelta(184.0, $best['price'], 0.0001);
        $this->assertSame(2, $best['discount_id']);
        $this->assertStringContainsString('_u42', MasterPricing::cacheScope());
    }

    public function test_legacy_columns_without_sheet(): void
    {
        [$product, $stock, $batch] = $this->goods();
        app()->instance('pricing_user', $this->customer(1, 'Distributor'));
        $this->setStatic('discountRows', collect([
            $this->discount([
                'discount_type' => 'productwise', 'product_stock_id' => 50, 'role_key' => 'ptd',
                'qty_slab_from' => 5, 'value_type' => 'percent', 'value_percent' => 20,
            ]),
        ]));

        $this->assertNull(MasterPricing::bestDiscount($product, $stock, $batch, 4, 100));
        $this->assertEqualsWithDelta(80.0, MasterPricing::bestDiscount($product, $stock, $batch, 5, 100)['price'], 0.0001);
    }

    /** The goods with an old 5% product discount and an old 10% lot discount saved on them. */
    private function goodsWithOldDiscounts(): array
    {
        [$product, $stock, $batch] = $this->goods();
        $product->forceFill(['discount' => 5, 'discount_type' => 'percent', 'auction_product' => 0, 'wholesale_product' => 0]);
        $stock->setRelation('wholesalePrices', collect());
        $batch->forceFill([
            'role_price' => json_encode(['pts' => 100]), 'qty' => 1000,
            'discount' => 10, 'discount_type' => 'percent', 'discount_active' => 1,
        ]);
        $batch->setRelation('stock', $stock);
        app()->instance('pricing_user', $this->customer(42, null, 'pts'));

        return [$product, $stock, $batch];
    }

    public function test_old_product_and_lot_discounts_do_not_change_the_price(): void
    {
        [$product, $stock, $batch] = $this->goodsWithOldDiscounts();

        $price = resolvePrice($product, $stock, $batch, 1);

        $this->assertEqualsWithDelta(100, $price['before_productandbatch_discount'], 0.001);
        $this->assertEqualsWithDelta(100, $price['sale_price'], 0.001);
        $this->assertEqualsWithDelta(0, $price['product_discount_percent'] + $price['batch_discount_percent'], 0.001);
        $this->assertFalse($price['has_batch_offer']);

        config(['app.legacy_discounts' => true]);
        $this->assertEqualsWithDelta(90, resolvePrice($product, $stock, $batch, 1)['sale_price'], 0.001);
    }

    public function test_discount_master_offer_is_labelled_by_its_own_type(): void
    {
        [$product, $stock, $batch] = $this->goodsWithOldDiscounts();
        $slab = ['roles' => [['role_key' => 'pts', 'slabs' => [['qty' => 1, 'value_type' => 'percent', 'percent' => 3]]]]];

        foreach (['productwise' => [3, 0], 'batchwise' => [0, 3]] as $type => [$productPercent, $batchPercent]) {
            $this->setStatic('discountRows', collect([
                $this->discount(['discount_type' => $type, 'product_stock_id' => 50, 'batch_id' => $type === 'batchwise' ? 500 : null], $slab),
            ]));
            $price = resolvePrice($product, $stock, $batch, 1);

            $this->assertEqualsWithDelta(97, $price['sale_price'], 0.001, $type);
            $this->assertEqualsWithDelta($productPercent, $price['product_discount_percent'], 0.001, $type);
            $this->assertEqualsWithDelta($batchPercent, $price['batch_discount_percent'], 0.001, $type);
            $this->assertSame($type === 'batchwise', $price['has_batch_offer'], $type);
        }
    }

    public function test_typed_order_rate_gets_the_discount_master_offer(): void
    {
        [$product, $stock, $batch] = $this->goodsWithOldDiscounts();
        $this->setStatic('discountRows', collect([
            $this->discount(['discount_type' => 'productwise', 'product_stock_id' => 50],
                ['roles' => [['role_key' => 'pts', 'slabs' => [['qty' => 10, 'value_type' => 'percent', 'percent' => 3]]]]]),
        ]));
        $method = new \ReflectionMethod(\App\Services\OrderPlacementService::class, 'discountBackendBasePrice');
        $method->setAccessible(true);
        $rate = fn (int $qty) => $method->invoke(app(\App\Services\OrderPlacementService::class), $product, $batch, $qty, 200.0,
            resolvePrice($product, $stock, $batch, $qty), $stock);

        $this->assertEqualsWithDelta(200, $rate(9), 0.001);
        $this->assertEqualsWithDelta(194, $rate(10), 0.001);
    }
}
