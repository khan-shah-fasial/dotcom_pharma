<?php

namespace App\Services;

use AizPackages\CombinationGenerate\Services\CombinationService;
use App\Models\Cart;
use App\Models\ProductStock;
use App\Utility\ProductUtility;
use App\Models\Product;
use App\Models\ProductNotify;
use App\Models\NotificationType;
use App\Models\User;
use App\Notifications\ProductRestockNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductStockService
{
    /**
     * Weight, size, pack and minimum order quantity belong to the Weight And Dimension Master
     * (ProductDimensionsController). The product form shows them, view only, and never saves them.
     */
    public const DIMENSION_MASTER_FIELDS = [
        'length', 'width', 'height', 'weight', 'count', 'min_qty', 'qty_per_piece',
        'qty_per_buffer_box', 'total_qty_per_case', 'weight_buffer_box', 'weight_case',
        'buffer_length', 'buffer_width', 'buffer_height', 'case_length', 'case_width', 'case_height',
    ];

    /*
     * Batches (code, months, MRP, stock, COA, price lists) and Scheme Free Qty belong to Batch / Lot
     * Master. The product form does not ask for them and this service never reads them from a
     * product save, so saving a product keeps every lot and every size's scheme as they are.
     */

    protected function normalizeStockScheme($value): int
    {
        $scheme = $this->normalizeBatchScheme($value);

        return $scheme !== null ? $scheme : 0;
    }

    protected function normalizeBatchScheme($value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        // Scheme must be a whole number only (no decimal).
        if (!preg_match('/^\d+$/', $value)) {
            return null;
        }

        return (int) $value;
    }

    protected function normalizeBatchMonthYearDate($value, bool $useEndOfMonth = false): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            if ($useEndOfMonth) {
                return \Carbon\Carbon::createFromFormat('Y-m-d', $value . '-01')->endOfMonth()->toDateString();
            }

            return $value . '-01';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            if ($useEndOfMonth) {
                return \Carbon\Carbon::parse($value)->endOfMonth()->toDateString();
            }

            return $value;
        }

        return null;
    }

    public function store(array $data, $product)
    {
        // Never taken from the product form: see DIMENSION_MASTER_FIELDS.
        $collection = collect($data)->except(self::DIMENSION_MASTER_FIELDS);

        $options = ProductUtility::get_attribute_options($collection);
        
        //Generates the combinations of customer choice options
        $combinations = (new CombinationService())->generate_combination($options);
        
        $variant = '';
        if (count($combinations) > 0) {
            $product->variant_product = 1;
            $product->save();
            foreach ($combinations as $key => $combination) {
                $variantData = ProductUtility::get_combination_variant_data($combination, $collection);
                $str = $variantData['variant'];
                $idVariant = $variantData['id_variant'];
                $product_stock = new ProductStock();
                $product_stock->product_id = $product->id;

                $product_stock->variant = $str;
                $product_stock->id_variant = $idVariant;
                $product_stock->is_hidden = (int) request()->get('is_hidden_' . str_replace('.', '_', $str), 0);
                $variantInputKey = str_replace('.', '_', $str);
                
                // $product_stock->price = request()['price_' . str_replace('.', '_', $str)];
                // $product_stock->role_price = generateRoleBasedPrices(request()['price_' . str_replace('.', '_', $str)]); //price by role

                // $product_stock->dimension = request()->get('dimension_' . str_replace('.', '_', $str), null);

                $product_stock->sku = $product_stock->is_hidden
                    ? '-'
                    : request()->get('sku_' . $variantInputKey, '');
                $product_stock->image = request()->get('img_' . $variantInputKey);
                $product_stock->save();
            }

            // Same as before the batch rows left this form: a new product starts unpublished.
            // It has no lot yet, so it has no stock and no price to sell at.
            $product->published = 0;
            $product->save();
        } else {
            unset($collection['colors_active'], $collection['colors'], $collection['choice_no']);
            $qty = $collection->get('current_stock', 0);
            // $qty = $collection['current_stock'];
            $price = $collection['unit_price'];

            $mrp_price = $collection['mrp_price'] ?? null;
            // $dimension = $collection['dimension'] ?? null;

            $scheme = $this->normalizeStockScheme($collection['scheme'] ?? 0);
            $product_exp_date = $this->normalizeBatchMonthYearDate($collection['product_exp_date'] ?? null, true);

            unset($collection['current_stock']);
            unset($collection['dimension']);
            unset($collection['mrp_price']);

            // $data = $collection->merge(compact('variant', 'qty', 'price', 'per_piece_price'))->toArray();

            $id_variant = null;

            $data = $collection->merge(compact(
                'variant',
                'id_variant',
                'qty',
                'price',
                'mrp_price',
                'scheme',
                'product_exp_date',
                'case_height'
            ))->toArray();

            ProductStock::create($data);

        }
    }

    public function product_duplicate_store($product_stocks , $product_new)
    {
        foreach ($product_stocks as $key => $stock) {
            if ($stock->isRemoved()) {
                continue;
            }
            $product_stock              = new ProductStock;
            $product_stock->product_id  = $product_new->id;
            $product_stock->variant     = $stock->variant;
            $product_stock->id_variant  = $stock->id_variant;
            $product_stock->is_hidden   = $stock->is_hidden ?? 0;
            $product_stock->price       = $stock->price;
            $product_stock->mrp_price   = $stock->mrp_price;
            $product_stock->sku         = $stock->sku;
            $product_stock->qty         = $stock->qty;
            $product_stock->length      = $stock->length;
            $product_stock->width       = $stock->width;
            $product_stock->height      = $stock->height;
            $product_stock->weight      = $stock->weight;
            $product_stock->count       = $stock->count;
            $product_stock->min_qty     = $stock->min_qty;
            $product_stock->scheme      = $stock->scheme ?? 0;
            $product_stock->product_exp_date = $stock->product_exp_date;
            $product_stock->qty_per_piece = $stock->qty_per_piece;
            $product_stock->qty_per_buffer_box = $stock->qty_per_buffer_box;
            $product_stock->total_qty_per_case = $stock->total_qty_per_case;
            $product_stock->weight_buffer_box = $stock->weight_buffer_box;
            $product_stock->weight_case = $stock->weight_case;
            $product_stock->buffer_length = $stock->buffer_length;
            $product_stock->buffer_width = $stock->buffer_width;
            $product_stock->buffer_height = $stock->buffer_height;
            $product_stock->case_length = $stock->case_length;
            $product_stock->case_width = $stock->case_width;
            $product_stock->case_height = $stock->case_height;
            $product_stock->save();
        }
    }


    public function update(array $data, $product)
    {
        // Never taken from the product form: see DIMENSION_MASTER_FIELDS.
        $collection = collect($data)->except(self::DIMENSION_MASTER_FIELDS);

        $options = ProductUtility::get_attribute_options($collection);
        
        // Generates the combinations of customer choice options
        $combinations = (new CombinationService())->generate_combination($options);

        $restockedVariants = [];

        $variant = '';
        if (count($combinations) > 0) {
            $product->variant_product = 1;
            $product->save();

            foreach ($combinations as $key => $combination) {
                $variantData = ProductUtility::get_combination_variant_data($combination, $collection);
                $str = $variantData['variant'];
                $idVariant = $variantData['id_variant'];

                // Find existing product stock by stable ID variant first, then legacy text variant.
                $productStock = null;
                if ($idVariant !== null) {
                    $productStock = ProductStock::where('product_id', $product->id)
                        ->where('id_variant', $idVariant)
                        ->first();
                }

                if (!$productStock) {
                    $productStock = ProductStock::where('product_id', $product->id)
                        ->where('variant', $str)
                        ->first();
                }

                if (!$productStock) {
                    // Optionally create new stock if not found
                    $productStock = new ProductStock();
                    $productStock->product_id = $product->id;
                }

                $productStock->variant = $str;
                $productStock->id_variant = $idVariant;

                // Update the fields (non-batch level)
                $productStock->is_hidden = (int) request()->get('is_hidden_' . str_replace('.', '_', $str), 0);
                $variantInputKey = str_replace('.', '_', $str);
                // $productStock->mrp_role_price = generateRoleBasedPrices(request()['mrp_price_' . str_replace('.', '_', $str)]);

                // $productStock->price = request()['price_' . str_replace('.', '_', $str)];
                // $productStock->role_price = generateRoleBasedPrices(request()['price_' . str_replace('.', '_', $str)]);

                $postedSku = request()->input('sku_' . $variantInputKey);
                if ($productStock->is_hidden) {
                    $productStock->sku = '-';
                } elseif ($productStock->exists && trim((string) $postedSku) === '') {
                    // A saved SKU can be replaced, and it cannot be cleared.
                } elseif ($postedSku !== null) {
                    $productStock->sku = $postedSku;
                }
                $postedImage = request()->input('img_' . $variantInputKey);
                if ($postedImage === null || $postedImage === '') {
                    $productStock->image = $productStock->image ?: null;
                } else {
                    $productStock->image = $postedImage;
                }
                $productStock->save();
            }
        } else {
            // Single variant case
            unset($collection['colors_active'], $collection['colors'], $collection['choice_no']);

            $variant = ''; // single variant

            $qty = $collection->get('current_stock', 0);
            // $qty = $collection['current_stock'];
            $price = $collection['unit_price'];
            $mrp_price = $collection['mrp_price'] ?? null;
            $schemeInput = $collection['scheme'] ?? null;
            $product_exp_date = $this->normalizeBatchMonthYearDate($collection['product_exp_date'] ?? null, true);

            unset($collection['current_stock']);
            // unset($collection['dimension']);
            unset($collection['mrp_price']);

            // Find existing stock entry if possible (based on SKU or product_id + variant)
            $sku = $collection['sku'] ?? null;
            $productStock = null;

            if ($sku) {
                $productStock = ProductStock::where('product_id', $product->id)
                    ->where('sku', $sku)
                    ->first();
            }

            if (!$productStock) {
                // If no existing stock, create one
                $productStock = new ProductStock();
                $productStock->product_id = $product->id;
                $productStock->variant = $variant;
                $productStock->id_variant = null;
                $productStock->sku = $sku;
            }

            $oldQty = $productStock->batches()->exists()
                ? (int) $productStock->batches()->sum('qty')
                : (int) ($productStock->qty ?? 0);

            // Update fields
            $productStock->variant = $variant;
            $productStock->id_variant = null;
            $productStock->qty = $qty;
            $productStock->price = $price;
            $productStock->mrp_price = $mrp_price;
            $productStock->scheme = $this->normalizeStockScheme($schemeInput ?? ($productStock->scheme ?? 0));
            $productStock->product_exp_date = $product_exp_date;

            $productStock->save();

            $newQty = $productStock->batches()->exists()
                ? (int) $productStock->batches()->sum('qty')
                : (int) ($productStock->qty ?? 0);

            Log::info('[RestockDetection] Single variant update', [
                'product_id' => $product->id,
                'variant' => $variant,
                'old_qty' => $oldQty,
                'new_qty' => $newQty,
            ]);

            if ($oldQty <= 0 && $newQty > 0) {
                $restockedVariants[] = translate('Default');
            }
        }

        if (!empty($restockedVariants)) {
            $this->dispatchRestockNotifications($product, $restockedVariants);
        }
    }

    /**
     * Save the sizes of a product from its variation tree (VariationTree::parse). Only these sizes
     * are written: nothing is multiplied out, and a saved size goes only when the form asked for it.
     */
    public function saveTree(array $leaves, Product $product): void
    {
        DB::transaction(function () use ($leaves, $product) {
            $this->removeSizes(array_diff(VariationTree::removedIds(request()->input('variation_tree')), array_column($leaves, 'stock_id')), $product);

            foreach ($leaves as $leaf) {
                $stock = $leaf['stock_id'] !== null
                    ? ProductStock::where('product_id', $product->id)->lockForUpdate()->findOrFail($leaf['stock_id'])
                    : new ProductStock(['product_id' => $product->id]);

                if ($stock->isRemoved()) {
                    $stock->setHiddenState(0);
                }
                if ($leaf['extended']) {
                    $this->moveCartLines($stock, $leaf);
                }
                $stock->product_id = $product->id;
                $stock->variant = $leaf['variant'];
                $stock->id_variant = $leaf['id_variant'];
                // No card for this size in the post: its hide switch was never shown, so it stays as it is.
                if ($leaf['path'] !== [] && request()->has('sku_' . $leaf['key'])) {
                    $stock->is_hidden = (int) (bool) request()->input('is_hidden_' . $leaf['key'], 0);
                }

                $sku = trim((string) request()->input('sku_' . $leaf['key']));
                if ($stock->is_hidden && in_array(trim((string) $stock->sku), ['', '-'], true)) {
                    $stock->sku = '-';
                } elseif ($sku !== '' && !($stock->is_hidden && $sku === '-')) {
                    // Hiding a size does not take its SKU away.
                    // A saved SKU can be replaced, and it cannot be cleared.
                    $stock->sku = $sku;
                }
                $image = request()->input('img_' . $leaf['key']);
                if ($image !== null && $image !== '') {
                    $stock->image = $image;
                }
                $stock->save();
            }

            if (array_filter(array_column($leaves, 'path')) !== []) {
                $product->variant_product = 1;
            }
            if ($product->wasRecentlyCreated) {
                // It has no lot yet, so it has no stock and no price to sell at.
                $product->published = 0;
            }
            $product->save();
        });
        $product->unsetRelation('stocks');
        MasterPricing::bumpVersion();
    }

    /** A size nothing uses is deleted; one with data anywhere is put away, so that data keeps its size. */
    private function removeSizes(array $ids, Product $product): void
    {
        foreach (ProductStock::where('product_id', $product->id)->whereIn('id', $ids)->lockForUpdate()->get() as $stock) {
            if ($stock->isRemoved()) {
                continue;
            }
            if (VariationUse::none($product, $stock)) {
                $stock->delete();
            } else {
                $stock->setHiddenState(ProductStock::REMOVED);
            }
        }
    }

    /** A saved size got a level more or less below it: its cart lines follow it to the new name. */
    private function moveCartLines(ProductStock $stock, array $leaf): void
    {
        Cart::where('product_id', $stock->product_id)
            ->where(function ($query) use ($stock) {
                if ($stock->id_variant) {
                    $query->where('id_variant', $stock->id_variant)
                        ->orWhere(fn ($q) => $q->whereNull('id_variant')->where('variation', $stock->variant));
                } else {
                    $query->where('variation', (string) $stock->variant);
                    if ((string) $stock->variant === '') {
                        $query->orWhereNull('variation');
                    }
                }
            })
            ->where(fn ($query) => $query->whereNull('batch_id')->orWhereIn('batch_id', $stock->batches()->pluck('id')))
            ->update(['variation' => $leaf['variant'], 'id_variant' => $leaf['id_variant']]);
    }

    /** Stock now arrives through Batch / Lot Master, which calls this when a size is back in stock. */
    public function notifyRestocked(Product $product, array $restockedVariants): void
    {
        $this->dispatchRestockNotifications($product, $restockedVariants);
    }

    protected function dispatchRestockNotifications(Product $product, array $restockedVariants): void
    {
        $variantNames = array_values(array_unique($restockedVariants));
        $notificationType = NotificationType::where('type', 'product_restock')->first();
        if (!$notificationType) {
            Log::warning('[RestockNotification] notification_type_missing', ['product_id' => $product->id]);
            return;
        }

        $subscriberIds = ProductNotify::where('product_id', $product->id)->pluck('user_id');
        if ($subscriberIds->isEmpty()) {
            Log::info('[RestockNotification] no_subscribers', ['product_id' => $product->id]);
            return;
        }

        $users = User::whereIn('id', $subscriberIds)->get();
        if ($users->isEmpty()) {
            Log::info('[RestockNotification] users_not_found', ['product_id' => $product->id, 'user_ids' => $subscriberIds]);
            return;
        }

        $data = [
            'notification_type_id' => $notificationType->id,
            'product_id'           => $product->id,
            'product_slug'         => $product->slug,
            'product_name'         => $product->name,
            'variant_count'        => count($variantNames),
            'variant_names'        => $variantNames,
            'link'                 => route('product', $product->slug),
        ];

        Log::info('[RestockNotification] dispatch', [
            'product_id'    => $product->id,
            'variant_names' => $variantNames,
            'subscriber_count' => $users->count(),
        ]);

        Notification::send($users, new ProductRestockNotification($data));
    }
}
