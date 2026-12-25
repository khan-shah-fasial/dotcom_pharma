<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\OrderDeliveryStatusService;
use App\Services\OrderPlacementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Cancel puts stock back exactly once, finds the stock through the order's
 * batch even after the variant label was renamed, and never restocks goods
 * that were already delivered. Places real orders through the admin order
 * code inside a transaction (rolled back); mail, notifications and the
 * delivery SMS are switched off so nothing leaves the machine.
 */
class OrderCancelRestockTest extends TestCase
{
    use DatabaseTransactions;

    private ProductBatch $batch;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        Mail::fake();
        Notification::fake();
        // otp_system is on locally: keep the real delivery-status SMS from firing.
        DB::table('sms_templates')->where('identifier', 'delivery_status_change')->update(['status' => 0]);
        Auth::setUser(User::where('user_type', 'admin')->firstOrFail());

        $batch = ProductBatch::query()
            ->where('qty', '>=', 10)
            ->whereHas('stock')
            ->whereIn('product_id', DB::table('products')->where('digital', 0)->where('published', 1)->select('id'))
            ->whereIn('product_id', DB::table('product_taxes')->where('tax', '>', 0)->select('product_id'))
            ->where(fn ($q) => $q->whereNull('product_exp_date')->orWhere('product_exp_date', '>', now()))
            ->orderBy('id')
            ->first();
        $customer = app(OrderPlacementService::class)->approvedCustomerQuery()
            ->whereHas('addresses')
            ->whereHas('user_details')
            ->orderBy('id')
            ->first();
        if (!$batch || !$customer) {
            $this->markTestSkipped('Needs a sellable batch with 10+ qty and an approved customer with an address.');
        }
        $this->batch = $batch;
        $this->customer = $customer;
    }

    private function placeOrder(int $qty, string $documentType = 'sales_invoice'): Order
    {
        $addressId = DB::table('addresses')->where('user_id', $this->customer->id)->value('id');
        $request = new Request([
            'customer_id' => $this->customer->id,
            'company_id' => DB::table('companies')->orderBy('id')->value('id'),
            'document_type' => $documentType,
            'payment_type' => 'manual',
            'payment_status' => 'unpaid',
            'send_order_notification' => 0,
            'billing_address_id' => $addressId,
            'shipping_address_id' => $addressId,
            'order_code_letter' => 'O',
            'items' => [[
                'product_id' => $this->batch->product_id,
                'stock_id' => $this->batch->product_stock_id,
                'batch_id' => $this->batch->id,
                'quantity' => $qty,
            ]],
        ]);
        $request->setUserResolver(fn () => Auth::user());

        return app(OrderPlacementService::class)->placeFromBackendRequest($request)->orders()->firstOrFail();
    }

    private function qty(): array
    {
        return [
            (float) ProductBatch::find($this->batch->id)->qty,
            (float) ProductStock::find($this->batch->product_stock_id)->qty,
        ];
    }

    private function cancel(Order $order): void
    {
        app(OrderDeliveryStatusService::class)->change($order->fresh(['orderDetails', 'user']), 'cancelled', Auth::user());
    }

    public function test_cancel_returns_stock_once(): void
    {
        $start = (float) ProductBatch::find($this->batch->id)->qty;
        $order = $this->placeOrder(3);
        $this->assertSame($start - 3, $this->qty()[0]);

        $this->cancel($order);
        $this->assertSame($start, $this->qty()[0]);

        // Cancelling again used to restock a second time.
        $this->cancel($order);
        $this->assertSame($start, $this->qty()[0]);
    }

    public function test_cancel_after_variant_rename_still_returns_stock(): void
    {
        $start = (float) ProductBatch::find($this->batch->id)->qty;
        $order = $this->placeOrder(3);
        DB::table('product_stocks')->where('id', $this->batch->product_stock_id)
            ->update(['variant' => DB::raw("CONCAT(COALESCE(variant, ''), '-renamed')")]);

        $this->cancel($order);
        $this->assertSame($start, $this->qty()[0], 'stock found through the batch, not the old variant text');
    }

    public function test_cancel_of_delivered_order_does_not_restock(): void
    {
        $order = $this->placeOrder(3);
        DB::table('order_details')->where('order_id', $order->id)->update(['delivery_status' => 'delivered']);
        $afterDelivery = $this->qty();

        $this->cancel($order);
        $this->assertSame($afterDelivery, $this->qty(), 'delivered goods are not put back in stock');
    }

    /** Client sheet 27-10-2026: Performa and Order do not touch stock, so cancel or delete gives nothing back. */
    public function test_cancel_or_delete_of_performa_or_order_leaves_stock_alone(): void
    {
        $start = $this->qty();

        foreach (['performa_invoice', 'order_entry'] as $documentType) {
            $order = $this->placeOrder(3, $documentType);
            $this->assertSame($start, $this->qty(), $documentType . ' does not take stock out');
            $this->cancel($order);
            $this->assertSame($start, $this->qty(), 'cancelled ' . $documentType . ' adds no stock');

            // Delete calls the same code for every line of the order.
            foreach ($this->placeOrder(3, $documentType)->orderDetails as $detail) {
                product_restock($detail);
            }
            $this->assertSame($start, $this->qty(), 'deleted ' . $documentType . ' adds no stock');
        }
    }

    /** A Sales Return adds stock, so cancelling it takes that quantity out again instead of adding it twice. */
    public function test_cancel_of_sales_return_takes_the_returned_stock_out_again(): void
    {
        $start = $this->qty();
        $order = $this->placeOrder(3, 'sales_return');
        $this->assertSame([$start[0] + 3, $start[1] + 3], $this->qty());

        $this->cancel($order);
        $this->assertSame($start, $this->qty());

        $this->cancel($order);
        $this->assertSame($start, $this->qty(), 'cancelling twice changes nothing more');
    }
}
