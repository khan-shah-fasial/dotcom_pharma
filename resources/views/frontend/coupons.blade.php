@extends('frontend.layouts.app')

@section('content')

<section id="coupons" class="bg-white pb-5">
    <div class="container">
        <h1 class="d-block my-5 fs-20 fs-md-24 fw-700 text-dark text-capitalize">{{ translate('All coupons') }}</h1>
        <div class="row gutters-16 row-cols-xl-3 row-cols-md-2 row-cols-1">
            @forelse($coupons as $coupon)
                <div class="col mb-4">
                    @include('frontend.partials.coupon_box',['coupon' => $coupon])
                </div>
            @empty
                <div class="col-12 mb-4">
                    <p class="fs-14 text-secondary">{{ translate('There are no coupons right now.') }}</p>
                </div>
            @endforelse
        </div>
    </div>
</section>

@endsection
