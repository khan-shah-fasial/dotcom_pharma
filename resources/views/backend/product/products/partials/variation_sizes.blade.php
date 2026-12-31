<style>
    .badge {
        height: auto;
        width: auto;
        font-size: 16px;
    }

    .size-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; width: 100%; border: 0; background: #f6f8fb; padding: 10px 14px; text-align: left; border-radius: 6px; }
    .size-head:hover, .size-head:focus { background: #edf2f9; }
    .size-head .size-name { font-size: 14px; font-weight: 600; color: #1f2937; }
    .size-head .badge { font-size: 11px; padding: 4px 8px; }
    .size-head .size-fact { font-size: 12px; color: #6b7280; }
    .size-head .size-fact b { color: #374151; font-weight: 600; }
    .size-head > i { margin-left: auto; font-size: 16px; transition: transform .15s; }
    .size-head[aria-expanded="true"] > i { transform: rotate(180deg); }
</style>
@if ($error)
    <div class="alert alert-danger" data-tree-error>{{ $error }}</div>
@elseif (count($leaves) > 0)
    <div class="d-flex align-items-center mb-2">
        <h6 class="fw-700 mb-0 mr-auto">{{ translate('Sizes') }} <span class="text-muted">({{ count($leaves) }})</span></h6>
        @if (count($leaves) > 1)
            <button type="button" class="vt-btn" data-size-cards="show">{{ translate('Open all') }}</button>
            <button type="button" class="vt-btn" data-size-cards="hide">{{ translate('Close all') }}</button>
        @endif
    </div>
    <div class="accordion" id="skuAccordion">
        @php
            $stocksById = $product ? $product->stocks->loadMissing('batches')->keyBy('id') : collect();
            $roleLabels = \App\Models\DiscountMaster::ROLE_KEYS;
            // With several trees, each size also says which tree it is in.
            $starts = array_values(array_unique(array_filter(array_map(fn ($leaf) => $leaf['path'][0]['attribute'] ?? null, $leaves))));
            $treeNames = count($starts) > 1 ? \App\Services\VariationTree::attributeNames($starts) : [];
        @endphp
        @foreach ($leaves as $leaf)
            @php
                $key = $leaf['key'];
                $stock = $leaf['stock_id'] !== null ? $stocksById->get($leaf['stock_id']) : null;
                $isRoot = $leaf['path'] === [];
                // A tick left out of the post means "not hidden" only once this card has been on the page.
                $hidden = request()->has('sku_' . $key) ? request()->boolean('is_hidden_' . $key) : (bool) ($stock->is_hidden ?? false) && !$leaf['restored'];
            @endphp

                <div class="card mb-2 sku-card">
                    @php
                        $open = !$stock || $leaf['extended'] || count($leaves) === 1;
                        $offerCount = $stock && $product ? count(\App\Services\MasterPricing::joinPriceLists(\App\Services\MasterPricing::offersForStock($product, $stock))) : 0;
                    @endphp
                    {{-- A saved size starts closed with its main facts on this line; a new one is open for its SKU. --}}
                    <button type="button" class="size-head {{ $open ? '' : 'collapsed' }}" id="size-heading-{{ $key }}" data-toggle="collapse"
                        data-target="#size-body-{{ $key }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="size-body-{{ $key }}">
                        <span class="size-name">{{ !$isRoot && $treeNames ? str_replace('_', ' ', $treeNames[$leaf['path'][0]['attribute']] ?? '') . ': ' : '' }}{{ $isRoot ? translate('One size only') : implode(' › ', array_map(fn ($step) => str_replace('_', ' ', $step['text']), $leaf['path'])) }}</span>
                        @if ($leaf['restored'])
                            <span class="badge badge-inline badge-success">{{ translate('Back with its SKU, stock and discounts') }}</span>
                        @elseif ($leaf['extended'])
                            <span class="badge badge-inline badge-warning">{{ translate('Keeps the stock of') }} {{ $stock->variant ?: translate('this product') }}</span>
                        @elseif (!$stock)
                            <span class="badge badge-inline badge-success">{{ translate('New') }}</span>
                        @endif
                        @if ($hidden)
                            <span class="badge badge-inline badge-secondary">{{ translate('Hidden') }}</span>
                        @endif
                        @if ($stock)
                            <span class="size-fact">{{ translate('SKU') }} <b>{{ trim((string) $stock->sku) !== '' ? $stock->sku : '—' }}</b></span>
                            <span class="size-fact">{{ translate('Stock') }} <b>{{ (int) $stock->batches->sum('qty') }}</b></span>
                            <span class="size-fact">{{ translate('Discounts') }} <b>{{ $offerCount }}</b></span>
                        @endif
                        <i class="las la-angle-down" aria-hidden="true"></i>
                    </button>

                    <div id="size-body-{{ $key }}" class="collapse size-body {{ $open ? 'show' : '' }}"
                        aria-labelledby="size-heading-{{ $key }}">
                        <div class="card-body">
                            <div class="row gutters-10">
                                <div class="col-md-4">
                                    <div class="border rounded p-2 h-100">
                                        <h6 class="text-muted mb-3">{{ translate('Identifiers') }}</h6>
                                        <div class="form-group mb-3">
                                            <label class="form-label mb-1">{{ translate('SKU') }}</label>
                                            <input
                                                type="text"
                                                name="sku_{{ $key }}"
                                                value="{{ request('sku_' . $key, trim((string) ($stock->sku ?? '')) ?: ($hidden ? '-' : '')) }}"
                                                class="form-control variant-sku-input"
                                                @if($stock && !in_array(trim((string) ($stock->sku ?? '')), ['', '-'], true)) data-saved-sku="{{ $stock->sku }}" @endif
                                                @if($isRoot) data-optional @else required @endif
                                            >
                                            @if($stock && trim((string) ($stock->sku ?? '')) !== '')
                                                <small class="text-muted">{{ translate('This SKU can be edited. It cannot be deleted.') }}</small>
                                            @endif
                                        </div>

                                        @unless ($isRoot)
                                        <div class="col-sm-12 mb-2">
                                            <div class="d-flex align-items-start">
                                                <label class="aiz-switch aiz-switch-success mb-0 mr-2 mt-1">
                                                    <input
                                                        type="checkbox"
                                                        class="variant-hidden-toggle"
                                                        name="is_hidden_{{ $key }}"
                                                        value="1"
                                                        @if ($hidden) checked @endif
                                                    >
                                                    <span></span>
                                                </label>
                                                <div>
                                                    <label class="form-label mb-0 d-block">{{ translate('Hide Variant from Product Details') }}</label>
                                                    <small class="text-muted">{{ translate('Enable this to keep this variant unavailable on the product page.') }}</small>
                                                </div>
                                            </div>
                                        </div>
                                        @endunless
                                    </div>
                                </div>

                                <div class="col-md-8">
                                    <div class="border rounded p-2 h-100">
                                        <h6 class="text-muted mb-3">{{ translate('Inventory') }}</h6>

                                        <div class="form-row mb-3">
                                            <div class="col-md-6 col-lg-4">
                                                <label class="form-label mb-1">{{ translate('Photo') }}</label>
                                                <div class="input-group {{ ($stock && $stock->image) ? 'sku-photo-locked' : '' }}" data-toggle="aizuploader" data-type="image" @if($stock && $stock->image) data-saved-photo="{{ $stock->image }}" @endif>
                                                    <div class="input-group-prepend">
                                                        <div class="input-group-text bg-soft-secondary font-weight-medium">
                                                            {{ translate('Browse') }}</div>
                                                    </div>
                                                    <div class="form-control file-amount text-truncate">
                                                        {{ translate('Choose File') }}</div>
                                                    <input
                                                        type="hidden"
                                                        name="img_{{ $key }}"
                                                        class="selected-files"
                                                        value="{{ request('img_' . $key, $stock->image ?? null) }}"
                                                    >
                                                </div>
                                                <div class="file-preview box sm"></div>
                                                @if($stock && $stock->image)
                                                    <small class="text-muted">{{ translate('Replace this photo by choosing another file. It cannot be removed.') }}</small>
                                                @endif
                                            </div>

                                        </div>
                                    </div>
                                </div>

                            </div>

                            {{-- Weight, size, pack and minimum order quantity belong to the Weight And Dimension Master: nothing to type here, the saved values are shown as text. --}}
                            @php
                                $masterValue = fn ($value) => ($value === null || $value === '') ? '—' : $value;
                                $masterSize = function (...$sides) {
                                    $sides = array_filter($sides, fn ($side) => $side !== null && $side !== '');

                                    return count($sides) > 0 ? implode(' × ', $sides) : '—';
                                };
                            @endphp
                            <div class="border rounded p-3 mt-3 dimension-master-note">
                                <h6 class="text-muted mb-2">
                                    {{ translate('Weight And Dimension') }}
                                    <small>({{ translate('View only') }})</small>
                                </h6>
                                <p class="mb-2">
                                    {{ translate('Minimum order quantity, package count, weights and sizes are set in Weight And Dimension Master.') }}
                                    @can('show_all_products')
                                        <a href="{{ route('products.dimensions', array_filter(['sku' => $stock->sku ?? null])) }}" target="_blank">{{ translate('Open Weight And Dimension Master') }}</a>
                                    @endcan
                                </p>
                                @if (!$stock)
                                    <p class="text-muted mb-0">{{ translate('Save the product first, then add its weight and dimensions in the master.') }}</p>
                                @else
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-2 bg-white">
                                            <thead>
                                                <tr>
                                                    <th>{{ translate('Packing Level') }}</th>
                                                    <th class="text-right">{{ translate('Qty') }}</th>
                                                    <th class="text-right">{{ translate('Weight (gm)') }}</th>
                                                    <th class="text-right">{{ translate('Length × Width × Height (cm)') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>{{ translate('Each Piece (Base)') }}</td>
                                                    <td class="text-right">{{ $masterValue($stock->qty_per_piece) }}</td>
                                                    <td class="text-right">{{ $masterValue($stock->weight) }}</td>
                                                    <td class="text-right">{{ $masterSize($stock->length, $stock->width, $stock->height) }}</td>
                                                </tr>
                                                <tr>
                                                    <td>{{ translate('Inner Buffer Box / Shrink Pack') }}</td>
                                                    <td class="text-right">{{ $masterValue($stock->qty_per_buffer_box) }}</td>
                                                    <td class="text-right">{{ $masterValue($stock->weight_buffer_box) }}</td>
                                                    <td class="text-right">{{ $masterSize($stock->buffer_length, $stock->buffer_width, $stock->buffer_height) }}</td>
                                                </tr>
                                                <tr>
                                                    <td>{{ translate('Outer Case/Shipper/Carton') }}</td>
                                                    <td class="text-right">{{ $masterValue($stock->total_qty_per_case) }}</td>
                                                    <td class="text-right">{{ $masterValue($stock->weight_case) }}</td>
                                                    <td class="text-right">{{ $masterSize($stock->case_length, $stock->case_width, $stock->case_height) }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="small text-muted">
                                        {{ translate('Min Order Qty') }}: {{ $masterValue($stock->min_qty) }}
                                        &nbsp;|&nbsp;
                                        {{ translate('Package Count') }}: {{ $masterValue($stock->count) }}
                                    </div>
                                @endif
                            </div>
                            @include('backend.product.products.partials.size_prices')
                            @include('backend.product.products.partials.size_discounts')

                            {{-- Batches belong to Batch / Lot Master: nothing to type here, the saved lots are shown as text. --}}
                            @php
                                $batches = $stock ? $stock->batches->sortBy('id') : collect();
                                $batchMonth = function ($date) {
                                    try {
                                        return $date ? \Carbon\Carbon::parse($date)->format('m-Y') : '—';
                                    } catch (\Throwable $exception) {
                                        return '—';
                                    }
                                };
                            @endphp
                            <div class="border rounded p-3 mt-3 batch-master-note">
                                <h6 class="text-muted mb-2">
                                    {{ translate('Batches') }}
                                    <small>({{ translate('View only') }})</small>
                                </h6>
                                <p class="mb-2">
                                    {{ translate('Batches are not added or changed on this page.') }}
                                    @can('view_all_batch_masters')
                                        <a href="{{ route('batch_masters.index', array_filter(['sku' => $stock->sku ?? null])) }}" target="_blank">{{ translate('Open Batch / Lot Master') }}</a>
                                    @endcan
                                </p>
                                @if ($batches->count() > 0)
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered mb-0 bg-white">
                                            <thead>
                                                <tr>
                                                    <th>{{ translate('Batch Code') }}</th>
                                                    <th>{{ translate('Mfg Month') }}</th>
                                                    <th>{{ translate('Expiry Month') }}</th>
                                                    <th class="text-right">{{ translate('MRP Price') }}</th>
                                                    <th class="text-right">{{ translate('Stock Qty') }}</th>
                                                    <th>{{ translate('Discounts') }}</th>
                                                    <th>{{ translate('COA Document') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($batches as $batch)
                                                    <tr>
                                                        <td>{{ trim((string) $batch->batch) !== '' ? $batch->batch : '—' }}</td>
                                                        <td>{{ $batchMonth($batch->manufacturing_date) }}</td>
                                                        <td>
                                                            {{ $batchMonth($batch->product_exp_date) }}
                                                            @if ($batch->product_exp_date && function_exists('is_batch_expired') && is_batch_expired($batch))
                                                                <span class="badge badge-inline badge-danger">{{ translate('Expired') }}</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-right">{{ $batch->mrp_price !== null ? $batch->mrp_price : '—' }}</td>
                                                        <td class="text-right">{{ (int) $batch->qty }}</td>
                                                        <td data-lot-discounts="{{ $batch->id }}">
                                                            @forelse (\App\Services\MasterPricing::joinPriceLists(\App\Services\MasterPricing::offersForLot($product, $stock, $batch)) as $offer)
                                                                <div>
                                                                    <strong>{{ $offer['discount'] }}{{ $offer['kind'] === 'schemewise' ? '' : ' ' . translate('off') }}</strong>
                                                                    <small class="text-muted">{{ $offer['type'] }} · {{ $offer['price_list'] }} · {{ translate('Qty') }} {{ $offer['quantity'] }}{{ $offer['customer'] !== '' ? ' · ' . translate('Only for') . ' ' . $offer['customer'] : '' }}</small>
                                                                </div>
                                                            @empty
                                                                —
                                                            @endforelse
                                                        </td>
                                                        <td>
                                                            @if ($batch->coa && uploaded_asset($batch->coa))
                                                                <a href="{{ uploaded_asset($batch->coa) }}" target="_blank">{{ translate('View') }}</a>
                                                            @else
                                                                —
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <p class="text-muted mb-0">{{ $stock ? translate('No batch is saved for this size.') : translate('Save the product first, then add its lots in Batch / Lot Master.') }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
        @endforeach
    </div>
@endif
