{{-- View only: discounts are set in Discount Master. $product is null on the add screen. --}}
@php
    $discounts = isset($product) && $product ? \App\Services\MasterPricing::discountsByVariant($product) : ['groups' => [], 'bill' => [], 'none' => []];
    $discountGroups = $discounts['groups'];
    if ($discounts['bill'] !== []) {
        $discountGroups[] = ['variants' => null, 'offers' => $discounts['bill']];
    }
    $discountLook = [
        'productwise' => ['la-percent', '#1b5e20', '#e6f4ea'], 'batchwise' => ['la-layer-group', '#0b4f8a', '#e5f0fb'],
        'schemewise' => ['la-gift', '#8a3c00', '#fdeedd'], 'amount_wise' => ['la-receipt', '#5b2a86', '#f1e8f9'],
        'couponwise' => ['la-ticket-alt', '#9c1a4b', '#fbe6ee'], 'pointwise' => ['la-coins', '#6b5200', '#fbf3d3'],
    ];
    $unusedDiscount = isset($product) && $product && !legacy_discounts_apply() ? (float) $product->discount : 0.0;
@endphp
<h5 class="mb-3 mt-4 pb-3 fs-17 fw-700" style="border-bottom: 1px dashed #e4e5eb;">
    {{ translate('Discounts') }}
    <small class="text-muted">({{ translate('View only') }})</small>
</h5>
<div class="w-100" id="discount-view-only">
    <p class="mb-3">
        {{ translate('Discounts are set in Discount Master.') }}
        @can('view_all_discount_masters')
            <a href="{{ route('discount_masters.index') }}" target="_blank">{{ translate('Open Discount Master') }}</a>
        @endcan
    </p>
    @if ($discountGroups !== [])
        <style>
            .dv-group { border: 1px solid #dfe3ea; border-radius: 8px; margin-bottom: 14px; overflow: hidden; background: #fff; }
            .dv-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; padding: 9px 14px; background: #f4f6f9; border-bottom: 1px solid #dfe3ea; }
            .dv-variant { font-size: 14px; font-weight: 700; padding: 2px 10px; border-radius: 5px; background: #fff; border: 1px solid #cfd6e2; }
            .dv-count { margin-left: auto; color: #6b7280; font-size: 12px; }
            .dv-table { width: 100%; margin: 0; font-size: 13px; }
            .dv-table th { font-size: 12px; font-weight: 600; color: #6b7280; padding: 7px 14px; text-align: left; white-space: nowrap; }
            .dv-table td { padding: 9px 14px; border-top: 1px solid #eef0f4; vertical-align: top; }
            .dv-type { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 12px; font-size: 12px; font-weight: 600; white-space: nowrap; }
            .dv-value { font-size: 15px; font-weight: 700; }
            .dv-code { color: #6b7280; font-size: 12px; }
        </style>
        @foreach ($discountGroups as $group)
            @php $isBill = $group['variants'] === null; @endphp
            <div class="dv-group" data-discount-group="{{ $isBill ? 'bill' : 'variant' }}">
                <div class="dv-head">
                    @if ($isBill)
                        <span class="dv-variant">{{ translate('Whole bill') }}</span>
                        <span class="text-muted">{{ translate('Same for every variant') }}</span>
                    @else
                        @foreach ($group['variants'] as $variant)
                            <span class="dv-variant">{{ $variant }}</span>
                        @endforeach
                    @endif
                    <span class="dv-count">{{ count($group['offers']) }} {{ count($group['offers']) === 1 ? translate('discount') : translate('discounts') }}</span>
                </div>
                <div class="table-responsive">
                    <table class="dv-table">
                        <thead>
                            <tr>
                                <th style="width:16%">{{ translate('Type') }}</th>
                                <th style="width:26%">{{ translate('Discount') }}</th>
                                <th style="width:20%">{{ $isBill ? translate('Bill value') : translate('When buying') }}</th>
                                <th style="width:20%">{{ translate('Who gets it') }}</th>
                                <th style="width:18%">{{ translate('Dates') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['offers'] as $offer)
                                @php
                                    [$icon, $ink, $paper] = $discountLook[$offer['kind']] ?? ['la-tag', '#374151', '#eef0f4'];
                                    $byQty = in_array($offer['kind'], ['productwise', 'batchwise', 'schemewise'], true);
                                @endphp
                                <tr>
                                    <td>
                                        <span class="dv-type" style="color:{{ $ink }};background:{{ $paper }}"><i class="las {{ $icon }}"></i>{{ $offer['type'] }}</span>
                                    </td>
                                    <td>
                                        <div class="dv-value">{{ $offer['discount'] }}{{ in_array($offer['kind'], ['productwise', 'batchwise'], true) ? ' ' . translate('off') : '' }}</div>
                                        @if ($offer['batch'] !== '')
                                            <div>{{ translate('Batch') }} <strong>{{ $offer['batch'] }}</strong></div>
                                        @endif
                                        <div class="dv-code">{{ $offer['code'] }}</div>
                                    </td>
                                    <td>{{ $offer['quantity'] }}{{ $byQty ? ' ' . translate('pieces') : '' }}</td>
                                    <td>
                                        {{ $offer['price_list'] === translate('All') ? translate('Everyone') : $offer['price_list'] }}
                                        @if ($offer['customer'] !== '')
                                            <div class="text-muted">{{ translate('Only for') }} {{ $offer['customer'] }}</div>
                                        @endif
                                    </td>
                                    <td class="text-nowrap">
                                        @if ($offer['starts'] !== '')
                                            <div>{{ ucfirst(translate('From')) }} {{ $offer['starts'] }}</div>
                                        @endif
                                        <div>{{ $offer['ends'] !== '' ? translate('Until') . ' ' . $offer['ends'] : translate('No end date') }}</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
        @if ($discounts['none'] !== [])
            <details class="text-muted mb-3" @if (count($discounts['none']) <= 12) open @endif>
                <summary>{{ translate('Variants with no discount of their own') }} ({{ count($discounts['none']) }})</summary>
                {{ implode(', ', $discounts['none']) }}
            </details>
        @endif
    @elseif (isset($product) && $product)
        <p class="text-muted">{{ translate('No active discount for this product.') }}</p>
    @else
        <p class="text-muted">{{ translate('Save the product first, then add its discount in Discount Master.') }}</p>
    @endif
    @if ($unusedDiscount > 0)
        <p class="text-muted mb-3">
            {{ translate('Old discount saved on this product') }}:
            {{ $product->discount_type === 'amount' ? single_price($unusedDiscount) : ($unusedDiscount + 0) . '%' }}
            ({{ translate('not used') }})
        </p>
    @endif
</div>
