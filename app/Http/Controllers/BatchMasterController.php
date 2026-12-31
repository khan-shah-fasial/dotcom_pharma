<?php

namespace App\Http\Controllers;

use App\Http\Requests\BatchMasterRequest;
use App\Models\BatchAdjustment;
use App\Models\BatchMaster;
use App\Models\Company;
use App\Models\DiscountMaster;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Upload;
use App\Services\BatchLots;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BatchMasterController extends Controller
{
    public function __construct()
    {
        $this->middleware(['permission:view_all_batch_masters'])->only(['index', 'adjust', 'lookupStocks', 'lookupStock']);
        $this->middleware(['permission:view_all_batch_masters|add_batch_master|edit_batch_master'])->only(['revealRate']);
        $this->middleware(['permission:add_batch_master'])->only(['create', 'store']);
        $this->middleware(['permission:edit_batch_master'])->only(['edit', 'update', 'updateStatus', 'adjustStore']);
        $this->middleware(['permission:delete_batch_master'])->only(['destroy', 'destroyLot']);
    }

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        [$sortBy, $sortDir, $sortColumn] = BatchMaster::resolveSort(
            (string) $request->input('sort_by', 'id'),
            (string) $request->input('sort_dir', 'desc')
        );

        $tableReady = BatchMaster::tableReady();
        $extended = BatchMaster::extendedColumnsReady();
        $batches = null;

        if ($tableReady) {
            $query = $this->listingQuery();
            BatchMaster::applyListingFilters($query, $filters);
            $this->applySort($query, $sortBy, $sortDir, $sortColumn);
            $batches = $query->paginate(15)->withQueryString();
            $this->warmBatchVariants($batches);
            $this->attachListingDiscounts($batches);
        }

        return view('backend.product.batch_master.index', compact(
            'batches',
            'filters',
            'tableReady',
            'extended',
            'sortBy',
            'sortDir'
        ) + ['showPurchaseRate' => $this->purchaseRateVisible()]);
    }

    public function adjust(Request $request)
    {
        if (!BatchMaster::tableReady()) {
            flash(translate('Batch / Lot Master table is not ready yet.'))->error();

            return redirect()->route('batch_masters.index');
        }

        $filters = $this->filters($request);
        [$sortBy, $sortDir, $sortColumn] = BatchMaster::resolveSort(
            (string) $request->input('sort_by', 'id'),
            (string) $request->input('sort_dir', 'desc')
        );
        $extended = BatchMaster::extendedColumnsReady();
        $adjustmentsReady = BatchMaster::adjustmentsReady();
        $query = $this->listingQuery();
        BatchMaster::applyListingFilters($query, $filters);
        $this->applySort($query, $sortBy, $sortDir, $sortColumn);
        $batches = $query->paginate(15)->withQueryString();
        $this->warmBatchVariants($batches);
        $this->attachListingDiscounts($batches);

        return view('backend.product.batch_master.adjust', compact(
            'batches',
            'filters',
            'extended',
            'adjustmentsReady',
            'sortBy',
            'sortDir'
        ) + ['showPurchaseRate' => $this->purchaseRateVisible()]);
    }

    public function create()
    {
        if (!BatchMaster::tableReady()) {
            flash(translate('Batch / Lot Master table is not ready yet.'))->error();

            return redirect()->route('batch_masters.index');
        }

        return view('backend.product.batch_master.create', [
            'batch' => null,
            'extended' => BatchMaster::extendedColumnsReady(),
            'companies' => $this->companies(),
            'showPurchaseRate' => $this->purchaseRateVisible(),
        ]);
    }

    public function store(BatchMasterRequest $request)
    {
        if (!BatchMaster::extendedColumnsReady()) {
            flash(translate('Batch / Lot Master needs the new columns. Run sqlupdates/batch_lot_master_extend.sql, then save again. Nothing was written.'))->error();

            return back()->withInput();
        }

        try {
            DB::transaction(function () use ($request) {
                $stockId = (int) $request->input('product_stock_id');
                $before = [];
                $deleted = [];
                foreach (BatchMaster::query()->where('product_stock_id', $stockId)->get() as $saved) {
                    $savedCode = strtoupper(trim((string) $saved->batch_code));
                    if ($saved->removed_at) {
                        $deleted[$savedCode] = $saved;
                    } else {
                        $before[$savedCode] = true;
                    }
                }
                $keptLots = BatchLots::deletedLotIds($stockId);

                foreach ($request->input('rows', []) as $index => $row) {
                    $payload = $this->rowPayload($request, $row, $index);
                    $code = (string) $payload['batch_code'];
                    if ($code === '') {
                        continue;
                    }

                    if (!empty($row['id'])) {
                        $existing = BatchMaster::query()
                            ->where('product_stock_id', $stockId)
                            ->whereNull('removed_at')
                            ->whereKey($row['id'])
                            ->first();
                        if (!$existing) {
                            throw new \RuntimeException(translate('Batch row was not found.'));
                        }
                        $this->applyCoa($existing, $payload, $row);
                        $existing->fill($payload);
                        $existing->lotQtyBaseline = $this->qtyLoaded($row['qty_loaded'] ?? null);
                        $existing->save();
                        continue;
                    }

                    if (isset($before[$code])) {
                        throw new \RuntimeException(translate('This Batch Code already exists for the selected SKU.') . ' ' . $code);
                    }

                    // Typed as new, but the shop already sells this batch: its stock would not take the typed quantity.
                    if (empty($row['source_product_batch_id']) && ProductBatch::query()->where('product_stock_id', $stockId)
                        ->whereNotIn('id', $keptLots)->whereRaw('UPPER(TRIM(batch)) = ?', [$code])->exists()) {
                        throw new \RuntimeException(translate('This batch is already on sale for this SKU. Open Current live lots and use Edit on it.') . ' ' . $code);
                    }

                    $created = $deleted[$code] ?? new BatchMaster();
                    if ($created->exists) {
                        // Added again after a delete: the old row comes back, and what was left blank keeps its old value.
                        $prices = array_filter(BatchMaster::decodeRolePrices($payload['role_price'] ?? null), fn ($price) => $price !== null);
                        $payload = array_filter($payload, fn ($value) => $value !== null && $value !== '');
                        $payload['role_price'] = BatchMaster::encodeRolePrices($prices + $created->rolePrices());
                        $payload['removed_at'] = null;
                    }
                    $created->forceFill($payload);
                    if (empty($created->copied_at)) {
                        $created->copied_at = now();
                    }
                    $created->lotQtyBaseline = $this->qtyLoaded($row['qty_loaded'] ?? null);
                    $created->save();
                    $before[$code] = true;
                }
            });
        } catch (\Throwable $e) {
            flash($e->getMessage())->error();

            return back()->withInput()->withErrors(['rows' => $e->getMessage()]);
        }

        flash(translate('Batch / Lot Master saved successfully.'))->success();

        return redirect()->route('batch_masters.index');
    }

    public function edit($id)
    {
        if (!BatchMaster::tableReady()) {
            flash(translate('Batch / Lot Master table is not ready yet.'))->error();

            return redirect()->route('batch_masters.index');
        }

        $batch = BatchMaster::with(['product', 'stock'])->whereNull('removed_at')->findOrFail($id);

        return view('backend.product.batch_master.edit', [
            'batch' => $batch,
            'extended' => BatchMaster::extendedColumnsReady(),
            'companies' => $this->companies(),
            'showPurchaseRate' => $this->purchaseRateVisible(),
        ]);
    }

    public function update(BatchMasterRequest $request, $id)
    {
        if (!BatchMaster::extendedColumnsReady()) {
            flash(translate('Batch / Lot Master needs the new columns. Run sqlupdates/batch_lot_master_extend.sql, then save again. Nothing was written.'))->error();

            return back()->withInput();
        }

        $row = BatchMaster::query()->whereNull('removed_at')->findOrFail($id);
        $payload = BatchMaster::onlyExistingColumns(BatchMaster::normalize($request->validated() + [
            'role_price' => $request->input('role_price'),
            'is_non_batch' => $request->input('is_non_batch'),
            'status' => $request->input('status'),
            'purchase_date' => $request->input('purchase_date'),
            'drug_name' => $request->input('drug_name'),
            'marketed_by_id' => $request->input('marketed_by_id'),
            'marketed_by_name' => $request->input('marketed_by_name'),
            'import_by_ids' => $request->input('import_by_ids'),
            'import_by_names' => $request->input('import_by_names'),
            'manufactured_by_ids' => $request->input('manufactured_by_ids'),
            'manufactured_by_names' => $request->input('manufactured_by_names'),
            'company_id' => $request->input('company_id'),
            'free_qty' => $request->input('free_qty'),
            'purchase_rate' => $request->input('purchase_rate'),
            'tax_code' => $request->input('tax_code'),
            'tax_percent' => $request->input('tax_percent'),
            'scheme' => $request->input('scheme'),
            'batch_discount_percent' => $request->input('batch_discount_percent'),
            'product_discount_percent' => $request->input('product_discount_percent'),
            'scheme_discount_percent' => $request->input('scheme_discount_percent'),
            'coa' => $request->input('coa'),
            'source_purchase_history_id' => $request->input('source_purchase_history_id'),
            'source_product_batch_id' => $request->input('source_product_batch_id'),
        ]));

        if (!$request->filled('coa') && !$request->hasFile('coa_file')) {
            unset($payload['coa']);
        }
        if ($request->hasFile('coa_file')) {
            $payload['coa'] = $this->storeUpload($request->file('coa_file'));
        }

        $lot = BatchLots::lotFor($row);
        $sameCode = ProductBatch::query()->where('product_stock_id', $row->product_stock_id)
            ->whereRaw('UPPER(TRIM(batch)) = ?', [$payload['batch_code']])
            ->when($lot, fn ($query) => $query->where('id', '!=', $lot->id));
        if ($payload['batch_code'] !== strtoupper(trim((string) $row->batch_code)) && $sameCode->exists()) {
            return back()->withInput()->withErrors(['batch_code' => translate('This Batch Code already exists for the selected SKU.')]);
        }

        $row->fill($payload);
        $row->lotQtyBaseline = $this->qtyLoaded($request->input('qty_loaded'));
        $row->save();

        flash(translate('Batch / Lot Master updated successfully.'))->success();

        return redirect()->route('batch_masters.index');
    }

    public function destroy($id)
    {
        if (!BatchMaster::extendedColumnsReady()) {
            flash(translate('Batch / Lot Master needs the new columns before a row can be removed from the list. Nothing was deleted.'))->error();

            return back();
        }

        BatchLots::delete(BatchMaster::query()->whereNull('removed_at')->findOrFail($id));

        flash(translate('Batch deleted. The shop no longer sells it. Old orders and invoices are unchanged.'))->success();

        return redirect()->route('batch_masters.index');
    }

    /** Delete on a live lot in the Add screen. */
    public function destroyLot($lot)
    {
        if (!BatchMaster::extendedColumnsReady()) {
            return response()->json(['message' => translate('Batch / Lot Master table is not ready yet.')], 422);
        }

        BatchLots::deleteLot(ProductBatch::findOrFail($lot));

        return response()->json(['message' => translate('Batch deleted. The shop no longer sells it. Old orders and invoices are unchanged.')]);
    }

    public function updateStatus(Request $request)
    {
        $row = BatchMaster::query()->whereNull('removed_at')->findOrFail($request->input('id'));
        $row->status = (int) $request->input('status', 0) === 1;
        $row->save();

        return response()->json(1);
    }

    public function adjustStore(Request $request, $id)
    {
        if (!BatchMaster::extendedColumnsReady() || !BatchMaster::adjustmentsReady()) {
            flash(translate('Batch Adjustment needs sqlupdates/batch_lot_master_extend.sql. Nothing was written.'))->error();

            return back()->withInput();
        }

        $data = $request->validate([
            'action' => ['required', 'in:convert,destroy'],
            'batch_code' => ['nullable', 'string', 'max:255'],
            'manufacturing_date' => ['nullable'],
            'expiry_date' => ['nullable'],
            'qty' => ['nullable', 'numeric', 'min:0'],
            'scheme' => ['nullable', 'numeric', 'min:0'],
            'purchase_rate' => ['nullable', 'numeric', 'min:0'],
            'mrp_price' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'biowaste' => ['nullable', 'file'],
        ]);

        if ($data['action'] === 'destroy' && (trim((string) ($data['reason'] ?? '')) === '' || !$request->hasFile('biowaste'))) {
            flash(translate('Destroy needs a reason and a biowaste certificate. Nothing was written.'))->error();

            return back()->withInput();
        }

        try {
            DB::transaction(function () use ($request, $id, $data) {
                $old = BatchMaster::query()->whereNull('removed_at')->findOrFail($id);
                $newId = null;

                if ($data['action'] === 'convert') {
                    $code = strtoupper(trim((string) ($data['batch_code'] ?? '')));
                    if ($code === '') {
                        throw new \RuntimeException(translate('Please enter Batch Code.'));
                    }
                    $taken = BatchMaster::query()
                        ->where('product_stock_id', $old->product_stock_id)
                        ->where('batch_code', $code)
                        ->where('id', '!=', $old->id)
                        ->exists();
                    if ($taken || $code === (string) $old->batch_code) {
                        throw new \RuntimeException(translate('Convert needs a new Batch Code. The old row is unchanged.'));
                    }

                    $new = $old->replicate();
                    $new->batch_code = $code;
                    $new->manufacturing_date = BatchMaster::normalizeMonth($data['manufacturing_date'] ?? null, false);
                    $new->expiry_date = BatchMaster::normalizeMonth($data['expiry_date'] ?? null, true);
                    $new->qty = $data['qty'] ?? $old->qty;
                    $new->scheme = $data['scheme'] ?? $old->scheme;
                    $new->purchase_rate = $data['purchase_rate'] ?? $old->purchase_rate;
                    $new->mrp_price = $data['mrp_price'] ?? $old->mrp_price;
                    $new->converted_from_id = $old->id;
                    $new->copied_at = now();
                    $new->removed_at = null;
                    $new->status = true;
                    // The lot moves by what was typed over the old quantity; a batch that was off starts from nothing.
                    $new->lotQtyBaseline = $old->status ? (float) $old->qty : 0.0;
                    $new->save();
                    $newId = $new->id;
                    // The stock now belongs to the new row, so switching the old one on again cannot sell it twice.
                    $converted = (float) $old->qty;
                    $old->status = false;
                    $old->qty = 0;
                    $old->source_product_batch_id = null;
                    $old->save();
                } else {
                    // Destroyed goods leave the stock for good; what is left stays as it was.
                    $left = isset($data['qty']) ? max(0, (float) $old->qty - (float) $data['qty']) : 0;
                    $destroyed = (float) $old->qty - $left;
                    if ($old->status) {
                        $old->lotQtyBaseline = (float) $old->qty;
                    }
                    $old->qty = $left;
                    $old->status = $old->status && $left > 0;
                    $old->save();
                }

                $certificate = null;
                if ($request->hasFile('biowaste')) {
                    $certificate = $this->storeUpload($request->file('biowaste'));
                }

                BatchAdjustment::create([
                    'batch_master_id' => $old->id,
                    'new_batch_master_id' => $newId,
                    'action' => $data['action'],
                    'qty' => $destroyed ?? $data['qty'] ?? $converted,
                    'reason' => $data['reason'] ?? null,
                    'biowaste_upload_id' => $certificate,
                    'user_id' => auth()->id(),
                ]);
            });
        } catch (\Throwable $e) {
            flash($e->getMessage())->error();

            return back()->withInput();
        }

        flash(translate('Batch Adjustment saved. The old batch row is still kept.'))->success();

        return redirect()->route('batch_masters.adjust');
    }

    public function revealRate(Request $request)
    {
        $request->validate(['password' => ['required', 'string']]);

        $expected = $this->billingCompanyPassword();
        $given = trim((string) $request->input('password'));
        if ($expected === '') {
            return response()->json(['ok' => false, 'message' => translate('Billing company password is not configured.')], 422);
        }

        $matches = strlen($expected) === strlen($given) && hash_equals($expected, $given);
        if (!$matches) {
            return response()->json(['ok' => false, 'message' => translate('Security password is incorrect.')], 422);
        }

        session(['batch_master_prate_until' => time() + 900]);

        return response()->json(['ok' => true]);
    }

    private function attachListingDiscounts($batches): void
    {
        if (!$batches || $batches->isEmpty()) {
            return;
        }
        // Only what Discount Master gives today is shown; a lot with no running offer shows nothing,
        // not the percent copied onto it when it was created.
        foreach ($batches as $row) {
            $row->setAttribute('show_batch_discount', null);
            $row->setAttribute('show_product_discount', null);
            $row->setAttribute('show_scheme_discount', null);
        }

        $stockIds = $batches->pluck('product_stock_id')->filter()->unique()->values()->all();
        if ($stockIds === [] || !Schema::hasTable('discount_masters')) {
            return;
        }
        $today = now()->toDateString();

        $batches->loadMissing('product');
        $categoryIds = [];
        $groupIds = [];
        foreach ($batches as $row) {
            if (!$row->product) {
                continue;
            }
            if ($row->product->category_id) {
                $categoryIds[] = (int) $row->product->category_id;
            }
            if ($row->product->group_id) {
                $groupIds[] = (int) $row->product->group_id;
            }
        }

        $discounts = DiscountMaster::query()
            ->where('status', 1)
            ->where(fn ($query) => $query->whereNull('from_date')->orWhereDate('from_date', '<=', $today))
            ->where(fn ($query) => $query->whereNull('to_date')->orWhereDate('to_date', '>=', $today))
            ->where(function ($query) use ($stockIds, $categoryIds, $groupIds) {
                $query->whereIn('product_stock_id', $stockIds)
                    ->orWhere('sheet_payload', 'like', '%"same_discount":true%')
                    ->orWhere('sheet_payload', 'like', '%"same_discount":1%');
                if ($categoryIds !== []) {
                    $query->orWhereIn('category_id', array_values(array_unique($categoryIds)));
                }
                if ($groupIds !== []) {
                    $query->orWhereIn('group_id', array_values(array_unique($groupIds)));
                }
            })
            ->orderByDesc('id')
            ->get();

        $productBatchCodes = [];
        $productBatchIds = $discounts->pluck('batch_id')->filter()->unique()->values()->all();
        if ($productBatchIds !== []) {
            $productBatchCodes = ProductBatch::query()->whereIn('id', $productBatchIds)->pluck('batch', 'id')->all();
        }

        foreach ($batches as $row) {
            $found = ['batchwise' => null, 'productwise' => null, 'schemewise' => null];
            foreach ($discounts as $discount) {
                $type = (string) $discount->discount_type;
                if (!array_key_exists($type, $found) || $found[$type] !== null) {
                    continue;
                }
                if (!$this->discountCoversRow($discount, $row)) {
                    continue;
                }
                $direct = (int) $discount->product_stock_id === (int) $row->product_stock_id;
                if ($direct && $type !== 'productwise' && !$this->discountMatchesBatch($discount, $row, $productBatchCodes)) {
                    continue;
                }
                $percent = $this->percentFromDiscount($discount, $type);
                if ($percent !== null) {
                    $found[$type] = $percent;
                }
            }
            $row->setAttribute('show_batch_discount', $found['batchwise']);
            $row->setAttribute('show_product_discount', $found['productwise']);
            $row->setAttribute('show_scheme_discount', $found['schemewise']);
        }
    }

    private function discountCoversRow(DiscountMaster $discount, BatchMaster $row): bool
    {
        if ((int) $discount->product_stock_id === (int) $row->product_stock_id) {
            return true;
        }

        $sheet = $discount->sheetPayload();
        $same = !empty($sheet['same_discount']);
        $product = $row->product;
        $scope = array_map('intval', array_filter((array) ($sheet['scope_products'] ?? [])));
        if ($same && in_array((int) $row->product_stock_id, $scope, true)) {
            return true;
        }
        if ($discount->category_id && $product && (int) $product->category_id === (int) $discount->category_id) {
            return true;
        }
        if ($discount->group_id && $product && (int) $product->group_id === (int) $discount->group_id) {
            return true;
        }
        if ($same && !empty($sheet['near_expiry']) && $row->expiry_date) {
            try {
                $expiry = \Carbon\Carbon::parse($row->expiry_date);

                return $expiry->isFuture() && $expiry->lte(now()->addDays(90));
            } catch (\Throwable $e) {
                return false;
            }
        }

        return $same
            && $scope === []
            && !$discount->category_id
            && !$discount->group_id
            && !$discount->customer_id
            && empty($sheet['near_expiry']);
    }

    private function discountMatchesBatch(DiscountMaster $discount, BatchMaster $row, array $productBatchCodes): bool
    {
        $ids = array_map('strval', (array) ($discount->sheetPayload()['batch_ids'] ?? []));
        if (in_array('bm-' . $row->id, $ids, true)) {
            return true;
        }

        $pickedCode = strtoupper(trim((string) ($productBatchCodes[$discount->batch_id] ?? '')));
        $rowCode = strtoupper(trim((string) $row->batch_code));

        return $pickedCode !== '' && $pickedCode === $rowCode;
    }

    private function percentFromDiscount(DiscountMaster $discount, string $type): ?string
    {
        $value = $type === 'schemewise' ? $discount->scheme_percent : $discount->value_percent;
        if ($value !== null && $value !== '') {
            return (string) $value;
        }

        $key = $type === 'schemewise' ? 'scheme_percent' : 'percent';
        foreach ($discount->sheetPayload()['roles'] ?? [] as $role) {
            foreach ($role['slabs'] ?? [] as $slab) {
                if (!is_array($slab)) {
                    continue;
                }
                if (($slab[$key] ?? '') !== '' && $slab[$key] !== null) {
                    return (string) $slab[$key];
                }
                if ($type !== 'schemewise' && ($slab['amount'] ?? '') !== '' && $slab['amount'] !== null) {
                    return (string) $slab['amount'];
                }
            }
        }

        return null;
    }

    private function warmBatchVariants($batches): void
    {
        if (!$batches) {
            return;
        }

        $parts = [];
        foreach ($batches as $row) {
            $variant = trim((string) optional($row->stock)->variant);
            foreach (preg_split('/[-_\/]+/', $variant) ?: [] as $part) {
                $part = trim((string) $part);
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
        }

        if ($parts !== []) {
            ProductStock::warmVariantLabelCache($parts);
        }
    }

    private function monthInput($date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($date)->format('Y-m');
        } catch (\Throwable $e) {
            return substr((string) $date, 0, 7);
        }
    }

    private function warmStockVariantLabels($stocks): void
    {
        $allParts = [];
        foreach ($stocks as $stock) {
            foreach (preg_split('/[-_\/]+/', trim((string) $stock->variant)) ?: [] as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $allParts[] = $part;
                }
            }
        }
        ProductStock::warmVariantLabelCache($allParts);
    }

    private function stockLookupPayload(ProductStock $stock): array
    {
        $product = $stock->product;
        $productName = $product ? $product->getTranslation('name') : '';
        $brand = ($product && $product->brand) ? (string) $product->brand->getTranslation('name') : '';
        $expanded = $stock->expandedVariantLabel();
        $variant = $expanded !== '' ? $expanded : trim((string) $stock->variant);
        $parts = array_values(array_filter([
            $productName,
            $brand,
            $stock->sku ? (string) $stock->sku : '',
            $variant,
        ], function ($part) {
            return $part !== null && $part !== '';
        }));
        if (!$parts) {
            $parts[] = '#' . $stock->id;
        }

        return [
            'id' => $stock->id,
            'product_id' => $stock->product_id,
            'sku' => $stock->sku,
            'variant' => $variant,
            'expanded_variant' => $variant,
            'product_name' => $productName,
            'brand' => $brand,
            'label' => implode(' / ', $parts),
        ];
    }

    public function lookupStocks(Request $request)
    {
        $query = trim((string) $request->input('q'));

        $stocks = ProductStock::query()
            ->notRemoved()
            ->with('product.brand')
            ->when($query !== '', function ($builder) use ($query) {
                $like = '%' . $query . '%';
                $builder->where(function ($nested) use ($like) {
                    $nested->where('sku', 'like', $like)
                        ->orWhere('variant', 'like', $like)
                        ->orWhereHas('product', function ($productQuery) use ($like) {
                            $productQuery->where('name', 'like', $like)
                                ->orWhere('drug_name', 'like', $like)
                                ->orWhereHas('brand', function ($brandQuery) use ($like) {
                                    $brandQuery->where('name', 'like', $like);
                                });
                        });
                });
            })
            ->orderBy('sku')
            ->limit(20)
            ->get();

        $this->warmStockVariantLabels($stocks);

        return response()->json($stocks->map(function (ProductStock $stock) {
            return $this->stockLookupPayload($stock);
        })->values());
    }

    public function lookupStock(Request $request)
    {
        $stock = ProductStock::with('product.brand')->find((int) $request->input('product_stock_id'));
        if (!$stock) {
            return response()->json(['found' => false]);
        }

        $header = BatchMaster::headerFromStock($stock);
        $parties = BatchMaster::companyPartiesForStock($stock);
        $picked = $this->stockLookupPayload($stock);
        $productName = $picked['product_name'];
        $latestEntry = BatchMaster::latestPurchaseEntry($stock);
        $rawPurchaseDate = null;
        if ($latestEntry && $latestEntry->order) {
            $rawPurchaseDate = $latestEntry->order->order_date ?: $latestEntry->order->created_at;
        }
        $parsedPurchaseDate = BatchMaster::parsePurchaseDate($rawPurchaseDate);
        $purchaseDate = $parsedPurchaseDate ? $parsedPurchaseDate->toDateString() : null;

        return response()->json([
            'found' => true,
            'product_id' => $stock->product_id,
            'product_stock_id' => $stock->id,
            'sku' => $picked['sku'],
            'variant' => $picked['variant'],
            'expanded_variant' => $picked['expanded_variant'],
            'brand' => $picked['brand'],
            'label' => $picked['label'],
            'product_name' => $productName,
            'drug_name' => $header['drug_name'],
            'marketed_by_id' => $parties['marketed']['ids'][0] ?? null,
            'marketed_by_name' => $parties['marketed']['names'],
            'import_by_ids' => $parties['import']['ids'],
            'import_by_names' => $parties['import']['names'],
            'manufactured_by_ids' => $parties['manufactured']['ids'],
            'manufactured_by_names' => $parties['manufactured']['names'],
            'parties' => $parties,
            'company_id' => $parties['manufactured']['ids'][0] ?? ($parties['marketed']['ids'][0] ?? $header['company_id']),
            'purchase_date' => $purchaseDate,
            'last_mrp' => $latestEntry->mrp_price ?? null,
            'last_rate' => $latestEntry->price ?? null,
            'last_tax_code' => null,
            'last_tax_percent' => null,
            'rows' => [],
            'live_lots' => $this->liveLots($stock),
        ]);
    }

    private function listingQuery()
    {
        $query = BatchMaster::query()
            ->select('batch_masters.*')
            ->leftJoin('product_stocks', 'product_stocks.id', '=', 'batch_masters.product_stock_id')
            ->leftJoin('products', 'products.id', '=', 'batch_masters.product_id')
            ->with(['product', 'stock']);

        if (BatchMaster::extendedColumnsReady()) {
            $query->whereNull('batch_masters.removed_at');
        }

        return $query;
    }

    private function applySort($query, string $sortBy, string $sortDir, string $sortColumn): void
    {
        if ($sortBy === 'role_price') {
            $query->orderByRaw(
                'CAST(JSON_UNQUOTE(JSON_EXTRACT(batch_masters.role_price, \'$.pts\')) AS DECIMAL(20,4)) ' . $sortDir
            );
        } else {
            $query->orderBy($sortColumn, $sortDir);
        }
        if ($sortBy !== 'id') {
            $query->orderBy('batch_masters.id', 'desc');
        }
    }

    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->input('search')),
            'sku' => trim((string) $request->input('sku')),
            'product_name' => trim((string) $request->input('product_name')),
            'variant' => trim((string) $request->input('variant')),
            'batch_code' => trim((string) $request->input('batch_code')),
            'is_non_batch' => (string) $request->input('is_non_batch'),
            'status' => (string) $request->input('status'),
            'mfg_from' => trim((string) $request->input('mfg_from')),
            'mfg_to' => trim((string) $request->input('mfg_to')),
            'exp_from' => trim((string) $request->input('exp_from')),
            'exp_to' => trim((string) $request->input('exp_to')),
            'mrp_from' => trim((string) $request->input('mrp_from')),
            'mrp_to' => trim((string) $request->input('mrp_to')),
            'qty_from' => trim((string) $request->input('qty_from')),
            'qty_to' => trim((string) $request->input('qty_to')),
            'date_from' => trim((string) $request->input('date_from')),
            'date_to' => trim((string) $request->input('date_to')),
            'updated_from' => trim((string) $request->input('updated_from')),
            'updated_to' => trim((string) $request->input('updated_to')),
        ];
    }

    private function companies()
    {
        if (!Schema::hasTable('companies')) {
            return collect();
        }

        return Company::query()->orderBy('company_name')->get(['id', 'company_name', 'code']);
    }

    private function billingCompanyPassword(): string
    {
        $expected = trim((string) config('app.billing_company_password'));
        if ($expected === '') {
            $expected = trim((string) env('BILLING_COMPANY_PASSWORD', ''));
        }

        return $expected;
    }

    private function purchaseRateVisible(): bool
    {
        return (int) session('batch_master_prate_until', 0) > time();
    }

    /** The stock the screen showed for a batch when it was opened; null when the screen did not send it. */
    private function qtyLoaded($value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function rowPayload(BatchMasterRequest $request, array $row, int $index): array
    {
        $payload = BatchMaster::onlyExistingColumns(BatchMaster::normalize(array_merge($row, [
            'product_id' => $request->input('product_id'),
            'product_stock_id' => $request->input('product_stock_id'),
            'is_non_batch' => $request->input('is_non_batch'),
            // The screen's Status switch was never passed, so normalize()
            // defaulted every new row to active.
            'status' => $request->input('status', 1),
            'purchase_date' => $row['purchase_date'] ?? $request->input('purchase_date'),
            'drug_name' => $request->input('drug_name'),
            'marketed_by_id' => $request->input('marketed_by_id'),
            'marketed_by_name' => $request->input('marketed_by_name'),
            'import_by_ids' => $request->input('import_by_ids'),
            'import_by_names' => $request->input('import_by_names'),
            'manufactured_by_ids' => $request->input('manufactured_by_ids'),
            'manufactured_by_names' => $request->input('manufactured_by_names'),
            'company_id' => $row['company_id'] ?? $request->input('company_id'),
            'role_price' => [
                'pts' => $row['price_pts'] ?? null,
                'ptr' => $row['price_ptr'] ?? null,
                'ptd' => $row['price_ptd'] ?? null,
                'gov' => $row['price_gov'] ?? null,
                'expo' => $row['price_expo'] ?? null,
                'customer' => $row['price_customer'] ?? null,
            ],
        ])));

        $file = $request->file('rows.' . $index . '.coa_file');
        if ($file) {
            $payload['coa'] = $this->storeUpload($file);
        }
        if (!array_key_exists('purchase_rate', $row)) {
            unset($payload['purchase_rate']);
        }

        return $payload;
    }

    private function applyCoa(BatchMaster $current, array &$payload, array $row): void
    {
        $posted = $payload['coa'] ?? null;
        $source = $row['source_coa'] ?? null;
        if (!$posted) {
            $payload['coa'] = $current->coa;
            return;
        }
        if ($source && (int) $posted === (int) $source) {
            $payload['coa'] = $current->coa ?: BatchMaster::duplicateUpload($posted);
        }
    }

    private function liveLots(ProductStock $stock): array
    {
        $discounts = BatchMaster::discountPercentsForStock($stock);
        $header = BatchMaster::headerFromStock($stock);
        $companyCode = null;
        if (!empty($header['company_id']) && Schema::hasTable('companies')) {
            $company = Company::find($header['company_id']);
            if ($company) {
                $companyCode = $company->code ?: $company->company_name;
            }
        }

        $deletedLots = BatchLots::deletedLotIds((int) $stock->id);
        $entryLines = BatchMaster::purchaseEntryLines($stock)->reject(fn ($line) => in_array((int) $line->batch_id, $deletedLots, true));
        $lots = ProductBatch::query()
            ->where('product_stock_id', $stock->id)
            ->whereNotIn('id', $deletedLots)
            ->orderByDesc('id')
            ->limit(10)
            ->get();
        $seen = [];
        foreach ($lots as $lot) {
            $seen[(int) $lot->id] = true;
        }
        $extraIds = $entryLines->keys()->reject(function ($id) use ($seen) {
            return isset($seen[(int) $id]);
        })->values();
        if ($extraIds->isNotEmpty()) {
            $lots = $lots->concat(
                ProductBatch::query()->whereIn('id', $extraIds->all())->orderByDesc('id')->get()
            );
        }

        $savedMasters = [];
        if (BatchMaster::tableReady()) {
            $saved = BatchMaster::query()
                ->where('product_stock_id', $stock->id)
                ->when(BatchMaster::extendedColumnsReady(), function ($query) {
                    $query->whereNull('removed_at');
                })
                ->get();
            foreach ($saved as $savedRow) {
                $savedMasters[strtoupper(trim((string) $savedRow->batch_code))] = $savedRow;
            }
        }

        return $lots
            ->map(function (ProductBatch $lot) use ($entryLines, $discounts, $header, $companyCode, $savedMasters) {
                $code = trim((string) $lot->batch);
                $master = $savedMasters[strtoupper($code)] ?? null;
                if ($master && !$master->status && (int) $lot->qty <= 0) {
                    $lot->qty = $master->qty; // switched off: show the quantity waiting on its row
                }
                $entry = $entryLines->get($lot->id);
                $prices = BatchMaster::decodeRolePrices($lot->role_price);
                $rate = ($this->purchaseRateVisible() && $entry) ? $entry->price : null;
                $taxPercent = null;

                return [
                    'id' => $lot->id,
                    'batch_master_id' => $master ? (int) $master->id : null,
                    'batch' => $lot->batch,
                    'manufacturing_date' => $lot->manufacturing_date,
                    'expiry_date' => $lot->product_exp_date,
                    'qty' => $lot->qty,
                    'scheme' => $lot->scheme,
                    'mrp_price' => $lot->mrp_price,
                    'purchase_rate' => $rate,
                    'tax_percent' => $taxPercent,
                    'amount' => BatchMaster::amountFrom($lot->qty, $rate),
                    'company_id' => $header['company_id'],
                    'company_code' => $companyCode,
                    'coa' => $lot->coa,
                    'coa_url' => $lot->coa ? uploaded_asset($lot->coa) : null,
                    'upload_date' => optional($lot->created_at)->format('d-m-Y'),
                    'status' => ((float) $lot->qty) > 0 && (!$master || $master->status),
                    'prices' => [
                        'prate' => $rate,
                        'pts' => $prices['pts'] ?? null,
                        'ptr' => $prices['ptr'] ?? null,
                        'ptd' => $prices['ptd'] ?? null,
                        'gov' => $prices['gov'] ?? null,
                        'expo' => $prices['expo'] ?? null,
                        'customer' => $prices['customer'] ?? null,
                        'mrp' => $lot->mrp_price,
                    ],
                    'values' => [
                        'prate' => BatchMaster::amountFrom($lot->qty, $rate),
                        'pts' => BatchMaster::amountFrom($lot->qty, $prices['pts'] ?? null),
                        'ptr' => BatchMaster::amountFrom($lot->qty, $prices['ptr'] ?? null),
                        'ptd' => BatchMaster::amountFrom($lot->qty, $prices['ptd'] ?? null),
                        'gov' => BatchMaster::amountFrom($lot->qty, $prices['gov'] ?? null),
                        'expo' => BatchMaster::amountFrom($lot->qty, $prices['expo'] ?? null),
                        'customer' => BatchMaster::amountFrom($lot->qty, $prices['customer'] ?? null),
                        'mrp' => BatchMaster::amountFrom($lot->qty, $lot->mrp_price),
                    ],
                    'discounts' => $discounts,
                ];
            })->values()->all();
    }

    private function storeUpload($file): int
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $upload = new Upload();
        $upload->file_original_name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $upload->extension = $extension;
        $upload->file_size = $file->getSize();
        $upload->user_id = auth()->id();
        $upload->type = in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'image' : 'document';
        $upload->file_name = $file->store('uploads/batch-master/' . date('Y/m'), 'local');
        $upload->save();

        return (int) $upload->id;
    }
}
