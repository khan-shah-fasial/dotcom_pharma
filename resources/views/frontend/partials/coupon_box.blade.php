{{-- One Discount Master coupon (a Couponwise offer). $coupon is an App\Models\DiscountMaster row. --}}
@php
    $couponCode = trim((string) $coupon->coupon_code);
    $couponSlabs = \App\Services\BillOffers::describe($coupon);
    $couponBest = collect($couponSlabs)->last();
@endphp

<div style="min-height: 232px; border-radius: 24px; background: linear-gradient(to right, #e2583e 0%, #bf1931 100%);" class="d-flex align-items-center position-relative overflow-hidden">

    <div class="position-absolute" style="top:2rem; left:2rem;">
        <h3 class="fs-13 text-white fw-500 px-3">{{ get_setting('website_name') }}</h3>
        <div class="align-self-center px-3 flex-grow-1 text-white">
            <p class="fs-16 fw-500 mb-1">{{ $couponBest['value'] ?? '' }} {{ translate('OFF') }}</p>
        </div>
    </div>

    <div class="d-flex jystify-content-between align-items-center w-100 position-absolute">
        <span class="bg-white rounded-content" style="min-height: 48px; min-width: 48px; margin-left: -24px;"></span>
        <hr class="border border-dashed border-white opacity-40 w-100 mx-2">
        <span class="bg-white rounded-content" style="min-height: 48px; min-width: 48px; margin-right: -24px;"></span>
    </div>

    <div class="position-absolute" style="bottom:1rem; left:2rem; right:2rem">
        <div class="px-4 mt-2">
            @foreach ($couponSlabs as $slab)
                <span class="fs-12 text-white d-block">
                    <strong>{{ $slab['value'] }}</strong> {{ translate('OFF on bills') }}
                    @if ($slab['to'] > 0)
                        {{ translate('from') }} <strong>{{ single_price($slab['from']) }}</strong> {{ translate('to') }} <strong>{{ single_price($slab['to']) }}</strong>
                    @else
                        {{ translate('of') }} <strong>{{ single_price($slab['from']) }}</strong> {{ translate('or more') }}
                    @endif
                </span>
            @endforeach
            @if ($coupon->to_date)
                <span class="fs-12 text-white d-block pb-lg-2">{{ translate('Valid till') }} {{ $coupon->to_date->format('d-m-Y') }}</span>
            @endif
        </div>

        <div class="text-right">
            <span class="fs-13 d-block mb-0 text-white">
                {{ translate('Code') }}:
                <span class="fw-600">{{ $couponCode }}</span>
                <span class="ml-2 text-white fs-16" style="cursor:pointer;" onclick="copyCouponCode('{{ e($couponCode) }}')" data-toggle="tooltip" data-title="{{ translate('Copy the Code') }}" data-placement="top"><i class="las la-copy"></i></span>
            </span>
        </div>
    </div>
</div>
