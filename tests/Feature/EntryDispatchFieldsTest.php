<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DocumentType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Client sheet "Correction Required Very Urgently 27-10-2026", Entry > Sales.
 *
 * Titles and stock per invoice type, and the rule for Sales, Bill Of Supply and
 * Sales Return: the LR and attachment fields are not asked on Add Order, and
 * become required on Edit once the goods are dispatched. Consignee Copy is not
 * in the sheet's list for those three, so it stays on Add Order. Which fields
 * are hidden per type is done in the browser and was checked on the screens.
 * Changes are rolled back.
 */
class EntryDispatchFieldsTest extends TestCase
{
    use DatabaseTransactions;

    private const DISPATCH_FIELDS = ['lr_number', 'lr_date', 'attached_file_name'];

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    private function salesOrderId(): int
    {
        $id = DB::table('orders')->where('document_type', 'sales_invoice')->where('delivery_status', 'pending')->max('id');
        if (!$id) {
            $this->markTestSkipped('Needs a pending Sales Invoice order.');
        }

        return (int) $id;
    }

    /** Error keys from saving the edit form with the dispatch fields left empty. The bad payment type stops any real save. */
    private function errorsOnSave(int $orderId, array $extra = []): array
    {
        $this->put(route('orders.update', $orderId), $extra + ['payment_type' => 'not-a-payment-type']);

        return array_keys(session('errors')?->getBag('default')->toArray() ?? []);
    }

    public function test_titles_and_stock_follow_the_invoice_type(): void
    {
        $expected = [
            'performa_invoice' => ['Performa Invoice No', 'Date', 'Time', 'none', null],
            'order_entry' => ['Order No.', 'Order Date', 'Order Time', 'none', null],
            'sales_invoice' => ['Sales Invoice No', 'Date', 'Time', 'minus', 'taxable_only'],
            'bill_of_supply' => ['Bill Of Supply No', 'Date', 'Time', 'minus', 'tax_free_only'],
            'sales_return' => ['Sales Return No', 'Date', 'Time', 'plus', null],
        ];

        foreach ($expected as $type => [$number, $date, $time, $stock, $taxRule]) {
            $this->assertSame($number, DocumentType::numberHeading($type), $type);
            $this->assertSame($date, DocumentType::dateHeading($type), $type);
            $this->assertSame($time, DocumentType::timeHeading($type), $type);
            $this->assertSame($stock, DocumentType::stockEffect($type), $type);
            $this->assertSame($taxRule, DocumentType::taxRule($type), $type);
        }
    }

    /**
     * Add Order, Sales / Bill Of Supply / Sales Return: the sheet lists five fields
     * as not required. Consignee Copy is not in that list, so it stays.
     */
    public function test_add_order_marks_only_the_five_listed_fields_as_later_fields(): void
    {
        $html = (string) $this->get(route('orders.create', ['entry' => 'sales']))->assertOk()->getContent();

        preg_match_all('/<div class="form-group[^"]*js-after-dispatch-field[^"]*">\s*<label>([^<]+)<\/label>/', $html, $found);
        $this->assertSame([
            'LR / GR / Doc / Vehicle / AWB No.',
            'LR Date',
            'Carrier Pvt. Mark',
            'Attached File Name',
            'Attachment Option',
        ], array_map('trim', $found[1]));

        $this->assertStringContainsString('<div class="form-group" id="consignee-copy-group">', $html);
        $this->assertStringContainsString("find('.js-after-dispatch-field').toggleClass('d-none', isSalesBosReturn)", $html);
        $this->assertStringContainsString('var hideDispatchedCard = isPerformaOrOrder;', $html);
    }

    public function test_dispatch_fields_are_not_required_before_dispatch(): void
    {
        $orderId = $this->salesOrderId();

        $errors = $this->errorsOnSave($orderId);
        $this->assertContains('payment_type', $errors);
        $this->assertSame([], array_intersect(self::DISPATCH_FIELDS, $errors));

        $html = (string) $this->get(route('orders.edit', $orderId))->assertOk()->getContent();
        $this->assertStringContainsString('name="lr_number"', $html);
        $this->assertStringContainsString('dispatch-required-star d-none', $html);
    }

    public function test_dispatch_fields_are_required_on_edit_after_dispatch(): void
    {
        $orderId = $this->salesOrderId();
        DB::table('orders')->where('id', $orderId)->update(['delivery_status' => 'picked_up']);

        foreach (['sales_invoice', 'bill_of_supply', 'sales_return'] as $type) {
            $errors = $this->errorsOnSave($orderId, ['document_type' => $type]);
            $this->assertSame(self::DISPATCH_FIELDS, array_values(array_intersect(self::DISPATCH_FIELDS, $errors)), $type);
        }

        // Performa and Order never ask for them.
        foreach (['performa_invoice', 'order_entry'] as $type) {
            $errors = $this->errorsOnSave($orderId, ['document_type' => $type]);
            $this->assertSame([], array_intersect(self::DISPATCH_FIELDS, $errors), $type);
        }

        $html = (string) $this->get(route('orders.edit', $orderId))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/LR Date[^<]*<span class="text-danger dispatch-required-star ">/', $html);
    }
}
