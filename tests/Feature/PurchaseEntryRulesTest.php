<?php

namespace Tests\Feature;

use App\Models\BatchMaster;
use App\Models\Order;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\User;
use App\Services\OrderDeliveryStatusService;
use App\Services\OrderPlacementService;
use App\Support\DocumentType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Entry > Purchase follows the same rules per invoice type as Entry > Sales (client sheet
 * "Correction Required Very Urgently 27-10-2026"), mirrored:
 * - Inquiry, Counter Offer, Quotation and Purchase Order are like Performa and Order: stock is not touched;
 * - Purchase Invoice is like Sales with stock going up; Purchase Return is like Sales Return with stock going down;
 * - for those two the LR and attachment fields are asked on Edit, once dispatched.
 * Places real orders inside a transaction (rolled back); mail, notifications and SMS are switched off.
 */
class PurchaseEntryRulesTest extends TestCase
{
    use DatabaseTransactions;

    private const DISPATCH_FIELDS = ['lr_number', 'lr_date', 'attached_file_name'];
    private const BEFORE_GOODS = ['inquiry', 'counter_offer', 'purchase_quotation', 'purchase_order'];

    private ProductBatch $batch;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        Mail::fake();
        Notification::fake();
        DB::table('sms_templates')->where('identifier', 'delivery_status_change')->update(['status' => 0]);
        Auth::setUser(User::where('user_type', 'admin')->firstOrFail());
        $this->actingAs(Auth::user());

        $batch = ProductBatch::query()
            ->where('qty', '>=', 10)
            ->whereHas('stock')
            ->whereIn('product_id', DB::table('products')->where('digital', 0)->where('published', 1)->select('id'))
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

