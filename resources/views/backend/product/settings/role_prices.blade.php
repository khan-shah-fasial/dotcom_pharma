@extends('backend.layouts.app')

@section('content')

<div class="row">

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0 h6">{{ translate('Price Settings') }}</h5>
                <p class="text-muted mb-0">
                    <strong>Note:</strong> Define the percentage markup for each user role. The final product price will be increased based on these percentages relative to the base price.
                </p>
            </div>
            <div class="card-body">
                <form class="form-horizontal" action="{{ route('business_settings.update') }}" method="POST">
                    @csrf
                    <div class="form-group row">

                        @php
                            $roles = json_decode(get_setting('get_customer_roles'), true);
                        @endphp

                        @foreach($roles as $key)
                            <div class="col-lg-6 mb-4">
                                <label class="control-label">{{ ucwords($key) }} %</label>
                                <input 
                                    value="{{ get_setting('product-price-percentage-' . $key) }}" 
                                    name="product-price-percentage-{{ $key }}" 
                                    type="text" 
                                    class="form-control"
                                >
                                <input 
                                    type="hidden" 
                                    name="types[]" 
                                    value="product-price-percentage-{{ $key }}"
                                >
                            </div>
                        @endforeach

                        <div class="col-lg-12">
                            <button class="btn btn-sm btn-primary" type="submit">{{ translate('Save') }}</button>
                        </div>
                        
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-block">
                <h5 class="mb-1 h6">{{ translate('Customer Type → Price List') }}</h5>
                <p class="text-muted mb-0 fs-12">
                    {{ translate('The customer type set in Account Master decides which price list a customer is charged. "Use approval role" keeps the role chosen when the account was approved.') }}
                </p>
            </div>
            <div class="card-body">
                <form action="{{ route('business_settings.update') }}" method="POST">
                    @csrf
                    @php
                        $priceListLabels = [
                            'pts' => 'PTS',
                            'ptr' => 'PTR',
                            'ptd' => 'PTD',
                            'gov' => 'Govt.',
                            'expo' => 'Export',
                            'customer' => 'Customers (B2C)',
                        ];
                    @endphp
                    @foreach (\App\Models\UserDetails::CUSTOMER_TYPES as $customerType)
                        @php
                            $settingKey = \App\Services\MasterPricing::settingKey($customerType);
                            $saved = get_setting($settingKey);
                            $current = ($saved !== null && $saved !== '')
                                ? $saved
                                : (\App\Services\MasterPricing::DEFAULT_TYPE_PRICE_LIST[$customerType] ?? 'role');
                        @endphp
                        <div class="form-group row mb-2">
                            <label class="col-sm-6 col-form-label">{{ $customerType }}</label>
                            <div class="col-sm-6">
                                <input type="hidden" name="types[]" value="{{ $settingKey }}">
                                <select name="{{ $settingKey }}" class="form-control form-control-sm">
                                    @foreach ($priceListLabels as $value => $label)
                                        <option value="{{ $value }}" @selected($current === $value)>{{ $label }}</option>
                                    @endforeach
                                    <option value="role" @selected(!array_key_exists($current, $priceListLabels))>{{ translate('Use approval role') }}</option>
                                </select>
                            </div>
                        </div>
                    @endforeach
                    <button class="btn btn-sm btn-primary" type="submit">{{ translate('Save') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection