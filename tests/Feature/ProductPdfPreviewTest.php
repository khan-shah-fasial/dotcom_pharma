<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The product form can preview its PDF: the box is on both screens and the lookup gives the file's address. */
class ProductPdfPreviewTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->actingAs(User::where('user_type', 'admin')->firstOrFail());
    }

    public function test_add_and_edit_screens_have_the_preview_box_once(): void
    {
        $product = Product::where('digital', 0)->where('auction_product', 0)->firstOrFail();
        foreach ([route('products.create'), route('products.admin.edit', ['id' => $product->id, 'lang' => 'en'])] as $page) {
            $this->assertSame(1, substr_count($this->get($page)->assertOk()->getContent(), 'id="pdf-preview-modal"'), $page);
        }
    }

    public function test_the_lookup_gives_the_pdfs_address(): void
    {
        $file = DB::table('uploads')->where('extension', 'pdf')->whereNull('deleted_at')->first();
        $this->assertNotNull($file);
        $answer = $this->post('/aiz-uploader/get_file_by_ids', ['ids' => (string) $file->id])->assertOk()->json();
        $this->assertCount(1, $answer);
        $this->assertStringEndsWith($file->external_link ?: $file->file_name, $answer[0]['file_name']);
    }
}
