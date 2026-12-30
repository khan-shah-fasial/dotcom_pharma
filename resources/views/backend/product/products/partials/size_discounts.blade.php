{{-- View only: discounts are set in Discount Master. --}}
@php
    $sizeOffers = $stock ? \App\Services\MasterPricing::joinPriceLists(\App\Services\MasterPricing::offersForStock($product, $stock)) : [];
    $offerIcons = ['productwise' => 'la-percent', 'batchwise' => 'la-layer-group', 'schemewise' => 'la-gift',
        'amount_wise' => 'la-receipt', 'couponwise' => 'la-ticket-alt', 'pointwise' => 'la-coins'];
@endphp
<div class="border rounded p-3 mt-3 discount-master-note">
    <h6 class="text-muted mb-2">
        {{ translate('Discounts') }}
        <small>({{ translate('View only') }})</small>
    </h6>
    <p class="mb-2">
        {{ translate('Discounts are set in Discount Master.') }}
        @can('view_all_discount_masters')
            <a href="{{ route('discount_masters.index', array_filter(['search' => $stock->sku ?? null])) }}" target="_blank">{{ translate('Open Discount Master') }}</a>
        @endcan
    </p>
    @if (!collect($sizeOffers)->whereIn('kind', ['productwise', 'batchwise', 'schemewise'])->count())
        <div class="size-empty-note mb-2">
            <i class="las la-percent"></i>
            <div>
                <strong>{{ translate('No discount on this variation right now.') }}</strong>
                <div class="text-muted">
                    {{ $stock ? ($sizeOffers !== [] ? translate('Only the bill offers below apply to it.') : translate('It sells at the prices above. An offer added in Discount Master will show here.')) : translate('Save the product first, then add its discount in Discount Master.') }}
                </div>
            </div>
        </div>
    @endif
    @if ($sizeOffers !== [])
        <div class="size-offers">
            @foreach ($sizeOffers as $offer)
                <div class="size-offer size-offer-{{ $offer['kind'] }}">
                    <div class="size-offer-top">
                        <i class="las {{ $offerIcons[$offer['kind']] ?? 'la-tag' }}"></i>
                        <span class="size-offer-value">{{ $offer['discount'] }}{{ in_array($offer['kind'], ['productwise', 'batchwise'], true) ? ' ' . translate('off') : '' }}</span>
                    </div>
                    <div class="fw-600">{{ $offer['type'] }} <span class="text-muted fw-400">{{ $offer['code'] }}</span></div>
                    @if ($offer['kind'] !== 'productwise')
                        <div>{{ $offer['applies_to'] }}</div>
                    @endif
                    <div>{{ translate('Price list') }}: {{ $offer['price_list'] }}</div>
                    <div>{{ in_array($offer['kind'], ['amount_wise', 'couponwise', 'pointwise'], true) ? '' : translate('Quantity') . ': ' }}{{ $offer['quantity'] }}</div>
                    @if ($offer['customer'] !== '')
                        <div>{{ translate('Only for') }} {{ $offer['customer'] }}</div>
                    @endif
                    <div class="text-muted">{{ preg_match('/\d/', $offer['dates']) ? $offer['dates'] : translate('No end date') }}</div>
                </div>
            @endforeach
        </div>
    @endif
</div>
