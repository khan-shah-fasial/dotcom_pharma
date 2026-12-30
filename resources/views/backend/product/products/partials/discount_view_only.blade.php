{{-- View only: discounts are set in Discount Master. $product is null on the add screen. --}}
@php
    $discountOffers = isset($product) && $product ? \App\Services\MasterPricing::allOffersForProduct($product) : [];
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
    @if ($discountOffers !== [])
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-3">
                <thead>
                    <tr>
                        <th>{{ translate('Code') }}</th>
                        <th>{{ translate('Type') }}</th>
                        <th>{{ translate('Applies to') }}</th>
                        <th>{{ translate('Price list') }}</th>
                        <th>{{ translate('Quantity or bill value') }}</th>
                        <th>{{ translate('Discount') }}</th>
                        <th>{{ translate('Dates') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($discountOffers as $offer)
                        <tr>
                            <td>{{ $offer['code'] }}</td>
                            <td>{{ $offer['type'] }}</td>
                            <td>
                                {{ $offer['applies_to'] }}
                                @if ($offer['customer'] !== '')
                                    <div class="text-muted">{{ translate('Only for') }} {{ $offer['customer'] }}</div>
                                @endif
                            </td>
                            <td>{{ $offer['price_list'] }}</td>
                            <td>{{ $offer['quantity'] }}</td>
                            <td>{{ $offer['discount'] }}</td>
                            <td>{{ $offer['dates'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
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
