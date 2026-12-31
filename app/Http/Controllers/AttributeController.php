<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Attribute;
use App\Models\Color;
use App\Models\AttributeTranslation;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\Cart;
use Illuminate\Support\Facades\Log;
use CoreComponentRepository;
use Str;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Support\MasterGuard;

class AttributeController extends Controller
{
    public function __construct() {
        // Staff Permission Check
        $this->middleware(['permission:view_product_attributes'])->only('index');
        $this->middleware(['permission:edit_product_attribute'])->only('edit');
        $this->middleware(['permission:delete_product_attribute'])->only('destroy');

        $this->middleware(['permission:view_product_attribute_values'])->only('show');
        $this->middleware(['permission:edit_product_attribute_value'])->only('edit_attribute_value');
        $this->middleware(['permission:delete_product_attribute_value'])->only('destroy_attribute_value');

        $this->middleware(['permission:view_colors'])->only('colors');
        $this->middleware(['permission:edit_color'])->only('edit_color');
        $this->middleware(['permission:delete_color'])->only('destroy_color');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        CoreComponentRepository::instantiateShopRepository();
        CoreComponentRepository::initializeCache();
        $attributes = Attribute::with('attribute_values')->orderBy('created_at', 'desc')->paginate(15);
        return view('backend.product.attribute.index', compact('attributes'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if ($error = $this->attributeNameError($request)) {
            flash($error)->error();
            return back()->withInput();
        }

        $attribute = new Attribute;
        $attribute->name = trim((string) $request->name);
        $attribute->save();

        $attribute_translation = AttributeTranslation::firstOrNew(['lang' => env('DEFAULT_LANGUAGE'), 'attribute_id' => $attribute->id]);
        $attribute_translation->name = $request->name;
        $attribute_translation->save();

        flash(translate('Attribute has been inserted successfully'))->success();
        return redirect()->route('attributes.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $data['attribute'] = Attribute::findOrFail($id);
        $data['all_attribute_values'] = AttributeValue::with('attribute')->where('attribute_id', $id)->get();

        // echo '<pre>';print_r($data['all_attribute_values']);die;

        return view("backend.product.attribute.attribute_value.index", $data);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, $id)
    {
        $lang      = $request->lang;
        $attribute = Attribute::findOrFail($id);
        return view('backend.product.attribute.edit', compact('attribute','lang'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $attribute = Attribute::findOrFail($id);
        if ($error = $this->attributeNameError($request, $attribute)) {
            flash($error)->error();
            return back()->withInput();
        }
        if($request->lang == env("DEFAULT_LANGUAGE")){
          $attribute->name = trim((string) $request->name);
        }
        $attribute->save();

        $attribute_translation = AttributeTranslation::firstOrNew(['lang' => $request->lang, 'attribute_id' => $attribute->id]);
        $attribute_translation->name = $request->name;
        $attribute_translation->save();

        flash(translate('Attribute has been updated successfully'))->success();
        return back();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $attribute = Attribute::findOrFail($id);

        // Products keep the attribute id in their options, and deleting an
        // attribute used to leave all its values behind as orphans.
        $inUse = $this->attributeUsage($attribute);
        if ($inUse !== []) {
            flash(translate('This attribute is still in use and was not deleted') . ': ' . implode(', ', $inUse) . '.')->error();
            return redirect()->route('attributes.index');
        }

        foreach ($attribute->attribute_translations as $key => $attribute_translation) {
            $attribute_translation->delete();
        }

        DB::table('attribute_category')->where('attribute_id', $attribute->id)->delete();
        AttributeValue::where('attribute_id', $attribute->id)->delete();
        Attribute::destroy($id);
        flash(translate('Attribute has been deleted successfully'))->success();
        return redirect()->route('attributes.index');

    }

    public function store_attribute_value(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'value' => [
                'required',
                'regex:/^[a-zA-Z0-9.–&_]+$/u', // Updated regex to allow en dash, dot, ampersand
            ],
        ]);

        if ($validator->fails()) {
            flash(translate('Only letters, numbers, en dash (–), underscore (_), and ampersand (&) are allowed. No spaces or hyphens (-).'))->error();
            return back();
        }

        if ($this->valueTaken((int) $request->attribute_id, (string) $request->value)) {
            flash(translate('This value already exists for this attribute'))->error();
            return back()->withInput();
        }

        $attribute_value = new AttributeValue;
        $attribute_value->attribute_id = $request->attribute_id;
        $attribute_value->value = ucfirst($request->value);
        $attribute_value->save();

        flash(translate('Attribute value has been inserted successfully'))->success();
        return redirect()->route('attributes.show', $request->attribute_id);
    }

    public function edit_attribute_value(Request $request, $id)
    {
        $attribute_value = AttributeValue::findOrFail($id);
        return view("backend.product.attribute.attribute_value.edit", compact('attribute_value'));
    }

    public function update_attribute_value(Request $request, $id)
    {
        Log::info('Update attribute value request received', [
            'attribute_value_id' => $id,
            'payload' => $request->all(),
        ]);

        $validator = Validator::make($request->all(), [
            'value' => [
                'required',
                'regex:/^[a-zA-Z0-9.–&_]+$/u',
            ],
        ]);

        if ($validator->fails()) {
            Log::warning('Attribute value validation failed', [
                'errors' => $validator->errors()->toArray(),
            ]);

            flash(translate('Only letters, numbers, en dash (–), underscore (_), and ampersand (&) are allowed. No spaces or hyphens (-).'))->error();
            return back();
        }

        $attribute_value = AttributeValue::findOrFail($id);
        $oldValue = $attribute_value->value;

        // A value is renamed inside its own attribute only; products store it per attribute.
        if ((int) $request->attribute_id !== (int) $attribute_value->attribute_id) {
            flash(translate('A value cannot be moved to another attribute. Add it there instead.'))->error();
            return back();
        }
        if ($this->valueTaken((int) $attribute_value->attribute_id, (string) $request->value, $attribute_value->id)) {
            flash(translate('This value already exists for this attribute'))->error();
            return back();
        }

        Log::info('Attribute value found', [
            'attribute_id' => $attribute_value->attribute_id,
            'old_value' => $oldValue,
        ]);

        $attribute_value->attribute_id = $request->attribute_id;
        $attribute_value->value = ucfirst($request->value);
        $attribute_value->save();

        Log::info('Attribute value updated', [
            'new_value' => $attribute_value->value,
        ]);

        if ($oldValue !== $attribute_value->value) {
            Log::info('Attribute value changed, syncing usages', [
                'old_value' => $oldValue,
                'new_value' => $attribute_value->value,
            ]);

            $this->renameAttributeValueUsage($attribute_value, $oldValue);
        }

        flash(translate('Attribute value has been updated successfully'))->success();
        return back();
    }


    private function renameAttributeValueUsage(AttributeValue $attributeValue, string $oldValue): void
    {
        $newValue = $attributeValue->value;

        Log::info('Starting attribute value rename propagation', [
            'attribute_id' => $attributeValue->attribute_id,
            'old_value' => $oldValue,
            'new_value' => $newValue,
        ]);

        Product::whereNotNull('choice_options')
            ->where('choice_options', 'like', '%' . $oldValue . '%')
            ->chunkById(100, function ($products) use ($attributeValue, $oldValue, $newValue) {

                Log::debug('Processing product chunk', [
                    'count' => $products->count(),
                ]);

                foreach ($products as $product) {
                    Log::debug('Checking product', [
                        'product_id' => $product->id,
                    ]);

                    $choiceOptions = json_decode($product->choice_options, true);

                    if (!is_array($choiceOptions)) {
                        Log::warning('Invalid choice_options JSON', [
                            'product_id' => $product->id,
                        ]);
                        continue;
                    }

                    $updated = false;

                    foreach ($choiceOptions as &$option) {
                        $attributeId = $option['attribute_id'] ?? ($option['attribute_at'] ?? null);

                        if ((int) $attributeId !== (int) $attributeValue->attribute_id) {
                            continue;
                        }

                        if (!empty($option['values']) && is_array($option['values'])) {
                            foreach ($option['values'] as &$value) {
                                if ($value === $oldValue) {
                                    $value   = $newValue;
                                    $updated = true;

                                    Log::debug('Choice option value replaced', [
                                        'product_id' => $product->id,
                                        'old_value' => $oldValue,
                                        'new_value' => $newValue,
                                    ]);
                                }
                            }
                            unset($value);
                        }
                    }
                    unset($option);

                    if ($updated) {
                        $product->choice_options = json_encode($choiceOptions, JSON_UNESCAPED_UNICODE);
                        $product->save();

                        Log::info('Product choice_options updated', [
                            'product_id' => $product->id,
                        ]);

                        $attributeValueId = (string) $attributeValue->id;

                        $product->stocks()
                            ->whereNotNull('id_variant')
                            ->whereRaw("CONCAT('-', id_variant, '-') LIKE ?", ['%-' . $attributeValueId . '-%'])
                            ->get()
                            ->each(function ($stock) use ($attributeValueId, $newValue) {
                                Log::debug('Updating stock variant', [
                                    'stock_id' => $stock->id,
                                    'old_variant' => $stock->variant,
                                ]);

                                $updatedVariant = $this->replaceVariantSegmentById($stock->variant, $stock->id_variant, $attributeValueId, $newValue);
                                if ($updatedVariant !== null && $updatedVariant !== $stock->variant) {
                                    $stock->variant = $updatedVariant;
                                    $stock->save();
                                }
                            });

                        Cart::where('product_id', $product->id)
                            ->whereNotNull('id_variant')
                            ->whereRaw("CONCAT('-', id_variant, '-') LIKE ?", ['%-' . $attributeValueId . '-%'])
                            ->chunkById(100, function ($carts) use ($attributeValueId, $newValue) {

                                Log::debug('Updating cart variations by id_variant', [
                                    'count' => $carts->count(),
                                ]);

                                foreach ($carts as $cart) {
                                    $updatedVariation = $this->replaceVariantSegmentById($cart->variation, $cart->id_variant, $attributeValueId, $newValue);
                                    if ($updatedVariation !== null && $updatedVariation !== $cart->variation) {
                                        $cart->variation = $updatedVariation;
                                        $cart->save();
                                    }
                                }
                            });

                        $legacyStockCount = $product->stocks()
                            ->whereNull('id_variant')
                            ->where('variant', 'like', '%' . $oldValue . '%')
                            ->count();

                        $legacyCartCount = Cart::where('product_id', $product->id)
                            ->whereNull('id_variant')
                            ->whereNotNull('variation')
                            ->where('variation', 'like', '%' . $oldValue . '%')
                            ->count();

                        if ($legacyStockCount > 0 || $legacyCartCount > 0) {
                            Log::warning('Skipped legacy text-based variant rename; id_variant is required', [
                                'product_id' => $product->id,
                                'attribute_value_id' => $attributeValue->id,
                                'old_value' => $oldValue,
                                'new_value' => $newValue,
                                'legacy_stock_count' => $legacyStockCount,
                                'legacy_cart_count' => $legacyCartCount,
                            ]);
                        }
                    }
                }
            });

        Log::info('Finished attribute value rename propagation');
    }

    private function replaceVariantSegmentById(?string $variant, ?string $idVariant, string $attributeValueId, string $newValue): ?string
    {
        if ($variant === null || $variant === '' || $idVariant === null || $idVariant === '') {
            return null;
        }

        $variantParts = explode('-', $variant);
        $idParts = explode('-', $idVariant);

        if (count($variantParts) !== count($idParts)) {
            Log::warning('Variant and id_variant segment count mismatch', [
                'variant' => $variant,
                'id_variant' => $idVariant,
            ]);
            return null;
        }

        $changed = false;
        foreach ($idParts as $index => $idPart) {
            if ((string) $idPart !== $attributeValueId) {
                continue;
            }

            $variantParts[$index] = str_replace(' ', '', $newValue);
            $changed = true;
        }

        return $changed ? implode('-', $variantParts) : null;
    }



    public function destroy_attribute_value($id)
    {
        $attribute_values = AttributeValue::findOrFail($id);

        $inUse = $this->valueUsage($attribute_values);
        if ($inUse !== []) {
            flash(translate('This attribute value is still in use and was not deleted') . ': ' . implode(', ', $inUse) . '.')->error();
            return redirect()->route('attributes.show', $attribute_values->attribute_id);
        }

        AttributeValue::destroy($id);
        
        flash(translate('Attribute value has been deleted successfully'))->success();
        return redirect()->route('attributes.show', $attribute_values->attribute_id);

    }
    
    public function colors(Request $request) {
        $sort_search = null;
        $colors = Color::orderBy('created_at', 'desc');

        if ($request->search != null){
            $colors = $colors->where('name', 'like', '%'.$request->search.'%');
            $sort_search = $request->search;
        }
        $colors = $colors->paginate(10);

        return view('backend.product.color.index', compact('colors', 'sort_search'));
    }
    
    public function store_color(Request $request) {
        $request->validate([
            'name' => 'required',
            'code' => 'required|unique:colors|max:255',
        ]);
        $color = new Color;
        $color->name = Str::replace(' ', '', $request->name);
        $color->code = $request->code;
        
        $color->save();

        flash(translate('Color has been inserted successfully'))->success();
        return redirect()->route('colors');
    }
    
    public function edit_color(Request $request, $id)
    {
        $color = Color::findOrFail($id);
        return view('backend.product.color.edit', compact('color'));
    }

    /**
     * Update the color.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update_color(Request $request, $id)
    {
        $color = Color::findOrFail($id);

        $request->validate([
            'code' => 'required|unique:colors,code,'.$color->id,
        ]);
        
        $color->name = Str::replace(' ', '', $request->name);
        $color->code = $request->code;
        
        $color->save();

        flash(translate('Color has been updated successfully'))->success();
        return back();
    }
    
    public function destroy_color($id)
    {
        $color = Color::findOrFail($id);

        $code = strtoupper(ltrim((string) $color->code, '#'));
        $inUse = MasterGuard::usage([
            'products' => [translate('products'), fn ($query) => $query->where('colors', 'like', '%#' . $code . '%')],
            'product_stocks' => [translate('product variants'), fn ($query) => $query->where('id_variant', 'like', 'color_' . $code . '%')],
        ]);
        if ($inUse !== []) {
            flash(translate('This color is still in use and was not deleted') . ': ' . implode(', ', $inUse) . '.')->error();
            return redirect()->route('colors');
        }

        Color::destroy($id);
        
        flash(translate('Color has been deleted successfully'))->success();
        return redirect()->route('colors');

    }

    private function attributeNameError(Request $request, ?Attribute $attribute = null): ?string
    {
        $name = trim((string) $request->name);
        if ($name === '') {
            return translate('Attribute name is required');
        }
        if (mb_strlen($name) > 255) {
            return translate('Attribute name can be at most 255 characters');
        }
        if (!$attribute || $request->lang == env('DEFAULT_LANGUAGE')) {
            $taken = Attribute::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                ->when($attribute, fn ($query) => $query->where('id', '!=', $attribute->id))
                ->exists();
            if ($taken) {
                return translate('An attribute with this name already exists');
            }
        }

        return null;
    }

    private function valueTaken(int $attributeId, string $value, $ignoreId = null): bool
    {
        return AttributeValue::where('attribute_id', $attributeId)
            ->whereRaw('LOWER(TRIM(value)) = ?', [mb_strtolower(trim($value))])
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }

    private function attributeUsage(Attribute $attribute): array
    {
        $id = (string) $attribute->id;
        $usage = MasterGuard::usage([
            'products' => [translate('products'), fn ($query) => $query->where(function ($inner) use ($id) {
                $inner->where('attributes', 'like', '%"' . $id . '"%')
                    ->orWhere('choice_options', 'like', '%"attribute_id":"' . $id . '"%')
                    ->orWhere('choice_options', 'like', '%"attribute_id":' . $id . ',%');
            })],
        ]);

        $valueIds = AttributeValue::where('attribute_id', $attribute->id)->pluck('id')->all();
        if ($valueIds !== []) {
            // Also a size deleted on the product form: masters and orders still show its values.
            $usage = array_merge($usage, MasterGuard::usage([
                'product_stocks' => [translate('product variants'), fn ($query) => $query->where(function ($inner) use ($valueIds) {
                    foreach ($valueIds as $valueId) {
                        $inner->orWhereRaw("CONCAT('-', id_variant, '-') LIKE ?", ['%-' . $valueId . '-%']);
                    }
                })],
                'size_chart_details' => [translate('size chart rows'), fn ($query) => $query->whereIn('attribute_value_id', $valueIds)],
            ]));
        }

        return $usage;
    }

    private function valueUsage(AttributeValue $value): array
    {
        $attributeId = (int) $value->attribute_id;
        $text = (string) $value->value;
        $products = Product::whereNotNull('choice_options')
            ->where('choice_options', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], json_encode($text, JSON_UNESCAPED_UNICODE)) . '%')
            ->get(['id', 'choice_options'])
            ->filter(function ($product) use ($attributeId, $text) {
                foreach ((array) json_decode($product->choice_options, true) as $option) {
                    $optionAttribute = (int) ($option['attribute_id'] ?? ($option['attribute_at'] ?? 0));
                    if ($optionAttribute === $attributeId && in_array($text, (array) ($option['values'] ?? []), true)) {
                        return true;
                    }
                }

                return false;
            })
            ->count();

        $usage = $products > 0 ? [$products . ' ' . translate('products')] : [];
        $valueId = (string) $value->id;

        return array_merge($usage, MasterGuard::usage([
            'product_stocks' => [translate('product variants'), fn ($query) => $query->whereRaw("CONCAT('-', id_variant, '-') LIKE ?", ['%-' . $valueId . '-%'])],
            'size_chart_details' => [translate('size chart rows'), fn ($query) => $query->where('attribute_value_id', $value->id)],
        ]));
    }
}