    private function placeOrder(int $qty, string $documentType): Order
    {
        $addressId = DB::table('addresses')->where('user_id', $this->customer->id)->value('id');
        $request = new Request([
            'entry' => $documentType === 'purchase_return' ? 'purchase_return' : 'purchase',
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

    /** Stock of the lot and of its size. */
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

    /** Error keys from saving the edit form with the dispatch fields left empty. The bad payment type stops any real save. */
    private function errorsOnSave(int $orderId, array $extra = []): array
    {
        $this->put(route('orders.update', $orderId), $extra + ['payment_type' => 'not-a-payment-type']);

        return array_keys(session('errors')?->getBag('default')->toArray() ?? []);
    }

    public function test_titles_and_stock_follow_the_purchase_invoice_type(): void
    {
        $expected = [
            'inquiry' => ['Inquiry No', 'none'],
            'counter_offer' => ['Counter Offer No', 'none'],
            'purchase_quotation' => ['Quotation No', 'none'],
            'purchase_order' => ['Purchase Order No', 'none'],
            'purchase_invoice' => ['Purchase Invoice No', 'plus'],
            'purchase_return' => ['Purchase Return No', 'minus'],
        ];

        foreach ($expected as $type => [$number, $stock]) {
            $this->assertSame($number, DocumentType::numberHeading($type), $type);
            $this->assertSame('Date', DocumentType::dateHeading($type), $type);
            $this->assertSame('Time', DocumentType::timeHeading($type), $type);
            $this->assertSame($stock, DocumentType::stockEffect($type), $type);
            // One purchase type takes taxable and tax free goods alike.
            $this->assertNull(DocumentType::taxRule($type), $type);
        }

        // "Purchase" as named in Series Master is the Purchase Invoice.
        $this->assertSame('purchase_invoice', DocumentType::canonicalKey('Purchase'));
        // The Sales side is as the sheet says, and its Quotation is not the purchase one.
        $this->assertSame('quotation', DocumentType::canonicalKey('Quotation'));
        $this->assertSame('minus', DocumentType::stockEffect('sales_invoice'));
        $this->assertSame('plus', DocumentType::stockEffect('sales_return'));
        $this->assertSame('none', DocumentType::stockEffect('performa_invoice'));
    }

    public function test_purchase_entry_screen_gets_the_rules_for_its_types(): void
    {
        $html = (string) $this->get(route('orders.create', ['entry' => 'purchase']))->assertOk()->getContent();

        // Opens on Inquiry, the first type of the list, with its own title.
        $this->assertMatchesRegularExpression('/id="order-no-heading-text">\s*Inquiry No\s*</', $html);
        $this->assertMatchesRegularExpression('/id="order-date-heading-text">\s*Date\s*</', $html);

        $this->assertSame(1, preg_match('/var documentTypeRules = (\{.*?\});/s', $html, $found));
        $rules = json_decode($found[1], true);
        foreach (self::BEFORE_GOODS as $type) {
            $this->assertContains($type, $rules['beforeGoods'], $type);
            $this->assertSame('none', $rules['stock'][$type], $type);
        }
        $this->assertContains('purchase_invoice', $rules['goods']);
        $this->assertContains('purchase_return', $rules['goods']);
        $this->assertSame('plus', $rules['stock']['purchase_invoice']);
        $this->assertSame('minus', $rules['stock']['purchase_return']);
        $this->assertSame('Purchase Invoice No', $rules['numberHeadings']['purchase_invoice']);

        // The same script hides and shows the fields for sales and purchase types.
        $this->assertStringContainsString("find('.js-after-dispatch-field').toggleClass('d-none', isSalesBosReturn)", $html);
        $this->assertStringContainsString('var hideDispatchedCard = isPerformaOrOrder;', $html);
    }

    public function test_inquiry_counter_offer_quotation_and_purchase_order_do_not_touch_stock(): void
    {
        $start = $this->qty();
        $moreThanInStock = (int) $start[0] + 50;

        foreach (self::BEFORE_GOODS as $documentType) {
            // No stock is needed for these, so a quantity above stock is accepted.
            $order = $this->placeOrder($moreThanInStock, $documentType);
            $this->assertSame($documentType, $order->document_type);
            $this->assertSame($start, $this->qty(), $documentType . ' does not move stock');

            $this->cancel($order);
            $this->assertSame($start, $this->qty(), 'cancelled ' . $documentType . ' does not move stock');
        }
    }

    public function test_purchase_invoice_adds_stock_and_cancel_takes_it_out_again(): void
    {
        $start = $this->qty();

        $order = $this->placeOrder(7, 'purchase_invoice');
        $this->assertSame([$start[0] + 7, $start[1] + 7], $this->qty());

        $this->cancel($order);
        $this->assertSame($start, $this->qty());

        $this->cancel($order);
        $this->assertSame($start, $this->qty(), 'cancelling twice changes nothing more');
    }

    public function test_purchase_return_takes_stock_out_and_cancel_puts_it_back(): void
    {
        $start = $this->qty();

        $order = $this->placeOrder(4, 'purchase_return');
        $this->assertSame([$start[0] - 4, $start[1] - 4], $this->qty());

        $this->cancel($order);
        $this->assertSame($start, $this->qty());
    }

    public function test_batch_master_row_shows_the_stock_after_a_purchase(): void
    {
        if (!BatchMaster::extendedColumnsReady()) {
            $this->markTestSkipped('Batch / Lot Master columns are not in this database.');
        }
        $master = new BatchMaster();
        $master->fill(BatchMaster::onlyExistingColumns(BatchMaster::normalize([
            'product_id' => $this->batch->product_id, 'product_stock_id' => $this->batch->product_stock_id,
            'batch_code' => 'QA-PURCHASE-ROW', 'qty' => 0, 'source_product_batch_id' => $this->batch->id,
        ])));
        $master->save();
        $start = $this->qty()[0];
        $this->assertEquals($start, (float) $master->fresh()->qty, 'The row should show the lot it belongs to.');

        $this->placeOrder(7, 'purchase_invoice');

        $this->assertEquals($start + 7, (float) $master->fresh()->qty);
    }

    public function test_dispatch_fields_are_asked_on_edit_after_dispatch_for_purchase_invoice_and_return(): void
    {
        $order = $this->placeOrder(2, 'purchase_invoice');

        // Not dispatched yet: nothing is asked.
        $errors = $this->errorsOnSave($order->id);
        $this->assertContains('payment_type', $errors);
        $this->assertSame([], array_intersect(self::DISPATCH_FIELDS, $errors));

        DB::table('orders')->where('id', $order->id)->update(['delivery_status' => 'picked_up']);
        foreach (['purchase_invoice', 'purchase_return'] as $type) {
            $errors = $this->errorsOnSave($order->id, ['document_type' => $type]);
            $this->assertSame(self::DISPATCH_FIELDS, array_values(array_intersect(self::DISPATCH_FIELDS, $errors)), $type);
        }
        foreach (self::BEFORE_GOODS as $type) {
            $errors = $this->errorsOnSave($order->id, ['document_type' => $type]);
            $this->assertSame([], array_intersect(self::DISPATCH_FIELDS, $errors), $type);
        }

        $html = (string) $this->get(route('orders.edit', $order->id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="edit-order-no-heading">\s*Purchase Invoice No\s*</', $html);
        $this->assertMatchesRegularExpression('/LR Date[^<]*<span class="text-danger dispatch-required-star ">/', $html);
    }
}
