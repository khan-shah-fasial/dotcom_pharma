<?php

namespace Tests\Feature;

use App\Models\BatchMaster;
use App\Models\OrderDetail;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Deleting a batch or switching it off in Batch / Lot Master stops the shop selling it,
 * and old orders keep their batch. Runs on the local DB inside a transaction.
 */
class BatchMasterDeleteTest extends TestCase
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

    /** A size on sale with one lot that has no master row and that nothing refers to. */
    private function stock(): ProductStock
    {
        $lot = ProductBatch::where('qty', '>', 20)->where('batch', '!=', '')
            ->whereHas('stock.product', fn ($q) => $q->where('digital', 0)->where('auction_product', 0)->where('variant_product', 1))
            ->whereNotIn('product_stock_id', DB::table('batch_masters')->select('product_stock_id'))
            ->whereNotIn('id', DB::table('order_details')->whereNotNull('batch_id')->select('batch_id'))
            ->whereNotIn('id', DB::table('carts')->whereNotNull('batch_id')->select('batch_id'))
            ->whereNotIn('id', DB::table('discount_masters')->whereNotNull('batch_id')->select('batch_id'))
            ->orderBy('id')->firstOrFail();

        return ProductStock::findOrFail($lot->product_stock_id);
    }

    private function add(ProductStock $stock, array $row, int $status = 1)
    {
        return $this->from(route('batch_masters.create'))->post(route('batch_masters.store'), [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'status' => $status,
            'rows' => [$row + ['qty_loaded' => '', 'source_product_batch_id' => '', 'mrp_price' => 50]],
        ]);
    }

    private function added(ProductStock $stock, string $code = 'QA-DEL-1', int $qty = 40): BatchMaster
    {
        $this->add($stock, ['batch_code' => $code, 'qty' => $qty])->assertRedirect(route('batch_masters.index'));

        return BatchMaster::where('product_stock_id', $stock->id)->where('batch_code', $code)->firstOrFail();
    }

    private function orderLine(ProductStock $stock, int $lotId, int $qty): OrderDetail
    {
        $line = OrderDetail::whereHas('order')->whereNotNull('batch_id')->orderBy('id')->firstOrFail()->replicate();
        $line->product_id = $stock->product_id;
        $line->variation = $stock->variant;
        $line->batch_id = $lotId;
        $line->quantity = $qty;
        $line->save();

        return $line;
    }

    private function lotQty(int $id): ?int
    {
        $qty = DB::table('product_batches')->where('id', $id)->value('qty');

        return $qty === null ? null : (int) $qty;
    }

    private function stockQty(ProductStock $stock): int
    {
        return (int) DB::table('product_stocks')->where('id', $stock->id)->value('qty');
    }

    public function test_deleting_an_unused_batch_takes_it_off_sale_and_it_can_be_added_again(): void
    {
        $stock = $this->stock();
        $start = $this->stockQty($stock);
        $row = $this->added($stock);
        $this->assertSame($start + 40, $this->stockQty($stock));

        $this->delete(route('batch_masters.destroy', $row->id))->assertRedirect(route('batch_masters.index'));

        $this->assertNull($this->lotQty($row->source_product_batch_id), 'The lot is still there.');
        $this->assertSame($start, $this->stockQty($stock));
        $this->assertNotNull($row->fresh()->removed_at);
        $this->assertSame(1, DB::table('batch_adjustments')->where('batch_master_id', $row->id)->where('action', 'delete')->where('qty', 40)->count());
        $this->get(route('batch_masters.index', ['batch_code' => 'QA-DEL-1']))->assertOk()->assertDontSee('data-code="QA-DEL-1"', false);
        $this->get(route('batch_masters.edit', $row->id))->assertNotFound();

        // Same code again: the typed quantity goes on sale, once.
        $again = $this->added($stock, 'QA-DEL-1', 25);
        $this->assertSame($row->id, $again->id);
        $this->assertNull($again->removed_at);
        $this->assertSame(25, $this->lotQty($again->source_product_batch_id));
        $this->assertSame($start + 25, $this->stockQty($stock));
    }

    public function test_a_batch_in_an_old_order_keeps_its_record_and_returned_goods_wait_switched_off(): void
    {
        $stock = $this->stock();
        $start = $this->stockQty($stock);
        $row = $this->added($stock);
        $lotId = (int) $row->source_product_batch_id;
        $line = $this->orderLine($stock, $lotId, 3);

        $this->delete(route('batch_masters.destroy', $row->id));
        $this->assertSame(0, $this->lotQty($lotId), 'The lot an order points at must stay, at zero.');
        $this->assertSame('QA-DEL-1', $line->fresh()->batch->batch);
        $this->assertSame($start, $this->stockQty($stock));
        $live = $this->get(route('batch_masters.lookup.stock', ['product_stock_id' => $stock->id]))->json('live_lots');
        $this->assertNotContains($lotId, array_column($live, 'id'));

        // The order is cancelled: the 3 pieces are not sold, they show on the row, switched off.
        product_restock($line->fresh());
        $row->refresh();
        $this->assertSame(0, $this->lotQty($lotId));
        $this->assertSame($start, $this->stockQty($stock));
        $this->assertNull($row->removed_at);
        $this->assertFalse($row->status);
        $this->assertEquals(3, $row->qty);

        // Switched on, exactly those 3 are on sale.
        $this->post(route('batch_masters.update_status'), ['id' => $row->id, 'status' => 1])->assertOk();
        $this->assertSame(3, $this->lotQty($lotId));
        $this->assertSame($start + 3, $this->stockQty($stock));
    }

    public function test_a_kept_batch_added_again_sells_the_typed_quantity_and_keeps_old_details_left_blank(): void
    {
        $stock = $this->stock();
        $this->add($stock, ['batch_code' => 'QA-DEL-2', 'qty' => 40, 'expiry_date' => '2029-06', 'price_pts' => 12.5]);
        $row = BatchMaster::where('batch_code', 'QA-DEL-2')->where('product_stock_id', $stock->id)->firstOrFail();
        $lotId = (int) $row->source_product_batch_id;
        $this->orderLine($stock, $lotId, 1);
        $this->delete(route('batch_masters.destroy', $row->id));

        $this->added($stock, 'QA-DEL-2', 60);
        $this->assertSame(60, $this->lotQty($lotId));
        $this->assertSame('2029-06-30', substr((string) $row->fresh()->getRawOriginal('expiry_date'), 0, 10));
        $this->assertEquals(12.5, $row->fresh()->rolePrice('pts'));
    }

    public function test_a_live_lot_without_a_master_row_can_be_deleted(): void
    {
        $stock = $this->stock();
        $lot = ProductBatch::where('product_stock_id', $stock->id)->firstOrFail();

        $this->deleteJson(route('batch_masters.lots.destroy', $lot->id))->assertOk();

        $this->assertNull($this->lotQty($lot->id));
        $this->assertSame(0, $this->stockQty($stock));
        $kept = BatchMaster::where('product_stock_id', $stock->id)->firstOrFail();
        $this->assertNotNull($kept->removed_at);
        $this->assertEquals($lot->qty, $kept->qty);
        $this->assertSame(strtoupper(trim($lot->batch)), $kept->batch_code);
        $slug = DB::table('products')->where('id', $stock->product_id)->value('slug');
        $this->assertLessThan(500, $this->get(route('product', $slug))->status(), 'The shop page broke after its only batch was deleted.');
    }

    public function test_a_batch_used_by_a_discount_keeps_its_record(): void
    {
        $stock = $this->stock();
        $row = $this->added($stock);
        $discount = (array) DB::table('discount_masters')->first();
        unset($discount['id']);
        DB::table('discount_masters')->insert(['batch_id' => null, 'discount_code' => 'QA-DEL-CODE',
            'sheet_payload' => json_encode(['batch_ids' => [(string) $row->source_product_batch_id]])] + $discount);

        $this->delete(route('batch_masters.destroy', $row->id));
        $this->assertSame(0, $this->lotQty((int) $row->source_product_batch_id));
    }

    public function test_switching_off_stops_the_sale_and_on_puts_the_same_stock_back(): void
    {
        $stock = $this->stock();
        $start = $this->stockQty($stock);
        $row = $this->added($stock);
        $lotId = (int) $row->source_product_batch_id;

        $this->post(route('batch_masters.update_status'), ['id' => $row->id, 'status' => 0]);
        $this->assertSame(0, $this->lotQty($lotId));
        $this->assertEquals(40, $row->fresh()->qty);
        $this->assertSame($start, $this->stockQty($stock));
        $live = collect($this->get(route('batch_masters.lookup.stock', ['product_stock_id' => $stock->id]))->json('live_lots'))->firstWhere('id', $lotId);
        $this->assertEquals(40, $live['qty']);
        $this->assertFalse($live['status']);

        $this->post(route('batch_masters.update_status'), ['id' => $row->id, 'status' => 1]);
        $this->assertSame(40, $this->lotQty($lotId));
        $this->assertSame($start + 40, $this->stockQty($stock));

        // On twice changes nothing.
        $this->post(route('batch_masters.update_status'), ['id' => $row->id, 'status' => 1]);
        $this->assertSame(40, $this->lotQty($lotId));

        // Off from the edit form with a new quantity, then on from the edit form.
        $save = fn ($qty, $loaded, $status) => $this->put(route('batch_masters.update', $row->id), [
            'product_id' => $stock->product_id, 'product_stock_id' => $stock->id, 'batch_code' => $row->batch_code,
            'status' => $status, 'qty' => $qty, 'qty_loaded' => $loaded, 'source_product_batch_id' => $lotId,
        ])->assertSessionHasNoErrors();
        $save(50, 40, 0);
        $this->assertSame(0, $this->lotQty($lotId));
        $this->assertEquals(50, $row->fresh()->qty);
        $save(55, 50, 1);
        $this->assertSame(55, $this->lotQty($lotId));
    }

    public function test_a_new_row_cannot_silently_reuse_a_batch_already_on_sale(): void
    {
        $stock = $this->stock();
        $lot = ProductBatch::where('product_stock_id', $stock->id)->firstOrFail();

        $this->add($stock, ['batch_code' => $lot->batch, 'qty' => 999])->assertRedirect(route('batch_masters.create'));
        $this->assertSame((int) $lot->qty, $this->lotQty($lot->id));
        $this->assertSame(0, BatchMaster::where('product_stock_id', $stock->id)->count());
        // The typed row and its product are still on the screen.
        $this->get(route('batch_masters.create'))->assertSee('value="999"', false)->assertSee('value="' . e($stock->sku) . '"', false);
    }

    public function test_destroy_and_convert_move_the_shop_stock(): void
    {
        Storage::fake('local');
        $stock = $this->stock();
        $start = $this->stockQty($stock);
        $row = $this->added($stock);
        $lotId = (int) $row->source_product_batch_id;
        $destroy = fn ($qty) => $this->post(route('batch_masters.adjust.store', $row->id), [
            'action' => 'destroy', 'qty' => $qty, 'reason' => 'QA', 'biowaste' => UploadedFile::fake()->create('c.pdf', 5),
        ])->assertRedirect(route('batch_masters.adjust'));

        $destroy(10);
        $this->assertSame(30, $this->lotQty($lotId));
        $this->assertTrue($row->fresh()->status);
        $destroy(30);
        $this->assertSame(0, $this->lotQty($lotId));
        $this->assertFalse($row->fresh()->status);
        $this->post(route('batch_masters.update_status'), ['id' => $row->id, 'status' => 1]);
        $this->assertSame($start, $this->stockQty($stock), 'Destroyed goods came back on sale.');

        $old = $this->added($stock, 'QA-CONV-1', 20);
        $this->post(route('batch_masters.adjust.store', $old->id), ['action' => 'convert', 'batch_code' => 'QA-CONV-2', 'qty' => 18])
            ->assertRedirect(route('batch_masters.adjust'));
        $this->assertSame($start + 18, $this->stockQty($stock));
        $this->post(route('batch_masters.update_status'), ['id' => $old->id, 'status' => 1]);
        $this->assertSame($start + 18, $this->stockQty($stock), 'The converted batch is sold twice.');
    }

    public function test_the_buttons_are_on_the_screens(): void
    {
        $row = $this->added($this->stock());
        $this->get(route('batch_masters.index'))->assertOk()->assertSee('bm-delete', false)->assertSee('bm-delete-modal', false);
        $this->get(route('batch_masters.edit', $row->id))->assertOk()->assertSee(route('batch_masters.destroy', $row->id), false);
        $this->get(route('batch_masters.create'))->assertOk()->assertSee('bm-remove-row', false)->assertSee('batch-masters/lots/:lot', false);
    }
}
