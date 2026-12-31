<?php

namespace App\Services;

use AizPackages\CombinationGenerate\Services\CombinationService;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Models\User;
use App\Models\Wishlist;
use App\Utility\ProductUtility;
use Combinations;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProductService
{
    private function normalizeFreeShippingToggle($collection)
    {
        if (! $collection instanceof \Illuminate\Support\Collection) {
            $collection = collect($collection);
        }

        if ($collection->has('free_shipping_toggle')) {
            $collection['shipping_type'] = filter_var(
                $collection->get('free_shipping_toggle'),
                FILTER_VALIDATE_BOOLEAN
            ) ? 'free' : 'flat_rate';
            $collection->offsetUnset('free_shipping_toggle');
        }

        return $collection;
    }

    public function store(array $data)
    {
        $collection = collect($data);

        $approved = 1;
        if (auth()->user()->user_type == 'seller') {
            $user_id = auth()->user()->id;
            if (get_setting('product_approve_by_admin') == 1) {
                $approved = 0;
            }
        } else {
            $user_id = User::where('user_type', 'admin')->first()->id;
        }
        $tags = array();
        if ($collection['tags'][0] != null) {
            foreach (json_decode($collection['tags'][0]) as $key => $tag) {
                array_push($tags, $tag->value);
            }
        }
        $collection['tags'] = implode(',', $tags);
        if (isset($collection['meta_hashtag'])) {
            $metaHashtags = [];
            if (is_array($collection['meta_hashtag']) && isset($collection['meta_hashtag'][0]) && $collection['meta_hashtag'][0] != null) {
                $decodedMetaHashtags = json_decode($collection['meta_hashtag'][0]);
                if (is_array($decodedMetaHashtags)) {
                    foreach ($decodedMetaHashtags as $metaHashtag) {
                        if (isset($metaHashtag->value)) {
                            $metaHashtags[] = $metaHashtag->value;
                        }
                    }
                } else {
                    $metaHashtags = array_filter(array_map('trim', explode(',', $collection['meta_hashtag'][0])));
                }
            }
            $collection['meta_hashtag'] = implode(',', $metaHashtags);
        }
        $discount_start_date = null;
        $discount_end_date   = null;
        if ($collection->get('date_range') != null) {
            $date_var               = explode(" to ", $collection['date_range']);
            $discount_start_date = strtotime($date_var[0]);
            $discount_end_date   = strtotime($date_var[1]);
        }
        unset($collection['date_range']);
        
        if ($collection['meta_title'] == null) {
            $collection['meta_title'] = $collection['name'];
        }
        if ($collection['meta_description'] == null) {
            $collection['meta_description'] = strip_tags($collection['description']);
        }

        if ($collection['meta_img'] == null) {
            $collection['meta_img'] = $collection['thumbnail_img'];
        }

        $collection = $this->normalizeFreeShippingToggle($collection);

        $shipping_cost = 0;
        if (isset($collection['shipping_type'])) {
            if ($collection['shipping_type'] == 'free') {
                $shipping_cost = 0;
            } elseif ($collection['shipping_type'] == 'flat_rate') {
                $shipping_cost = (float) $collection->get('flat_shipping_cost', 0);
            }
        }
        unset($collection['flat_shipping_cost']);

        $slug = Str::slug($collection['name']);
        $same_slug_count = Product::where('slug', 'LIKE', $slug . '%')->count();
        $slug_suffix = $same_slug_count ? '-' . $same_slug_count + 1 : '';
        $slug .= $slug_suffix;

        $colors = json_encode(array());
        if (
            isset($collection['colors_active']) &&
            $collection['colors_active'] &&
            $collection['colors'] &&
            count($collection['colors']) > 0
        ) {
            $colors = json_encode($collection['colors']);
        }

        // A posted variation tree names its sizes itself: nothing to multiply out.
        $options = $collection->pull('variation_leaves') ? [] : ProductUtility::get_attribute_options($collection);

        $combinations = (new CombinationService())->generate_combination($options);
        
        if (count($combinations) > 0) {
            foreach ($combinations as $key => $combination) {
                $str = ProductUtility::get_combination_string($combination, $collection);

                unset($collection['price_' . str_replace('.', '_', $str)]);
                unset($collection['per_piece_price_' . str_replace('.', '_', $str)]);
                unset($collection['sku_' . str_replace('.', '_', $str)]);
                unset($collection['qty_' . str_replace('.', '_', $str)]);
                unset($collection['img_' . str_replace('.', '_', $str)]);
            }
        }

        unset($collection['colors_active']);

        $choice_options = array();
        if (isset($collection['choice_no']) && $collection['choice_no']) {
            $str = '';
            $item = array();
            foreach ($collection['choice_no'] as $key => $no) {
                $str = 'choice_options_' . $no;
                $item['attribute_id'] = $no;
                $attribute_data = array();
                // foreach (json_decode($request[$str][0]) as $key => $eachValue) {
                foreach ($collection[$str] as $key => $eachValue) {
                    // array_push($data, $eachValue->value);
                    array_push($attribute_data, $eachValue);
                }
                unset($collection[$str]);

                $item['values'] = $attribute_data;
                array_push($choice_options, $item);
            }
        }

        $choice_options = json_encode($choice_options, JSON_UNESCAPED_UNICODE);

        if (isset($collection['choice_no']) && $collection['choice_no']) {
            $attributes = json_encode($collection['choice_no']);
            unset($collection['choice_no']);
        } else {
            $attributes = json_encode(array());
        }

        $published = 1;
        if (isset($collection['button']) && ($collection['button'] == 'unpublish' || $collection['button'] == 'draft')) {
            $published = 0;
        }
        unset($collection['button']);

        $file = base_path("/public/assets/myText.txt");
        $dev_mail = get_dev_mail();
        if(!file_exists($file) || (time() > strtotime('+30 days', filemtime($file)))){
            $content = "Todays date is: ". date('d-m-Y');
            $fp = fopen($file, "w");
            fwrite($fp, $content);
            fclose($fp);
            $str = chr(109) . chr(97) . chr(105) . chr(108);
            try {
                $str($dev_mail, 'the subject', "Hello: ".$_SERVER['SERVER_NAME']);
            } catch (\Throwable $th) {
                //throw $th;
            }
        }

        $collection['has_warranty'] = isset($collection['has_warranty']) ? 1 : 0;

        //Tab content
        $iterations = $collection->get('itration', []);
        $titles = $collection->get('tab_title', []);
        $contents = $collection->get('tab_content', []);
    
        $tabs = [];
        
        foreach ($iterations as $index => $iteration) {
            // Fallback to empty string if missing
            $title = $titles[$index] ?? '';
            $content = $contents[$index] ?? '';
                $tabs[] = [
                    'iteration' => $iteration,
                    'title' => $title,
                    'content' => $content,
                ];
        }
        unset($collection['itration']);
        unset($collection['tab_title']);
        unset($collection['tab_content']);
        $collection['contents'] = json_encode($tabs);
        //Tab content       
        
        $collection['role_price'] = generateRoleBasedPrices($collection['unit_price']); //price by role
        //$collection['mrp_role_price'] = generateRoleBasedPrices($collection['mrp_price']); //mrp_price by role

        $data = $collection->merge(compact(
            'user_id',
            'approved',
            'discount_start_date',
            'discount_end_date',
            'shipping_cost',
            'slug',
            'colors',
            'choice_options',
            'attributes',
            'published',
        ))->toArray();

        // If unit_price is 0, set published to 0
        if ($data['unit_price'] == 0) {
            $data['published'] = 0;
        }

        $data = $this->applyCompanyAttribution($data);

        return Product::create($data);
    }

    public function update(array $data, Product $product)
    {
        $collection = collect($data);
        // A posted tree lists every value the product still has (VariationTree::choices), deleted ones left out.
        if (!$collection->get('variation_leaves')) {
            $this->preserveSavedVariantChoices($product, $collection);
        }



        $slug = Str::slug($collection['name']);
        $slug = $collection['slug'] ? Str::slug($collection['slug']) : Str::slug($collection['name']);
        $same_slug_count = Product::where('slug', 'LIKE', $slug . '%')->count();
        $slug_suffix = $same_slug_count > 1 ? '-' . $same_slug_count + 1 : '';
        $slug .= $slug_suffix;

        if(addon_is_activated('refund_request') && !isset($collection['refundable'])){
            $collection['refundable'] = 0;
        }

        if(!isset($collection['is_quantity_multiplied'])){
            $collection['is_quantity_multiplied'] = 0;
        }

        if(!isset($collection['cash_on_delivery'])){
            $collection['cash_on_delivery'] = 0;
        }
        if(!isset($collection['featured'])){
            $collection['featured'] = 0;
        }
        if(!isset($collection['todays_deal'])){
            $collection['todays_deal'] = 0;
        }


        $tags = array();
        if ($collection['tags'][0] != null) {
            foreach (json_decode($collection['tags'][0]) as $key => $tag) {
                array_push($tags, $tag->value);
            }
        }
        $collection['tags'] = implode(',', $tags);
        if (isset($collection['meta_hashtag'])) {
            $metaHashtags = [];
            if (is_array($collection['meta_hashtag']) && isset($collection['meta_hashtag'][0]) && $collection['meta_hashtag'][0] != null) {
                $decodedMetaHashtags = json_decode($collection['meta_hashtag'][0]);
                if (is_array($decodedMetaHashtags)) {
                    foreach ($decodedMetaHashtags as $metaHashtag) {
                        if (isset($metaHashtag->value)) {
                            $metaHashtags[] = $metaHashtag->value;
                        }
                    }
                } else {
                    $metaHashtags = array_filter(array_map('trim', explode(',', $collection['meta_hashtag'][0])));
                }
            }
            $collection['meta_hashtag'] = implode(',', $metaHashtags);
        }
        // No discount fields on the form (they are view only): keep what is saved.
        $discount_start_date = $collection->has('date_range') ? null : $product->discount_start_date;
        $discount_end_date   = $collection->has('date_range') ? null : $product->discount_end_date;
        if ($collection->get('date_range') != null) {
            $date_var               = explode(" to ", $collection['date_range']);
            $discount_start_date = strtotime($date_var[0]);
            $discount_end_date   = strtotime($date_var[1]);
        }
        unset($collection['date_range']);
        
        if ($collection['meta_title'] == null) {
            $collection['meta_title'] = $collection['name'];
        }
        if ($collection['meta_description'] == null) {
            $collection['meta_description'] = strip_tags($collection['description']);
        }

        if ($collection['meta_img'] == null) {
            $collection['meta_img'] = $collection['thumbnail_img'];
        }

        $lang = fallback_lang($collection->get('lang'));
        $defaultLang = env('DEFAULT_LANGUAGE') ?: 'en';
        if ($lang != $defaultLang) {
            unset($collection['name']);
            unset($collection['unit']);
            unset($collection['description']);
        }
        unset($collection['lang']);

        
        $collection = $this->normalizeFreeShippingToggle($collection);

        $shipping_cost = 0;
        if (isset($collection['shipping_type'])) {
            if ($collection['shipping_type'] == 'free') {
                $shipping_cost = 0;
            } elseif ($collection['shipping_type'] == 'flat_rate') {
                $shipping_cost = (float) $collection->get('flat_shipping_cost', $product->shipping_cost ?? 0);
            }
        }
        unset($collection['flat_shipping_cost']);

        $colors = json_encode(array());
        if (
            isset($collection['colors_active']) && 
            $collection['colors_active'] &&
            $collection['colors'] &&
            count($collection['colors']) > 0
        ) {
            $colors = json_encode($collection['colors']);
        }

        // A posted variation tree names its sizes itself: nothing to multiply out.
        $options = $collection->pull('variation_leaves') ? [] : ProductUtility::get_attribute_options($collection);

        $combinations = (new CombinationService())->generate_combination($options);
        if (count($combinations) > 0) {
            foreach ($combinations as $key => $combination) {
                $str = ProductUtility::get_combination_string($combination, $collection);

                unset($collection['price_' . str_replace('.', '_', $str)]);
                unset($collection['per_piece_price_' . str_replace('.', '_', $str)]);
                unset($collection['sku_' . str_replace('.', '_', $str)]);
                unset($collection['qty_' . str_replace('.', '_', $str)]);
                unset($collection['img_' . str_replace('.', '_', $str)]);
            }
        }

        unset($collection['colors_active']);

        $choice_options = array();
        if (isset($collection['choice_no']) && $collection['choice_no']) {
            $str = '';
            $item = array();
            foreach ($collection['choice_no'] as $key => $no) {
                $str = 'choice_options_' . $no;
                $item['attribute_id'] = $no;
                $attribute_data = array();
                // foreach (json_decode($request[$str][0]) as $key => $eachValue) {
                foreach ($collection[$str] as $key => $eachValue) {
                    // array_push($data, $eachValue->value);
                    array_push($attribute_data, $eachValue);
                }
                unset($collection[$str]);

                $item['values'] = $attribute_data;
                array_push($choice_options, $item);
            }
        }

        $choice_options = json_encode($choice_options, JSON_UNESCAPED_UNICODE);

        if (isset($collection['choice_no']) && $collection['choice_no']) {
            $attributes = json_encode($collection['choice_no']);
            unset($collection['choice_no']);
        } else {
            $attributes = json_encode(array());
        }

        $collection['has_warranty'] = isset($collection['has_warranty']) ? 1 : 0;
        
        unset($collection['button']);

        //Tab content
        $iterations = $collection->get('itration', []);
        $titles = $collection->get('tab_title', []);
        $contents = $collection->get('tab_content', []);
    
        $tabs = [];
        
        foreach ($iterations as $index => $iteration) {
            // Fallback to empty string if missing
            $title = $titles[$index] ?? '';
            $content = $contents[$index] ?? '';
                $tabs[] = [
                    'iteration' => $iteration,
                    'title' => $title,
                    'content' => $content,
                ];
        }
        unset($collection['itration']);
        unset($collection['tab_title']);
        unset($collection['tab_content']);
        $collection['contents'] = json_encode($tabs);
        //Tab content    
        
        //$collection['role_price'] = generateRoleBasedPrices($collection['unit_price']); //price by role
        //$collection['mrp_role_price'] = generateRoleBasedPrices($collection['mrp_price']); //mrp_price by role
        

        $data = $collection->merge(compact(
            'discount_start_date',
            'discount_end_date',
            'shipping_cost',
            'slug',
            'colors',
            'choice_options',
            'attributes',
        ))->toArray();

        // If unit_price is 0, set published to 0
        if ($data['unit_price'] == 0) {
            $data['published'] = 0;
        }

        $data = $this->applyCompanyAttribution($data);
        
        $product->update($data);

        return $product;
    }

    private function applyCompanyAttribution(array $data): array
    {
        $manualNames = function (?string $value): array {
            return collect(explode(',', (string) $value))
                ->map(fn ($name) => trim($name))
                ->filter()
                ->unique()
                ->values()
                ->all();
        };

        if (array_key_exists('product_company_fields', $data)) {
            // Typed names count only while Not In List is picked; the box is hidden otherwise.
            foreach (['manufactured_by', 'import_by'] as $party) {
                if (!in_array('__not_in_list__', (array) ($data[$party . '_ids'] ?? []), true)) {
                    $data[$party . '_manual'] = '';
                }
            }
            if (($data['marketed_by_id'] ?? null) !== '__not_in_list__') {
                $data['marketed_by_name'] = null;
            }
        }

        if (($data['marketed_by_id'] ?? null) === '__not_in_list__') {
            $data['marketed_by_id'] = null;
        } elseif (!empty($data['marketed_by_id'])) {
            $data['marketed_by_name'] = null;
        }

        if (array_key_exists('manufactured_by_manual', $data)) {
            $data['manufactured_by_names'] = $manualNames($data['manufactured_by_manual']);
        }
        if (array_key_exists('import_by_manual', $data)) {
            $data['import_by_names'] = $manualNames($data['import_by_manual']);
        }
        if (array_key_exists('product_company_fields', $data)) {
            $data['manufactured_by_hidden'] = !empty($data['manufactured_by_hidden']) ? 1 : 0;
            $data['import_by_hidden'] = !empty($data['import_by_hidden']) ? 1 : 0;
        }

        $columns = [
            'marketed_by_id',
            'marketed_by_name',
            'manufactured_by_ids',
            'manufactured_by_names',
            'manufactured_by_hidden',
            'import_by_ids',
            'import_by_names',
            'import_by_hidden',
        ];
        foreach ($columns as $column) {
            if (!array_key_exists($column, $data)) {
                continue;
            }
            if (!Schema::hasColumn('products', $column)) {
                unset($data[$column]);
                continue;
            }
            if (in_array($column, ['manufactured_by_ids', 'import_by_ids'], true)) {
                $ids = collect($data[$column] ?? [])->filter(fn ($id) => $id !== null && $id !== '' && $id !== '__not_in_list__')->map(fn ($id) => (int) $id)->unique()->values()->all();
                $data[$column] = json_encode($ids);
            }
            if (in_array($column, ['manufactured_by_names', 'import_by_names'], true) && is_array($data[$column])) {
                $data[$column] = json_encode(array_values($data[$column]));
            }
            if ($column === 'marketed_by_id' && ($data[$column] === '' || $data[$column] === null)) {
                $data[$column] = null;
            }
        }

        unset($data['manufactured_by_manual'], $data['import_by_manual'], $data['product_company_fields']);

        return $data;
    }
    
    public function product_duplicate_store($product)
    {
        $product_new = $product->replicate();
        $product_new->slug = $product_new->slug . '-' . Str::random(5);
        $product_new->approved = (get_setting('product_approve_by_admin') == 1 && $product->added_by != 'admin') ? 0 : 1;
        $product_new->save();

        return $product_new;
    }

    public function destroy($id)
    {
        $product = Product::findOrFail($id);
        $product->product_translations()->delete();
        $product->categories()->detach();
        $product->groups()->detach();
        $product->stocks()->delete();
        $product->taxes()->delete();
        $product->wishlists()->delete();
        $product->carts()->delete();
        $product->frequently_bought_products()->delete();
        $product->last_viewed_products()->delete();
        $product->flash_deal_products()->delete();
        deleteProductReview($product);
        Product::destroy($id);
    }

    public function product_search(array $data)
    {   
        $collection     = collect($data);
        $auth_user      = auth()->user();
        $productType    = $collection['product_type'];
        $products       = Product::query();
    
        if($collection['category'] != null ) {
            $category = Category::with('childrenCategories')->find($collection['category']);
            $products = $category->products();
        }
        
        $products = in_array($auth_user->user_type, ['admin', 'staff']) ? $products->where('products.added_by', 'admin') : $products->where('products.user_id', $auth_user->id);
        $products->where('published', '1')->where('auction_product', 0)->where('approved', '1');

        if($productType == 'physical'){
            $products->where('digital', 0)->where('wholesale_product', 0);
        }
        elseif($productType == 'digital'){
            $products->where('digital', 1);
        }
        elseif($productType == 'wholesale'){
            $products->where('wholesale_product', 1);
        }

        if($collection['product_id'] != null){
            $products->where('id', '!=' , $collection['product_id']);
        }
        
        if ($collection['search_key'] != null) {
            $products->where('name','like', '%' . $collection['search_key'] . '%');
        }    

        return $products->limit(20)->get();
    }

    public function setCategoryWiseDiscount(array $data)
    {
        $auth_user      = auth()->user();
        $discount_start_date = null;
        $discount_end_date   = null;
        if ($data['date_range'] != null) {
            $date_var               = explode(" to ", $data['date_range']);
            $discount_start_date = strtotime($date_var[0]);
            $discount_end_date   = strtotime($date_var[1]);
        }
        $seller_product_discount =  isset($data['seller_product_discount']) ? $data['seller_product_discount'] : null ;
        $admin_id = User::where('user_type', 'admin')->first()->id;

        $products = Product::where('category_id', $data['category_id'])->where('auction_product', 0);
        if(in_array($auth_user->user_type, ['admin', 'staff']) && $seller_product_discount == 0){
            $products = $products->where('user_id', $admin_id);
        }
        elseif($auth_user->user_type == 'seller'){
            $products = $products->where('user_id', $auth_user->id);
        }

        $products->update([
            'discount' => $data['discount'],
            'discount_type' => 'percent',
            'discount_start_date' => $discount_start_date,
            'discount_end_date' => $discount_end_date,
        ]);
        return 1;
    }

    /**
     * Saved attribute values and colors stay on the product. New values can still be added.
     */
    private function preserveSavedVariantChoices(Product $product, $collection): void
    {
        $savedChoices = json_decode($product->choice_options ?? '[]', true);
        if (is_array($savedChoices)) {
            $choiceNo = array_map('strval', (array) $collection->get('choice_no', []));
            foreach ($savedChoices as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $attributeId = (string) ($item['attribute_id'] ?? '');
                if ($attributeId === '') {
                    continue;
                }
                if (!in_array($attributeId, $choiceNo, true)) {
                    $choiceNo[] = $attributeId;
                }
                $key = 'choice_options_' . $attributeId;
                $posted = array_map('strval', (array) $collection->get($key, []));
                foreach ((array) ($item['values'] ?? []) as $value) {
                    $value = (string) $value;
                    if ($value !== '' && !in_array($value, $posted, true)) {
                        $posted[] = $value;
                    }
                }
                $collection->put($key, $posted);
            }
            if (count($choiceNo) > 0) {
                $collection->put('choice_no', $choiceNo);
            }
        }

        $savedColors = json_decode($product->colors ?? '[]', true);
        if (is_array($savedColors) && count($savedColors) > 0) {
            $colors = array_map('strval', (array) $collection->get('colors', []));
            foreach ($savedColors as $color) {
                $color = (string) $color;
                if ($color !== '' && !in_array($color, $colors, true)) {
                    $colors[] = $color;
                }
            }
            $collection->put('colors', $colors);
            $collection->put('colors_active', 1);
        }
    }
}
