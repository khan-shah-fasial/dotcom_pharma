<?php

namespace Tests\Feature;

use App\Models\BatchMaster;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Batch / Lot Master is where a lot is added and changed. Saving a batch there makes or updates the
 * lot the shop sells from, and the master row shows that lot's real stock.
 * Runs on the local DB inside a transaction.
 */
class BatchMasterMakesTheLotTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
        Notification::fake();
        if (!BatchMaster::extendedColumnsReady()) {
            $this->markTestSkipped('Batch / Lot Master columns are not in this database.');
        }
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    /** A size on sale with one lot, and no Batch / Lot Master row yet. */
    private function stock(): ProductStock
    {
        $lot = ProductBatch::where('qty', '>', 20)->whereNotNull('batch')
            ->whereHas('stock.product', fn ($q) => $q->where('digital', 0)->where('auction_product', 0)->where('variant_product', 1))
            ->whereNotIn('product_stock_id', DB::table('batch_masters')->select('product_stock_id'))
            ->orderBy('id')->firstOrFail();

        return ProductStock::findOrFail($lot->product_stock_id);
    }

    private function lots(int $stockId)
    {
        return DB::table('product_batches')->where('product_stock_id', $stockId)->orderBy('id')->get();
    }

    private function row(array $values): array
    {
        return $values + [
            'batch_code' => '', 'manufacturing_date' => '', 'expiry_date' => '', 'qty' => 0, 'qty_loaded' => '',
            'free_qty' => '', 'mrp_price' => '', 'source_product_batch_id' => '', 'source_coa' => '',
            'price_pts' => '', 'price_ptr' => '', 'price_ptd' => '', 'price_gov' => '', 'price_expo' => '', 'price_customer' => '',
        ];
    }

    public function test_a_new_batch_saved_in_batch_master_becomes_a_lot_the_shop_sells_from(): void
    {
        $stock = $this->stock();
        $before = $this->lots($stock->id);
        $stockQty = (int) $before->sum('qty');

        $this->post(route('batch_masters.store'), [
            'product_id' => $stock->product_id,
            'product_stock_id' => $stock->id,
            'status' => 1,
            'rows' => [$this->row([
                'batch_code' => 'qa-new-lot-1', 'manufacturing_date' => '2026-11', 'expiry_date' => '2028-10',
                'qty' => 500, 'mrp_price' => 150, 'price_pts' => 100, 'price_ptr' => 110.5,
            ])],
        ])->assertSessionHasNoErrors()->assertRedirect(route('batch_masters.index'));

        $lot = DB::table('product_batches')->where('product_stock_id', $stock->id)->where('batch', 'QA-NEW-LOT-1')->first();
        $this->assertNotNull($lot, 'Batch / Lot Master did not make the lot.');
        $this->assertSame(500, (int) $lot->qty);
        $this->assertEquals(150, (float) $lot->mrp_price);
        $this->assertSame('2026-11-01', (string) $lot->manufacturing_date);
        $this->assertSame('2028-10-31', (string) $lot->product_exp_date);
        $prices = json_decode($lot->role_price, true);
        $this->assertEquals(100, $prices['pts']);
        $this->assertEquals(110.5, $prices['ptr']);
        $this->assertSame(['pts', 'ptr', 'ptd', 'gov', 'expo', 'customer'], array_keys($prices));

        // The other lots are untouched and the size's stock is the sum of its lots.
        $this->assertEquals($before->all(), $this->lots($stock->id)->where('id', '!=', $lot->id)->values()->all());
        $this->assertSame($stockQty + 500, (int) DB::table('product_stocks')->where('id', $stock->id)->value('qty'));

        // The master row is tied to the lot, and Add Order can now pick it.
        $master = BatchMaster::where('product_stock_id', $stock->id)->where('batch_code', 'QA-NEW-LOT-1')->firstOrFail();
        $this->assertSame((int) $lot->id, (int) $master->source_product_batch_id);
        $found = collect($this->get(route('orders.create.products', ['q' => $stock->sku]))->assertOk()->json())
            ->flatMap(fn ($product) => $product['stocks'])->where('id', $stock->id)->flatMap(fn ($size) => $size['batches']);
        $this->assertTrue($found->contains('id', $lot->id), 'The new lot is not offered on Add Order.');
    }

    public function test_changing_a_saved_batch_updates_its_lot_and_keeps_sales_made_meanwhile(): void
    {
        $stock = $this->stock();
        $lot = ProductBatch::where('product_stock_id', $stock->id)->orderBy('id')->firstOrFail();
        $shown = (int) $lot->qty;

        // First save from the screen: the row adopts the lot that is already there.
        $this->post(route('batch_masters.store'), [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'status' => 1,
            'rows' => [$this->row([
                'batch_code' => $lot->batch, 'qty' => $shown, 'qty_loaded' => $shown, 'mrp_price' => $lot->mrp_price,
                'source_product_batch_id' => $lot->id,
            ])],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('product_batches')->where('product_stock_id', $stock->id)->count(), 'A second lot was made for a batch that already had one.');
        $this->assertSame($shown, (int) $lot->fresh()->qty);
        $master = BatchMaster::where('product_stock_id', $stock->id)->firstOrFail();
        $this->assertSame((int) $lot->id, (int) $master->source_product_batch_id);

        // A sale takes 5 while the edit screen (showing the old stock) is still open.
        $sold = $lot->fresh();
        $sold->qty = $shown - 5;
        $sold->save();
        $this->assertEquals($shown - 5, (float) $master->fresh()->qty, 'The master row does not show the stock left after a sale.');

        // The screen adds 100 to what it showed, sets an expiry, a new MRP and a PTS price.
        $this->put(route('batch_masters.update', $master->id), [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'batch_code' => $master->batch_code,
            'status' => 1, 'qty' => $shown + 100, 'qty_loaded' => $shown, 'expiry_date' => '2029-06',
            'mrp_price' => 321, 'price_pts' => 77.5, 'source_product_batch_id' => $lot->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('batch_masters.index'));

        $after = DB::table('product_batches')->where('id', $lot->id)->first();
        $this->assertSame($shown - 5 + 100, (int) $after->qty, 'The stock typed in Batch / Lot Master did not reach the lot, or the sale was lost.');
        $this->assertSame('2029-06-30', (string) $after->product_exp_date);
        $this->assertEquals(321, (float) $after->mrp_price);
        $this->assertEquals(77.5, json_decode($after->role_price, true)['pts']);
        $this->assertEquals($shown - 5 + 100, (float) $master->fresh()->qty);
        $this->assertSame($shown - 5 + 100, (int) DB::table('product_stocks')->where('id', $stock->id)->value('qty'));

        // Saving again with nothing changed moves nothing, and a blank month or MRP wipes nothing.
        $this->put(route('batch_masters.update', $master->id), [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'batch_code' => $master->batch_code,
            'status' => 1, 'qty' => $shown + 95, 'qty_loaded' => $shown + 95, 'expiry_date' => '', 'mrp_price' => '',
        ])->assertSessionHasNoErrors();
        $this->assertEquals((array) $after, (array) DB::table('product_batches')->where('id', $lot->id)->first(['*']) + [], 'A save with no change altered the lot.');
    }

    public function test_an_inactive_or_removed_batch_never_makes_a_lot(): void
    {
        $stock = $this->stock();
        $count = $this->lots($stock->id)->count();

        $this->post(route('batch_masters.store'), [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'status' => 0,
            'rows' => [$this->row(['batch_code' => 'QA-OFF-1', 'qty' => 40, 'mrp_price' => 10])],
        ])->assertSessionHasNoErrors();

        $this->assertSame($count, $this->lots($stock->id)->count());
        $this->assertFalse(DB::table('product_batches')->where('batch', 'QA-OFF-1')->exists());
    }
}
