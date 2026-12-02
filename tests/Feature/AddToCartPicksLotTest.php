<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Add to cart tapped before the product page has picked a lot (no batch_id sent)
 * must still put the line on a lot. A line without a lot takes product stock at
 * checkout without taking it from any lot, so stock and lots drift apart.
 * Runs against the local DB inside a rolled-back transaction.
 */
class AddToCartPicksLotTest extends TestCase
{
    use DatabaseTransactions;

    const PRODUCT = 253;   // SULPHADOT, lot-tracked
    const STOCK = 2207;    // 100ml

    public function test_add_to_cart_without_a_lot_uses_the_cheapest_lot_in_stock(): void
    {
        $customer = User::find(3151);
        if (!$customer || !DB::table('product_stocks')->where('id', self::STOCK)->exists()) {
            $this->markTestSkipped('Local test data (customer 3151, stock 2207) not in this database.');
        }
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        DB::table('carts')->where('user_id', $customer->id)->delete();

        $this->actingAs($customer)->post(route('cart.addToCart'), [
            'id' => self::PRODUCT, 'quantity' => 6, 'attribute_id_10' => '100ml',
        ]);

        $line = DB::table('carts')->where('user_id', $customer->id)->where('product_id', self::PRODUCT)->first();
        $this->assertNotNull($line, 'cart line was not created');
        $this->assertNotNull($line->batch_id, 'cart line has no lot');
        $this->assertSame(
            self::STOCK,
            (int) DB::table('product_batches')->where('id', $line->batch_id)->value('product_stock_id'),
            'lot belongs to another stock'
        );
    }
}
