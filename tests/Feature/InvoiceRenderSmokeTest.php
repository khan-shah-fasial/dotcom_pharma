<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

/**
 * Invoice PDF still renders after the GST split change (reads only).
 * Runs in its own process: rendering the PDF leaves global state behind that
 * breaks route loading for every test after it.
 */
class InvoiceRenderSmokeTest extends TestCase
{
    #[RunInSeparateProcess]
    public function test_admin_can_download_an_invoice(): void
    {
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $order = Order::where('code', 'like', 'DP-%')->latest('id')->first() ?? Order::latest('id')->first();
        if (!$order) {
            $this->markTestSkipped('No orders in this database.');
        }
        $admin = User::where('user_type', 'admin')->firstOrFail();

        // The PDF library writes the file straight to output, so capture it.
        ob_start();
        $response = $this->actingAs($admin)->get(route('invoice.download', $order->id));
        $printed = (string) ob_get_clean();
        $response->assertOk();
        $content = $printed !== '' ? $printed : (string) $response->getContent();
        $this->assertStringStartsWith('%PDF', $content);
    }
}
