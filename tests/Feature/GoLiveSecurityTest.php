<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Go-live round: URLs that let anyone change data, run code or mark things paid.
 * Each test fails on the code before this round.
 */
class GoLiveSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1:8000', 'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => '8000']);
    }

    public function test_demo_data_import_is_gone(): void
    {
        // Unzipped an upload into public/uploads and ran an uploaded SQL file, for anyone.
        $status = $this->post('/import-data')->status();
        $this->assertContains($status, [404, 405, 419], "POST /import-data answered $status");
    }

    public function test_system_update_needs_an_admin(): void
    {
        // Unzips an uploaded package over the code base.
        $this->post('/update')->assertRedirect();
        $this->post('/purchase_code')->assertRedirect();
        $this->assertGuest();
    }

    public function test_one_off_data_jobs_and_debug_urls_are_not_routed(): void
    {
        foreach ([
            '/test-otp', '/create-storage-link', '/set-category', '/insert_product_variant_forcefully',
            '/convert_assets', '/convert_category', '/convert_tax', '/migrate_attribute_values',
            '/update_seller_id_in_orders/1/2', '/demo/cron_1', '/payhere/checkout/testing',
        ] as $uri) {
            try {
                $matched = app('router')->getRoutes()->match(\Illuminate\Http\Request::create($uri))->uri();
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
                $matched = null; // no route at all: good
            }
            // The storefront's catch-all /{slug} page route may match; the job route must not.
            $this->assertNotSame(ltrim($uri, '/'), $matched, "$uri is still routed");
            $this->assertNotSame(1, preg_match('#^(update_seller_id_in_orders|demo|payhere)/#', (string) $matched), "$uri is still routed");
        }
    }

    public function test_cron_urls_need_the_token(): void
    {
        config(['services.cron.secret' => 'go-live-test-token']);

        $this->get('/cron/clear-carts')->assertStatus(403);
        $this->get('/cron/clear-carts?token=wrong')->assertStatus(403);
        $this->get('/send-cart-reminder-emails')->assertStatus(403);
        $this->get('/cron/update-currencies')->assertStatus(403);
    }

    public function test_cron_urls_are_closed_without_a_token_outside_local(): void
    {
        config(['services.cron.secret' => '']);
        $this->app['env'] = 'production';

        $this->get('/cron/clear-carts')->assertStatus(403);
    }

    public function test_uploader_needs_a_signed_in_user(): void
    {
        $this->post('/aiz-uploader/upload')->assertRedirect();
        $this->get('/aiz-uploader/get-uploaded-files')->assertRedirect();
    }

    public function test_unused_gateway_urls_answer_404(): void
    {
        config(['payment_gateways.web' => ['payumoney', 'razorpay'], 'payment_gateways.api' => []]);

        $this->get('/payhere/checkout/notify')->assertNotFound();
        $this->post('/ngenius/cart_payment_callback')->assertNotFound();
        $this->get('/paypal/payment/done')->assertNotFound();
        $this->post('/sslcommerz/success')->assertNotFound();

        // App API: these marked orders paid / topped up wallets from the request alone.
        $this->get('/api/v2/online-pay/success?payment_type=wallet_payment&user_id=1&amount=100000')->assertNotFound();
        $this->post('/api/v2/razorpay/success', ['payment_type' => 'wallet_payment', 'user_id' => 1, 'amount' => 100000])->assertNotFound();
        $this->post('/api/v2/paystack/success')->assertNotFound();
    }

    public function test_listed_gateways_are_still_reachable(): void
    {
        config(['payment_gateways.web' => ['payumoney', 'razorpay']]);

        $this->assertNotSame(404, $this->get('/payumoney/failure')->status());
        $this->assertNotSame(404, $this->post('/rozer/payment/pay-success')->status());
    }

    public function test_razorpay_callback_does_not_trust_the_browser(): void
    {
        config(['payment_gateways.web' => ['payumoney', 'razorpay']]);

        // No ids: refused, nobody signed in.
        $this->post('/rozer/payment/pay-success')->assertRedirect(route('home'));
        $this->assertGuest();

        // A Razorpay order this site never created: refused before Razorpay is asked,
        // whatever user the payment's notes name.
        $this->post('/rozer/payment/pay-success', [
            'razorpay_order_id' => 'order_not_created_here',
            'razorpay_payment_id' => 'pay_anything',
            'razorpay_signature' => 'forged',
        ])->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_uploader_keeps_files_under_uploads(): void
    {
        $user = User::where('user_type', 'customer')->first();
        if (!$user) {
            $this->markTestSkipped('No customer in this database.');
        }

        $file = \Illuminate\Http\UploadedFile::fake()->create('note.pdf', 4, 'application/pdf');
        $response = $this->actingAs($user)->post('/aiz-uploader/upload', [
            'aiz_file' => $file,
            'upload_dir' => '../../go-live-escape',
            'return_upload_id' => true,
        ]);

        $this->assertFalse(is_dir(base_path('../go-live-escape')), 'upload_dir escaped the project');
        $this->assertFalse(is_dir(public_path('../../go-live-escape')), 'upload_dir escaped public/');

        $upload = \App\Models\Upload::where('user_id', $user->id)->latest('id')->first();
        if ($upload) {
            $this->assertStringStartsWith('uploads/', $upload->file_name);
            @unlink(public_path($upload->file_name));
        }
        Auth::logout();
    }
}
