<?php

namespace App\Http\Controllers;

use AizPackages\CombinationGenerate\Services\CombinationService;
use App\Http\Requests\ProductRequest;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\ProductTranslation;
use App\Models\Category;
use App\Models\Group;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Cart;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\Review;
use App\Models\Wishlist;
use App\Models\User;
use App\Notifications\ShopProductNotification;
use Carbon\Carbon;
use CoreComponentRepository;
use Artisan;
use Cache;
use App\Services\ProductService;
use App\Services\ProductTaxService;
use App\Services\ProductFlashDealService;
use App\Services\ProductStockService;
use App\Services\VariationTree;
use App\Services\VariationUse;
use App\Services\FrequentlyBoughtProductService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

use App\Exports\ProductStocksExport;
use Maatwebsite\Excel\Facades\Excel;

use App\Models\ProductStock;
use App\Models\TaxMaster;
use App\Models\ProductBatch;
use App\Models\DiscountMaster;
use App\Models\Coupon;
use App\Models\Company;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    protected $productService;
    protected $productTaxService;
    protected $productFlashDealService;
    protected $productStockService;
    protected $frequentlyBoughtProductService;

    public function __construct(
        ProductService $productService,
        ProductTaxService $productTaxService,
        ProductFlashDealService $productFlashDealService,
        ProductStockService $productStockService,
        FrequentlyBoughtProductService $frequentlyBoughtProductService
    ) {
        $this->productService = $productService;
        $this->productTaxService = $productTaxService;
        $this->productFlashDealService = $productFlashDealService;
        $this->productStockService = $productStockService;
        $this->frequentlyBoughtProductService = $frequentlyBoughtProductService;

        // Staff Permission Check
        $this->middleware(['permission:add_new_product'])->only('create');
        $this->middleware(['permission:add_new_product|product_edit'])->only('taxMasterLookup');
        $this->middleware(['permission:show_all_products'])->only('all_products');
        $this->middleware(['permission:show_in_house_products'])->only('admin_products');
        $this->middleware(['permission:show_seller_products'])->only('seller_products');
        $this->middleware(['permission:product_edit'])->only('admin_product_edit', 'seller_product_edit', 'variationDelete');
        $this->middleware(['permission:product_duplicate'])->only('duplicate');
        $this->middleware(['permission:product_delete'])->only('destroy');
        $this->middleware(['permission:set_category_wise_discount'])->only('categoriesWiseProductDiscount');
    }

    public function taxMasterLookup(Request $request)
    {
        $row = \App\Services\MasterTax::lookup((string) $request->input('hsn'));
        if ($row && ($row['kind_label'] ?? '') !== '') {
            $row['kind_label'] = translate($row['kind_label']);
        }
        if ($row && $row['source']) {
            $row['source'] = translate($row['source']);
        }

        return response()->json($row ?? ['found' => false]);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function admin_products(Request $request)
    {
        CoreComponentRepository::instantiateShopRepository();

        $type = 'In House';
        $col_name = null;
        $query = null;
        $sort_search = null;
        $selected_category_id = $request->category_id;

        $products = Product::where('added_by', 'admin')->where('auction_product', 0)->where('wholesale_product', 0);

        $products = $this->applyBackendCategoryFilter($products, $selected_category_id);
        $listingFilters = $this->listingColumnFilters($request);
        $products = $this->applyBackendListingColumnFilters($products, $listingFilters);

        if ($request->type != null && !$this->usesListingColumnSort($request)) {
            $var = explode(",", $request->type);
            $col_name = $var[0];
            $query = $var[1];
            $products = $products->orderBy($col_name, $query);
            $sort_type = $request->type;
        }
        if ($request->search != null) {
            $sort_search = $request->search;
            $products = $this->applyBackendSearchFilters($products, $sort_search);
        }
        [$products, $published_status] = $this->applyBackendPublishedFilter($products, $request);

        $products = $this->applyBackendListingSort($products, $request)
            ->where('digital', 0)
            ->with(['categories', 'main_category', 'main_group', 'brand', 'stocks.batches'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);
        $categories = $this->backendProductCategories();
        $listingGroups = Group::query()->orderBy('id')->get();
        $listingExtras = $this->productListingExtras($products);

        return view('backend.product.products.index', array_merge(
            compact('products', 'type', 'col_name', 'query', 'sort_search', 'published_status', 'categories', 'selected_category_id', 'listingFilters', 'listingGroups'),
            $listingExtras
        ));
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function seller_products(Request $request, $product_type)
    {
        $col_name = null;
        $query = null;
        $seller_id = null;
        $sort_search = null;
        $selected_category_id = $request->category_id;
        $products = Product::where('added_by', 'seller')->where('auction_product', 0)->where('wholesale_product', 0);
        $products = $this->applyBackendCategoryFilter($products, $selected_category_id);
        $listingFilters = $this->listingColumnFilters($request);
        $products = $this->applyBackendListingColumnFilters($products, $listingFilters);
        if ($request->has('user_id') && $request->user_id != null) {
            $products = $products->where('user_id', $request->user_id);
            $seller_id = $request->user_id;
        }
        if ($request->search != null) {
            $sort_search = $request->search;
            $products = $this->applyBackendSearchFilters($products, $sort_search);
        }
        if ($request->type != null && !$this->usesListingColumnSort($request)) {
            $var = explode(",", $request->type);
            $col_name = $var[0];
            $query = $var[1];
            $products = $products->orderBy($col_name, $query);
            $sort_type = $request->type;
        }
        [$products, $published_status] = $this->applyBackendPublishedFilter($products, $request);
        $products = $product_type == 'physical' ? $products->where('digital', 0) : $products->where('digital', 1);
        $products = $this->applyBackendListingSort($products, $request)
            ->with(['categories', 'main_category', 'main_group', 'brand', 'stocks.batches'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);
        $type = 'Seller';
        $categories = $this->backendProductCategories();

        if ($product_type == 'digital') {
            return view('backend.product.digital_products.index', compact('products', 'sort_search', 'type'));
        }
        $listingGroups = Group::query()->orderBy('id')->get();
        $listingExtras = $this->productListingExtras($products);

        return view('backend.product.products.index', array_merge(
            compact('products', 'type', 'col_name', 'query', 'seller_id', 'sort_search', 'published_status', 'categories', 'selected_category_id', 'listingFilters', 'listingGroups'),
            $listingExtras
        ));
    }

    public function all_products(Request $request)
    {
        $col_name = null;
        $query = null;
        $seller_id = null;
        $sort_search = null;
        $published_status = null;
        $selected_category_id = $request->category_id;
        $products = Product::where('auction_product', 0)->where('wholesale_product', 0);
        $products = $this->applyBackendCategoryFilter($products, $selected_category_id);
        $listingFilters = $this->listingColumnFilters($request);
        $products = $this->applyBackendListingColumnFilters($products, $listingFilters);
        if (get_setting('vendor_system_activation') != 1) {
            $products = $products->where('added_by', 'admin');
        }
        if ($request->has('user_id') && $request->user_id != null) {
            $products = $products->where('user_id', $request->user_id);
            $seller_id = $request->user_id;
        }
        if ($request->search != null) {
            $sort_search = $request->search;
            $products = $this->applyBackendSearchFilters($products, $sort_search);
        }
        
        if ($request->type != null && !$this->usesListingColumnSort($request)) {
            $var = explode(",", $request->type);
            $col_name = $var[0];
            $query = $var[1];
            $products = $products->orderBy($col_name, $query);
            $sort_type = $request->type;
        }

        if ($request->published_status != null && $request->published_status !== '') {
            $products = $products->where('published', $request->published_status);
            $published_status = $request->published_status;
        } else {
            $published_status = 'All';
        }

        $products = $this->applyBackendListingSort($products, $request)
            ->with(['categories', 'main_category', 'main_group', 'brand', 'stocks.batches'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);
        $type = 'All';
        $categories = $this->backendProductCategories();
        $listingGroups = Group::query()->orderBy('id')->get();
        $listingExtras = $this->productListingExtras($products);

        return view('backend.product.products.index', array_merge(
            compact('products', 'type', 'col_name', 'query', 'seller_id', 'sort_search', 'published_status', 'categories', 'selected_category_id', 'listingFilters', 'listingGroups'),
            $listingExtras
        ));
    }

    private function applyBackendCategoryFilter($products, $categoryId)
    {
        if (!$categoryId) {
            return $products;
        }

        return $products->where(function ($query) use ($categoryId) {
            $query->where('category_id', $categoryId)
                ->orWhereHas('categories', function ($categoryQuery) use ($categoryId) {
                    $categoryQuery->where('categories.id', $categoryId);
                });
        });
    }

    private function usesListingColumnSort(Request $request): bool
    {
        return in_array((string) $request->get('sort_by'), [
            'sku', 'name', 'category', 'stock', 'brand', 'role_price', 'group',
            'schedule', 'product_type', 'hsn', 'todays_deal', 'published', 'approved', 'featured',
        ], true);
    }

    private function applyBackendPublishedFilter($products, Request $request): array
    {
        if ($request->published_status === null || $request->published_status === '') {
            return [$products, null];
        }

        return [$products->where('published', $request->published_status), $request->published_status];
    }

    private function listingColumnFilters(Request $request): array
    {
        $filters = [];
        foreach ([
            'sku', 'product_name', 'brand', 'drug_name', 'drug_role', 'product_type', 'schedule',
            'group_id', 'marketed_by', 'manufactured_by', 'imported_by',
            'hsn', 'hs', 'origin', 'shipping_days',
            'cash_on_delivery', 'free_shipping', 'has_warranty', 'refundable',
            'todays_deal', 'featured', 'approved',
        ] as $key) {
            $filters[$key] = trim((string) $request->input($key, ''));
        }

        return $filters;
    }

    private function applyBackendListingColumnFilters($products, array $filters)
    {
        if (($filters['sku'] ?? '') !== '') {
            $like = '%' . $filters['sku'] . '%';
            $products = $products->whereHas('stocks', function ($query) use ($like) {
                $query->where('sku', 'like', $like);
            });
        }
        if (($filters['product_name'] ?? '') !== '') {
            $like = '%' . $filters['product_name'] . '%';
            $products = $products->where(function ($query) use ($like) {
                $query->where('name', 'like', $like)
                    ->orWhereHas('product_translations', function ($translationQuery) use ($like) {
                        $translationQuery->where('name', 'like', $like);
                    });
            });
        }
        if (($filters['brand'] ?? '') !== '') {
            $like = '%' . $filters['brand'] . '%';
            $products = $products->whereHas('brand', function ($query) use ($like) {
                $query->where('name', 'like', $like)
                    ->orWhereHas('brand_translations', function ($translationQuery) use ($like) {
                        $translationQuery->where('name', 'like', $like);
                    });
            });
        }
        if (($filters['drug_name'] ?? '') !== '') {
            $products = $products->where('drug_name', 'like', '%' . $filters['drug_name'] . '%');
        }
        if (($filters['drug_role'] ?? '') !== '') {
            $products = $products->where('role_label', 'like', '%' . $filters['drug_role'] . '%');
        }
        if (($filters['product_type'] ?? '') !== '') {
            $products = $products->where('product_type', 'like', '%' . $filters['product_type'] . '%');
        }
        if (($filters['schedule'] ?? '') !== '') {
            $products = $products->where('schedule', 'like', '%' . $filters['schedule'] . '%');
        }
        if (($filters['group_id'] ?? '') !== '') {
            $groupId = (int) $filters['group_id'];
            $products = $products->where(function ($query) use ($groupId) {
                $query->where('group_id', $groupId)
                    ->orWhereHas('groups', function ($groupQuery) use ($groupId) {
                        $groupQuery->where('groups.id', $groupId);
                    });
            });
        }
        if (($filters['marketed_by'] ?? '') !== '' && Schema::hasColumn('products', 'marketed_by_name')) {
            $like = '%' . $filters['marketed_by'] . '%';
            $products = $products->where(function ($query) use ($like) {
                $query->where('marketed_by_name', 'like', $like);
                if (Schema::hasColumn('products', 'marketed_by_id') && Schema::hasTable('companies')) {
                    $companyIds = Company::query()->where('company_name', 'like', $like)->pluck('id');
                    if ($companyIds->isNotEmpty()) {
                        $query->orWhereIn('marketed_by_id', $companyIds);
                    }
                }
            });
        }
        if (($filters['manufactured_by'] ?? '') !== '' && Schema::hasColumn('products', 'manufactured_by_names')) {
            $like = '%' . $filters['manufactured_by'] . '%';
            $products = $products->where(function ($query) use ($like) {
                $query->where('manufactured_by_names', 'like', $like);
                if (Schema::hasTable('companies')) {
                    $companyIds = Company::query()->where('company_name', 'like', $like)->pluck('id');
                    foreach ($companyIds as $companyId) {
                        $query->orWhere('manufactured_by_ids', 'like', '%' . $companyId . '%');
                    }
                }
            });
        }
        if (($filters['imported_by'] ?? '') !== '' && Schema::hasColumn('products', 'import_by_names')) {
            $like = '%' . $filters['imported_by'] . '%';
            $products = $products->where(function ($query) use ($like) {
                $query->where('import_by_names', 'like', $like);
                if (Schema::hasTable('companies')) {
                    $companyIds = Company::query()->where('company_name', 'like', $like)->pluck('id');
                    foreach ($companyIds as $companyId) {
                        $query->orWhere('import_by_ids', 'like', '%' . $companyId . '%');
                    }
                }
            });
        }
        foreach ([
            'hsn' => 'product_hsn',
            'hs' => 'product_hs',
            'origin' => 'product_origin',
            'shipping_days' => 'est_shipping_days',
        ] as $filterKey => $column) {
            if (($filters[$filterKey] ?? '') !== '' && Schema::hasColumn('products', $column)) {
                $products = $products->where($column, 'like', '%' . $filters[$filterKey] . '%');
            }
        }
        foreach (['cash_on_delivery', 'has_warranty', 'refundable', 'todays_deal', 'featured', 'approved'] as $flag) {
            if (($filters[$flag] ?? '') === '1' || ($filters[$flag] ?? '') === '0') {
                $products = $products->where($flag, (int) $filters[$flag]);
            }
        }
        if (($filters['free_shipping'] ?? '') === '1') {
            $products = $products->where('shipping_type', 'free');
        } elseif (($filters['free_shipping'] ?? '') === '0') {
            $products = $products->where(function ($query) {
                $query->whereNull('shipping_type')->orWhere('shipping_type', '!=', 'free');
            });
        }

        return $products;
    }

    private function applyBackendListingSort($products, Request $request)
    {
        if (!$this->usesListingColumnSort($request)) {
            return $products;
        }

        $sortBy = (string) $request->get('sort_by');
        $direction = strtolower((string) ($request->get('sort_dir') ?: $request->get('sort_order'))) === 'desc' ? 'desc' : 'asc';
        $columns = [
            'name' => 'products.name',
            'role_price' => 'products.unit_price',
            'schedule' => 'products.schedule',
            'product_type' => 'products.product_type',
            'hsn' => 'products.product_hsn',
            'todays_deal' => 'products.todays_deal',
            'published' => 'products.published',
            'approved' => 'products.approved',
            'featured' => 'products.featured',
        ];

        if ($sortBy === 'sku') {
            return $products->orderByRaw(
                "(SELECT MIN(LOWER(TRIM(product_stocks.sku))) FROM product_stocks WHERE product_stocks.product_id = products.id AND TRIM(product_stocks.sku) <> '') {$direction}"
            );
        }
        if ($sortBy === 'category') {
            return $products->orderByRaw('(select name from categories where categories.id = products.category_id limit 1) ' . $direction);
        }
        if ($sortBy === 'stock') {
            return $products->orderByRaw('(select coalesce(sum(coalesce((select sum(product_batches.qty) from product_batches where product_batches.product_stock_id = product_stocks.id), product_stocks.qty)), 0) from product_stocks where product_stocks.product_id = products.id) ' . $direction);
        }
        if ($sortBy === 'brand') {
            return $products->orderByRaw('(select name from brands where brands.id = products.brand_id limit 1) ' . $direction);
        }
        if ($sortBy === 'group') {
            return $products->orderByRaw('(select name from `groups` where `groups`.id = products.group_id limit 1) ' . $direction);
        }
        if (isset($columns[$sortBy])) {
            return $products->orderBy($columns[$sortBy], $direction);
        }

        return $products;
    }

    private function productListingExtras($products): array
    {
        $pageProducts = $products->getCollection();
        $productIds = $pageProducts->pluck('id')->map(fn ($id) => (int) $id)->all();
        $discountTypes = ['schemewise', 'pointwise', 'productwise', 'batchwise', 'amount_wise', 'couponwise'];
        $listingDiscounts = [];
        $listingCoupons = [];
        foreach ($productIds as $productId) {
            $listingDiscounts[$productId] = array_fill_keys($discountTypes, []);
            $listingCoupons[$productId] = [];
        }

        if ($productIds !== [] && Schema::hasTable('discount_masters')) {
            $today = now()->toDateString();
            $categoryIds = $pageProducts->flatMap(function ($product) {
                return $product->categories->pluck('id')->push($product->category_id);
            })->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            $groupIds = $pageProducts->pluck('group_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

            $rows = DiscountMaster::query()
                ->where('status', 1)
                ->where(function ($query) use ($today) {
                    $query->whereNull('from_date')->orWhereDate('from_date', '<=', $today);
                })
                ->where(function ($query) use ($today) {
                    $query->whereNull('to_date')->orWhereDate('to_date', '>=', $today);
                })
                ->where(function ($query) use ($productIds, $categoryIds, $groupIds) {
                    $query->whereIn('product_id', $productIds);
                    if ($categoryIds !== []) {
                        $query->orWhere(function ($categoryQuery) use ($categoryIds) {
                            $categoryQuery->where('applied_on', 'category')->whereIn('category_id', $categoryIds);
                        });
                    }
                    if ($groupIds !== []) {
                        $query->orWhere(function ($groupQuery) use ($groupIds) {
                            $groupQuery->where('applied_on', 'group')->whereIn('group_id', $groupIds);
                        });
                    }
                })
                ->get(['product_id', 'category_id', 'group_id', 'applied_on', 'discount_type', 'discount_code']);

            foreach ($pageProducts as $product) {
                $productCategoryIds = $product->categories->pluck('id')->push($product->category_id)->filter()->map(fn ($id) => (int) $id)->all();
                $productGroupId = (int) $product->group_id;
                foreach ($rows as $row) {
                    $matchesProduct = (int) $row->product_id === (int) $product->id;
                    $matchesCategory = $row->applied_on === 'category' && in_array((int) $row->category_id, $productCategoryIds, true);
                    $matchesGroup = $row->applied_on === 'group' && $productGroupId && (int) $row->group_id === $productGroupId;
                    if (!$matchesProduct && !$matchesCategory && !$matchesGroup) {
                        continue;
                    }
                    $type = (string) $row->discount_type;
                    $code = trim((string) $row->discount_code);
                    if ($code === '' || !isset($listingDiscounts[$product->id][$type]) || in_array($code, $listingDiscounts[$product->id][$type], true)) {
                        continue;
                    }
                    $listingDiscounts[$product->id][$type][] = $code;
                }
            }
        }

        // The Coupon line lists Discount Master Couponwise offers; the old Coupons page is not used.
        foreach ($productIds as $productId) {
            $listingCoupons[$productId] = $listingDiscounts[$productId]['couponwise'];
        }

        $companyColumnsReady = Schema::hasColumn('products', 'marketed_by_id')
            && Schema::hasColumn('products', 'manufactured_by_ids')
            && Schema::hasColumn('products', 'import_by_ids');
        $listingCompanies = [];
        if ($companyColumnsReady && Schema::hasTable('companies') && $productIds !== []) {
            $companyIds = [];
            foreach ($pageProducts as $product) {
                if (!empty($product->marketed_by_id)) {
                    $companyIds[] = (int) $product->marketed_by_id;
                }
                foreach (json_decode($product->manufactured_by_ids ?? '[]', true) ?: [] as $companyId) {
                    $companyIds[] = (int) $companyId;
                }
                foreach (json_decode($product->import_by_ids ?? '[]', true) ?: [] as $companyId) {
                    $companyIds[] = (int) $companyId;
                }
            }
            $companyIds = array_values(array_unique(array_filter($companyIds)));
            if ($companyIds !== []) {
                $listingCompanies = Company::query()->whereIn('id', $companyIds)->pluck('company_name', 'id')->all();
            }
        }

        return compact('listingDiscounts', 'listingCoupons', 'listingCompanies', 'companyColumnsReady');
    }

    private function backendProductCategories()
    {
        return Category::where('digital', 0)->orderBy('name')->get(['id', 'name', 'parent_id']);
    }

    private function applyBackendSearchFilters($products, string $search)
    {
        $search = trim($search);

        if ($search === '') {
            return $products;
        }

        $matchingAttributeIds = Attribute::query()
            ->where('name', 'like', '%' . $search . '%')
            ->orWhereHas('attribute_translations', function ($attributeTranslationQuery) use ($search) {
                $attributeTranslationQuery->where('name', 'like', '%' . $search . '%');
            })
            ->pluck('id')
            ->toArray();

        $matchingAttributeValues = AttributeValue::query()
            ->where('value', 'like', '%' . $search . '%')
            ->pluck('value')
            ->toArray();

        return $products->where(function ($query) use ($search, $matchingAttributeIds, $matchingAttributeValues) {
            $query->where('name', 'like', '%' . $search . '%')
                ->orWhereHas('product_translations', function ($productTranslationQuery) use ($search) {
                    $productTranslationQuery->where('name', 'like', '%' . $search . '%');
                })
                ->orWhere('drug_name', 'like', '%' . $search . '%')
                ->orWhere('role_label', 'like', '%' . $search . '%')
                ->orWhere('schedule', 'like', '%' . $search . '%')
                ->orWhereHas('stocks', function ($stockQuery) use ($search) {
                    $stockQuery->where('sku', 'like', '%' . $search . '%');
                })
                ->orWhere('choice_options', 'like', '%"' . $search . '"%')
                ->orWhereHas('brand', function ($brandQuery) use ($search) {
                    $brandQuery->where('name', 'like', '%' . $search . '%')
                        ->orWhereHas('brand_translations', function ($brandTranslationQuery) use ($search) {
                            $brandTranslationQuery->where('name', 'like', '%' . $search . '%');
                        });
                })
                ->orWhereHas('categories', function ($categoryQuery) use ($search) {
                    $categoryQuery->where('name', 'like', '%' . $search . '%')
                        ->orWhereHas('category_translations', function ($categoryTranslationQuery) use ($search) {
                            $categoryTranslationQuery->where('name', 'like', '%' . $search . '%');
                        });
                })
                ->orWhereHas('main_category', function ($categoryQuery) use ($search) {
                    $categoryQuery->where('name', 'like', '%' . $search . '%')
                        ->orWhereHas('category_translations', function ($categoryTranslationQuery) use ($search) {
                            $categoryTranslationQuery->where('name', 'like', '%' . $search . '%');
                        });
                });

            if (!empty($matchingAttributeIds)) {
                $query->orWhere(function ($attributeIdQuery) use ($matchingAttributeIds) {
                    foreach ($matchingAttributeIds as $attributeId) {
                        $attributeIdQuery->orWhere('attributes', 'like', '%"' . $attributeId . '"%');
                    }
                });
            }

            if (!empty($matchingAttributeValues)) {
                $query->orWhere(function ($attributeValueQuery) use ($matchingAttributeValues) {
                    foreach ($matchingAttributeValues as $attributeValue) {
                        $attributeValueQuery->orWhere('choice_options', 'like', '%"' . $attributeValue . '"%');
                    }
                });
            }
        });
    }


    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        CoreComponentRepository::initializeCache();

        $categories = Category::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenCategories')
            ->orderByRaw("FIELD(id, 83, 84) DESC")
            ->get();

        $groups = Group::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenGroups')
            ->orderBy('name', 'asc')
            ->get();

        return view('backend.product.products.create', compact('categories', 'groups'));
    }

    public function add_more_choice_option(Request $request)
    {
        $all_attribute_values = AttributeValue::with('attribute')->where('attribute_id', $request->attribute_id)->get();

        $html = '';

        foreach ($all_attribute_values as $row) {
            $html .= '<option value="' . $row->value . '">' . $row->value . '</option>';
        }

        echo json_encode($html);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(ProductRequest $request)
    {
        try {
            $leaves = $this->postedLeaves($request);
        } catch (InvalidArgumentException $exception) {
            flash($exception->getMessage())->error();
            return back()->withInput();
        }

        if ($request->has('choice_no')) {
            foreach ($request->input('choice_no') as $choiceNo) {
                $choiceOptionsKey = 'choice_options_' . $choiceNo;

                if (!$request->has($choiceOptionsKey)) {
                    flash(translate("Please select the Attribute"))->error();
                    return back();
                }
            }
        }


        $product = $this->productService->store($request->except([
            '_token',
            'sku',
            'choice',
            'tax_id',
            'tax',
            'tax_type',
            'flash_deal_id',
            'flash_discount',
            'flash_discount_type'
        ]));
        $request->merge(['product_id' => $product->id]);

        //Product categories
        $product->categories()->attach($request->category_ids);
        //Product groups
        if ($request->filled('group_ids')) {
            $product->groups()->attach($request->group_ids);
        }

        //Flash Deal
        $this->productFlashDealService->store($request->only([
            'flash_deal_id',
            'flash_discount',
            'flash_discount_type'
        ]), $product);

        //Product Stock
        if ($leaves !== null) {
            $this->productStockService->saveTree($leaves, $product);
        } else {
            $this->productStockService->store($request->only([
                'colors_active',
                'colors',
                'choice_no',
                'unit_price',
                'mrp_price',
                'sku',
                'current_stock',
                'length',
                'width',
                'height',
                'weight',
                'count',
                'min_qty',
                'scheme',
                'product_exp_date',
                'qty_per_piece',
                'qty_per_buffer_box',
                'total_qty_per_case',
                'weight_buffer_box',
                'weight_case',
                'buffer_length',
                'buffer_width',
                'buffer_height',
                'case_length',
                'case_width',
                'case_height',
                'product_id'
            ]), $product);
        }

        // Frequently Bought Products
        $this->frequentlyBoughtProductService->store($request->only([
            'product_id',
            'frequently_bought_selection_type',
            'fq_bought_product_ids',
            'fq_bought_product_category_id'
        ]));

        // Product Translations
        $request->merge(['lang' => env('DEFAULT_LANGUAGE')]);
        ProductTranslation::create($request->only([
            'lang',
            'name',
            'unit',
            'description',
            'product_id'
        ]));

        flash(translate('Product has been inserted successfully'))->success();

        Artisan::call('view:clear');
        Artisan::call('cache:clear');

        return redirect()->route('products.admin');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function admin_product_edit(Request $request, $id)
    {
        CoreComponentRepository::initializeCache();

        $product = Product::findOrFail($id);
        if ($product->digital == 1) {
            return redirect('admin/digitalproducts/' . $id . '/edit');
        }

        $lang = fallback_lang($request->lang);
        $tags = json_decode($product->tags);
        $categories = Category::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenCategories')
            ->orderByRaw("FIELD(id, 83, 84) DESC")
            ->get();
        $groups = Group::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenGroups')
            ->orderBy('name', 'asc')
            ->get();
        return view('backend.product.products.edit', compact('product', 'categories', 'groups', 'tags', 'lang'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function seller_product_edit(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        if ($product->digital == 1) {
            return redirect('digitalproducts/' . $id . '/edit');
        }
        $lang = fallback_lang($request->lang);
        $tags = json_decode($product->tags);
        // $categories = Category::all();
        $categories = Category::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenCategories')
            ->get();
        $groups = Group::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenGroups')
            ->orderBy('name', 'asc')
            ->get();

        return view('backend.product.products.edit', compact('product', 'categories', 'groups', 'tags', 'lang'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(ProductRequest $request, Product $product)
    {
        $request->merge(['lang' => fallback_lang($request->input('lang'))]);

        try {
            $leaves = $this->postedLeaves($request, $product);
        } catch (InvalidArgumentException $exception) {
            flash($exception->getMessage())->error();
            return back()->withInput();
        }

        if ($request->has('choice_no')) {
            foreach ($request->input('choice_no') as $choiceNo) {
                $choiceOptionsKey = 'choice_options_' . $choiceNo;

                if (!$request->has($choiceOptionsKey)) {
                    flash(translate("Please select the Attribute"))->error();
                    return back();
                }
            }
        }

        //Product
        $product = $this->productService->update($request->except([
            '_token',
            // 'sku',
            'choice',
            'tax_id',
            'tax',
            'tax_type',
            'flash_deal_id',
            'flash_discount',
            'flash_discount_type'
        ]), $product);

        $request->merge(['product_id' => $product->id]);

        //Product categories
        $product->categories()->sync($request->category_ids);
        //Product groups
        $product->groups()->sync($request->group_ids ?? []);



        if ($leaves !== null) {
            $this->productStockService->saveTree($leaves, $product);
        } elseif ($request->has('reset_variant_prices') && !$product->stocks()->exists()) {

            // Delete product batches linked to stocks, then product stock
            $stockIds = $product->stocks()->pluck('id');
            \App\Models\ProductBatch::whereIn('product_stock_id', $stockIds)->delete();
            $product->stocks()->delete();
            
            $this->productStockService->store($request->only([
                'colors_active',
                'colors',
                'choice_no',
                'unit_price',
                'mrp_price',
                'sku',
                'current_stock',
                'length',
                'width',
            'height',
            'weight',
            'count',
            'min_qty',
            'scheme',
            'product_exp_date',
            'qty_per_piece',
            'qty_per_buffer_box',
            'total_qty_per_case',
            'weight_buffer_box',
            'weight_case',
            'buffer_length',
            'buffer_width',
            'buffer_height',
            'case_length',
            'case_width',
            'case_height',
            'product_id'
        ]), $product);

        } else {
            //Product Stock
            $this->productStockService->update($request->only([
                'colors_active',
                'colors',
                'choice_no',
                'unit_price',
                'mrp_price',
                'sku',
                'current_stock',
                'length',
                'width',
            'height',
            'weight',
            'count',
            'min_qty',
            'scheme',
            'product_exp_date',
            'qty_per_piece',
            'qty_per_buffer_box',
            'total_qty_per_case',
            'weight_buffer_box',
            'weight_case',
            'buffer_length',
            'buffer_width',
            'buffer_height',
            'case_length',
            'case_width',
            'case_height',
            'product_id'
        ]), $product);

        }

        //Flash Deal
        $this->productFlashDealService->store($request->only([
            'flash_deal_id',
            'flash_discount',
            'flash_discount_type'
        ]), $product);

        // Frequently Bought Products
        $product->frequently_bought_products()->delete();
        $this->frequentlyBoughtProductService->store($request->only([
            'product_id',
            'frequently_bought_selection_type',
            'fq_bought_product_ids',
            'fq_bought_product_category_id'
        ]));

        // Product Translations
        ProductTranslation::updateOrCreate(
            $request->only([
                'lang',
                'product_id'
            ]),
            $request->only([
                'name',
                'unit',
                'description'
            ])
        );

        flash(translate('Product has been updated successfully'))->success();

        Artisan::call('view:clear');
        Artisan::call('cache:clear');
        if ($request->has('tab') && $request->tab != null) {
            return Redirect::to(URL::previous() . "#" . $request->tab);
        }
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
        $product = Product::findOrFail($id);

        $product->product_translations()->delete();
        $product->categories()->detach();
        $product->groups()->detach();
        // Delete product batches linked to stocks first, then stocks
        $stockIds = $product->stocks()->pluck('id');
        \App\Models\ProductBatch::whereIn('product_stock_id', $stockIds)->delete();
        $product->stocks()->delete();
        $product->taxes()->delete();
        $product->frequently_bought_products()->delete();
        $product->last_viewed_products()->delete();
        $product->flash_deal_products()->delete();
        deleteProductReview($product);
        if (Product::destroy($id)) {
            Cart::where('product_id', $id)->delete();
            Wishlist::where('product_id', $id)->delete();

            flash(translate('Product has been deleted successfully'))->success();

            Artisan::call('view:clear');
            Artisan::call('cache:clear');

            return back();
        } else {
            flash(translate('Something went wrong'))->error();
            return back();
        }
    }

    public function bulk_product_delete(Request $request)
    {
        if ($request->id) {
            foreach ($request->id as $product_id) {
                $this->destroy($product_id);
            }
        }

        return 1;
    }

    /**
     * Duplicates the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function duplicate(Request $request, $id)
    {
        $product = Product::find($id);

        //Product
        $product_new = $this->productService->product_duplicate_store($product);

        //Product Stock
        $this->productStockService->product_duplicate_store($product->stocks, $product_new);

        //VAT & Tax
        $this->productTaxService->product_duplicate_store($product->getRelationValue('taxes'), $product_new);

        // Product Categories
        foreach ($product->product_categories as $product_category) {
            ProductCategory::insert([
                'product_id' => $product_new->id,
                'category_id' => $product_category->category_id,
            ]);
        }
        foreach ($product->product_groups as $product_group) {
            ProductGroup::insert([
                'product_id' => $product_new->id,
                'group_id' => $product_group->group_id,
            ]);
        }

        // Frequently Bought Products
        $this->frequentlyBoughtProductService->product_duplicate_store($product->frequently_bought_products, $product_new);

        flash(translate('Product has been duplicated successfully'))->success();
        if ($request->type == 'In House')
            return redirect()->route('products.admin');
        elseif ($request->type == 'Seller')
            return redirect()->route('products.seller');
        elseif ($request->type == 'All')
            return redirect()->route('products.all');
    }

    public function get_products_by_brand(Request $request)
    {
        $products = Product::where('brand_id', $request->brand_id)->get();
        return view('partials.product_select', compact('products'));
    }

    public function updateTodaysDeal(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $product->todays_deal = $request->status;
        $product->save();
        Cache::forget('todays_deal_products');
        return 1;
    }

    public function updatePublished(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $product->published = $request->status;

        if ($product->added_by == 'seller' && addon_is_activated('seller_subscription') && $request->status == 1) {
            $shop = $product->user->shop;
            if (
                $shop->package_invalid_at == null
                || Carbon::now()->diffInDays(Carbon::parse($shop->package_invalid_at), false) < 0
                || $shop->product_upload_limit <= $shop->user->products()->where('published', 1)->count()
            ) {
                return 0;
            }
        }

        $product->save();

        Artisan::call('view:clear');
        Artisan::call('cache:clear');
        return 1;
    }

    public function updateProductApproval(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $product->approved = $request->approved;

        if ($product->added_by == 'seller' && addon_is_activated('seller_subscription')) {
            $shop = $product->user->shop;
            if (
                $shop->package_invalid_at == null
                || Carbon::now()->diffInDays(Carbon::parse($shop->package_invalid_at), false) < 0
                || $shop->product_upload_limit <= $shop->user->products()->where('published', 1)->count()
            ) {
                return 0;
            }
        }

        $product->save();

        $users                  = User::findMany($product->user_id);
        $data = array();
        $data['product_type']   = $product->digital ==  0 ? 'physical' : 'digital';
        $data['status']         = $request->approved == 1 ? 'approved' : 'rejected';
        $data['product']        = $product;
        $data['notification_type_id'] = get_notification_type('seller_product_approved', 'type')->id;
        Notification::send($users, new ShopProductNotification($data));

        Artisan::call('view:clear');
        Artisan::call('cache:clear');
        return 1;
    }

    public function updateFeatured(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $product->featured = $request->status;
        if ($product->save()) {
            Artisan::call('view:clear');
            Artisan::call('cache:clear');
            return 1;
        }
        return 0;
    }

    public function updateListingFlag(Request $request)
    {
        $product = Product::findOrFail($request->id);
        $status = $request->status ? 1 : 0;
        $field = (string) $request->field;

        if (in_array($field, ['cash_on_delivery', 'refundable', 'has_warranty'], true)) {
            $product->{$field} = $status;
        } elseif ($field === 'free_shipping') {
            $product->shipping_type = $status ? 'free' : 'flat_rate';
            if ($status) {
                $product->shipping_cost = 0;
            }
        } else {
            return 0;
        }

        $product->save();
        return 1;
    }

    /**
     * The sizes from the product form's variation tree, checked against the masters. Null when the
     * form sent no tree. The product's own colors, attributes and values are put on the request.
     */
    private function postedLeaves(Request $request, ?Product $product = null): ?array
    {
        if (!$request->filled('variation_tree')) {
            return null;
        }

        $leaves = VariationTree::parse($request->input('variation_tree'), $product);
        if ($leaves === null) {
            return null;
        }
        foreach ($leaves as $leaf) {
            $sku = trim((string) $request->input('sku_' . $leaf['key']));
            if ($leaf['stock_id'] === null && !$request->boolean('is_hidden_' . $leaf['key']) && in_array($sku, ['', '-'], true)) {
                throw new InvalidArgumentException(translate('Enter the SKU of') . ' ' . $leaf['variant']);
            }
        }
        $request->merge(VariationTree::choices($leaves, $product));

        return $leaves;
    }

    /** The size cards under the variation tree, for the add and the edit product page. */
    private function variationSizes(Request $request, ?Product $product = null)
    {
        $leaves = [];
        $error = null;
        try {
            $leaves = VariationTree::parse($request->input('variation_tree'), $product) ?? [];
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }

        return view('backend.product.products.partials.variation_sizes', compact('leaves', 'error', 'product'));
    }

    /**
     * The box shown before saved sizes are deleted: what goes, what stays, and where they have data.
     * With "level", the level below one value is taken off, and one of its sizes carries on as that value.
     */
    public function variationDelete(Request $request)
    {
        $product = Product::with('stocks.batches')->findOrFail($request->id);
        $paths = VariationTree::fromProduct($product)['paths'];
        $ids = array_values(array_intersect(array_map('intval', (array) $request->input('stock_ids')), array_keys($paths)));
        abort_if($ids === [], 404);

        $sizes = $product->stocks->whereIn('id', $ids)->map(fn ($stock) => [
            'id' => (int) $stock->id,
            'name' => VariationTree::fullName($paths[$stock->id]),
            'path' => $paths[$stock->id],
            'sku' => trim((string) $stock->sku, " -"),
            'image' => $stock->image ?: $product->thumbnail_img,
            'pieces' => VariationUse::pieces($stock),
            'uses' => VariationUse::of($product, $stock),
        ])->sortByDesc(fn ($size) => [$size['pieces'], count($size['uses']), -$size['id']])->values();

        $level = null;
        if ($request->boolean('level')) {
            $depth = (int) $request->input('depth');
            abort_if($depth < 1 || $sizes->contains(fn ($size) => count($size['path']) <= $depth), 404);
            $path = $sizes[0]['path'];
            $level = [
                'stays' => VariationTree::fullName(array_slice($path, 0, $depth)),
                'attribute' => str_replace('_', ' ', VariationTree::attributeNames([$path[$depth]['attribute']])[$path[$depth]['attribute']] ?? ''),
                'keep' => $sizes[0]['id'],
            ];
        }
        $others = array_map([VariationTree::class, 'fullName'], array_values(array_diff_key($paths, array_flip($ids))));

        return view('backend.product.products.partials.variation_delete', compact('product', 'sizes', 'level', 'others'));
    }

    public function sku_combination(Request $request)
    {
        if ($request->filled('variation_tree')) {
            return $this->variationSizes($request);
        }

        $options = array();
        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            $colors_active = 1;
            array_push($options, $request->colors);
        } else {
            $colors_active = 0;
        }

        $unit_price = $request->unit_price;
        $product_name = $request->name;

        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $name = 'choice_options_' . $no;
                // foreach (json_decode($request[$name][0]) as $key => $item) {
                if (isset($request[$name])) {
                    $data = array();
                    foreach ($request[$name] as $key => $item) {
                        // array_push($data, $item->value);
                        array_push($data, $item);
                    }
                    array_push($options, $data);
                }
            }
        }

        $combinations = (new CombinationService())->generate_combination($options);
        return view('backend.product.products.sku_combinations', compact('combinations', 'unit_price', 'colors_active', 'product_name'));
    }

    public function sku_combination_edit(Request $request)
    {
        $product = Product::findOrFail($request->id);
        if ($request->filled('variation_tree')) {
            return $this->variationSizes($request, $product);
        }

        $options = array();
        if ($request->has('colors_active') && $request->has('colors') && count($request->colors) > 0) {
            $colors_active = 1;
            array_push($options, $request->colors);
        } else {
            $colors_active = 0;
        }

        $product_name = $request->name;
        $unit_price = $request->unit_price;

        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $name = 'choice_options_' . $no;
                // foreach (json_decode($request[$name][0]) as $key => $item) {
                if (isset($request[$name])) {
                    $data = array();
                    foreach ($request[$name] as $key => $item) {
                        // array_push($data, $item->value);
                        array_push($data, $item);
                    }
                    array_push($options, $data);
                }
            }
        }

        $combinations = (new CombinationService())->generate_combination($options);
        return view('backend.product.products.sku_combinations_edit', compact('combinations', 'unit_price', 'colors_active', 'product_name', 'product'));
    }

    public function product_search(Request $request)
    {
        $products = $this->productService->product_search($request->except(['_token']));
        return view('partials.product.product_search', compact('products'));
    }

    public function get_selected_products(Request $request)
    {
        $products = product::whereIn('id', $request->product_ids)->get();
        return  view('partials.product.frequently_bought_selected_product', compact('products'));
    }

    public function setProductDiscount(Request $request)
    {
        return $this->productService->setCategoryWiseDiscount($request->except(['_token']));
    }

    public function role_prices(Request $request)
    { //price by role
        return view('backend.product.settings.role_prices');
    }

    public function download_stock_Excel(Request $request)
    {
        $fileName = 'product-stock-excel-' . now()->format('Y-m-d-H-i-s') . '.xlsx';
        // Get query parameters from the request
        $type = $request->query('type');
        $search = $request->query('search');
        $published_status = $request->query('published_status');

        // var_dump($type);
        // var_dump($search);
        // var_dump($published_status);
        // exit;

        // Pass them to the export class
        return Excel::download(new ProductStocksExport($type, $search, $published_status), $fileName);
    }

    public function upload_excel_update_stock(Request $request)
    {
        $request->validate([
            'price_file' => 'required|file|mimes:xlsx,xls,csv,txt'
        ]);

        $path = $request->file('price_file')->store('temp');

        $rows = Excel::toArray([], $path)[0]; // Get first sheet data

        Storage::delete($path);

        $errors = [];
        $updates = [];

        foreach ($rows as $index => $row) {
            // Skip header row
            if ($index == 0) continue;

            // Support both old (stock-only) and new (stock+batch) export formats
            // Old format headers:
            // Product ID | Stock ID | SKU | Product Name | Variant Details | Purchase Price | PTS Percentage
            // New format headers:
            // Product ID | Stock ID | Batch ID | SKU | Product Name | Variant Details | Batch Code | Purchase Price | PTS Percentage

            $colCount = count($row);

            if ($colCount >= 9) {
                // New format with batch columns
                $productId      = $row[0] ?? null;
                $stockId        = $row[1] ?? null;
                $batchId        = $row[2] ?? null;
                $sku            = $row[3] ?? null;
                $productName    = $row[4] ?? null;
                $variantDetails = $row[5] ?? null;
                $batchCode      = $row[6] ?? null;
                $sellingPrice   = $row[7] ?? null;
                $pts_percentage = $row[8] ?? null;
            } else {
                // Fallback to old format (no batch info)
                $productId      = $row[0] ?? null;
                $stockId        = $row[1] ?? null;
                $batchId        = null;
                $sku            = $row[2] ?? null;
                $productName    = $row[3] ?? null;
                $variantDetails = $row[4] ?? null;
                $batchCode      = null;
                $sellingPrice   = $row[5] ?? null;
                $pts_percentage = $row[6] ?? null;
            }

            if (empty($sellingPrice) || empty($pts_percentage)) continue; //commented by rashid

            $rowData = [
                'product_id' => $productId,
                'stock_id' => $stockId,
                'batch_id' => $batchId ?? null,
                'sku' => $sku,
                'product_name' => $productName,
                'variant_details' => $variantDetails,
                'batch_code' => $batchCode ?? null,
                'selling_price' => $sellingPrice,
                'pts_percentage' => $pts_percentage
            ];

            // Validate MRP and Selling Price
            if ($pts_percentage === null || $pts_percentage === '') {
                $errors[] = $rowData;
                $rowData['pts_percentage'] = 0; // Temp fix
                // continue;
            }

            if($sellingPrice === null || $sellingPrice === ''){
                $errors[] = $rowData;
                $rowData['selling_price'] = 0; // Temp fix
                // continue;
            }

            if (!is_numeric($pts_percentage)) {
                $errors[] = $rowData;
                $rowData['pts_percentage'] = 0; // Temp fix
                // continue;
            }

             if (!is_numeric($sellingPrice)) {
                $errors[] = $rowData;
                $rowData['selling_price'] = 0; // Temp fix
                // continue;
            }

            // if (floatval($pts_percentage) <= 0 || floatval($sellingPrice) <= 0) {
            if (floatval($sellingPrice) <= 0) {
                $errors[] = $rowData;
                $rowData['selling_price'] = 0; // Temp fix
                // continue;
            }

            // If all validations pass, add to updates
            $updates[] = $rowData;
        }


        // Process updates in chunks
        $productMinPrices = [];

        // Step 1: Find lowest selling price per product along with corresponding MRP
        foreach ($updates as $update) {
            $productId = $update['product_id'];
            $sellingPrice = $update['selling_price'];
            $mrpPrice = $update['selling_price'];
            $pts_percentage = $update['pts_percentage'];

            if (!isset($productMinPrices[$productId])) {
                $productMinPrices[$productId] = [
                    'selling_price' => $sellingPrice,
                    'mrp_price' => $mrpPrice,
                    'pts_percentage' => $pts_percentage
                ];
            } else {
                if ($sellingPrice < $productMinPrices[$productId]['selling_price']) {
                    $productMinPrices[$productId] = [
                        'selling_price' => $sellingPrice,
                        'mrp_price' => $mrpPrice,
                        'pts_percentage' => $pts_percentage
                    ];
                }
            }
        }

        // Step 2: Update stocks/batches in chunks
        foreach (array_chunk($updates, 100) as $chunk) {
            foreach ($chunk as $update) {
                $stock = ProductStock::find($update['stock_id']);

                // Update batch-level pricing if batch is provided and valid
                if (!empty($update['batch_id'])) {
                    $batch = ProductBatch::where('id', $update['batch_id'])
                        ->where('product_stock_id', $update['stock_id'])
                        ->first();

                    if ($batch) {
                        // Treat selling_price as the batch's base price for role pricing

                        // $batch->mrp_price  = $update['selling_price'];
                        $batch->role_price = generateRoleBasedPrices_excel($update['selling_price'], $update['pts_percentage']);
                        $batch->save();
                    }
                }

                // Preserve existing behaviour: keep stock base price updated
                if ($stock) {
                    // Keep stock price in sync for legacy code paths
                    $stock->price = $update['selling_price'];
                    // Role prices have been moved to batches; avoid writing conflicting stock-level role_price
                    // $stock->role_price = generateRoleBasedPrices_excel($update['selling_price'], $update['pts_percentage']);
                    $stock->save();
                }
            }
        }

        // Step 3: Update products in chunks only if selling price is lower
        foreach (array_chunk($productMinPrices, 100, true) as $chunk) {
            foreach ($chunk as $productId => $prices) {
                $product = Product::find($productId);

                // if ($product && $prices['selling_price'] < $product->unit_price) {
                    //$product->mrp_price = $prices['mrp_price']; // commented by rashid
                    // $product->mrp_role_price = generateRoleBasedPrices_excel($prices['mrp_price'], $prices['pts_percentage']);


                    // $product->unit_price = $prices['selling_price'];
                    // $product->role_price = generateRoleBasedPrices_excel($prices['selling_price'], $prices['pts_percentage']);

                    if ($prices['selling_price'] != 0) {
                        $product->published = 1;
                    }  

                    $product->save();
                    // echo "Updated Product ID: {$productId} with MRP: {$prices['mrp_price']} and Selling Price: {$prices['selling_price']}\n";
                // }
            }
        }

        Artisan::call('cache:clear');

        if (!empty($errors)) {
            // Generate error file
            $errorContent = '';

            foreach ($errors as $error) {
                $errorContent .= "Product ID : " . ($error['product_id'] ?? '') . "\n";
                $errorContent .= "Stock ID : " . ($error['stock_id'] ?? '') . "\n";
                $errorContent .= "SKU : " . ($error['sku'] ?? '') . "\n";
                $errorContent .= "Product Name : " . ($error['product_name'] ?? '') . "\n";
                $errorContent .= "Variant Details : " . ($error['variant_details'] ?? '') . "\n";
                $errorContent .= "Purchase Price : " . ($error['selling_price'] ?? '') . "\n";
                $errorContent .= "Pts Percentage : " . ($error['pts_percentage'] ?? '') . "\n";
                $errorContent .= str_repeat("-", 40) . "\n";
            }

            $fileName = 'price_update_errors_' . time() . '.txt';
            Storage::disk('public')->put('temp/' . $fileName, $errorContent);

            return response()->json([
                'status' => 'error',
                'message' => 'Other products have been updated, but some rows encountered errors due to validation failures. Please check the error file for details.',
                'file' => static_asset('storage/temp/' . $fileName)
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Prices updated successfully.'
        ]);
    }
}
