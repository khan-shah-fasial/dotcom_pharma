<style>
    .badge {
        height: auto;
        width: auto;
        font-size: 16px;
    }

    .card .sku-card-header {
        background: #616161;
        border-bottom: 1px solid #e0e6ed;
    }
</style>
@if (count($combinations) > 0)
    <div class="accordion" id="skuAccordionEdit">
        @foreach ($combinations as $key => $combination)
            @php
                $variation_available = false;
                $sku = '';
                foreach (explode(' ', $product_name) as $value) {
                    $sku .= substr($value, 0, 1);
                }

                $str = '';
                foreach ($combination as $index => $item) {
                    if ($index > 0) {
                        $str .= '-' . str_replace(' ', '', $item);
                        $sku .= '-' . str_replace(' ', '', $item);
                    } else {
                        if ($colors_active == 1) {
                            $color_name = \App\Models\Color::where('code', $item)->first()->name;
                            $str .= $color_name;
                            $sku .= '-' . $color_name;
                        } else {
                            $str .= str_replace(' ', '', $item);
                            $sku .= '-' . str_replace(' ', '', $item);
                        }
                    }
                    $stock = $product->stocks->where('variant', $str)->first();
                }
                $role_base_price = $stock ? json_decode($stock->role_price, true) : [];
                $isOpen = 'show';
            @endphp

            @if (strlen($str) > 0)
                <div class="card mb-3 sku-card">
                    <div class="card-header d-flex justify-content-between align-items-center sku-card-header"
                        id="heading-edit-{{ $key }}">
                        <div class="d-flex align-items-center" style="gap:10px;">
                            <span class="badge badge-primary">{{ $str }}</span>
                        </div>
                        <button class="btn btn-sm btn-outline-warning" type="button" data-toggle="collapse"
                            data-target="#collapse-edit-{{ $key }}" aria-expanded="true"
                            aria-controls="collapse-edit-{{ $key }}">
                            {{ translate('Edit fields') }}
                        </button>
                    </div>

                    <div id="collapse-edit-{{ $key }}" class="collapse {{ $isOpen }}"
                        aria-labelledby="heading-edit-{{ $key }}">
                        <div class="card-body">
                            <div class="row gutters-10">
                                <div class="col-md-4">
                                    <div class="border rounded p-2 h-100">
                                        <h6 class="text-muted mb-3">{{ translate('Identifiers') }}</h6>
                                        <div class="form-group mb-3">
                                            <label class="form-label mb-1">{{ translate('SKU') }}</label>
                                            <input
                                                type="text"
                                                name="sku_{{ $str }}"
                                                value="{{ request('sku_'.$str, (($stock->is_hidden ?? false) ? '-' : ($stock->sku ?? ''))) }}"
                                                class="form-control variant-sku-input"
                                                @if($stock && trim((string) ($stock->sku ?? '')) !== '' && !($stock->is_hidden ?? false)) data-saved-sku="{{ $stock->sku }}" @endif
                                                required
                                            >
                                            @if($stock && trim((string) ($stock->sku ?? '')) !== '')
                                                <small class="text-muted">{{ translate('This SKU can be edited. It cannot be deleted.') }}</small>
                                            @endif
                                        </div>

                                        <div class="col-sm-12 mb-2">
                                            <div class="d-flex align-items-start">
                                                <label class="aiz-switch aiz-switch-success mb-0 mr-2 mt-1">
                                                    <input
                                                        type="checkbox"
                                                        class="variant-hidden-toggle"
                                                        name="is_hidden_{{ $str }}"
                                                        value="1"
                                                        @if (request()->has('is_hidden_'.$str) ? true : (($stock->is_hidden ?? false) == true)) checked @endif
                                                    >
                                                    <span></span>
                                                </label>
                                                <div>
                                                    <label class="form-label mb-0 d-block">{{ translate('Hide Variant from Product Details') }}</label>
                                                    <small class="text-muted">{{ translate('Enable this to keep this variant unavailable on the product page.') }}</small>
                                                </div>
                                            </div>
                                        </div>


                                    </div>
                                </div>

                                <div class="col-md-8">
                                    <div class="border rounded p-2 h-100">
                                        <h6 class="text-muted mb-3">{{ translate('Inventory') }}</h6>

                                        <div class="form-row mb-3">
                                            <div class="col-sm-6 col-lg-4 mb-3 d-none">
                                                <label class="form-label mb-1">{{ translate('Selling Price') }}</label>
                                                <input
                                                    type="number"
                                                    lang="en"
                                                    name="price_{{ $str }}"
                                                    value="{{ request('price_'.$str, $stock && $stock->price !== null ? $stock->price : 0) }}"
                                                    min="0"
                                                    step="0.01"
                                                    class="form-control"
                                                    readonly
                                                >
                                            </div>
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
                                                        name="img_{{ $str }}"
                                                        class="selected-files"
                                                        value="{{ request('img_'.$str, $stock->image ?? null) }}"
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
                                @if ($stock)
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
                            {{-- Batches belong to Batch / Lot Master: nothing to type here, the saved lots are shown as text. --}}
                            @php
                                $batches = $stock ? $stock->batches()->orderBy('id')->get() : collect();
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
                                    <p class="text-muted mb-0">{{ translate('No batch is saved for this size.') }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
@endif

<script type="text/javascript">
    function toggleHiddenVariantFields(el) {
        var $card = $(el).closest('.sku-card');
        var isHidden = $(el).is(':checked');
        var $sku = $card.find('.variant-sku-input');

        $card.find('input, select, textarea').each(function () {
            var $field = $(this);
            if ($field.is('.variant-hidden-toggle') || $field.is('.variant-sku-input')) {
                return;
            }
            if (!$field.data('required-state-captured')) {
                $field.data('was-required', $field.prop('required'));
                $field.data('required-state-captured', true);
            }
            if (isHidden) {
                $field.prop('required', false).prop('disabled', true);
            } else {
                $field.prop('disabled', false).prop('required', !!$field.data('was-required'));
            }
        });

        if (isHidden) {
            $sku.val('-').prop('required', false);
        } else {
            $sku.prop('required', true);
        }
    }

    $(document).on('change', '.variant-hidden-toggle', function () {
        toggleHiddenVariantFields(this);
    });

    $(document).ready(function() {
        $('.variant-hidden-toggle').each(function () {
            toggleHiddenVariantFields(this);
        });

        if (typeof AIZ !== 'undefined' && AIZ.uploader) {
            setTimeout(function() {
                AIZ.uploader.previewGenerate();
            }, 500);
        }
    });
</script>
