<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Color;
use App\Models\MeasurementPoint;
use App\Models\Note;
use App\Models\Product;
use App\Models\User;
use App\Models\Warranty;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Attribute, attribute value, color, warranty, note and measurement point:
 * delete guards and duplicate checks. Runs against the local DB inside a
 * transaction, so nothing it writes is kept.
 */
class AttributeMasterGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8000';
        $_SERVER['SERVER_NAME'] = '127.0.0.1';
        $this->withServerVariables([
            'HTTP_HOST' => '127.0.0.1:8000',
            'SERVER_NAME' => '127.0.0.1',
            'SERVER_PORT' => '8000',
        ]);
    }

    private function admin(): User
    {
        $admin = User::where('user_type', 'admin')->first();
        $this->assertNotNull($admin, 'An admin user is required for this test.');

        return $admin;
    }

    private function lastFlash(): string
    {
        $messages = collect(session('flash_notification', collect()))->toArray();
        $last = end($messages);

        return is_array($last) ? (string) ($last['message'] ?? '') : (string) optional($last)->message;
    }

    public function test_attribute_used_by_products_is_not_deleted(): void
    {
        $attributeId = (int) json_decode(Product::where('attributes', '!=', '[]')->whereNotNull('attributes')->value('attributes'), true)[0];
        $values = AttributeValue::where('attribute_id', $attributeId)->count();

        $this->actingAs($this->admin())->get(route('attributes.destroy', $attributeId));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Attribute::find($attributeId));
        $this->assertSame($values, AttributeValue::where('attribute_id', $attributeId)->count());
    }

    public function test_unused_attribute_is_deleted_with_its_values(): void
    {
        $lang = env('DEFAULT_LANGUAGE', 'en');
        $this->actingAs($this->admin())->post(route('attributes.store'), ['name' => 'QA Sync Attribute']);
        $attribute = Attribute::where('name', 'QA Sync Attribute')->firstOrFail();

        $this->actingAs($this->admin())->post(route('attributes.store'), ['name' => ' qa sync attribute ']);
        $this->assertStringContainsString('already exists', $this->lastFlash());

        $this->actingAs($this->admin())->post(route('store-attribute-value'), ['attribute_id' => $attribute->id, 'value' => 'Small']);
        $this->actingAs($this->admin())->post(route('store-attribute-value'), ['attribute_id' => $attribute->id, 'value' => 'small']);
        $this->assertStringContainsString('already exists for this attribute', $this->lastFlash());
        $this->assertSame(1, AttributeValue::where('attribute_id', $attribute->id)->count());

        $this->actingAs($this->admin())->get(route('attributes.destroy', $attribute->id));
        $this->assertNull(Attribute::find($attribute->id));
        $this->assertSame(0, AttributeValue::where('attribute_id', $attribute->id)->count());
    }

    public function test_value_used_by_a_variant_is_not_deleted_or_moved(): void
    {
        $value = AttributeValue::query()
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))->from('product_stocks')
                    ->whereRaw("CONCAT('-', product_stocks.id_variant, '-') LIKE CONCAT('%-', attribute_values.id, '-%')");
            })
            ->firstOrFail();

        $this->actingAs($this->admin())->get(route('destroy-attribute-value', $value->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(AttributeValue::find($value->id));

        $otherAttribute = Attribute::where('id', '!=', $value->attribute_id)->value('id');
        $this->actingAs($this->admin())->post(route('update-attribute-value', $value->id), ['attribute_id' => $otherAttribute, 'value' => 'Moved']);
        $this->assertStringContainsString('cannot be moved', $this->lastFlash());
        $this->assertSame((int) $value->attribute_id, (int) $value->fresh()->attribute_id);
    }

    public function test_color_on_a_product_is_not_deleted(): void
    {
        $color = Color::all()->first(fn ($color) => Product::where('colors', 'like', '%' . $color->code . '%')->exists());
        if (!$color) {
            $this->markTestSkipped('No product uses a color.');
        }

        $this->actingAs($this->admin())->get(route('colors.destroy', $color->id));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Color::find($color->id));
    }

    public function test_warranty_and_note_on_a_product_are_not_deleted(): void
    {
        $warrantyId = Product::where('warranty_id', '>', 0)->value('warranty_id');
        $this->actingAs($this->admin())->get(route('warranties.destroy', $warrantyId));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(Warranty::find($warrantyId));

        $note = Note::firstOrFail();
        Product::whereKey(Product::value('id'))->update(['warranty_note_id' => $note->id]);
        $this->actingAs($this->admin())->get(route('note.delete', $note->id));
        $this->assertStringContainsString('warranty note', $this->lastFlash());
        $this->assertNotNull(Note::find($note->id));
    }

    public function test_measurement_point_on_a_size_chart_is_not_deleted(): void
    {
        $pointId = DB::table('size_chart_details')->value('measurement_point_id');
        if (!$pointId || !MeasurementPoint::find($pointId)) {
            $this->markTestSkipped('No size chart row uses a measurement point.');
        }

        $this->actingAs($this->admin())->get(route('measurement-points.destroy', $pointId));
        $this->assertStringContainsString('still in use', $this->lastFlash());
        $this->assertNotNull(MeasurementPoint::find($pointId));
    }
}
