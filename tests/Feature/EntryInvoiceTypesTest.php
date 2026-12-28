<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Each Entry screen lists only its own invoice types (client sheet
 * "Correction Required Very Urgently 23-10-2026"). Reads only.
 */
class EntryInvoiceTypesTest extends TestCase
{
    private function optionValues(string $url): array
    {
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $admin = User::where('user_type', 'admin')->firstOrFail();
        $html = (string) $this->actingAs($admin)->get($url)->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select[^>]*id="document-type".*?<\/select>/s', $html);
        preg_match('/<select[^>]*id="document-type".*?<\/select>/s', $html, $select);
        preg_match_all('/<option value="([^"]+)"/', $select[0], $values);

        return array_values(array_diff($values[1], ['__not_in_list__']));
    }

    public function test_sales_entry_shows_only_the_sales_types(): void
    {
        $this->assertSame([
            'bill_of_supply', 'e_invoice', 'order_entry', 'performa_invoice', 'sales_invoice',
            'sales_return', 'quotation', 'commercial_invoice', 'international_invoice',
        ], $this->optionValues('/admin/orders/create?entry=sales'));
    }

    public function test_return_and_purchase_entries_show_only_their_types(): void
    {
        $this->assertSame(['sales_return'], $this->optionValues('/admin/orders/create?entry=sales_return'));
        $this->assertSame(
            // Purchase Entry's Quotation has its own key (shown as "Quotation"), so it can follow the purchase rules.
            ['inquiry', 'counter_offer', 'purchase_quotation', 'purchase_order', 'purchase_invoice'],
            $this->optionValues('/admin/orders/create?entry=purchase')
        );
        $this->assertSame(['purchase_return'], $this->optionValues('/admin/orders/create?entry=purchase_return'));
    }

    public function test_add_order_keeps_the_full_list(): void
    {
        $values = $this->optionValues('/admin/orders/create');
        $this->assertContains('performa_invoice', $values);
        $this->assertContains('commercial_invoice', $values);
    }
}
