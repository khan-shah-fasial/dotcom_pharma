<?php

namespace Tests\Feature;

use App\Models\DiscountMaster;
use App\Models\Product;
use App\Models\User;
use App\Services\BillOffers;
use App\Services\MasterPricing;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Offers on this size": all of a customer's own offers, bulk ones too, and nobody else's. Rolled back. */
class SizeOffersBoxTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;
    const STOCK = 2207;
    const BATCH = 120;
    const CUSTOMER = 956; // PTR

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = '127.0.0.1';
        if (!User::find(self::CUSTOMER) || !DB::table('product_batches')->where('id', self::BATCH)->where('qty', '>', 50)->exists()) {
            $this->markTestSkipped('Sample customer or lot not in this database.');
        }
        DB::table('discount_masters')->update(['status' => 0]);
        DB::table('product_stocks')->where('id', self::STOCK)->update(['min_qty' => 6]);
        MasterPricing::bumpVersion();
    }

    protected function tearDown(): void
    {
        MasterPricing::bumpVersion();
        parent::tearDown();
    }

    private function offer(string $type, array $sheet, array $extra = []): void
    {
        $onSize = in_array($type, ['productwise', 'batchwise', 'schemewise'], true);
        (new DiscountMaster())->forceFill($extra + [
            'discount_code' => 'QA-' . uniqid(), 'discount_type' => $type, 'applied_on' => 'sku', 'status' => 1,
            'product_id' => $onSize ? self::PRODUCT : null, 'product_stock_id' => $onSize ? self::STOCK : null,
            'batch_id' => $type === 'batchwise' ? self::BATCH : null, 'sheet_payload' => json_encode($sheet),
        ])->save();
        MasterPricing::bumpVersion();
    }

    private function roles(array $byRole): array
    {
        return ['roles' => array_map(fn ($role, $slabs) => ['role_key' => $role, 'slabs' => $slabs], array_keys($byRole), $byRole)];
    }

    private function percent(int $qty, float $percent): array
    {
        return ['qty' => $qty, 'value_type' => 'percent', 'percent' => $percent];
    }

    /** @return string[] */
    private function seenBy(?int $userId): array
    {
        $userId ? $this->actingAs(User::findOrFail($userId)) : auth()->logout();
        $offers = MasterPricing::customerOffers(Product::with('stocks.batches')->findOrFail(self::PRODUCT))[self::STOCK];

        // Saved wording may use its own capitals ("OFF").
        return array_map(fn ($offer) => str_ireplace([' off', ' free'], [' off', ' free'], $offer['text']) . ' | ' . $offer['when'], $offers);
    }

    public function test_each_customer_sees_all_their_own_offers_and_nobody_elses(): void
    {
        $this->offer('productwise', $this->roles(['pts' => [$this->percent(480, 9)], 'ptr' => [$this->percent(240, 2)], 'customer' => [$this->percent(1, 3)]]));
        $this->offer('batchwise', $this->roles(['ptr' => [['qty' => 300, 'value_type' => 'percent', 'percent' => 7]]]));
        $this->offer('schemewise', $this->roles(['ptr' => [['qty' => 100, 'free_qty' => 5], ['qty' => 50, 'free_qty' => 2]]]));
        $lot = DB::table('product_batches')->where('id', self::BATCH)->value('batch');

        $this->assertSame(['2% off | Buy 240 or more', '7% off | Buy 300 or more · Batch ' . $lot,
            'Get 2 free | Buy 50 or more', 'Get 5 free | Buy 100 or more'], $this->seenBy(self::CUSTOMER));
        // The public's 3% starts at 1, but the smallest order is 6.
        $this->assertSame(['3% off | Buy 6 or more'], $this->seenBy(null));
    }

    public function test_what_the_box_says_is_what_the_price_rules_give(): void
    {
        $this->offer('productwise', $this->roles(['ptr' => [$this->percent(1, 1), $this->percent(4, 2), $this->percent(240, 5)]]));
        // At the smallest order of 6 the 4+ slab is charged, so the 1+ slab is never reached.
        $this->assertSame(['2% off | Buy 6 or more', '5% off | Buy 240 or more'], $this->seenBy(self::CUSTOMER));

        $product = Product::with('stocks.batches')->findOrFail(self::PRODUCT);
        $stock = $product->stocks->firstWhere('id', self::STOCK);
        $lot = $stock->batches->firstWhere('id', self::BATCH);
        foreach ([6 => 2, 239 => 2, 240 => 5] as $qty => $percent) {
            $this->assertEqualsWithDelta($percent, resolvePrice($product, $stock, $lot, $qty)['discount_percent'], 0.001, "At $qty");
        }
    }

    public function test_bill_offers_say_up_to_when_the_amount_is_a_maximum(): void
    {
        $slab = fn ($from, $to, $cap = null) => ['amounts' => [['slab' => $cap, 'from' => $from, 'to' => $to, 'value_type' => 'percent', 'percent' => 5]]];
        $this->offer('amount_wise', $slab(null, null, 25000));
        $this->offer('amount_wise', $slab(500, null));
        $this->offer('couponwise', $slab(100, 900), ['coupon_code' => 'QACODE']);
        $seen = str_replace("\u{a0}", ' ', implode("\n", $this->seenBy(null)));

        $this->assertStringContainsString('5% off your bill | Bills up to', $seen);
        $this->assertMatchesRegularExpression('/5% off your bill \| Bills of .*500.* or more/', $seen);
        $this->assertMatchesRegularExpression('/Code QACODE \| Bills from .*100.* - .*900/', $seen);

        // The billing rule agrees: with only the first offer, small bills get it and bigger ones do not.
        DB::table('discount_masters')->where('discount_code', 'like', 'QA-%')->orderByDesc('id')->limit(2)->update(['status' => 0]);
        $line = fn ($price) => [['product_id' => self::PRODUCT, 'variation' => '100ml', 'price' => $price, 'quantity' => 1, 'owner_id' => 1]];
        $this->assertGreaterThan(0, BillOffers::amountwise($line(1000)));
        $this->assertEquals(0, BillOffers::amountwise($line(30000)));
    }

    public function test_the_page_shows_the_box_only_when_there_is_an_offer(): void
    {
        $page = '/product/' . Product::findOrFail(self::PRODUCT)->slug;
        $this->get($page)->assertOk()->assertDontSee('Offers on this size');
        $this->offer('productwise', $this->roles(['customer' => [$this->percent(100, 3)], 'pts' => [$this->percent(480, 9)]]));
        $this->get($page)->assertOk()->assertSee('Offers on this size')->assertSee('Buy 100 or more')->assertDontSee('9% off');
    }

    public function test_short_money_only_drops_empty_decimals(): void
    {
        foreach (['₹' => ['INR', 1], '¥' => ['JPY', 1], '$' => ['USD', 1]] as $symbol => [$code, $rate]) {
            session(['currency_code' => $code, 'currency_exchange_rate' => $rate, 'currency_symbol' => $symbol]);
            foreach ([25000 => '25000', 3 => '3', 100 => '100'] as $value => $digits) {
                $this->assertSame($digits, preg_replace('/\D/', '', MasterPricing::shortMoney($value)), $code);
            }
            $this->assertStringContainsString('5', substr(MasterPricing::shortMoney(2.5), -3));
        }
    }

    public function test_the_page_opens_on_a_size_that_has_a_price_and_stock(): void
    {
        $product = \App\Models\Product::where('variant_product', 1)->where('published', 1)->where('auction_product', 0)
            ->has('stocks', '>=', 3)->with('stocks.batches')->orderBy('id')->get()
            ->first(fn ($product) => $product->stocks->where('is_hidden', 0)
                ->filter(fn ($stock) => valid_batches_for_stock($stock)->isNotEmpty() && (float) (resolveLowestListingPriceForStock($product, $stock, 1)['sale_price'] ?? 0) > 0)->count() >= 3);
        $cheapest = getLowestPriceStock($product);
        $none = json_encode(array_fill_keys(\App\Services\MasterPricing::PRICE_LISTS, 0));
        \Illuminate\Support\Facades\DB::table('product_batches')->where('product_stock_id', $cheapest->id)->update(['role_price' => $none]);
        \Illuminate\Support\Facades\DB::table('product_stocks')->where('id', $cheapest->id)->update(['role_price' => $none, 'price' => 0]);
        \App\Services\MasterPricing::bumpVersion();

        $opens = getLowestPriceStock($product->fresh()->load('stocks.batches'));
        $this->assertNotSame($cheapest->id, $opens->id);
        $this->assertGreaterThan(0, resolveLowestListingPriceForStock($product, $opens, 1)['sale_price']);

        // The request the page itself makes to pick its first size.
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $picked = $this->post(route('products.lowest_price_variant_batch'), ['id' => $product->id])->assertOk()->json();
        $this->assertTrue($picked['success']);
        $this->assertNotSame($cheapest->id, $picked['product_stock_id']);
        $this->assertGreaterThan(0, $picked['price']);

        // Now that size sells out: the page moves on to one that can be bought.
        \Illuminate\Support\Facades\DB::table('product_batches')->where('product_stock_id', $picked['product_stock_id'])->update(['qty' => 0]);
        $next = $this->post(route('products.lowest_price_variant_batch'), ['id' => $product->id])->assertOk()->json();
        $this->assertNotContains($next['product_stock_id'], [$cheapest->id, $picked['product_stock_id']]);
        $this->assertGreaterThan(0, $next['price']);
    }
}
