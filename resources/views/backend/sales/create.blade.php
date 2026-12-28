@extends('backend.layouts.app')

@section('content')
    <style>
        .backend-product-search-wrap {
            position: relative;
            z-index: 20;
        }
        .backend-product-results {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 1060;
            max-height: 360px;
            overflow-y: auto;
            margin-top: 4px;
            background: #fff;
            border: 1px solid #e2e5ec;
            border-radius: 4px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .08);
        }
        .backend-product-results.has-results {
            display: block;
        }
        .backend-product-result-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 8px 10px;
            border-bottom: 1px solid #eef0f4;
        }
        .backend-product-result-row:last-child {
            border-bottom: 0;
        }
        .backend-product-result-info {
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .backend-product-result-image {
            width: 50px;
            height: 50px;
            flex: 0 0 50px;
            object-fit: cover;
        }
        .backend-product-result-text {
            min-width: 0;
        }
        .backend-product-result-text strong,
        .backend-product-result-text small {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .backend-product-result-action {
            flex: 0 0 auto;
        }
        .apple-green-highlight {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            padding: 7px 12px;
            color: #14532d;
            background: linear-gradient(180deg, #ecfdf3 0%, #dcfce7 100%);
            border: 1px solid #86efac;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(34, 197, 94, .12), inset 0 1px 0 rgba(255, 255, 255, .9);
            font-weight: 700;
        }
        .dimension-inputs {
            display: grid;
            grid-template-columns: 1fr auto 1fr auto 1fr auto;
            align-items: center;
            gap: 5px;
        }
        .dimension-inputs .dimension-separator {
            color: #74788d;
            font-weight: 700;
        }
        .order-number-group.form-group {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            min-width: 0;
        }
        .order-number-group > .order-number-heading {
            display: block;
            float: none;
            position: static;
            width: 100%;
            max-width: 100%;
            margin-bottom: 6px;
            white-space: nowrap;
        }
        .order-number-parts {
            display: grid;
            grid-template-columns: minmax(110px, 1.4fr) minmax(80px, .8fr) minmax(100px, 1fr) minmax(80px, .7fr);
            gap: 6px;
            clear: both;
            width: 100%;
        }
        .order-number-parts > div {
            min-width: 0;
        }
        .order-details-company-group > label,
        .order-number-group > .order-number-heading {
            min-height: 21px;
            margin-bottom: 6px;
        }
        .order-details-company-group .bootstrap-select {
            width: 100% !important;
        }
        .order-details-company-group .bootstrap-select > .dropdown-toggle,
        .order-number-parts .form-control {
            height: 36px;
            min-height: 36px;
            padding-top: 6px;
            padding-bottom: 6px;
            line-height: 22px;
        }
        .order-details-company-group .bootstrap-select .filter-option {
            display: flex;
            align-items: center;
            height: 22px;
        }
        .order-number-part-label {
            display: block;
            margin-bottom: 3px;
            color: #74788d;
            font-size: 11px;
        }
        .selected-file-list {
            min-height: 0;
            padding: 0;
            border: 0;
            background: transparent;
        }
        .selected-file-list.has-files {
            min-height: 42px;
            padding: 7px;
            border: 1px solid #e2e5ec;
            border-radius: 4px;
            background: #f8f9fa;
        }
        .selected-file-chip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 4px 7px;
            margin-bottom: 4px;
            border-radius: 6px;
            background: #fff;
        }
        .selected-file-chip:last-child { margin-bottom: 0; }
        .product-picker-shell {
            overflow: hidden;
            border: 1px solid #dfe5ee;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 6px 20px rgba(20, 40, 80, .06);
        }
        .product-picker-toolbar {
            padding: 15px;
            background: #f8fafc;
            border-bottom: 1px solid #e5eaf1;
        }
        .product-picker-identity {
            min-height: 42px;
        }
        .product-picker-identity img {
            width: 54px;
            height: 54px;
            object-fit: cover;
            background: #fff;
        }
        .product-info-section {
            height: 100%;
            border: 1px solid #dfe5ee;
            border-radius: 8px;
            background: #fff;
        }
        .product-info-section-title {
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 4px 6px;
                color: #1f2937;
                background: #edf6ff;
                border-bottom: 1px solid #d7e6f5;
                border-radius: 8px 8px 0 0;
                font-weight: 700;
                font-size: 11px;
        }

        span#picker-info-variant {
    width: 67px;
    background: transparent;
}

span#picker-info-stock-badge {
    width: 83px;
    background: transparent !important;
}
        .summary-tax-hover {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            cursor: help;
            outline: none;
        }
        .summary-tax-hover-label {
            border-bottom: 1px dashed currentColor;
        }
        .summary-tax-tooltip {
            position: absolute;
            right: 0;
            bottom: calc(100% + 7px);
            z-index: 1050;
            display: none;
            min-width: 210px;
            padding: 8px 10px;
            color: #1f2937;
            background: #fff;
            border: 1px solid #dfe5ee;
            border-radius: 6px;
            box-shadow: 0 7px 20px rgba(20, 40, 80, .14);
            font-weight: 400;
        }
        .summary-tax-hover:hover .summary-tax-tooltip,
        .summary-tax-hover:focus .summary-tax-tooltip,
        .summary-tax-hover:focus-within .summary-tax-tooltip {
            display: block;
        }
        .summary-tax-tooltip-row {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding: 3px 0;
            white-space: nowrap;
        }
        .summary-tax-tooltip-row + .summary-tax-tooltip-row {
            border-top: 1px solid #edf0f4;
        }
        .summary-tax-tooltip-value {
            font-weight: 600;
        }
        .product-info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .product-info-item {
            display: grid;
            grid-template-columns: minmax(88px, 42%) minmax(0, 1fr);
            min-height: 26px;
            border-bottom: 1px solid #edf0f4;
        }
        .product-info-item:nth-child(odd) {
            border-right: 1px solid #edf0f4;
        }
        .product-info-label,
        .product-info-value {
            padding: 4px 5px;
            overflow-wrap: anywhere;
        }
        .product-info-label {
            color: #64748b;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .product-info-value {
            color: #172033;
            font-size: 11px;
            font-weight: 600;
        }
        .product-info-value.is-accent {
            color: #dc2626;
        }
        .product-composition-item {
            grid-column: 1 / -1;
            grid-template-columns: minmax(88px, 21%) minmax(0, 1fr);
            border-right: 0 !important;
        }
       
        .product-variant-section .product-composition-item .product-info-value {
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .product-variant-section .product-info-placeholder {
            background: #fafbfc;
        }
        .product-variant-section .product-info-placeholder .product-info-label,
        .product-variant-section .product-info-placeholder .product-info-value {
            color: #94a3b8;
            font-weight: 600;
        }
       
        .product-pricing-section .product-info-grid {
            display: grid;
            grid-template-columns: 1fr;
            border-bottom: 0;
        }
        .product-pricing-section .product-info-item {
            display: grid;
            grid-template-columns: minmax(120px, 52%) minmax(0, 1fr);
            align-items: stretch;
            min-height: 22px;
            margin: 0;
            border: 0 !important;
            border-bottom: 1px solid #edf0f4  !important;
            
        }
        
        .product-pricing-section .product-info-label,
        .product-pricing-section .product-info-value {
            display: flex;
            align-items: center;
            padding: 2px 5px;
            margin: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .product-pricing-section .product-info-label {
            color: #64748b;
            font-weight: 700;
            border-right: 1px solid #edf0f4;
        }
        .product-pricing-section .product-info-value {
            color: #111827;
            text-align: left;
            font-weight: 600;
            background: transparent;
        }
        .product-pricing-section .product-info-item.is-accent-row .product-info-label,
        .product-pricing-section .product-info-item.is-accent-row .product-info-value,
        .product-pricing-section .product-info-value.is-accent {
            color: #dc2626;
            font-weight: 700;
        }
        .product-final-amount-item .product-info-label,
        .product-final-amount-item .product-info-value {
            color: #dc2626;
            font-weight: 800;
        }
        .product-picker-quote {
            min-height: 44px;
            padding: 12px 15px;
            color: #475569;
            background: #f8fafc;
            border-top: 1px solid #e5eaf1;
        }
        .product-picker-quote strong {
            color: #172033;
        }
        .packing-details-table th {
            color: #475569;
            background: #f1f5f9;
            border-color: #dfe5ee !important;
            font-size: 10px;
            text-transform: uppercase;
            padding: 4px 6px;
        }
        .packing-details-table td {
            border-color: #e8edf3 !important;
            font-size: 11px;
            padding: 4px 6px;
        }
        .packing-details-table td {
            border-color: #e8edf3 !important;
            font-size: 12px;
        }
        .invoice2-lines-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            color: #111;
        }
        .invoice2-lines-table th,
        .invoice2-lines-table td {
            border: 1px solid #334155 !important;
            padding: 3px 5px !important;
            vertical-align: middle !important;
            line-height: 1.2;
        }
        .invoice2-lines-table thead th {
            background: #eef2e6;
            font-weight: 700;
            text-align: center;
            white-space: nowrap;
        }
        .invoice2-lines-table td.num {
            text-align: right;
            white-space: nowrap;
        }
        .invoice2-lines-table td.hl-red {
            background: #fef08a;
            color: #dc2626;
            font-weight: 700;
        }
        .invoice2-lines-table td.product-name {
            font-weight: 700;
        }
        .invoice2-lines-table td.label {
            font-weight: 700;
        }
        .order-sidebar-accordion .card {
            margin-bottom: 10px;
        }
        .order-section-header {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
            background: #f8fafc;
            border-bottom: 1px solid #eef2f7;
        }
        .order-section-title {
            margin: 0;
            color: #111827;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .01em;
        }
        .order-section-switch {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 0;
            font-size: 11px;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
        }
        .market-switch-group .btn {
            font-weight: 600;
        }
        .market-switch-group .btn.active {
            color: #fff;
            background-color: var(--primary);
            border-color: var(--primary);
        }
        .order-accordion-toggle {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            padding: 14px 20px;
            color: #1f2937;
            background: transparent;
            border: 0;
            font-weight: 600;
            text-align: left;
            cursor: pointer;
        }
        .order-accordion-toggle:hover,
        .order-accordion-toggle:focus {
            color: var(--primary);
            outline: 0;
        }
        .order-accordion-toggle .order-accordion-icon {
            transition: transform .2s ease;
        }
        .order-accordion-toggle[aria-expanded="true"] .order-accordion-icon {
            transform: rotate(180deg);
        }
        .order-sidebar-accordion .form-group > label {
            display: inline-block;
            max-width: 100%;
            font-size: 12px;
            font-weight: 400;
            line-height: 18px;
            margin-bottom: 8px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: top;
        }
        .shipping-section-title {
            margin: 0 0 8px;
            color: #74788d;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .selected-location-hover {
            position: relative;
            display: inline-block;
            max-width: 100%;
            margin-top: 7px;
        }
        .selected-location-name {
            display: inline-flex;
            align-items: center;
            max-width: 100%;
            padding: 5px 9px;
            color: #2563eb;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-radius: 6px;
            cursor: help;
        }
        .selected-location-name span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .selected-location-card {
            display: none;
            position: absolute;
            right: 0;
            z-index: 1080;
            width: min(420px, 85vw);
            max-height: 330px;
            overflow-y: auto;
            padding: 12px;
            color: #334155;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-shadow: 0 12px 30px rgba(15, 23, 42, .18);
        }
        .selected-location-hover:hover .selected-location-card,
        .selected-location-hover:focus-within .selected-location-card {
            display: block;
        }
        .selected-location-detail-row {
            display: grid;
            grid-template-columns: minmax(105px, 38%) minmax(0, 1fr);
            gap: 8px;
            padding: 4px 0;
            border-bottom: 1px solid #eef2f7;
            font-size: 12px;
        }
        .selected-location-detail-row:last-child {
            border-bottom: 0;
        }
        .selected-location-detail-label {
            color: #64748b;
            font-weight: 600;
        }
        .term-detail .selected-location-name {
            cursor: pointer;
        }
        .term-detail.selected-location-hover:hover .selected-location-card,
        .term-detail.selected-location-hover:focus-within .selected-location-card {
            display: none;
        }
        .term-detail.is-open .selected-location-card,
        .term-detail.is-open:hover .selected-location-card,
        .term-detail.is-open:focus-within .selected-location-card {
            display: block;
        }

        .product-info-item.product-final-amount-item span {
    color: #047857;
}

.product-info-item.product-final-amount-item {
    background: linear-gradient(90deg, #ecfdf5 0%, #d1fae5 100%) !important;
    border-top: 1px solid #6ee7b7;
}
        @media (max-width: 767.98px) {
            .order-number-parts { grid-template-columns: 1fr 1fr; }
            .product-info-grid { grid-template-columns: 1fr; }
            .product-info-item:nth-child(odd) { border-right: 0; }
            .product-composition-item { grid-column: auto; grid-template-columns: minmax(105px, 42%) minmax(0, 1fr); }
        }
    </style>
    <div class="aiz-titlebar text-left mt-2 mb-3">
        <h1 class="h3">{{ translate($orderEntryTitle) }}</h1>
    </div>
    <form id="backend-order-form" action="{{ route('orders.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="entry" value="{{ $orderEntry }}">
        @if ($errors->any())
            <div class="alert alert-danger">
                <div class="fw-600 mb-1">{{ translate('The order could not be created. Please correct the following fields:') }}</div>
                <ul class="mb-0 pl-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <input type="hidden" name="backend_add_order" value="1">
        <input type="hidden" name="customer_id" id="selected-customer-id" value="{{ old('customer_id') }}">

        <div class="row gutters-10">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <h5 class="mb-0 h6">{{ translate('Order Details') }}</h5>
                        <span class="apple-green-highlight"><i class="las la-check-circle mr-1"></i>{{ translate('Current Status') }}: {{ translate('Pending') }}</span>
                    </div>
                    <div class="card-body">
                        <div class="row gutters-5">
                            @php
                                $selectedMarket = old('sales_market', \App\Support\InvoiceType::DOMESTIC);
                                $selectedMarket = $selectedMarket === \App\Support\InvoiceType::INTERNATIONAL
                                    ? \App\Support\InvoiceType::INTERNATIONAL
                                    : \App\Support\InvoiceType::DOMESTIC;
                            @endphp
                            <div class="col-12 form-group mb-3">
                                <label class="d-block fw-600 mb-2">{{ translate('Market Selection') }}</label>
                                <input type="hidden" name="sales_market" id="sales-market-input" value="{{ $selectedMarket }}">
                                <div class="btn-group market-switch-group" role="group" aria-label="{{ translate('Market Selection') }}">
                                    <button type="button" class="btn btn-sm btn-outline-primary js-market-switch {{ $selectedMarket === \App\Support\InvoiceType::DOMESTIC ? 'active' : '' }}" data-market="domestic">
                                        {{ translate('Domestic') }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary js-market-switch {{ $selectedMarket === \App\Support\InvoiceType::INTERNATIONAL ? 'active' : '' }}" data-market="international">
                                        {{ translate('International') }}
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6 form-group">
                                @include('backend.sales.partials.document_type_field', ['documentTypeRequired' => true, 'invoiceTypeOptions' => $invoiceTypeOptions, 'salesMarket' => $selectedMarket, 'orderEntry' => $orderEntry])
                            </div>
                            <div class="col-md-6 form-group" id="domestic-invoice-fields">
                                <label>{{ translate('Reverse Charges') }}</label>
                                <select class="form-control" name="reverse_charge" id="reverse-charge-select">
                                    <option value="" @selected(old('reverse_charge', '') === '' || old('reverse_charge') === null)>{{ translate('None') }}</option>
                                    <option value="0" @selected((string) old('reverse_charge') === '0')>{{ translate('No') }}</option>
                                    <option value="1" @selected((string) old('reverse_charge') === '1')>{{ translate('Yes') }}</option>
                                </select>
                                @error('reverse_charge') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 form-group order-details-company-group">
                                <label for="order-company-id">{{ translate('Company') }} <span class="text-danger">*</span></label>
                                <span class="order-number-part-label">&nbsp;</span>
                                <select class="form-control aiz-selectpicker" name="company_id" id="order-company-id" data-live-search="true" title="{{ translate('Select Company') }}" required>
                                    <option value="">{{ translate('Select Company') }}</option>
                                    @foreach ($companies as $company)
                                        <option value="{{ $company->id }}" data-code="{{ $company->code }}" @selected((string) old('company_id', optional($selectedCompany)->id) === (string) $company->id)>
                                            {{ $company->company_name }} ({{ $company->code }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('company_id') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-8 form-group order-number-group">
                                <label class="order-number-heading"><span id="order-no-heading-text">{{ translate(\App\Support\DocumentType::numberHeading($initialDocumentType ?? 'performa_invoice')) }}</span> <span class="text-danger">*</span></label>
                                <div class="order-number-parts">
                                    <div>
                                        <span class="order-number-part-label">{{ translate('Company Code') }}</span>
                                        <input type="text" class="form-control" id="order-company-code" value="{{ optional($selectedCompany)->code }}" readonly>
                                    </div>
                                    <div>
                                        <span class="order-number-part-label">{{ translate('Code (Series)') }}</span>
                                        <input type="text" class="form-control" name="order_code_letter" id="order-series" value="{{ old('order_code_letter', $orderSeriesCode) }}" maxlength="5" autocomplete="off">
                                    </div>
                                    <div>
                                        <span class="order-number-part-label">{{ translate('Financial Year') }}</span>
                                        <input type="text" class="form-control" id="order-financial-year" value="{{ $orderNumberParts['segment'] }}" readonly>
                                    </div>
                                    <div>
                                        <span class="order-number-part-label">{{ translate('Number') }}</span>
                                        <input type="text" class="form-control" id="order-sequence-number" value="" readonly>
                                    </div>
                                </div>
                                <input type="hidden" name="order_no_preview" id="order-no-preview" value="">
                                <small class="text-muted">{{ translate('Preview only. The final sequential number is reserved when the order is saved.') }}</small>
                                @error('order_code_letter') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 form-group">
                                <label><span id="order-date-heading-text">{{ translate(\App\Support\DocumentType::dateHeading($initialDocumentType ?? 'performa_invoice')) }}</span> <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="order_date" value="{{ old('order_date', now()->toDateString()) }}" required>
                                @error('order_date') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 form-group">
                                <label><span id="order-time-heading-text">{{ translate(\App\Support\DocumentType::timeHeading($initialDocumentType ?? 'performa_invoice')) }}</span> <span class="text-danger">*</span></label>
                                <input type="time" class="form-control" name="order_time" value="{{ old('order_time', now()->format('H:i')) }}" required>
                                @error('order_time') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Customer') }}</h5>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label>{{ translate('Search Approved Customer') }}</label>
                            <input type="text" class="form-control" id="customer-search" placeholder="{{ translate('Company, person, location, mobile, WhatsApp, pincode or salesman code') }}" autocomplete="off">
                            <div id="customer-results" class="list-group mt-2"></div>
                        </div>
                        <div id="selected-customer-card" class="alert alert-info d-none mb-3"></div>
                        <div class="row gutters-10">
                            <div class="col-md-6">
                                <h6 class="mb-2">{{ translate('Billing Address') }}</h6>
                                <div id="billing-address-list"></div>
                            </div>
                            <div class="col-md-6">
                                <h6 class="mb-2">{{ translate('Shipping Address') }}</h6>
                                <div class="border rounded p-3 mb-2">
                                    <div class="fw-600 mb-2">{{ translate('Same as Billing Address') }}</div>
                                    <label class="aiz-radio mr-3 mb-2">
                                        <input type="radio" name="shipping_same_as_billing" value="1" class="shipping-same-toggle" checked>
                                        <span>{{ translate('Yes') }}</span>
                                        <span class="aiz-rounded-check"></span>
                                    </label>
                                    <label class="aiz-radio mb-2">
                                        <input type="radio" name="shipping_same_as_billing" value="0" class="shipping-same-toggle">
                                        <span>{{ translate('No') }}</span>
                                        <span class="aiz-rounded-check"></span>
                                    </label>
                                    <div id="shipping-same-preview" class="small text-muted mt-2">{{ translate('Select a billing address to use it for shipping.') }}</div>
                                </div>
                                <div id="shipping-address-options" class="d-none">
                                    <div id="shipping-address-list"></div>
                                    <div class="border-top pt-3 mt-2 d-none" id="new-shipping-wrap">
                                        <label class="aiz-checkbox">
                                            <input type="checkbox" name="new_shipping_address" value="1" id="new-shipping-toggle">
                                            <span>{{ translate('Add additional shipping address') }}</span>
                                            <span class="aiz-square-check"></span>
                                        </label>
                                        <div class="small text-muted mb-2">{{ translate('The address will be saved to the selected customer when this order is created.') }}</div>
                                        <div id="new-shipping-fields" class="row gutters-10 d-none mt-2">
                                            @include('backend.sales.partials.create_order_address_fields', ['prefix' => 'shipping', 'countries' => $countries])
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Products') }}</h5>
                    </div>
                    <div class="card-body">
                        <div class="form-group backend-product-search-wrap">
                            <label>{{ translate('Search Product') }}</label>
                            <input type="text" class="form-control" id="product-search" placeholder="{{ translate('Product name or barcode') }}" autocomplete="off">
                            <div id="product-results" class="backend-product-results"></div>
                        </div>

                        <div id="product-picker" class="product-picker-shell d-none">
                            <div class="product-picker-toolbar">
                            <div class="row gutters-10 align-items-end">
                                <div class="col-lg-4 col-md-6">
                                    <label>{{ translate('Product') }}</label>
                                    <div class="product-picker-identity d-flex align-items-center">
                                        <img src="" class="rounded border mr-2 d-none" id="picker-product-image" alt="">
                                        <div class="min-w-0">
                                            <div class="fw-600" id="picker-product-name"></div>
                                            <small class="text-muted" id="picker-product-seller"></small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-2 col-md-3">
                                    <label>{{ translate('Variant') }}</label>
                                    <select class="form-control" id="picker-stock"></select>
                                </div>
                                <div class="col-lg-2 col-md-3">
                                    <label>{{ translate('Batch') }}</label>
                                    <select class="form-control" id="picker-batch"></select>
                                </div>
                                <div class="col-lg-2 col-md-3 mt-3 mt-lg-0">
                                    <label>{{ translate('Quantity') }}</label>
                                    <input type="number" min="1" step="1" class="form-control" id="picker-quantity" value="1">
                                </div>
                                <div class="col-lg-2 col-md-3 mt-3 mt-lg-0">
                                    <label>{{ translate('Rate (PTS Before Discount)') }}</label>
                                    <input type="number" min="0" step="0.001" class="form-control" id="picker-sale-price">
                                </div>
                            </div>
                            </div>

                            <div class="p-3">
                                <div class="row gutters-10">
                                    <div class="col-xl-8 mb-3 mb-xl-0">
                                        <div class="product-info-section product-variant-section">
                                            <div class="product-info-section-title">
                                                <span><i class="las la-capsules mr-1"></i>{{ translate('Product & Variant Information') }}</span>
                                                <span class="badge badge-soft-primary" id="picker-info-variant">-</span>
                                            </div>
                                            <div class="product-info-grid">
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('SKU') }}</span><span class="product-info-value" id="picker-info-sku">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Brand / Mfg') }}</span><span class="product-info-value" id="picker-info-brand">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Product') }}</span><span class="product-info-value" id="picker-info-product">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Pack Size') }}</span><span class="product-info-value" id="picker-info-pack">-</span></div>
                                                <div class="product-info-item product-composition-item"><span class="product-info-label">{{ translate('Drug Name') }}</span><span class="product-info-value" id="picker-info-drug">-</span></div>
                                                <div class="product-info-item product-composition-item"><span class="product-info-label">{{ translate('Drug Role') }}</span><span class="product-info-value" id="picker-info-role">-</span></div>
                                                <div class="product-info-item product-composition-item"><span class="product-info-label">{{ translate('Composition / Description') }}</span><span class="product-info-value" id="picker-info-composition">-</span></div>
                                                <div class="product-info-item product-composition-item"><span class="product-info-label">{{ translate('Category') }}</span><span class="product-info-value" id="picker-info-category">-</span></div>
                                                <div class="product-info-item product-composition-item"><span class="product-info-label">{{ translate('Type / Form') }}</span><span class="product-info-value" id="picker-info-type">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Material') }}</span><span class="product-info-value" id="picker-info-material">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Size') }}</span><span class="product-info-value" id="picker-info-size">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Schedule') }}</span><span class="product-info-value" id="picker-info-schedule">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Shape') }}</span><span class="product-info-value" id="picker-info-shape">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Quality') }}</span><span class="product-info-value" id="picker-info-quality">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('No') }}</span><span class="product-info-value" id="picker-info-no">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Group') }}</span><span class="product-info-value" id="picker-info-group">-</span></div>
                                                <div class="product-info-item product-info-placeholder"><span class="product-info-label">-</span><span class="product-info-value">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Origin') }}</span><span class="product-info-value" id="picker-info-origin">-</span></div>
                                                <div class="product-info-item product-info-placeholder"><span class="product-info-label">-</span><span class="product-info-value">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('HSN Code') }}</span><span class="product-info-value" id="picker-info-hsn">-</span></div>
                                                <div class="product-info-item product-info-placeholder"><span class="product-info-label">-</span><span class="product-info-value">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('HS Code') }}</span><span class="product-info-value" id="picker-info-hs">-</span></div>
                                                <div class="product-info-item product-info-placeholder"><span class="product-info-label">-</span><span class="product-info-value">-</span></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-xl-4">
                                        <div class="product-info-section product-pricing-section">
                                            <div class="product-info-section-title">
                                                <span><i class="las la-boxes mr-1"></i>{{ translate('Batch, Stock & Pricing') }}</span>
                                                <span class="d-none badge badge-soft-success" id="picker-info-stock-badge">-</span>
                                            </div>
                                            <div class="product-info-grid">
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Batch / Lot No.') }}</span><span class="product-info-value" id="picker-info-batch">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Mfg. Date') }}</span><span class="product-info-value" id="picker-info-mfg-date">-</span></div>
                                                <div class="product-info-item is-accent-row"><span class="product-info-label">{{ translate('Expiry Date') }}</span><span class="product-info-value" id="picker-info-expiry">-</span></div>
                                                <div class="product-info-item is-accent-row"><span class="product-info-label">{{ translate('Stock Available') }}</span><span class="product-info-value" id="picker-info-stock">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Stock Upload Date') }}</span><span class="product-info-value" id="picker-info-stock-date">-</span></div>
                                                <div class="product-info-item is-accent-row"><span class="product-info-label">{{ translate('MOQ') }}</span><span class="product-info-value" id="picker-info-moq">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Qty Ordered') }}</span><span class="product-info-value" id="picker-info-qty">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Scheme (Free)') }}</span><span class="product-info-value" id="picker-info-scheme">-</span></div>
                                                <div class="product-info-item is-accent-row"><span class="product-info-label">{{ translate('MRP') }}</span><span class="product-info-value" id="picker-info-mrp">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Sale Rate (PTS)') }}</span><span class="product-info-value" id="picker-info-sale">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Discount') }}</span><span class="product-info-value" id="picker-info-discount">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Other Discount') }}</span><span class="product-info-value" id="picker-info-other-discount">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Freight / Shipping') }}</span><span class="product-info-value" id="picker-info-freight">-</span></div>
                                                <div class="product-info-item d-none"><span class="product-info-label" id="picker-info-tax-label">{{ translate('') }}</span><span class="product-info-value" id="picker-info-tax-rate">-</span></div>
                                                <div class="product-info-item"><span class="product-info-label">{{ translate('Tax %') }}</span><span class="product-info-value" id="picker-info-gst">-</span></div>
                                                <div class="product-info-item product-final-amount-item"><span class="product-info-label">{{ translate('Final Amount') }}</span><span class="product-info-value" id="picker-info-final">-</span></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="product-info-section mt-3">
                                    <div class="product-info-section-title">
                                        <span><i class="las la-ruler-combined mr-1"></i>{{ translate('Packing Details') }}</span>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-bordered mb-0 packing-details-table">
                                            <thead><tr><th>{{ translate('Packing Level') }}</th><th class="text-right">{{ translate('Qty') }}</th><th class="text-right">{{ translate('Weight (gm)') }}</th><th class="text-right">{{ translate('Dimensions (cm)') }}</th></tr></thead>
                                            <tbody>
                                                <tr><td>{{ translate('Piece') }}</td><td class="text-right" id="picker-pack-piece-qty">1</td><td class="text-right" id="picker-pack-piece-weight">-</td><td class="text-right" id="picker-pack-piece-dimensions">-</td></tr>
                                                <tr><td>{{ translate('Buffer Box / Shrink Pack') }}</td><td class="text-right" id="picker-pack-buffer-qty">-</td><td class="text-right" id="picker-pack-buffer-weight">-</td><td class="text-right" id="picker-pack-buffer-dimensions">-</td></tr>
                                                <tr><td>{{ translate('Buffer Boxes Per Case') }}</td><td class="text-right" id="picker-pack-buffer-case-qty">-</td><td class="text-right" id="picker-pack-buffer-case-weight">-</td><td class="text-right" id="picker-pack-buffer-case-dimensions">-</td></tr>
                                                <tr><td>{{ translate('Per Case') }}</td><td class="text-right" id="picker-pack-case-qty">-</td><td class="text-right" id="picker-pack-case-weight">-</td><td class="text-right" id="picker-pack-case-dimensions">-</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <div class="product-picker-quote">
                                <div class="row gutters-10 align-items-center">
                                    <div class="col-md-9"><div id="picker-quote" class="small"></div></div>
                                    <div class="col-md-3 text-md-right mt-2 mt-md-0">
                                        <button type="button" class="btn btn-primary px-4" id="add-line-btn" disabled><i class="las la-plus mr-1"></i>{{ translate('Add Product') }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive mt-3">
                            <table class="table mb-0 invoice2-lines-table" id="order-lines-table">
                                <thead>
                                    <tr>
                                        <th width="3%">{{ translate('Sr') }}</th>
                                        <th width="13%">{{ translate('Description') }}</th>
                                        <th width="8%">{{ translate('Batch / Lot') }}</th>
                                        <th width="7%">{{ translate('Category') }}</th>
                                        <th width="8%" colspan="2">{{ translate('Total Qty') }}</th>
                                        <th width="6%">{{ translate('Rate') }}</th>
                                        <th width="7%">{{ translate('Product Value') }}</th>
                                        <th width="5%">{{ translate('BD') }}</th>
                                        <th width="5%">{{ translate('PD') }}</th>
                                        <th width="7%">{{ translate('Discounted Rate') }}</th>
                                        <th width="7%">{{ translate('Taxable') }}</th>
                                        <th width="5%">{{ translate('SGST') }}</th>
                                        <th width="5%">{{ translate('CGST') }}</th>
                                        <th width="5%">{{ translate('IGST') }}</th>
                                        <th width="5%">{{ translate('GST Value') }}</th>
                                        <th width="5%">{{ translate('Gross') }}</th>
                                        <th width="3%" rowspan="2"></th>
                                    </tr>
                                    <tr>
                                        <th>{{ translate('No') }}</th>
                                        <th>{{ translate('Variant') }}</th>
                                        <th>{{ translate('Mfg / Expiry') }}</th>
                                        <th>{{ translate('HSN / HS') }}</th>
                                        <th width="4%">{{ translate('Qty') }}</th>
                                        <th width="4%">{{ translate('Scheme') }}</th>
                                        <th>{{ translate('M.R.P') }}</th>
                                        <th>{{ translate('M.R.P Value') }}</th>
                                        <th>%</th>
                                        <th>%</th>
                                        <th>{{ translate('Discount Amount') }}</th>
                                        <th>{{ translate('Value') }}</th>
                                        <th>%</th>
                                        <th>%</th>
                                        <th>%</th>
                                        <th>%</th>
                                        <th>{{ translate('Value') }}</th>
                                    </tr>
                                </thead>
                                <tbody id="order-lines-body">
                                    <tr>
                                        <td colspan="18" class="text-center text-muted">{{ translate('No products added') }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div id="scheme-quantity-notice" class="alert alert-success mt-3 mb-0 d-none"></div>
                        <div id="line-hidden-inputs"></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="order-sidebar-accordion" id="order-sidebar-accordion">
                <div class="card">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Additional Details') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-additional-details" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-additional-details" class="card-body">
                        <div class="form-group">
                            <label>{{ translate('Sales Executive Name') }}</label>
                            <select class="form-control aiz-selectpicker" name="sales_executive_id" data-live-search="true" title="{{ translate('Select Sales Executive') }}">
                                <option value="">{{ translate('Select Sales Executive') }}</option>
                                @foreach ($salesPeople as $staff)
                                    <option value="{{ $staff->user_id }}" @selected((string) old('sales_executive_id', auth()->id()) === (string) $staff->user_id)>
                                        {{ optional($staff->user)->name }}{{ $staff->designation ? ' - ' . $staff->designation : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-group">
                            <label>{{ translate('Sales Man Code') }}</label>
                            <input type="text" class="form-control" id="sales-man-code" value="{{ old('sales_man_code') }}" readonly>
                            <small class="text-muted">{{ translate('Fetched automatically from Account Master.') }}</small>
                        </div>

                        <div id="staff-handling-fields">
                            @foreach ([
                                ['name' => 'packed_by', 'label' => 'Packed By', 'staff' => $packedStaff],
                                ['name' => 'checked_by', 'label' => 'Checked By', 'staff' => $checkedStaff],
                                ['name' => 'billing_by', 'label' => 'Billing By', 'staff' => $billingStaff, 'default' => $defaultBillingBy ?? optional($billingStaff->first())->user_id],
                            ] as $staffField)
                                <div class="form-group">
                                    <label>{{ translate($staffField['label']) }}</label>
                                    <select class="form-control aiz-selectpicker" name="{{ $staffField['name'] }}" data-live-search="true">
                                        <option value="">{{ translate('Select Staff') }}</option>
                                        @foreach ($staffField['staff'] as $staff)
                                            <option value="{{ $staff->user_id }}" @selected((string) old($staffField['name'], $staffField['default'] ?? optional($staffField['staff']->first())->user_id) === (string) $staff->user_id)>
                                                {{ optional($staff->user)->name }}{{ $staff->designation ? ' - ' . $staff->designation : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error($staffField['name']) <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-po-details">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('P.O. Details') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-po-details" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-po-details" class="card-body">
                        <div class="form-group">
                            <label>{{ translate('P.O. No.') }}</label>
                            <input type="text" class="form-control" name="po_number" value="{{ old('po_number') }}">
                            @error('po_number') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label>{{ translate('P.O. Date') }}</label>
                            <input type="date" class="form-control" name="po_date" value="{{ old('po_date') }}">
                            @error('po_date') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-weight-dimension">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Weight & Dimension') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-weight-dimension" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-weight-dimension" class="card-body">
                        <div class="shipping-section-title">{{ translate('AutoFill') }}</div>
                        <div class="form-group">
                            <label>{{ translate('Total Cases') }}</label>
                            <input type="number" min="0" step="1" class="form-control" name="cases" value="{{ old('cases') }}">
                            @error('cases') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Net Weight (KG)') }}</label>
                            <input type="number" min="0" step="0.000001" class="form-control" name="net_weight_kg" value="{{ old('net_weight_kg') }}">
                            @error('net_weight_kg') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Gross Weight (KG)') }}</label>
                            <input type="number" min="0" step="0.000001" class="form-control" name="gross_weight_kg" value="{{ old('gross_weight_kg') }}">
                            @error('gross_weight_kg') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Total Volume / CBM') }}</label>
                            <input type="number" min="0" step="0.000001" class="form-control" name="total_volume_cbm" id="total-volume-cbm-input" value="{{ old('total_volume_cbm') }}">
                            <small class="text-muted">{{ translate('The invoice calculates net weight and CBM from piece weight and size when those are set.') }}</small>
                            @error('total_volume_cbm') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>

                        <div class="shipping-section-title border-top pt-3">{{ translate('Manual') }}</div>
                        <div class="form-group">
                            <label>{{ translate('Weight (Gram)') }}</label>
                            <input type="number" min="0" step="0.001" class="form-control" name="weight_grams" id="weight-grams" value="{{ old('weight_grams') }}">
                            <small class="apple-green-highlight mt-1" id="weight-kg-display">0 KG</small>
                            @error('weight_grams') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <label class="mb-0">{{ translate('Dimensions (CM)') }}</label>
                                <button type="button" class="btn btn-xs btn-soft-primary" id="add-more-case-dimension-btn">
                                    <i class="las la-plus"></i> {{ translate('Add More') }}
                                </button>
                            </div>
                            <div class="dimension-inputs">
                                <input type="number" min="0" step="0.01" class="form-control js-case-dim-input" id="length-cm" name="length_cm" value="{{ old('length_cm') }}" placeholder="{{ translate('Length') }}">
                                <span class="dimension-separator">×</span>
                                <input type="number" min="0" step="0.01" class="form-control js-case-dim-input" id="width-cm" name="width_cm" value="{{ old('width_cm') }}" placeholder="{{ translate('Width') }}">
                                <span class="dimension-separator">×</span>
                                <input type="number" min="0" step="0.01" class="form-control js-case-dim-input" id="height-cm" name="height_cm" value="{{ old('height_cm') }}" placeholder="{{ translate('Height') }}">
                                <span class="dimension-separator">CM</span>
                            </div>
                            <small class="text-muted d-block mt-1" id="manual-cbm-display">0 CBM</small>
                            <div id="extra-case-dimensions-list" class="mt-2">
                                @foreach ((array) old('extra_cases', []) as $caseIdx => $extraCase)
                                    <div class="extra-case-row mt-2">
                                        <div class="dimension-inputs">
                                            <input type="number" min="0" step="0.01" class="form-control js-case-dim-input extra-case-length" name="extra_cases[{{ $caseIdx }}][length_cm]" value="{{ $extraCase['length_cm'] ?? '' }}" placeholder="{{ translate('Length') }}">
                                            <span class="dimension-separator">×</span>
                                            <input type="number" min="0" step="0.01" class="form-control js-case-dim-input extra-case-width" name="extra_cases[{{ $caseIdx }}][width_cm]" value="{{ $extraCase['width_cm'] ?? '' }}" placeholder="{{ translate('Width') }}">
                                            <span class="dimension-separator">×</span>
                                            <input type="number" min="0" step="0.01" class="form-control js-case-dim-input extra-case-height" name="extra_cases[{{ $caseIdx }}][height_cm]" value="{{ $extraCase['height_cm'] ?? '' }}" placeholder="{{ translate('Height') }}">
                                            <button type="button" class="btn btn-xs btn-soft-danger remove-extra-case-btn" aria-label="{{ translate('Remove') }}">&times;</button>
                                        </div>
                                        <small class="text-muted d-block mt-1 extra-case-cbm-label">0.000000 CBM</small>
                                    </div>
                                @endforeach
                            </div>
                            @error('length_cm') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('width_cm') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('height_cm') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label>{{ translate('Total CBM (All Dimensions)') }}</label>
                            <input type="text" class="form-control" id="all-dimensions-total-cbm" value="0.000000 CBM" readonly>
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-dispatched-details">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Dispatched Details') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-dispatched-details" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-dispatched-details" class="card-body">
                        <div class="form-group js-after-dispatch-field">
                            <label>{{ translate('LR / GR / Doc / Vehicle / AWB No.') }}</label>
                            <input type="text" class="form-control" name="lr_number" value="{{ old('lr_number') }}">
                        </div>
                        <div class="form-group js-after-dispatch-field">
                            <label>{{ translate('LR Date') }}</label>
                            <input type="date" class="form-control" name="lr_date" value="{{ old('lr_date') }}">
                        </div>
                        <div class="form-group js-after-dispatch-field">
                            <label>{{ translate('Carrier Pvt. Mark') }}</label>
                            <input type="text" class="form-control" name="pm_accountant_name" value="{{ old('pm_accountant_name') }}">
                            @error('pm_accountant_name') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group" id="consignee-copy-group">
                            <label>{{ translate('Consignee Copy') }}</label>
                            <select class="form-control" name="consignee_copy_status" id="consignee-copy-status">
                                <option value="not_attached" @selected(old('consignee_copy_status', 'not_attached') === 'not_attached')>{{ translate('Not Attached') }}</option>
                                <option value="attached" @selected(old('consignee_copy_status') === 'attached')>{{ translate('Attached') }}</option>
                            </select>
                            @error('consignee_copy_status') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group d-none" id="consignee-copy-files-wrap">
                            <label>{{ translate('LR / Consignee Copy Files') }}</label>
                            <input type="file" class="form-control multi-file-input" name="cc_attachments[]" id="cc-attachments" multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv" data-list="#cc-attachment-names">
                            <div class="selected-file-list mt-1" id="cc-attachment-names"></div>
                            @error('cc_attachments') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group js-after-dispatch-field">
                            <label>{{ translate('Attached File Name') }}</label>
                            <input type="text" class="form-control" name="attached_file_name" value="{{ old('attached_file_name') }}">
                            @error('attached_file_name') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group mb-0 js-after-dispatch-field">
                            <label>{{ translate('Attachment Option') }}</label>
                            <input type="file" class="form-control multi-file-input" name="order_attachments[]" id="order-attachments" multiple
                                accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv" data-list="#order-attachment-names">
                            <small class="text-muted">{{ translate('Select multiple files; maximum 10 MB per file.') }}</small>
                            <div class="selected-file-list mt-1" id="order-attachment-names"></div>
                            @error('order_attachments') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-ewb-details">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('EWB Details') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-ewb-details" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-ewb-details" class="card-body">
                        <div class="form-group">
                            <label>{{ translate('EWB No.') }}</label>
                            <input type="text" class="form-control" name="eway_bill_number" value="{{ old('eway_bill_number') }}">
                            @error('eway_bill_number') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label>{{ translate('EWB Date') }}</label>
                            <input type="date" class="form-control" name="eway_bill_date" value="{{ old('eway_bill_date') }}">
                            @error('eway_bill_date') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-other-charges">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Other Charges') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-other-charges" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-other-charges" class="card-body">
                        <div class="form-group">
                            <label>{{ translate('Shipping Cost') }}</label>
                            <select class="form-control" name="shipping_cost_type" id="shipping-cost-type">
                                <option value="by_seller" @selected(old('shipping_cost_type', old('free_shipping') ? 'free_shipping' : 'by_seller') === 'by_seller')>{{ translate('By Seller') }}</option>
                                <option value="free_shipping" @selected(old('shipping_cost_type', old('free_shipping') ? 'free_shipping' : 'by_seller') === 'free_shipping')>{{ translate('Free Shipping') }}</option>
                            </select>
                            @error('shipping_cost_type') <div class="text-danger small">{{ $message }}</div> @enderror
                            <input type="hidden" name="free_shipping" id="free-shipping" value="{{ old('shipping_cost_type', old('free_shipping') ? 'free_shipping' : 'by_seller') === 'free_shipping' ? 1 : 0 }}">
                        </div>
                        <div id="sell-amount-wrap" class="mb-3">
                            <label>{{ translate('Sell Amount') }}</label>
                            <div id="seller-shipping-costs" class="small text-muted">{{ translate('Add products to enter seller shipping cost.') }}</div>
                            <div class="border-top pt-3 mt-3">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <label class="mb-0">{{ translate('Shipping Items') }}</label>
                                    <button type="button" class="btn btn-sm btn-soft-primary" id="add-shipping-item-btn">
                                        <i class="las la-plus"></i> {{ translate('Add Shipping Item') }}
                                    </button>
                                </div>
                                <div id="shipping-items" class="small text-muted">{{ translate('No shipping items added.') }}</div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Freight') }}</label>
                            <select class="form-control" name="freight_type">
                                <option value="">{{ translate('Select Freight') }}</option>
                                <option value="pre_paid" @selected(old('freight_type') === 'pre_paid')>{{ translate('Pre-Paid') }}</option>
                                <option value="to_pay" @selected(old('freight_type') === 'to_pay')>{{ translate('To Pay') }}</option>
                                <option value="fod" @selected(old('freight_type') === 'fod')>{{ translate('FOD') }}</option>
                            </select>
                            @error('freight_type') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Pack & Forwarding') }}</label>
                            <input type="number" min="0" step="0.001" class="form-control" name="pack_forwarding_amount" value="{{ old('pack_forwarding_amount', 0) }}">
                            @error('pack_forwarding_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Insurance Charges') }}</label>
                            <input type="number" min="0" step="0.001" class="form-control" name="insurance_amount" value="{{ old('insurance_amount', 0) }}">
                            @error('insurance_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Other Charges') }}</label>
                            <input type="number" min="0" step="0.001" class="form-control" name="other_charges_amount" value="{{ old('other_charges_amount', 0) }}">
                            @error('other_charges_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group mb-0">
                            <label>{{ translate('CR/DB Adjustment') }}</label>
                            <input type="number" step="0.001" class="form-control" name="cr_db_adjustment" value="{{ old('cr_db_adjustment', 0) }}">
                            @error('cr_db_adjustment') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-discounts">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Discounts') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-discounts" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-discounts" class="card-body">
                        {{-- Productwise and Batchwise come from Discount Master: each shows only when this bill has it. --}}
                        <div class="form-group d-none" id="discount-field-productwise">
                            <label>{{ translate('Productwise Discount') }}</label>
                            <input type="text" class="form-control" id="sidebar-productwise-discount-display" value="0.000" readonly>
                            <small class="text-muted">{{ translate('Applied from Discount Master') }}</small>
                        </div>
                        <div class="form-group d-none" id="discount-field-batchwise">
                            <label>{{ translate('Batchwise Discount') }}</label>
                            <input type="text" class="form-control" id="sidebar-batchwise-discount-display" value="0.000" readonly>
                            <small class="text-muted">{{ translate('Applied from Discount Master') }}</small>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Amountwise Discount') }}</label>
                            <input type="number" min="0" step="0.001" class="form-control" name="amountwise_discount" value="{{ old('amountwise_discount', 0) }}">
                            @error('amountwise_discount') <div class="text-danger small">{{ $message }}</div> @enderror
                            <small class="text-muted">{{ translate('Leave 0 to use the Discount Master offer.') }}</small>
                            <div id="amountwise-auto-message" class="small text-success"></div>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Coupon Discount') }}</label>
                            <input type="text" class="form-control" name="coupon_code" id="order-coupon-code" maxlength="80" autocomplete="off" value="{{ old('coupon_code') }}" placeholder="{{ translate('Coupon Code') }}">
                            @error('coupon_code') <div class="text-danger small">{{ $message }}</div> @enderror
                            <div id="order-coupon-message" class="small mt-1"></div>
                        </div>
                        <div class="form-group mb-0">
                            <label>{{ translate('Additional Discount') }}</label>
                            <div class="row gutters-5">
                                <div class="col-5">
                                    <label class="small mb-1">{{ translate('Discount') }}</label>
                                    <input type="number" min="0" step="0.001" class="form-control" name="additional_discount" id="additional-discount" value="{{ old('additional_discount', 0) }}">
                                </div>
                                <div class="col-7">
                                    <label class="small mb-1">{{ translate('Discount Type') }}</label>
                                    <select class="form-control" name="additional_discount_type" id="additional-discount-type">
                                        <option value="percent" @selected(old('additional_discount_type', 'percent') === 'percent')>{{ translate('Percentage (%)') }}</option>
                                        <option value="amount" @selected(old('additional_discount_type') === 'amount')>{{ translate('Fixed Amount') }}</option>
                                    </select>
                                </div>
                            </div>
                            <button type="button" class="btn btn-primary btn-block mt-2" id="apply-additional-discount-btn">{{ translate('Apply Discount') }}</button>
                            <input type="hidden" name="additional_discount_enabled" id="additional-discount-enabled" value="0">
                            <div id="additional-discount-message" class="small mt-1"></div>
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-shipping-details">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Shipping Details') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-shipping-details" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-shipping-details" class="card-body">
                        <div class="form-group">
                            <label>{{ translate('Shipping Method') }}</label>
                            <select class="form-control" name="shipping_method" id="shipping-method">
                                <option value="courier" @selected(old('shipping_method', 'courier') === 'courier')>{{ translate('Courier') }}</option>
                                <option value="transport" @selected(old('shipping_method') === 'transport')>{{ translate('Transport') }}</option>
                                <option value="local" @selected(old('shipping_method') === 'local')>{{ translate('Local Delivery') }}</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Transport Mode') }}</label>
                            <select class="form-control" name="fod_mode" id="fod-mode">
                                <option value="surface" @selected(old('fod_mode', 'surface') === 'surface')>{{ translate('Surface') }}</option>
                                <option value="sea" @selected(old('fod_mode') === 'sea')>{{ translate('Sea') }}</option>
                                <option value="air" @selected(old('fod_mode') === 'air')>{{ translate('Air') }}</option>
                            </select>
                            @error('fod_mode') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        <div class="form-group mb-0" id="transport-surface-mode-fields">
                            <label id="transport-surface-mode-label">{{ translate('Surface Mode') }}</label>
                            <select class="form-control" name="transport_surface_mode" id="transport-surface-mode"
                                data-old="{{ old('transport_surface_mode', 'road') }}">
                                <option value="road" @selected(old('transport_surface_mode', 'road') === 'road')>{{ translate('Road') }}</option>
                                <option value="train" @selected(old('transport_surface_mode') === 'train')>{{ translate('Train') }}</option>
                            </select>
                            @error('transport_surface_mode') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-source-destination">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Source And Destination') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-source-destination" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-source-destination" class="card-body">
                        <div id="surface-route-fields">
                            <div class="form-group">
                                <label>{{ translate('Loading Country') }}</label>
                                <input type="text" class="form-control" id="surface-loading-country" value="" readonly>
                            </div>
                            <div class="form-group">
                                <label>{{ translate('Source (From)') }}</label>
                                <select class="form-control js-other-select" name="booked_from_id" id="booked-from-id" disabled
                                    data-selected="{{ old('booked_from_id') === 'other' || (filled(old('booked_from_name')) && !old('booked_from_id')) ? 'other' : (string) old('booked_from_id') }}">
                                    <option value="">{{ translate('Select transport first') }}</option>
                                </select>
                                <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('booked_from_id') === 'other' || filled(old('booked_from_name')) ? '' : 'd-none' }}" name="booked_from_name" placeholder="{{ translate('Enter source (from)') }}" value="{{ old('booked_from_name') }}">
                                @error('booked_from_id') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="form-group">
                                <label>{{ translate('Destination Country') }}</label>
                                <input type="text" class="form-control" id="surface-destination-country" value="" readonly>
                            </div>
                        </div>

                        <div id="international-logistics-fields" class="d-none">
                            <input type="hidden" class="international-logistics-input" name="loading_location_type"
                                id="loading-location-type" value="{{ old('loading_location_type', 'sea') }}">
                            <input type="hidden" class="international-logistics-input" name="discharge_location_type"
                                id="discharge-location-type" value="{{ old('discharge_location_type', 'sea') }}">

                            <div class="form-group">
                                <label id="loading-country-label">{{ translate('Port Of Loading Country') }}</label>
                                <select class="form-control international-logistics-input logistics-country-select"
                                    id="loading-logistics-country" data-prefix="loading">
                                    <option value="">{{ translate('Select Country') }}</option>
                                </select>
                            </div>
                            <div class="form-group" id="loading-sea-port-wrap">
                                <label>{{ translate('Port Of Loading') }}</label>
                                <select class="form-control international-logistics-input logistics-location-select"
                                    name="loading_sea_port_id" id="loading-sea-port-id" data-prefix="loading" data-kind="sea">
                                    <option value="">{{ translate('Select Sea Port') }}</option>
                                </select>
                            </div>
                            <div class="form-group d-none" id="loading-airport-wrap">
                                <label>{{ translate('Departure') }}</label>
                                <select class="form-control international-logistics-input logistics-location-select"
                                    name="loading_airport_id" id="loading-airport-id" data-prefix="loading" data-kind="air">
                                    <option value="">{{ translate('Select Airport') }}</option>
                                </select>
                            </div>

                            <div class="selected-location-hover d-none mb-3" id="loading-location-detail" tabindex="0">
                                <div class="selected-location-name">
                                    <i class="las la-info-circle mr-1"></i><span></span>
                                </div>
                                <div class="selected-location-card"></div>
                            </div>

                            <div class="form-group">
                                <label id="discharge-country-label">{{ translate('Destination Country') }}</label>
                                <select class="form-control international-logistics-input logistics-country-select"
                                    id="discharge-logistics-country" data-prefix="discharge">
                                    <option value="">{{ translate('Select Country') }}</option>
                                </select>
                            </div>
                            <div class="form-group" id="discharge-sea-port-wrap">
                                <label>{{ translate('Destination Port Of Discharge') }}</label>
                                <select class="form-control international-logistics-input logistics-location-select"
                                    name="discharge_sea_port_id" id="discharge-sea-port-id" data-prefix="discharge" data-kind="sea">
                                    <option value="">{{ translate('Select Sea Port') }}</option>
                                </select>
                            </div>
                            <div class="form-group d-none" id="discharge-airport-wrap">
                                <label>{{ translate('Arrival') }}</label>
                                <select class="form-control international-logistics-input logistics-location-select"
                                    name="discharge_airport_id" id="discharge-airport-id" data-prefix="discharge" data-kind="air">
                                    <option value="">{{ translate('Select Airport') }}</option>
                                </select>
                            </div>
                            <div class="selected-location-hover d-none mb-3" id="discharge-location-detail" tabindex="0">
                                <div class="selected-location-name">
                                    <i class="las la-info-circle mr-1"></i><span></span>
                                </div>
                                <div class="selected-location-card"></div>
                            </div>
                        </div>

                        <div class="form-group" id="booked-to-wrap">
                            <label>{{ translate('Booked To') }}</label>
                            <select class="form-control js-other-select" name="booked_to_id" id="booked-to-id" disabled
                                data-selected="{{ old('booked_to_id') === 'other' || (filled(old('booked_to_name')) && !old('booked_to_id')) ? 'other' : (string) old('booked_to_id') }}">
                                <option value="">{{ translate('Select transport first') }}</option>
                            </select>
                            <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('booked_to_id') === 'other' || filled(old('booked_to_name')) ? '' : 'd-none' }}" name="booked_to_name" placeholder="{{ translate('Enter booked to') }}" value="{{ old('booked_to_name') }}">
                            <div class="selected-location-hover d-none mb-2" id="booked-to-detail" tabindex="0">
                                <div class="selected-location-name">
                                    <i class="las la-info-circle mr-1"></i><span></span>
                                </div>
                                <div class="selected-location-card"></div>
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <label>{{ translate('Final Destination') }}</label>
                            <select class="form-control" name="final_destination_type" id="final-destination-type">
                                <option value="billing" @selected(old('final_destination_type', 'billing') === 'billing')>
                                    {{ translate('Same as Billing Address') }}
                                </option>
                                <option value="shipping" @selected(old('final_destination_type') === 'shipping')>
                                    {{ translate('Same as Shipping Address') }}
                                </option>
                                <option value="custom" @selected(old('final_destination_type') === 'custom')>
                                    {{ translate('Not in List') }}
                                </option>
                            </select>
                            <input type="hidden" name="final_destination" id="final-destination-value" value="{{ old('final_destination') }}">
                            <div class="small text-muted mt-2" id="final-destination-preview"></div>
                        </div>
                        <div class="border rounded p-3 mt-3 d-none" id="final-destination-custom-fields">
                            <div class="row gutters-10">
                                @include('backend.sales.partials.create_order_address_fields', ['prefix' => 'final_destination', 'countries' => $countries])
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-carrier-details">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Carrier Details') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-carrier-details" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-carrier-details" class="card-body">
                        <div id="courier-fields">
                            <div class="form-group">
                                <label>{{ translate('Courier Provider') }}</label>
                                <select class="form-control" name="shipping_method_id" id="courier-provider">
                                    <option value="">{{ translate('Select Courier Provider') }}</option>
                                    @foreach($shippingMethods as $method)
                                        <option value="{{ $method->id }}" data-provider="{{ $method->slug }}">{{ $method->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label>{{ translate('Courier Service') }}</label>
                                <select class="form-control" name="courier_service" id="courier-service" disabled>
                                    <option value="">{{ translate('Select provider to load services') }}</option>
                                </select>
                                <div id="courier-service-message" class="small text-muted mt-1"></div>
                            </div>
                        </div>

                        <div id="transport-fields" class="d-none">
                            <div class="form-group">
                                <label>{{ translate('Transport') }}</label>
                                <select class="form-control js-other-select" name="transport_id" id="transport-id">
                                    <option value="">{{ translate('Select Transport') }}</option>
                                    @foreach($transports as $transport)
                                        <option value="{{ $transport->id }}" data-mode="{{ $transport->mode }}"
                                            @selected((string) old('transport_id') === (string) $transport->id)>{{ $transport->name }}</option>
                                    @endforeach
                                    <option value="other" @selected(old('transport_id') === 'other' || (filled(old('transport_name')) && !old('transport_id')))>{{ translate('Not in List') }}</option>
                                </select>
                                <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('transport_id') === 'other' || (filled(old('transport_name')) && !old('transport_id')) ? '' : 'd-none' }}" name="transport_name" placeholder="{{ translate('Enter transport name') }}" value="{{ old('transport_name') }}">
                            </div>
                        </div>

                        <div id="local-fields" class="d-none">
                            <div class="form-group">
                                <label>{{ translate('Local Delivery Partner') }}</label>
                                <select class="form-control js-other-select" name="local_delivery_partner_id">
                                    <option value="">{{ translate('Select Partner') }}</option>
                                    @foreach($localDeliveryPartners as $partner)
                                        <option value="{{ $partner->id }}" @selected((string) old('local_delivery_partner_id') === (string) $partner->id)>{{ $partner->name }}</option>
                                    @endforeach
                                    <option value="other" @selected(old('local_delivery_partner_id') === 'other' || (filled(old('local_delivery_partner_name')) && !old('local_delivery_partner_id')))>{{ translate('Not in List') }}</option>
                                </select>
                                <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('local_delivery_partner_id') === 'other' || (filled(old('local_delivery_partner_name')) && !old('local_delivery_partner_id')) ? '' : 'd-none' }}" name="local_delivery_partner_name" placeholder="{{ translate('Enter partner name') }}" value="{{ old('local_delivery_partner_name') }}">
                            </div>
                        </div>

                        <div class="form-group">
                            <label id="carrier-tax-number-label">{{ translate('Carrier GST No.') }}</label>
                            <input type="text" class="form-control" name="carrier_tax_number" value="{{ old('carrier_tax_number') }}">
                        </div>

                        <div class="form-group mb-0">
                            <label id="terms-of-delivery-label">{{ translate('Terms Of Delivery') }}</label>
                            <select class="form-control aiz-selectpicker js-delivery-term-select" name="transport_delivery_type" id="terms-of-delivery" data-live-search="true" data-hide-disabled="true" data-term-kind="delivery" data-detail-target="terms-of-delivery-detail" title="{{ translate('Select Terms Of Delivery') }}">
                                @foreach(\App\Support\InvoiceType::DOMESTIC_DELIVERY_TERMS as $value => $label)
                                    <option value="{{ $value }}" data-invoice-type="domestic" @selected(old('transport_delivery_type') === $value)>{{ translate($label) }}</option>
                                @endforeach
                                @foreach(\App\Support\InvoiceType::INTERNATIONAL_DELIVERY_TERMS as $value => $label)
                                    <option value="{{ $value }}" data-invoice-type="international" @selected(old('transport_delivery_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="selected-location-hover term-detail d-none mb-2" id="terms-of-delivery-detail" tabindex="0">
                                <div class="selected-location-name">
                                    <i class="las la-info-circle mr-1"></i><span></span>
                                </div>
                                <div class="selected-location-card"></div>
                            </div>
                            @error('transport_delivery_type') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>

                <div class="card" id="section-card-payment">
                    <div class="order-section-header">
                        <span class="order-section-title">{{ translate('Payment') }}</span>
                        <label class="aiz-switch aiz-switch-success mb-0">
                            <input type="checkbox" class="js-section-toggle" data-target="#section-payment" checked>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <div id="section-payment" class="card-body">
                        <div class="form-group">
                            <label>{{ translate('Payment Terms') }}</label>
                            <select class="form-control aiz-selectpicker js-payment-term-select" name="payment_type" id="payment-terms" data-live-search="true" data-hide-disabled="true" data-term-kind="payment" data-detail-target="payment-terms-detail" title="{{ translate('Select Payment Terms') }}">
                                @foreach(\App\Support\InvoiceType::DOMESTIC_PAYMENT_TERMS as $value => $label)
                                    <option value="{{ $value }}" data-invoice-type="domestic" @selected(old('payment_type') === $value)>{{ translate($label) }}</option>
                                @endforeach
                                @foreach(\App\Support\InvoiceType::INTERNATIONAL_PAYMENT_TERMS as $value => $label)
                                    <option value="{{ $value }}" data-invoice-type="international" @selected(old('payment_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="selected-location-hover term-detail d-none mb-2" id="payment-terms-detail" tabindex="0">
                                <div class="selected-location-name">
                                    <i class="las la-info-circle mr-1"></i><span></span>
                                </div>
                                <div class="selected-location-card"></div>
                            </div>
                            @error('payment_type') <div class="text-danger small">{{ $message }}</div> @enderror
                            <div id="credit-sale-note" class="alert d-none mb-0 mt-2"></div>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Payment Status') }}</label>
                            <select class="form-control" name="payment_status">
                                <option value="unpaid">{{ translate('Unpaid') }}</option>
                                <option value="paid">{{ translate('Paid') }}</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('Additional Info') }}</label>
                            <textarea class="form-control auto-capitalize-first" name="additional_info" rows="3">{{ old('additional_info') }}</textarea>
                        </div>
                        <input type="hidden" name="send_order_notification" value="0">
                        <label class="aiz-checkbox">
                            <input type="checkbox" name="send_order_notification" value="1" checked>
                            <span>{{ translate('Send order notification') }}</span>
                            <span class="aiz-square-check"></span>
                        </label>
                    </div>
                </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0 h6">{{ translate('Summary') }}</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm mb-3">
                            <tbody>
                                <tr>
                                    <td>{{ translate('Product Subtotal') }}</td>
                                    <td class="text-right order-summary-value" id="summary-subtotal">0.000</td>
                                </tr>
                                {{-- One line per discount; a line shows only when this bill has that discount. --}}
                                <tr class="text-danger d-none js-discount-summary-row">
                                    <td>{{ translate('Less: Productwise Discount') }}</td>
                                    <td class="text-right order-summary-value" id="summary-productwise">0.000</td>
                                </tr>
                                <tr class="text-danger d-none js-discount-summary-row">
                                    <td>{{ translate('Less: Batchwise Discount') }}</td>
                                    <td class="text-right order-summary-value" id="summary-batchwise">0.000</td>
                                </tr>
                                <tr class="text-danger d-none js-discount-summary-row">
                                    <td>{{ translate('Less: Amountwise Discount') }}</td>
                                    <td class="text-right order-summary-value" id="summary-amountwise">0.000</td>
                                </tr>
                                <tr class="text-danger d-none js-discount-summary-row">
                                    <td>{{ translate('Less: Coupon Discount') }}</td>
                                    <td class="text-right order-summary-value" id="summary-coupon">0.000</td>
                                </tr>
                                <tr class="text-danger d-none js-discount-summary-row">
                                    <td>{{ translate('Less: Additional Discount') }}</td>
                                    <td class="text-right order-summary-value" id="summary-additional">0.000</td>
                                </tr>
                                <tr>
                                    <td>{{ translate('Add : Packing & Forwarding') }}</td>
                                    <td class="text-right">0.000</td>
                                </tr>
                                <tr>
                                    <td>{{ translate('Add : Shipping / Frieght') }}</td>
                                    <td class="text-right order-summary-value" id="summary-shipping">0.000</td>
                                </tr>
                                <tr>
                                    <td>{{ translate('Add : Insurance Charges') }}</td>
                                    <td class="text-right">0.000</td>
                                </tr>
                                <tr class="fw-600 border-top">
                                    <td>{{ translate('Taxable Value') }}</td>
                                    <td class="text-right order-summary-value" id="summary-taxable-value">0.000</td>
                                </tr>
                                <tr class="fw-600">
                                    <td>
                                        <span class="summary-tax-hover" tabindex="0" aria-describedby="summary-tax-tooltip">
                                            <span class="summary-tax-hover-label">{{ translate('Total Tax Value') }}</span>
                                            <i class="las la-info-circle" aria-hidden="true"></i>
                                            <span class="summary-tax-tooltip" id="summary-tax-tooltip" role="tooltip">
                                                <span class="summary-tax-tooltip-row">
                                                    <span>{{ translate('Product GST') }}</span>
                                                    <span class="summary-tax-tooltip-value" id="summary-product-tax">0.000</span>
                                                </span>
                                                <span class="summary-tax-tooltip-row">
                                                    <span>{{ translate('Shipping GST') }}</span>
                                                    <span class="summary-tax-tooltip-value" id="summary-shipping-tax">0.000</span>
                                                </span>
                                            </span>
                                        </span>
                                    </td>
                                    <td class="text-right order-summary-value" id="summary-tax">0.000</td>
                                </tr>
                                <tr class="fw-700 border-top text-danger">
                                    <td>{{ translate('Grand Total') }}</td>
                                    <td class="text-right order-summary-value" id="summary-grand-total">0.000</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="alert alert-soft-success py-2 d-none" id="wallet-reward-earned"></div>
                        <div class="alert alert-soft-info py-2 d-none" id="wallet-reward-next"></div>
                        <div id="summary-message" class="small text-danger mb-2"></div>
                        <button type="submit" class="btn btn-primary btn-block" id="submit-order-btn">{{ translate('Create Order') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
@endsection

@section('script')
    @php
        $seaPortCatalog = $seaPorts->map(function ($port) {
            return [
                'id' => (string) $port->id,
                'country_id' => (string) ($port->country_id ?: ''),
                'country' => $port->country,
                'name' => $port->name,
                'code' => $port->un_locode,
                'details' => $port->toArray(),
            ];
        })->values();
        $airportCatalog = $airports->map(function ($airport) {
            return [
                'id' => (string) $airport->id,
                'country_id' => (string) ($airport->country_id ?: ''),
                'country' => $airport->country,
                'name' => $airport->name,
                'code' => $airport->iata ?: $airport->icao,
                'details' => $airport->toArray(),
            ];
        })->values();
    @endphp
    <script>
        (function () {
            var customerSearchUrl = @json(route('orders.create.customers'));
            var orderNumberPreviewUrl = @json(route('orders.create.number_preview'));
            var documentSeriesCodes = @json($documentSeriesCodes ?? []);
            var seriesCodesByName = @json($seriesCodesByName ?? []);
            var customerAddressUrlTemplate = @json(route('orders.create.customer_addresses', ['customer' => '__ID__']));
            var productSearchUrl = @json(route('orders.create.products'));
            var productQuoteUrl = @json(route('orders.create.product_quote'));
            var courierRatesUrl = @json(route('orders.create.courier_rates'));
            var summaryUrl = @json(route('orders.create.summary'));
            var stateUrl = @json(route('get-state'));
            var cityUrl = @json(route('get-city'));
            var locationUrl = @json(route('get-location'));
            var csrf = @json(csrf_token());
            var airCargoTypes = @json(\App\Support\ShippingPath::AIR_CARGO_TYPES);
            var lines = [];
            var currentProduct = null;
            var currentQuote = null;
            var quoteRequestSequence = 0;
            var debounceTimer = null;
            var customerAddresses = [];
            var selectedCustomer = null;
            var currentInvoiceType = 'domestic';
            var locationCatalog = {
                sea: @json($seaPortCatalog),
                air: @json($airportCatalog)
            };
            var selectedLocationIds = {
                loading: {
                    sea: @json((string) old('loading_sea_port_id', '')),
                    air: @json((string) old('loading_airport_id', ''))
                },
                discharge: {
                    sea: @json((string) old('discharge_sea_port_id', '')),
                    air: @json((string) old('discharge_airport_id', ''))
                }
            };
            var salePriceEdited = false;
            @php
                $bookedToOptionPayload = $bookedToOptions->map(function ($option) {
                    return [
                        'id' => $option->id,
                        'transport_id' => $option->transport_id,
                        'name' => $option->name,
                        'branch_name' => $option->branch_name,
                        'branch_address' => $option->branch_address,
                        'branch_code' => $option->branch_code,
                        'branch_gst_number' => $option->branch_gst_number,
                        'branch_mobile_number' => $option->branch_mobile_number,
                        'branch_alternate_mobile_number' => $option->branch_alternate_mobile_number,
                        'contact_incharge' => $option->contact_incharge,
                        'branch_email' => $option->branch_email,
                    ];
                })->values();
            @endphp
            var bookedToOptions = @json($bookedToOptionPayload);
            var courierServices = [];
            var shippingItems = [];
            var nextShippingItemId = 1;
            var orderNumberPreviewTimer = null;
            var orderNumberPreviewRequest = null;
            var walletRewardEarnedTemplate = @json(translate('Customer will earn :amount wallet point reward on this order after payment.'));
            var walletRewardNextTemplate = @json(translate('Add :amount more to earn :reward wallet reward.'));

            $('#international-logistics-fields').insertAfter('#transport-surface-mode-fields');

            function money(value) {
                return (Number(value || 0)).toFixed(3);
            }

            function points(value) {
                var amount = Number(value || 0);
                return Number.isInteger(amount)
                    ? String(amount)
                    : amount.toFixed(2).replace(/\.?0+$/, '');
            }

            function renderWalletRewardPreview(preview) {
                preview = preview || {};
                var $earned = $('#wallet-reward-earned').addClass('d-none').text('');
                var $next = $('#wallet-reward-next').addClass('d-none').text('');

                if (!preview.enabled) {
                    return;
                }

                if (Number(preview.matched_reward || 0) > 0) {
                    $earned
                        .removeClass('d-none')
                        .text(walletRewardEarnedTemplate.replace(':amount', points(preview.matched_reward)));
                }

                if (Number(preview.next_min || 0) > 0
                    && Number(preview.delta_to_next || 0) > 0
                    && (!Number(preview.matched_reward || 0)
                        || Number(preview.next_min) > Number(preview.matched_min || 0))) {
                    $next
                        .removeClass('d-none')
                        .text(walletRewardNextTemplate
                            .replace(':amount', money(preview.delta_to_next))
                            .replace(':reward', points(preview.next_reward)));
                }
            }

            function schemeQuantityBadge(value) {
                var quantity = Number(value || 0);
                return quantity > 0
                    ? '<span class="badge badge-inline badge-success">+' + quantity + ' {{ translate('Free') }}</span>'
                    : '-';
            }

            function escapeHtml(value) {
                return String(value || '').replace(/[&<>"']/g, function (char) {
                    return ({
                        '&': '&amp;',
                        '<': '&lt;',
                        '>': '&gt;',
                        '"': '&quot;',
                        "'": '&#039;'
                    })[char];
                });
            }

            function debounce(fn) {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(fn, 250);
            }

            function notify(type, message) {
                if (window.AIZ && AIZ.plugins && AIZ.plugins.notify) {
                    AIZ.plugins.notify(type, message);
                } else if (message) {
                    alert(message);
                }
            }

            function requestJson(options) {
                return $.ajax($.extend({
                    headers: {'X-CSRF-TOKEN': csrf},
                    dataType: 'json'
                }, options));
            }

            function capitalizeFirst(value) {
                return String(value || '').replace(/^(\s*)([a-z])/i, function (_, spaces, letter) {
                    return spaces + letter.toUpperCase();
                });
            }

            function updateWeightDisplay() {
                var grams = Number($('#weight-grams').val());
                var kilograms = Number.isFinite(grams) && grams >= 0 ? grams / 1000 : 0;
                $('#weight-kg-display').text((Math.round(kilograms * 1000000) / 1000000) + ' KG');
            }

            function updateManualCbm() {
                var cbm = ((Number($('#length-cm').val()) || 0) * (Number($('#width-cm').val()) || 0) * (Number($('#height-cm').val()) || 0)) / 1000000;
                $('#manual-cbm-display').text(cbm.toFixed(6) + ' CBM');
                var totalCbm = cbm;
                $('#extra-case-dimensions-list .extra-case-row').each(function () {
                    var $row = $(this);
                    var rowCbm = ((Number($row.find('.extra-case-length').val()) || 0)
                        * (Number($row.find('.extra-case-width').val()) || 0)
                        * (Number($row.find('.extra-case-height').val()) || 0)) / 1000000;
                    $row.find('.extra-case-cbm-label').text(rowCbm.toFixed(6) + ' CBM');
                    totalCbm += rowCbm;
                });
                $('#all-dimensions-total-cbm').val(totalCbm.toFixed(6) + ' CBM');
            }

            function currentCanonicalDocumentType() {
                var $opt = $('#document-type option:selected');
                var canonical = String($opt.data('canonical') || '').trim();
                if (canonical) return canonical;
                var val = String($opt.val() || '').trim().toLowerCase();
                var map = {
                    'performa': 'performa_invoice',
                    'performa invoice': 'performa_invoice',
                    'performa_invoice': 'performa_invoice',
                    'proforma': 'performa_invoice',
                    'proforma invoice': 'performa_invoice',
                    'order': 'order_entry',
                    'order entry': 'order_entry',
                    'order_entry': 'order_entry',
                    'sales': 'sales_invoice',
                    'sales invoice': 'sales_invoice',
                    'sales_invoice': 'sales_invoice',
                    'bill of supply': 'bill_of_supply',
                    'bill_of_supply': 'bill_of_supply',
                    'sales return': 'sales_return',
                    'sales_return': 'sales_return',
                    'e-invoice': 'e_invoice',
                    'e_invoice': 'e_invoice',
                    'quotation': 'quotation',
                    'commercial invoice': 'commercial_invoice',
                    'commercial_invoice': 'commercial_invoice',
                    'international invoice': 'international_invoice',
                    'international_invoice': 'international_invoice'
                };
                return map[val] || val;
            }

            // Per invoice type: stock (none / plus / minus), number box title and the two field groups.
            var documentTypeRules = @json(\App\Support\DocumentType::screenRules());

            function currentDocumentRequiresStockCheck() {
                // Stock is checked only when this invoice type takes stock out.
                return (documentTypeRules.stock[currentCanonicalDocumentType()] || 'minus') === 'minus';
            }

            function syncSectionSwitch($checkbox) {
                var targetSelector = $checkbox.data('target');
                var $target = $(targetSelector);
                if (!$target.length) return;
                var isOn = $checkbox.is(':checked') && !$target.closest('.card').hasClass('d-none');
                $target.toggleClass('d-none', !$checkbox.is(':checked'));
                $target.find(':input').prop('disabled', !isOn);
                // A field hidden for this invoice type is never sent.
                $target.find('.js-after-dispatch-field.d-none :input').prop('disabled', true);
                if ($.fn.selectpicker) {
                    $target.find('.aiz-selectpicker').selectpicker('refresh');
                }
            }

            function syncDocumentTypeRules() {
                var docType = currentCanonicalDocumentType();
                // Performa and Order, and on the purchase side Inquiry, Counter Offer, Quotation and Purchase Order.
                var isPerformaOrOrder = documentTypeRules.beforeGoods.indexOf(docType) !== -1;
                // Sales, Bill Of Supply and Sales Return, and on the purchase side Purchase Invoice and Purchase Return.
                var isSalesBosReturn = documentTypeRules.goods.indexOf(docType) !== -1;
                var international = ($('#sales-market-input').val() || currentInvoiceType) === 'international';

                var numberHeadings = documentTypeRules.numberHeadings;
                var useShortDate = Boolean(numberHeadings[docType]);
                $('#order-no-heading-text').text(numberHeadings[docType] || '{{ translate('Order No.') }}');
                $('#order-date-heading-text').text(useShortDate ? '{{ translate('Date') }}' : '{{ translate('Order Date') }}');
                $('#order-time-heading-text').text(useShortDate ? '{{ translate('Time') }}' : '{{ translate('Order Time') }}');

                var hideReverse = international || isPerformaOrOrder;
                $('#domestic-invoice-fields').toggleClass('d-none', hideReverse)
                    .find(':input').prop('disabled', hideReverse);

                $('#staff-handling-fields').toggleClass('d-none', isPerformaOrOrder)
                    .find(':input').prop('disabled', isPerformaOrOrder || !$('#section-additional-details').is(':visible'));
                if ($.fn.selectpicker) {
                    $('#staff-handling-fields .aiz-selectpicker').selectpicker('refresh');
                }

                var $ewbCard = $('#section-card-ewb-details');
                $ewbCard.toggleClass('d-none', isPerformaOrOrder);
                syncSectionSwitch($ewbCard.find('.js-section-toggle'));

                // Performa and Order: the whole card is not required.
                // Sales, Bill Of Supply and Sales Return: LR No, LR Date, Carrier Pvt. Mark,
                // Attached File Name and Attachment Option come later on Edit, after dispatch.
                // Consignee Copy stays on this screen for those three.
                var hideDispatchedCard = isPerformaOrOrder;
                var $dispatchedCard = $('#section-card-dispatched-details');
                $dispatchedCard.toggleClass('d-none', hideDispatchedCard);
                $dispatchedCard.find('.js-after-dispatch-field').toggleClass('d-none', isSalesBosReturn);
                if (hideDispatchedCard) {
                    $('#consignee-copy-status').val('not_attached').trigger('change');
                }
                syncSectionSwitch($dispatchedCard.find('.js-section-toggle'));

                if (currentProduct) {
                    syncQuantityBounds(true);
                    quoteCurrentProduct();
                }
            }

            function applyMarketSelection(market, resetDocTypeDefault) {
                market = market === 'international' ? 'international' : 'domestic';
                $('#sales-market-input').val(market);
                $('.js-market-switch').each(function () {
                    $(this).toggleClass('active', $(this).data('market') === market);
                });

                var $docSelect = $('#document-type');
                $docSelect.find('option').each(function () {
                    var val = $(this).val();
                    if (!val) return;
                    var allowed = String($(this).data(market)) === '1';
                    $(this).prop('disabled', !allowed).toggle(allowed);
                });

                var defaultKey = String($docSelect.data('default-' + market) || (market === 'international' ? 'quotation' : 'performa_invoice'));
                var $selectedOpt = $docSelect.find('option:selected');
                if (resetDocTypeDefault || !$selectedOpt.length || !$selectedOpt.val() || $selectedOpt.prop('disabled')) {
                    if ($docSelect.find('option[value="' + defaultKey + '"]:not(:disabled)').length) {
                        $docSelect.val(defaultKey);
                    } else {
                        var $firstAllowed = $docSelect.find('option:not(:disabled)').filter(function () { return Boolean(this.value); }).first();
                        $docSelect.val($firstAllowed.val() || '');
                    }
                }

                applyCustomerInvoiceType({type_option: market});
                applyDocumentSeries();
                syncDocumentTypeRules();
            }

            function seriesCodeForInvoiceType() {
                var $selected = $('#document-type option:selected');
                var type = String($selected.val() || '');
                if (type === '__not_in_list__') {
                    var custom = String($('#document-type-custom').val() || '').trim().toLowerCase();
                    return seriesCodesByName[custom] || '';
                }
                return String($selected.data('code') || documentSeriesCodes[type] || '');
            }

            function applyDocumentSeries() {
                var series = seriesCodeForInvoiceType();
                $('#order-series').val(series);
                updateOrderCodePreview();
            }

            function updateOrderCodePreview() {
                var $code = $('#order-series');
                var letter = String($code.val() || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 5);
                var companyId = $('#order-company-id').val();
                var companyCode = $('#order-company-id option:selected').data('code') || '';
                var dateParts = String($('input[name="order_date"]').val() || '').split('-');
                $code.val(letter);
                $('#order-company-code').val(companyCode);
                $('#order-sequence-number').val('');
                $('#order-no-preview').val('');

                clearTimeout(orderNumberPreviewTimer);
                if (orderNumberPreviewRequest) {
                    orderNumberPreviewRequest.abort();
                    orderNumberPreviewRequest = null;
                }
                if (dateParts.length === 3) {
                    var dateYear = Number(dateParts[0]);
                    var dateMonth = Number(dateParts[1]);
                    var financialYearStart = dateMonth >= 4 ? dateYear : dateYear - 1;
                    $('#order-financial-year').val(String(financialYearStart).slice(-2) + '-' + String(financialYearStart + 1).slice(-2));
                }
                if (!letter || !companyId || dateParts.length !== 3) return;

                orderNumberPreviewTimer = setTimeout(function () {
                    orderNumberPreviewRequest = requestJson({
                        url: orderNumberPreviewUrl,
                        method: 'GET',
                        data: {
                            order_date: $('input[name="order_date"]').val(),
                            company_id: companyId,
                            document_type: $('#document-type').val() || '',
                            document_type_custom: $('#document-type-custom').val() || '',
                            order_code_letter: letter
                        }
                    }).done(function (response) {
                        $('#order-company-code').val(response.company_code || companyCode);
                        $('#order-series').val(response.series || letter);
                        $('#order-financial-year').val(response.financial_year || '');
                        $('#order-sequence-number').val(response.number || '');
                        $('#order-no-preview').val(response.code || '');
                    }).always(function () {
                        orderNumberPreviewRequest = null;
                    });
                }, 250);
            }

            function renderSelectedFiles(input) {
                var $input = $(input);
                var $list = $($input.data('list')).empty();
                var files = Array.prototype.slice.call(input.files || []);
                if (!files.length) {
                    $list.removeClass('has-files').empty();
                    return;
                }
                $list.addClass('has-files');
                files.forEach(function (file, index) {
                    $list.append('<div class="selected-file-chip"><span class="text-truncate">' + escapeHtml(file.name) + '</span>'
                        + '<button type="button" class="btn btn-xs btn-soft-danger remove-selected-file" data-input="' + input.id + '" data-index="' + index + '" aria-label="{{ translate('Remove file') }}">&times;</button></div>');
                });
            }

            function normalizeOptionsHtml(response) {
                if (typeof response !== 'string') return response;
                try { return JSON.parse(response); } catch (error) { return response; }
            }

            function canApplyPincodeValue($field) {
                var current = $.trim(String($field.val() || ''));
                var previousLookupValue = $.trim(String($field.data('pincode-value') || ''));
                return current === '' || current === previousLookupValue;
            }

            function applyPincodeValue($field, value) {
                if (value === null || value === undefined || value === '' || !canApplyPincodeValue($field)) {
                    return false;
                }
                var normalizedValue = capitalizeFirst(value);
                $field.val(normalizedValue).data('pincode-value', normalizedValue);
                return true;
            }

            function lookupPincode(input) {
                var $input = $(input);
                var prefix = $input.data('prefix');
                var postalCode = $.trim($input.val());
                var $status = $('#' + prefix + '-pincode-status');
                if (postalCode.length < 4) {
                    $status.text('');
                    return;
                }

                $status.removeClass('text-danger text-success').addClass('text-muted').html('<i class="las la-spinner la-spin"></i> {{ translate('Loading location...') }}');
                requestJson({
                    url: locationUrl,
                    method: 'POST',
                    data: {
                        _token: csrf,
                        postal_code: postalCode,
                        country_id: $('#' + prefix + '-country-id').val()
                    }
                }).done(function (location) {
                    applyPincodeValue($('#' + prefix + '-village'), location.village || location.city_name);
                    applyPincodeValue($('#' + prefix + '-district'), location.district);
                    if (location.country_id) {
                        applyPincodeValue($('#' + prefix + '-country-id'), String(location.country_id));
                    }

                    if (!location.country_id && !location.state_id && !location.city_id && !location.village && !location.city_name) {
                        $status.removeClass('text-muted text-success').addClass('text-danger').text('{{ translate('No location found for this pincode.') }}');
                        return;
                    }

                    var finish = function () {
                        $status.removeClass('text-muted text-danger').addClass('text-success').text('{{ translate('Location loaded.') }}');
                    };
                    if (!location.country_id || !location.state_id || !canApplyPincodeValue($('#' + prefix + '-state-id'))) {
                        finish();
                        return;
                    }

                    $.post(stateUrl, {_token: csrf, country_id: location.country_id}, function (stateOptions) {
                        var $state = $('#' + prefix + '-state-id');
                        $state.html(normalizeOptionsHtml(stateOptions));
                        applyPincodeValue($state, String(location.state_id));
                        if (!location.city_id) {
                            finish();
                            return;
                        }
                        $.post(cityUrl, {_token: csrf, state_id: location.state_id}, function (cityOptions) {
                            var $city = $('#' + prefix + '-city-id');
                            if (canApplyPincodeValue($city)) {
                                $city.html(normalizeOptionsHtml(cityOptions));
                                applyPincodeValue($city, String(location.city_id));
                            }
                            finish();
                        }).fail(function () {
                            $status.removeClass('text-muted text-success').addClass('text-danger').text('{{ translate('City list could not be loaded.') }}');
                        });
                    }).fail(function () {
                        $status.removeClass('text-muted text-success').addClass('text-danger').text('{{ translate('State list could not be loaded.') }}');
                    });
                }).fail(function (xhr) {
                    var message = xhr.responseJSON && (xhr.responseJSON.message || Object.values(xhr.responseJSON.errors || {})[0]);
                    $status.removeClass('text-muted text-success').addClass('text-danger').text(message || '{{ translate('Unable to fetch location. Please enter it manually.') }}');
                });
            }

            function displayCustomerName(customer) {
                return capitalizeFirst(customer.company_name || customer.name || '-');
            }

            function customerSubText(customer) {
                var international = customer.type_option === 'international';
                return [
                    customer.account_no ? '{{ translate('Account No') }}: ' + customer.account_no : '',
                    (international ? '{{ translate('IEC') }}' : '{{ translate('GST') }}') + ': ' + ((international ? customer.iec_no : customer.gst_no) || '-'),
                    (international ? '{{ translate('Passport') }}' : '{{ translate('Aadhaar') }}') + ': ' + ((international ? customer.passport_no : customer.aadhaar_no) || '-'),
                    (international ? '{{ translate('Income Tax ID') }}' : '{{ translate('PAN') }}') + ': ' + (customer.pan_no || '-'),
                    (international ? '{{ translate('Pharmacy Licence 1') }}' : '{{ translate('Drug Licence 1') }}') + ': ' + (customer.dl1 || '-'),
                    (international ? '{{ translate('Pharmacy Licence 2') }}' : '{{ translate('Drug Licence 2') }}') + ': ' + (customer.dl2 || '-'),
                    (international ? '{{ translate('Pharmacy Licence Expiry') }}' : '{{ translate('Drug Licence Expiry') }}') + ': ' + (customer.dl_expiry || '-')
                ].filter(Boolean).join(' | ');
            }

            function customerMetaHtml(customer) {
                var rows = [
                    ['{{ translate('Village / Post') }}', [customer.village, customer.post].filter(Boolean).join(' / ')],
                    ['{{ translate('City') }}', customer.city],
                    ['{{ translate('District') }}', customer.district],
                    ['{{ translate('State') }}', customer.state],
                    ['{{ translate('Pincode') }}', customer.pincode],
                    ['{{ translate('Country') }}', customer.country],
                    ['{{ translate('Mobile Number(s)') }}', (customer.mobile_numbers || []).join(', ')],
                    ['{{ translate('WhatsApp Number(s)') }}', (customer.whatsapp_numbers || []).join(', ')],
                    ['{{ translate('Email') }}', customer.email],
                    ['{{ translate('Person Name') }}', customer.person_name ? capitalizeFirst(customer.person_name) : ''],
                    ['{{ translate('Sales Man Code') }}', customer.sales_man_code],
                    ['{{ translate('Default Shipping') }}', customer.default_shipping_method]
                ];
                var highlights = [
                    ['{{ translate('Invoice Type') }}', customer.type_option || 'domestic'],
                    ['{{ translate('Approval Status') }}', customer.approval_status],
                    ['{{ translate('Current Status') }}', customer.current_status],
                    ['{{ translate('Customer Role') }}', customer.role],
                    ['{{ translate('Available Credit') }}', customer.credit_balance_amount],
                    ['{{ translate('Outstanding Credit') }}', customer.credit_outstanding_amount],
                    ['{{ translate('Credit Days') }}', customer.credit_days],
                    ['{{ translate('Credit Limit') }}', customer.credit_limit]
                ];
                var html = '<div class="fw-700">' + escapeHtml(displayCustomerName(customer)) + '</div>'
                    + '<div>' + escapeHtml(customerSubText(customer)) + '</div>'
                    + '<div class="d-flex flex-wrap mt-2" style="gap:8px">';

                highlights.forEach(function (highlight) {
                    var value = highlight[1] === null || highlight[1] === undefined || highlight[1] === '' ? '-' : highlight[1];
                    html += '<span class="apple-green-highlight">' + escapeHtml(highlight[0]) + ': ' + escapeHtml(value) + '</span>';
                });

                html += '</div><div class="row gutters-5 mt-2">';

                rows.forEach(function (row) {
                    html += '<div class="col-md-4 col-sm-6 mb-1"><small class="d-block text-muted">'
                        + escapeHtml(row[0])
                        + '</small><span class="fw-600">'
                        + escapeHtml(row[1] === null || row[1] === undefined || row[1] === '' ? '-' : row[1])
                        + '</span></div>';
                });

                return html + '</div>';
            }

            function syncCreditSale() {
                var $note = $('#credit-sale-note');
                var $button = $('#submit-order-btn');
                var usingCredit = $('select[name="payment_type"]').val() === 'credit';
                var blocked = !!(selectedCustomer && selectedCustomer.credit_purchase_blocked);
                var canUse = !!(selectedCustomer && selectedCustomer.credit_can_use);

                if (blocked) {
                    $note.removeClass('d-none alert-info').addClass('alert alert-warning')
                        .text('{{ translate('Credit is overdue. Clear the outstanding credit before placing another order.') }}');
                    $button.prop('disabled', true);
                    return;
                }

                $button.prop('disabled', false);
                if (usingCredit && selectedCustomer && !canUse) {
                    $note.removeClass('d-none alert-info').addClass('alert alert-warning')
                        .text('{{ translate('Credit is not available for this order.') }}');
                    return;
                }
                if (usingCredit && canUse) {
                    $note.removeClass('d-none alert-warning').addClass('alert alert-info')
                        .text('{{ translate('This sale reserves the customer credit. The due date starts on dispatch, and the order stays unpaid until the credit is marked paid.') }}');
                    $('select[name="payment_status"]').val('unpaid');
                    $('input[name="send_order_notification"][type="checkbox"]').prop('checked', false);
                    return;
                }

                $note.addClass('d-none').removeClass('alert-info alert-warning').empty();
            }

            function applyCustomerShippingDefaults(customer) {
                var method = customer.default_shipping_method || 'transport';
                $('#shipping-method').val(method).trigger('change');
                $('select[name="fod_mode"]').val(customer.default_transport_mode || 'surface').trigger('change');

                if (method !== 'transport') return;

                $('#transport-id').val(customer.default_transport_id || '').trigger('change');
                $('#booked-to-id').val(customer.default_booked_to_id || '');
                $('#transport-surface-mode').data('old', customer.default_transport_surface_mode || 'road');
                $('#transport-surface-mode').val(customer.default_transport_surface_mode || 'road');
                var deliveryType = customer.default_delivery_type === 'transport_godown'
                    ? 'transport_warehouse'
                    : (customer.default_delivery_type || 'door_delivery');
                if ((customer.type_option || 'domestic') === 'domestic') {
                    $('select[name="transport_delivery_type"]').val(deliveryType);
                }
            }

            function filterInvoiceOptions($select, invoiceType) {
                var $allowed = $select.find('option').each(function () {
                    var allowed = $(this).data('invoice-type') === invoiceType;
                    $(this).prop('disabled', !allowed).toggle(allowed);
                }).filter(function () {
                    return !this.disabled;
                });

                if (!$select.find('option:selected').length || $select.find('option:selected').prop('disabled')) {
                    $select.val($allowed.first().val());
                }
                if ($select.data('selectpicker') && $.fn.selectpicker) {
                    $select.selectpicker('refresh');
                }
                renderInternationalTermDetail($select);
            }

            var internationalTermDetails = @json(\App\Support\InvoiceType::internationalTermDetails());

            function renderInternationalTermDetail($select) {
                if (!$select || !$select.length || !$select.data('detail-target')) {
                    return;
                }
                var kind = $select.data('term-kind');
                var rows = ((internationalTermDetails[kind] || {})[$select.val()]) || [];
                var $detail = $('#' + $select.data('detail-target'));
                if (!rows.length) {
                    $detail.addClass('d-none').removeClass('is-open').find('.selected-location-card').empty();
                    return;
                }
                var html = '';
                rows.forEach(function (row) {
                    var value = Array.isArray(row.value)
                        ? row.value.map(escapeHtml).join('<br>')
                        : escapeHtml(row.value);
                    html += '<div class="selected-location-detail-row">'
                        + '<span class="selected-location-detail-label">' + escapeHtml(row.label) + '</span>'
                        + '<span>' + value + '</span></div>';
                });
                $detail.removeClass('d-none')
                    .find('.selected-location-name span').text($.trim($select.find('option:selected').text()));
                $detail.find('.selected-location-card').html(html);
            }

            function locationCountryKey(location) {
                return location.country_id
                    ? 'id:' + location.country_id
                    : 'name:' + String(location.country || '').toLowerCase();
            }

            function locationSelect(prefix, kind) {
                return $('#' + prefix + '-' + (kind === 'sea' ? 'sea-port' : 'airport') + '-id');
            }

            function usesPortLogistics() {
                var mode = $('select[name="fod_mode"]').val();
                return $('#shipping-method').val() !== 'local' && (mode === 'sea' || mode === 'air');
            }

            function findLocation(kind, id) {
                return (locationCatalog[kind] || []).find(function (location) {
                    return String(location.id) === String(id || '');
                }) || null;
            }

            function locationFieldLabel(key) {
                var labels = {
                    port_id: '{{ translate('Port ID') }}',
                    iso2: 'ISO2',
                    iso3: 'ISO3',
                    iata: 'IATA',
                    icao: 'ICAO',
                    un_locode: 'UN/LOCODE',
                    ro_ro_supported: 'Ro-Ro Supported',
                    latitude: '{{ translate('Latitude') }}',
                    longitude: '{{ translate('Longitude') }}'
                };
                if (labels[key]) return labels[key];
                return key.split('_').map(function (part) {
                    return part ? part.charAt(0).toUpperCase() + part.slice(1) : '';
                }).join(' ');
            }

            function renderLocationDetail(prefix, kind, id) {
                var location = findLocation(kind, id);
                var $detail = $('#' + prefix + '-location-detail');
                if (!location) {
                    $detail.addClass('d-none').find('.selected-location-card').empty();
                    return;
                }

                var ignored = ['id', 'country_id', 'status', 'created_at', 'updated_at'];
                var detailHtml = '';
                Object.keys(location.details || {}).forEach(function (key) {
                    var value = location.details[key];
                    if (ignored.indexOf(key) !== -1 || value === null || value === undefined || value === '') return;
                    detailHtml += '<div class="selected-location-detail-row">'
                        + '<span class="selected-location-detail-label">' + escapeHtml(locationFieldLabel(key)) + '</span>'
                        + '<span>' + escapeHtml(value) + '</span></div>';
                });

                $detail.removeClass('d-none')
                    .find('.selected-location-name span').text(location.name);
                $detail.find('.selected-location-card').html(detailHtml);
            }

            function renderLogisticsCountries(prefix, kind) {
                var $country = $('#' + prefix + '-logistics-country');
                var selectedLocation = findLocation(kind, selectedLocationIds[prefix][kind]);
                var previousCountry = String($country.val() || '');
                var countries = {};

                (locationCatalog[kind] || []).forEach(function (location) {
                    countries[locationCountryKey(location)] = location.country || '{{ translate('Unknown Country') }}';
                });

                $country.empty().append('<option value="">{{ translate('Select Country') }}</option>');
                Object.keys(countries).sort(function (a, b) {
                    return countries[a].localeCompare(countries[b]);
                }).forEach(function (key) {
                    $country.append($('<option></option>').val(key).text(countries[key]));
                });

                var selectedCountry = selectedLocation ? locationCountryKey(selectedLocation) : previousCountry;
                if (selectedCountry && Object.prototype.hasOwnProperty.call(countries, selectedCountry)) {
                    $country.val(selectedCountry);
                }
                renderLogisticsLocations(prefix, kind);
            }

            function renderLogisticsLocations(prefix, kind) {
                var countryKey = $('#' + prefix + '-logistics-country').val();
                var $select = locationSelect(prefix, kind);
                var selectedId = selectedLocationIds[prefix][kind];
                var placeholder = kind === 'sea'
                    ? '{{ translate('Select Sea Port') }}'
                    : '{{ translate('Select Airport') }}';

                $select.empty().append($('<option></option>').val('').text(
                    countryKey ? placeholder : '{{ translate('Select Country First') }}'
                ));

                (locationCatalog[kind] || []).filter(function (location) {
                    return countryKey && locationCountryKey(location) === countryKey;
                }).forEach(function (location) {
                    var label = location.name + (location.code ? ' (' + location.code + ')' : '');
                    $select.append($('<option></option>').val(location.id).text(label));
                });

                if ($select.find('option[value="' + selectedId + '"]').length) {
                    $select.val(selectedId);
                } else {
                    selectedLocationIds[prefix][kind] = '';
                }
                $select.prop('disabled', !usesPortLogistics() || !countryKey);
                renderLocationDetail(prefix, kind, $select.val());
            }

            function syncTransportLogistics() {
                var mode = $('select[name="fod_mode"]').val();
                var active = usesPortLogistics();
                var $fields = $('#international-logistics-fields');

                $('#surface-route-fields').toggleClass('d-none', active);
                $('#booked-to-wrap').toggleClass('d-none', active);
                $fields.toggleClass('d-none', !active).find(':input').prop('disabled', !active);
                if (!active) {
                    $('#loading-location-detail,#discharge-location-detail').addClass('d-none');
                    syncFinalDestination();
                    return;
                }

                $('#loading-location-type,#discharge-location-type').val(mode);
                $('#loading-sea-port-wrap,#discharge-sea-port-wrap').toggleClass('d-none', mode !== 'sea')
                    .find('select').prop('disabled', mode !== 'sea');
                $('#loading-airport-wrap,#discharge-airport-wrap').toggleClass('d-none', mode !== 'air')
                    .find('select').prop('disabled', mode !== 'air');

                $('#loading-country-label').text(mode === 'sea'
                    ? '{{ translate('Port Of Loading Country') }}'
                    : '{{ translate('Departure Country') }}');
                $('#discharge-country-label').text(mode === 'sea'
                    ? '{{ translate('Destination Country') }}'
                    : '{{ translate('Arrival Country') }}');

                renderLogisticsCountries('loading', mode);
                renderLogisticsCountries('discharge', mode);
                syncFinalDestination();
            }

            function applyCustomerInvoiceType(customer) {
                var invoiceType = customer && customer.type_option === 'international' ? 'international' : 'domestic';
                var international = invoiceType === 'international';
                currentInvoiceType = invoiceType;

                filterInvoiceOptions($('#payment-terms'), invoiceType);
                filterInvoiceOptions($('#terms-of-delivery'), invoiceType);
                $('#terms-of-delivery-label').text(international
                    ? '{{ translate('Incoterm / Terms Of Delivery') }}'
                    : '{{ translate('Terms Of Delivery') }}');
                $('#carrier-tax-number-label').text(international
                    ? '{{ translate('Carrier Tax No.') }}'
                    : '{{ translate('Carrier GST No.') }}');
                var docType = currentCanonicalDocumentType();
                var hideReverse = international || documentTypeRules.beforeGoods.indexOf(docType) !== -1;
                $('#domestic-invoice-fields').toggleClass('d-none', hideReverse)
                    .find(':input').prop('disabled', hideReverse);
                syncTransportLogistics();
                syncFinalDestination();
            }

            function sortedByDefaultThenLatest(addresses) {
                return addresses.slice().sort(function (a, b) {
                    if (Boolean(a.set_default) !== Boolean(b.set_default)) {
                        return Boolean(b.set_default) - Boolean(a.set_default);
                    }
                    return Number(b.id || 0) - Number(a.id || 0);
                });
            }

            function sortedByLatest(addresses) {
                return addresses.slice().sort(function (a, b) {
                    return Number(b.id || 0) - Number(a.id || 0);
                });
            }

            function addressText(address) {
                return '<div class="fw-600 text-capitalize">' + escapeHtml(address.type || '') + '</div>'
                    + (address.contact_person ? '<div>{{ translate('Contact Person') }}: ' + escapeHtml(address.contact_person) + '</div>' : '')
                    + '<div>' + escapeHtml(address.address || '') + '</div>'
                    + '<small>' + escapeHtml([address.village, address.city, address.district, address.state, address.country, address.postal_code].filter(Boolean).join(', '))
                    + '<br>' + escapeHtml(address.phone || '') + '</small>';
            }

            function addressPlainText(address) {
                address = address || {};
                return [
                    address.contact_person,
                    address.address,
                    address.village,
                    address.city,
                    address.district,
                    address.state,
                    address.country,
                    address.postal_code,
                    address.phone
                ].filter(function (value) {
                    return value !== null && value !== undefined && $.trim(String(value)) !== '';
                }).join(', ');
            }

            function addressFromFields(prefix) {
                function selectedText(selector) {
                    var $option = $(selector).find('option:selected');
                    return $option.val() ? $option.text().trim() : '';
                }

                return {
                    contact_person: $('[name="' + prefix + '_contact_person"]').val(),
                    phone: $('[name="' + prefix + '_phone"]').val(),
                    address: $('[name="' + prefix + '_address"]').val(),
                    postal_code: $('[name="' + prefix + '_postal_code"]').val(),
                    village: $('[name="' + prefix + '_village"]').val(),
                    country: selectedText('#' + prefix + '-country-id'),
                    state: selectedText('#' + prefix + '-state-id'),
                    city: selectedText('#' + prefix + '-city-id'),
                    district: $('[name="' + prefix + '_district"]').val()
                };
            }

            function selectedFinalDestinationAddress() {
                var type = $('#final-destination-type').val() || 'billing';
                if (type === 'custom') return addressFromFields('final_destination');
                if (type === 'billing') {
                    return findAddress($('input[name="billing_address_id"]:checked').val());
                }
                if ($('input[name="shipping_same_as_billing"]:checked').val() === '1') {
                    return findAddress($('input[name="billing_address_id"]:checked').val());
                }
                if ($('#new-shipping-toggle').is(':checked')) {
                    return addressFromFields('shipping');
                }
                return findAddress($('input[name="shipping_address_id"]:checked').val());
            }

            function syncFinalDestination() {
                var custom = $('#final-destination-type').val() === 'custom';
                var $customFields = $('#final-destination-custom-fields');
                var destination = addressPlainText(selectedFinalDestinationAddress());

                $customFields.toggleClass('d-none', !custom);
                $customFields.find(':input').prop('disabled', !custom);
                $customFields.find('[name="final_destination_address"],[name="final_destination_country_id"],'
                    + '[name="final_destination_state_id"],[name="final_destination_city_id"],'
                    + '[name="final_destination_postal_code"],[name="final_destination_phone"]')
                    .prop('required', custom);
                $('#final-destination-value').prop('disabled', false).val(destination);
                $('#final-destination-preview').text(destination || (custom
                    ? '{{ translate('Enter the final destination address below.') }}'
                    : '{{ translate('Select the related customer address above.') }}'));
            }

            function syncSurfaceOrigin() {
                var billing = findAddress($('input[name="billing_address_id"]:checked').val()) || {};
                var shippingSame = $('input[name="shipping_same_as_billing"]:checked').val() === '1';
                var shipping = shippingSame
                    ? billing
                    : (findAddress($('input[name="shipping_address_id"]:checked').val()) || billing);
                $('#surface-loading-country').val(billing.country || '');
                $('#surface-destination-country').val(shipping.country || billing.country || '');
            }

            function addressRadioHtml(address, name, label, checked) {
                return '<label class="d-block border rounded p-3 mb-2">'
                    + '<input type="radio" name="' + name + '" value="' + address.id + '" ' + (checked ? 'checked' : '') + '>'
                    + '<span class="ml-1">' + label + '</span>'
                    + addressText(address)
                    + '</label>';
            }

            function findAddress(addressId) {
                return customerAddresses.find(function (address) {
                    return Number(address.id) === Number(addressId);
                }) || null;
            }

            function syncShippingSamePreview() {
                var sameAsBilling = $('input[name="shipping_same_as_billing"]:checked').val() === '1';
                if (!sameAsBilling) {
                    $('#shipping-same-preview').text('{{ translate('Select a saved shipping address or add a new one below.') }}');
                    return;
                }

                var billingAddress = findAddress($('input[name="billing_address_id"]:checked').val());
                $('#shipping-same-preview').html(billingAddress
                    ? addressText(billingAddress)
                    : '<span class="text-muted">{{ translate('Select a billing address to use it for shipping.') }}</span>');
            }

            function syncShippingMode() {
                var sameAsBilling = $('input[name="shipping_same_as_billing"]:checked').val() === '1';
                $('#shipping-address-options').toggleClass('d-none', sameAsBilling);
                syncShippingSamePreview();
            }

            function renderCustomerResults(customers) {
                var $box = $('#customer-results').empty();
                if (!customers.length) {
                    $box.append('<div class="list-group-item text-muted">{{ translate('No customers found') }}</div>');
                    return;
                }
                customers.forEach(function (customer) {
                    $('<button type="button" class="list-group-item list-group-item-action"></button>')
                        .html('<strong>' + escapeHtml(displayCustomerName(customer)) + '</strong><br><small>' + escapeHtml(customerSubText(customer)) + '</small>')
                        .on('click', function () {
                            selectedCustomer = customer;
                            $('#selected-customer-id').val(customer.id);
                            $('#sales-man-code').val(customer.sales_man_code || '');
                            $('#selected-customer-card').removeClass('d-none').html(customerMetaHtml(customer));
                            $box.empty();
                            applyCustomerInvoiceType(customer);
                            applyCustomerShippingDefaults(customer);
                            loadAddresses(customer.id);
                            syncCreditSale();
                            refreshSummary();
                        })
                        .appendTo($box);
                });
            }

            function loadAddresses(customerId) {
                customerAddresses = [];
                $('#new-shipping-toggle').prop('checked', false).trigger('change');
                $('input[name="shipping_same_as_billing"][value="1"]').prop('checked', true);
                $('#billing-address-list').html('<div class="text-muted">{{ translate('Loading addresses...') }}</div>');
                $('#shipping-address-list').empty();
                $('#new-shipping-wrap').addClass('d-none');
                syncShippingMode();
                requestJson({
                    url: customerAddressUrlTemplate.replace('__ID__', customerId),
                    method: 'GET'
                }).done(function (addresses) {
                    customerAddresses = addresses || [];
                    var $billingList = $('#billing-address-list').empty();
                    var $shippingList = $('#shipping-address-list').empty();
                    var billingAddresses = sortedByDefaultThenLatest(customerAddresses.filter(function (address) {
                        return address.type === 'billing';
                    }));
                    var shippingAddresses = sortedByLatest(customerAddresses.filter(function (address) {
                        return address.type === 'shipping' || !address.type;
                    }));

                    if (!billingAddresses.length) {
                        billingAddresses = sortedByDefaultThenLatest(shippingAddresses);
                    }

                    if (!billingAddresses.length) {
                        $billingList.html('<div class="text-muted">{{ translate('No saved billing address.') }}</div>');
                    } else {
                        billingAddresses.forEach(function (address, index) {
                            $billingList.append(addressRadioHtml(address, 'billing_address_id', '{{ translate('Bill to this address') }}', index === 0));
                        });
                    }

                    if (!shippingAddresses.length) {
                        $shippingList.html('<div class="text-muted">{{ translate('No saved shipping address. Add a new shipping address.') }}</div>');
                        $('#new-shipping-wrap').removeClass('d-none');
                        $('#new-shipping-toggle').prop('checked', true).trigger('change');
                    } else {
                        shippingAddresses.forEach(function (address, index) {
                            $shippingList.append(addressRadioHtml(address, 'shipping_address_id', '{{ translate('Ship to this address') }}', index === 0));
                        });
                        $('#new-shipping-toggle').prop('checked', false).trigger('change');
                        $('#new-shipping-wrap').removeClass('d-none');
                    }

                    syncShippingMode();
                    syncFinalDestination();
                    syncSurfaceOrigin();
                });
            }

            function renderProductResults(products) {
                var $box = $('#product-results').empty().removeClass('has-results');
                if (!products.length) {
                    $box.html('<div class="backend-product-result-row text-muted">{{ translate('No products found') }}</div>').addClass('has-results');
                    return;
                }
                var html = '';
                products.forEach(function (product, index) {
                    var firstStock = (product.stocks || [])[0] || {};
                    var image = product.thumbnail
                        ? '<img src="' + escapeHtml(product.thumbnail) + '" class="backend-product-result-image rounded border" alt="">'
                        : '<span class="backend-product-result-image rounded border bg-light d-inline-block"></span>';
                    html += '<div class="backend-product-result-row">'
                        + '<div class="backend-product-result-info">'
                        + image
                        + '<div class="backend-product-result-text"><strong>' + escapeHtml(product.name) + '</strong>'
                        + '<small>{{ translate('SKU') }}: ' + escapeHtml(firstStock.sku || product.sku || '-') + ' | {{ translate('User') }}: ' + escapeHtml(product.owner_name || '-') + '</small>'
                        + '<small>{{ translate('Stock') }}: ' + escapeHtml(firstStock.current_stock ?? 0) + ' | {{ translate('MOQ') }}: ' + escapeHtml(firstStock.min_qty ?? 1) + ' | {{ translate('Scheme') }}: ' + escapeHtml(firstStock.scheme ?? 0) + '</small></div>'
                        + '</div>'
                        + '<button type="button" class="btn btn-soft-primary btn-sm backend-product-result-action product-select" data-index="' + index + '">{{ translate('Select') }}</button>'
                        + '</div>';
                });
                $box.html(html).data('products', products).addClass('has-results');
            }

            function selectProduct(product) {
                currentProduct = product;
                currentQuote = null;
                salePriceEdited = false;
                $('#product-search').val(product.name);
                $('#picker-product-name').text(product.name);
                $('#picker-product-seller').text(product.owner_name || '');
                $('#picker-sale-price').val('');
                if (product.thumbnail) {
                    $('#picker-product-image').attr('src', product.thumbnail).removeClass('d-none');
                } else {
                    $('#picker-product-image').attr('src', '').addClass('d-none');
                }
                var $stock = $('#picker-stock').empty();
                (product.stocks || []).forEach(function (stock) {
                    $stock.append('<option value="' + stock.id + '" data-index="' + $stock.children().length + '">' + escapeHtml(stock.variant) + '</option>');
                });
                $('#product-picker').removeClass('d-none');
                $('#product-results').empty().removeData('products').removeClass('has-results');
                syncBatchOptions();
                syncProductInformation();
                quoteCurrentProduct();
            }

            function selectedStock() {
                if (!currentProduct) return null;
                var selectedId = Number($('#picker-stock').val());
                return (currentProduct.stocks || []).find(function (stock) { return Number(stock.id) === selectedId; }) || null;
            }

            function batchOptionLabel(batch) {
                var label = batch.batch || '-';
                if (batch.product_exp_date) {
                    label += ' | {{ translate('Expiry') }} ' + batch.product_exp_date;
                }
                return label;
            }

            function selectedBatch() {
                var stock = selectedStock();
                var selectedId = Number($('#picker-batch').val());
                if (!stock || !selectedId) return null;
                return (stock.batches || []).find(function (batch) { return Number(batch.id) === selectedId; }) || null;
            }

            function infoValue(value) {
                return value === null || value === undefined || value === '' ? '-' : value;
            }

            function formatInfoDate(value, monthOnly) {
                if (!value) return '-';
                var parts = String(value).slice(0, 10).split('-');
                if (parts.length !== 3) return value;
                if (monthOnly) {
                    var monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                    return (monthNames[Number(parts[1]) - 1] || parts[1]) + '-' + parts[0].slice(-2);
                }
                return parts[2] + '.' + parts[1] + '.' + parts[0];
            }

            function formatDimensions(length, width, height) {
                var values = [length, width, height];
                return values.every(function (value) { return value !== null && value !== undefined && value !== ''; })
                    ? values.join(' × ')
                    : '-';
            }

            function setPickerQuoteInformation(quote) {
                $('#picker-info-mrp').text(quote ? money(quote.mrp_price) : '-');
                $('#picker-info-sale').text(quote ? money(quote.sale_price) : '-');
                $('#picker-info-discount').text(quote ? money(quote.discount_amount) : '-');
                $('#picker-info-other-discount').text(quote ? money(quote.coupon_discount) : '-');
                $('#picker-info-gst').text(quote ? money(quote.gst_amount || quote.tax) : '-');
                $('#picker-info-final').text(quote
                    ? money(quote.product_final_amount !== undefined ? quote.product_final_amount : (quote.final_amount || quote.line_total))
                    : '-');
                if (quote) $('#picker-info-scheme').text(infoValue(quote.scheme_quantity));
            }

            function setPickerBasePricingInformation() {
                var stock = selectedStock() || {};
                var batch = selectedBatch();
                var mrp = batch && batch.mrp_price ? batch.mrp_price : stock.mrp_price;
                var sale = batch && batch.role_price ? batch.role_price : (stock.role_price || stock.variant_price);
                var discount = batch && batch.discount_active ? Number(batch.discount || 0) : 0;
                var discountLabel = money(discount);
                if (batch && batch.discount_active && batch.discount_type === 'percent') discountLabel += '%';

                $('#picker-info-mrp').text(mrp !== null && mrp !== undefined ? money(mrp) : '-');
                $('#picker-info-sale').text(sale !== null && sale !== undefined ? money(sale) : '-');
                $('#picker-info-discount').text(discountLabel);
                $('#picker-info-other-discount').text(money(0));
            }

            function syncProductInformation() {
                var stock = selectedStock() || {};
                var batch = selectedBatch();
                var quantity = Number($('#picker-quantity').val() || 0);
                var currentStock = batch ? Number(batch.qty || 0) : Number(stock.current_stock ?? stock.qty ?? 0);
                var product = currentProduct || {};
                var categories = (product.categories || []).join(', ') || product.category;
                var groups = (product.groups || []).join(', ') || product.group;
                var totalCaseQty = Number(stock.total_qty_per_case || 0);
                var bufferQty = Number(stock.qty_per_buffer_box || 0);
                var bufferBoxesPerCase = totalCaseQty > 0 && bufferQty > 0 ? totalCaseQty / bufferQty : null;

                $('#picker-info-qty').text(infoValue(quantity));
                $('#picker-info-scheme').text(infoValue(batch && batch.scheme !== null ? batch.scheme : stock.scheme));
                $('#picker-info-moq').text(infoValue(stock.min_qty));
                $('#picker-info-stock').text(infoValue(currentStock));
                $('#picker-info-stock-badge').text('{{ translate('Stock') }}: ' + infoValue(currentStock));
                $('#picker-info-variant').text(infoValue(stock.variant));
                $('#picker-info-sku').text(infoValue(stock.sku || product.sku));
                $('#picker-info-product').text(infoValue(product.name));
                $('#picker-info-group').text(infoValue(groups));
                $('#picker-info-schedule').text(infoValue(product.schedule));
                $('#picker-info-composition').text(infoValue(product.composition));
                $('#picker-info-pack').text(infoValue(stock.pack_size || product.pack_size));
                $('#picker-info-role').text(infoValue(product.drug_role));
                $('#picker-info-type').text(infoValue(stock.type || product.product_type));
                $('#picker-info-quality').text(infoValue(stock.quality || product.quality));
                $('#picker-info-no').text(infoValue(stock.no || product.no));
                $('#picker-info-material').text(infoValue(stock.material || product.material));
                $('#picker-info-size').text(infoValue(stock.size));
                $('#picker-info-shape').text(infoValue(stock.shape));
                $('#picker-info-category').text(infoValue(categories));
                $('#picker-info-origin').text(infoValue(product.country_of_origin));
                $('#picker-info-brand').text(infoValue(product.brand));
                $('#picker-info-hsn').text(infoValue(product.hsn_code));
                $('#picker-info-hs').text(infoValue(product.hs_code));
                $('#picker-info-drug').text(infoValue(product.drug_name));
                $('#picker-info-batch').text(infoValue(batch && batch.batch));
                $('#picker-info-mfg-date').text(formatInfoDate(batch && batch.manufacturing_date, false));
                $('#picker-info-expiry').text(formatInfoDate(batch ? batch.product_exp_date : stock.product_exp_date, true));
                $('#picker-info-stock-date').text(formatInfoDate(batch ? batch.stock_upload_date : stock.stock_upload_date, false));
                if (product.tax_percentage !== null && product.tax_percentage !== undefined) {
                    $('#picker-info-tax-label').text('{{ translate('Tax %') }} ( ' + Number(product.tax_percentage) + ' )');
                    $('#picker-info-tax-rate').text('');
                } else {
                    $('#picker-info-tax-label').text('{{ translate('Tax %') }}');
                    $('#picker-info-tax-rate').text('-');
                }
                $('#picker-info-freight').text(product.shipping_type === 'free'
                    ? '{{ translate('Free') }}'
                    : (product.shipping_cost ? money(product.shipping_cost) : infoValue(product.shipping_type)));

                $('#picker-pack-piece-qty').text(infoValue(stock.qty_per_piece || 1));
                $('#picker-pack-piece-weight').text(infoValue(stock.piece_weight));
                $('#picker-pack-piece-dimensions').text(formatDimensions(stock.piece_length, stock.piece_width, stock.piece_height));
                $('#picker-pack-buffer-qty').text(infoValue(stock.qty_per_buffer_box));
                $('#picker-pack-buffer-weight').text(infoValue(stock.weight_buffer_box));
                $('#picker-pack-buffer-dimensions').text(formatDimensions(stock.buffer_length, stock.buffer_width, stock.buffer_height));
                $('#picker-pack-buffer-case-qty').text(infoValue(bufferBoxesPerCase));
                $('#picker-pack-buffer-case-weight').text(infoValue(stock.weight_case));
                $('#picker-pack-buffer-case-dimensions').text(formatDimensions(stock.case_length, stock.case_width, stock.case_height));
                $('#picker-pack-case-qty').text(infoValue(stock.total_qty_per_case));
                $('#picker-pack-case-weight').text(infoValue(stock.weight_case));
                $('#picker-pack-case-dimensions').text(formatDimensions(stock.case_length, stock.case_width, stock.case_height));
            }

            function syncQuantityBounds(normalizeValue) {
                var stock = selectedStock();
                if (!stock) return false;

                var batch = selectedBatch();
                var minQty = Math.max(1, Math.ceil(Number(stock.min_qty || 1)));
                var availableQty = Math.max(0, Math.floor(batch ? Number(batch.qty || 0) : Number(stock.qty || 0)));
                var checkStock = currentDocumentRequiresStockCheck();
                var $quantity = $('#picker-quantity');
                var rawQty = $.trim($quantity.val());
                var currentQty = rawQty === '' ? NaN : Number(rawQty);

                $quantity.attr('min', minQty);
                if (checkStock) {
                    $quantity.attr('max', availableQty);
                } else {
                    $quantity.removeAttr('max');
                }

                if (checkStock && (availableQty <= 0 || availableQty < minQty)) {
                    currentQuote = null;
                    $quantity.addClass('is-invalid').attr('aria-invalid', 'true');
                    $('#add-line-btn').prop('disabled', true);
                    $('#picker-quote').text('{{ translate('Available stock is below minimum quantity.') }}');
                    return false;
                }

                // Variant and batch changes may require the previous quantity to be
                // brought within the new stock limits. Do not normalize while the
                // user is typing because intermediate values can be below the MOQ.
                if (normalizeValue) {
                    currentQty = Number.isFinite(currentQty) ? Math.floor(currentQty) : minQty;
                    currentQty = checkStock
                        ? Math.max(minQty, Math.min(currentQty, availableQty))
                        : Math.max(minQty, currentQty);
                    $quantity.val(currentQty);
                } else if (checkStock && Number.isFinite(currentQty) && currentQty > availableQty) {
                    currentQty = availableQty;
                    $quantity.val(currentQty);
                }

                var errorMessage = '';
                if (!Number.isFinite(currentQty)) {
                    errorMessage = '{{ translate('Enter a quantity.') }}';
                } else if (!Number.isInteger(currentQty)) {
                    errorMessage = '{{ translate('Quantity must be a whole number.') }}';
                } else if (currentQty < minQty) {
                    errorMessage = '{{ translate('Minimum order quantity is') }} ' + minQty + '.';
                }

                if (errorMessage) {
                    currentQuote = null;
                    $quantity.addClass('is-invalid').attr('aria-invalid', 'true');
                    $('#add-line-btn').prop('disabled', true);
                    $('#picker-quote').text(errorMessage);
                    return false;
                }

                $quantity.removeClass('is-invalid').removeAttr('aria-invalid');
                return true;
            }

            function syncBatchOptions() {
                var stock = selectedStock();
                var $batch = $('#picker-batch').empty();
                if (!stock) {
                    $batch.append('<option value="">{{ translate('No batch') }}</option>').prop('disabled', true);
                    return;
                }
                var batches = stock.batches || [];
                if (!batches.length) {
                    $batch.append('<option value="">{{ translate('No batch') }}</option>').prop('disabled', true);
                } else if (batches.length > 1) {
                    $batch.append('<option value="">{{ translate('Select Batch') }}</option>').prop('disabled', false);
                }
                batches.forEach(function (batch) {
                    $batch.append('<option value="' + batch.id + '">' + escapeHtml(batchOptionLabel(batch)) + '</option>');
                });
                if (batches.length === 1) {
                    $batch.val(String(batches[0].id)).prop('disabled', true);
                }
                syncQuantityBounds(true);
            }

            function quoteCurrentProduct() {
                var requestSequence = ++quoteRequestSequence;
                currentQuote = null;
                setPickerQuoteInformation(null);
                setPickerBasePricingInformation();
                $('#add-line-btn').prop('disabled', true);
                if (!currentProduct || !$('#selected-customer-id').val()) {
                    $('#picker-quote').text('{{ translate('Select customer before quoting product.') }}');
                    return;
                }
                var stock = selectedStock();
                if (!stock) return;
                if (!syncQuantityBounds()) return;
                var quoteData = {
                    customer_id: $('#selected-customer-id').val(),
                    product_id: currentProduct.id,
                    stock_id: stock.id,
                    batch_id: $('#picker-batch').val(),
                    quantity: $('#picker-quantity').val(),
                    document_type: $('#document-type').val() || '',
                    document_type_custom: $('#document-type-custom').val() || ''
                };
                if (salePriceEdited && $('#picker-sale-price').val() !== '') {
                    quoteData.base_sale_price = $('#picker-sale-price').val();
                }
                requestJson({
                    url: productQuoteUrl,
                    method: 'POST',
                    data: quoteData
                }).done(function (response) {
                    if (requestSequence !== quoteRequestSequence) return;
                    currentQuote = response.data;
                    setPickerQuoteInformation(currentQuote);
                    if (!salePriceEdited) {
                        $('#picker-sale-price').val(money(
                            currentQuote.before_productandbatch_discount !== undefined
                                ? currentQuote.before_productandbatch_discount
                                : currentQuote.sale_price
                        ));
                    }
                    $('#add-line-btn').prop('disabled', false);
                    $('#picker-quote').html('{{ translate('MRP') }}: ' + money(currentQuote.mrp_price)
                        + ' | {{ translate('Sale') }}: ' + money(currentQuote.sale_price)
                        + ' | {{ translate('Discount') }}: ' + money(currentQuote.discount_amount)
                        + ' | {{ translate('GST Amount') }}: ' + money(currentQuote.gst_amount || currentQuote.tax)
                        + ' | {{ translate('Final') }}: ' + money(currentQuote.product_final_amount !== undefined ? currentQuote.product_final_amount : (currentQuote.final_amount || currentQuote.line_total))
                        + ' | {{ translate('Scheme Qty (Free)') }}: ' + (currentQuote.scheme_quantity || 0));
                }).fail(function (xhr) {
                    if (requestSequence !== quoteRequestSequence) return;
                    currentQuote = null;
                    $('#add-line-btn').prop('disabled', true);
                    $('#picker-quote').text((xhr.responseJSON && xhr.responseJSON.message) || '{{ translate('Unable to quote product.') }}');
                });
            }

            function dashText(value) {
                return value === null || value === undefined || String(value).trim() === '' ? '—' : String(value);
            }

            function renderLines() {
                var $body = $('#order-lines-body').empty();
                var $hidden = $('#line-hidden-inputs').empty();
                if (!lines.length) {
                    $body.html('<tr><td colspan="18" class="text-center text-muted">{{ translate('No products added') }}</td></tr>');
                    $('#scheme-quantity-notice').addClass('d-none').text('');
                    $('#seller-shipping-costs').html('{{ translate('Add products to enter seller shipping cost.') }}');
                    shippingItems = [];
                    renderShippingItems();
                    refreshSummary();
                    return;
                }

                lines.forEach(function (line, index) {
                    var q = line.quote || {};
                    var qty = q.quantity !== undefined ? Number(q.quantity) : (q.is_manual_scheme ? 0 : Number(line.quantity || 0));
                    var schemeQty = Number(q.scheme_quantity || 0);
                    var totalQty = q.total_qty !== undefined ? Number(q.total_qty) : (qty + schemeQty);
                    var rate = Number(q.rate !== undefined ? q.rate : (q.before_productandbatch_discount !== undefined ? q.before_productandbatch_discount : (q.sale_price || 0)));
                    var productValue = Number(q.product_value !== undefined ? q.product_value : (rate * qty));
                    var bdUnit = Number(q.bd_unit || 0);
                    var pdUnit = Number(q.pd_unit || 0);
                    var bdPercent = Number(q.bd_percent || 0);
                    var pdPercent = Number(q.pd_percent || 0);
                    var discountedRate = Number(q.discounted_rate !== undefined ? q.discounted_rate : (q.sale_price || 0));
                    var discountAmount = Number(q.discount_amount || 0);
                    var taxable = Number(q.taxable !== undefined ? q.taxable : (discountedRate * qty));
                    var sgst = Number(q.sgst || 0);
                    var cgst = Number(q.cgst || 0);
                    var igst = Number(q.igst || 0);
                    var gst = Number(q.gst !== undefined ? q.gst : (q.gst_amount || q.tax || 0));
                    var gross = Number(q.gross !== undefined ? q.gross : (q.gross_amount || (taxable + gst)));
                    var mrp = Number(q.mrp_price || 0);
                    var mrpValue = Number(q.mrp_value !== undefined ? q.mrp_value : (mrp * totalQty));
                    var sgstPercent = Number(q.sgst_percent || 0);
                    var cgstPercent = Number(q.cgst_percent || 0);
                    var igstPercent = Number(q.igst_percent || 0);
                    var gstPercent = Number(q.gst_percent || 0);
                    var description = q.description || line.product_name || '-';
                    var variant = q.variation || line.stock_label || '—';
                    var batchText = q.batch_name || (line.batch_label ? String(line.batch_label).split('|')[0].trim() : '—');
                    var mfg = dashText(q.mfg);
                    var expiry = dashText(q.expiry);
                    var category = dashText(q.category);
                    var hsn = dashText(q.hsn);
                    var schemeOnlyBadge = q.scheme_only ? '<div class="small">{{ translate('Scheme Free') }}</div>' : '';

                    $body.append('<tr class="order-item-row-top" data-index="' + index + '">'
                        + '<td rowspan="2" class="text-center">' + (index + 1) + '</td>'
                        + '<td class="product-name">' + escapeHtml(description) + schemeOnlyBadge + '</td>'
                        + '<td class="text-center">' + escapeHtml(dashText(batchText)) + '</td>'
                        + '<td class="text-center">' + escapeHtml(category) + '</td>'
                        + '<td colspan="2" class="text-center line-total-qty" data-index="' + index + '">' + totalQty + '</td>'
                        + '<td class="num line-rate" data-index="' + index + '">' + money(rate) + '</td>'
                        + '<td class="num line-product-value" data-index="' + index + '">' + money(productValue) + '</td>'
                        + '<td class="num line-bd-unit" data-index="' + index + '">' + money(bdUnit) + '</td>'
                        + '<td class="num line-pd-unit" data-index="' + index + '">' + money(pdUnit) + '</td>'
                        + '<td class="num line-discounted-rate" data-index="' + index + '">' + money(discountedRate) + '</td>'
                        + '<td rowspan="2" class="num line-taxable" data-index="' + index + '">' + money(taxable) + '</td>'
                        + '<td class="num line-sgst" data-index="' + index + '">' + money(sgst) + '</td>'
                        + '<td class="num line-cgst" data-index="' + index + '">' + money(cgst) + '</td>'
                        + '<td class="num line-igst" data-index="' + index + '">' + money(igst) + '</td>'
                        + '<td class="num line-tax" data-index="' + index + '">' + money(gst) + '</td>'
                        + '<td rowspan="2" class="num line-gross" data-index="' + index + '">' + money(gross) + '</td>'
                        + '<td rowspan="2" class="text-center"><button type="button" class="btn btn-soft-danger btn-icon btn-sm remove-line" data-index="' + index + '"><i class="las la-trash"></i></button></td>'
                        + '</tr>'
                        + '<tr class="order-item-row-bottom" data-index="' + index + '">'
                        + '<td>' + escapeHtml(dashText(variant)) + '</td>'
                        + '<td class="text-center">' + escapeHtml(mfg) + ' / ' + escapeHtml(expiry) + '</td>'
                        + '<td class="text-center">' + escapeHtml(hsn) + '</td>'
                        + '<td class="text-center line-qty" data-index="' + index + '">' + qty + '</td>'
                        + '<td class="text-center line-scheme" data-index="' + index + '">' + schemeQty + '</td>'
                        + '<td class="num hl-red line-mrp" data-index="' + index + '">' + money(mrp) + '</td>'
                        + '<td class="num hl-red line-mrp-value" data-index="' + index + '">' + money(mrpValue) + '</td>'
                        + '<td class="text-center line-bd-percent" data-index="' + index + '">' + money(bdPercent) + '</td>'
                        + '<td class="text-center line-pd-percent" data-index="' + index + '">' + money(pdPercent) + '</td>'
                        + '<td class="num hl-red line-discount-amount" data-index="' + index + '">' + money(discountAmount) + '</td>'
                        + '<td class="text-center line-sgst-percent" data-index="' + index + '">' + money(sgstPercent) + '</td>'
                        + '<td class="text-center line-cgst-percent" data-index="' + index + '">' + money(cgstPercent) + '</td>'
                        + '<td class="text-center line-igst-percent" data-index="' + index + '">' + money(igstPercent) + '</td>'
                        + '<td class="text-center line-gst-percent" data-index="' + index + '">' + money(gstPercent) + '</td>'
                        + '</tr>');

                    ['product_id', 'stock_id', 'variation', 'id_variant', 'batch_id', 'quantity', 'base_sale_price'].forEach(function (field) {
                        var fieldValue = line[field] === undefined || line[field] === null ? '' : line[field];
                        $hidden.append('<input type="hidden" name="items[' + index + '][' + field + ']" value="' + fieldValue + '">');
                    });
                });

                renderSellerShipping();
                renderOrderShippingRows();
                refreshSummary();
                if ($('#shipping-method').val() === 'courier' && $('#courier-provider').val()) {
                    loadCourierServices();
                }
            }

            function renderSellerShipping() {
                var existingCosts = {};
                var existingTaxModes = {};
                $('.seller-shipping-input').each(function () {
                    existingCosts[$(this).data('seller-id')] = $(this).val();
                });
                $('.seller-shipping-tax-inclusive').each(function () {
                    existingTaxModes[$(this).data('seller-id')] = $(this).is(':checked');
                });
                var sellers = {};
                lines.forEach(function (line) {
                    sellers[line.owner_id] = line.owner_name || ('{{ translate('Seller') }} #' + line.owner_id);
                });
                var $box = $('#seller-shipping-costs').empty();
                Object.keys(sellers).forEach(function (sellerId) {
                    $box.append('<div class="form-group mb-2">'
                        + '<label class="mb-1">' + sellers[sellerId] + ' - {{ translate('Shipping Cost') }}</label>'
                        + '<div class="input-group">'
                        + '<div class="input-group-prepend"><div class="input-group-text">'
                        + '<label class="aiz-checkbox mb-0" title="{{ translate('Check when the entered amount already includes GST.') }}">'
                        + '<input type="checkbox" class="seller-shipping-tax-inclusive" data-seller-id="' + sellerId + '" name="shipping_costs_tax_inclusive[' + sellerId + ']" value="1" ' + (existingTaxModes[sellerId] ? 'checked' : '') + '>'
                        + '<span class="mr-1">{{ translate('GST Inclusive') }}</span><span class="aiz-square-check"></span>'
                        + '</label></div></div>'
                        + '<input type="number" min="0" step="0.001" class="form-control seller-shipping-input" data-seller-id="' + sellerId + '" name="shipping_costs[' + sellerId + ']" value="' + (existingCosts[sellerId] || 0) + '" required>'
                        + '</div>'
                        + '<small class="text-muted">{{ translate('Leave unchecked when GST must be added to the amount.') }}</small>'
                        + '</div>');
                });
                renderShippingItems();
                syncFreeShippingControls();
            }

            function syncFreeShippingControls() {
                var isFree = $('#shipping-cost-type').val() === 'free_shipping';
                $('#free-shipping').val(isFree ? '1' : '0');
                $('#sell-amount-wrap').toggleClass('d-none', isFree);
                $('.seller-shipping-input,.seller-shipping-tax-inclusive,.shipping-item-description,.shipping-item-seller,.shipping-item-amount').prop('disabled', isFree);
                $('.shipping-item-tax-inclusive').each(function () {
                    $(this).prop('disabled', isFree || $(this).data('locked') === true);
                });
                $('.seller-shipping-input').prop('required', !isFree);
                $('#add-shipping-item-btn').prop('disabled', isFree);
            }

            function sellerOptions(selectedSellerId) {
                var sellers = {};
                lines.forEach(function (line) {
                    sellers[line.owner_id] = line.owner_name || ('{{ translate('Seller') }} #' + line.owner_id);
                });

                return Object.keys(sellers).map(function (sellerId) {
                    return '<option value="' + sellerId + '" ' + (String(sellerId) === String(selectedSellerId) ? 'selected' : '') + '>'
                        + escapeHtml(sellers[sellerId]) + '</option>';
                }).join('');
            }

            function renderShippingItems() {
                var $box = $('#shipping-items').empty();
                if (!shippingItems.length) {
                    $box.addClass('text-muted').text('{{ translate('No shipping items added.') }}');
                    renderOrderShippingRows();
                    return;
                }

                $box.removeClass('text-muted');
                shippingItems.forEach(function (item, index) {
                    var isCourier = item.source === 'courier';
                    var taxInclusive = isCourier || Boolean(item.tax_inclusive);
                    var taxModeControl = isCourier
                        ? '<input type="hidden" name="shipping_items[' + index + '][tax_inclusive]" value="1">'
                            + '<label class="aiz-checkbox mb-0" title="{{ translate('Courier amount includes GST.') }}">'
                            + '<input type="checkbox" class="shipping-item-tax-inclusive" data-locked="true" checked disabled>'
                        : '<label class="aiz-checkbox mb-0" title="{{ translate('Check when the entered amount already includes GST.') }}">'
                            + '<input type="checkbox" class="shipping-item-tax-inclusive" name="shipping_items[' + index + '][tax_inclusive]" value="1" ' + (taxInclusive ? 'checked' : '') + '>';
                    $box.append('<div class="row gutters-5 align-items-end mb-2 shipping-item-row" data-id="' + item.id + '">'
                        + '<input type="hidden" name="shipping_items[' + index + '][source]" value="' + (isCourier ? 'courier' : 'manual') + '">'
                        + '<div class="col-4"><label class="mb-1">{{ translate('Description') }}</label>'
                        + '<input type="text" class="form-control form-control-sm shipping-item-description" name="shipping_items[' + index + '][description]" value="' + escapeHtml(item.description) + '"></div>'
                        + '<div class="col-3"><label class="mb-1">{{ translate('Seller') }}</label>'
                        + '<select class="form-control form-control-sm shipping-item-seller" name="shipping_items[' + index + '][seller_id]">' + sellerOptions(item.seller_id) + '</select></div>'
                        + '<div class="col-4"><label class="mb-1">{{ translate('Amount') }}</label>'
                        + '<div class="input-group input-group-sm"><div class="input-group-prepend"><div class="input-group-text">'
                        + taxModeControl
                        + '<span class="mr-1">{{ translate('GST Inclusive') }}</span><span class="aiz-square-check"></span></label>'
                        + '</div></div>'
                        + '<input type="number" min="0" step="0.001" class="form-control form-control-sm shipping-item-amount" name="shipping_items[' + index + '][amount]" value="' + money(item.amount) + '"></div></div>'
                        + '<div class="col-1"><button type="button" class="btn btn-sm btn-soft-danger remove-shipping-item"><i class="las la-trash"></i></button></div>'
                        + '</div>');
                });
                renderOrderShippingRows();
                syncFreeShippingControls();
            }

            function renderOrderShippingRows(serverRows, summaryData) {
                var $body = $('#order-lines-body');
                $body.find('.order-shipping-line, .order-totals-line').remove();
                if (!lines.length) return;

                var shipRow = (summaryData && summaryData.shipping_invoice_row) || {};
                var shippingBase = Number(shipRow.base_amount || 0);
                var shippingSgst = Number(shipRow.sgst || 0);
                var shippingCgst = Number(shipRow.cgst || 0);
                var shippingIgst = Number(shipRow.igst || 0);
                var shippingGst = Number(shipRow.gst || 0);
                var shippingGross = Number(shipRow.gross || 0);
                var shippingSgstPercent = Number(shipRow.sgst_percent || 0);
                var shippingCgstPercent = Number(shipRow.cgst_percent || 0);
                var shippingIgstPercent = Number(shipRow.igst_percent || 0);
                var shippingGstPercent = Number(shipRow.gst_percent || 0);

                if (!summaryData && $('#shipping-cost-type').val() !== 'free_shipping') {
                    var fallbackShipping = 0;
                    $('.seller-shipping-input').each(function () {
                        fallbackShipping += Number($(this).val() || 0);
                    });
                    shippingItems.forEach(function (item) {
                        fallbackShipping += Number(item.amount || 0);
                    });
                    shippingBase = fallbackShipping;
                    shippingGross = fallbackShipping;
                }

                var sumTaxable = 0;
                var sumTax = 0;
                lines.forEach(function (line) {
                    var q = line.quote || {};
                    var qty = q.quantity !== undefined ? Number(q.quantity) : (q.is_manual_scheme ? 0 : Number(line.quantity || 0));
                    var dRate = Number(q.discounted_rate !== undefined ? q.discounted_rate : (q.sale_price || 0));
                    sumTaxable += Number(q.taxable !== undefined ? q.taxable : (dRate * qty));
                    sumTax += Number(q.gst !== undefined ? q.gst : (q.gst_amount || q.tax || 0));
                });
                var tableTaxableTotal = summaryData && summaryData.table_taxable_total !== undefined
                    ? Number(summaryData.table_taxable_total)
                    : (sumTaxable + shippingBase);
                var tableTaxTotal = summaryData && summaryData.table_tax_total !== undefined
                    ? Number(summaryData.table_tax_total)
                    : (sumTax + shippingGst);
                var tableGrossTotal = summaryData && summaryData.table_gross_total !== undefined
                    ? Number(summaryData.table_gross_total)
                    : (tableTaxableTotal + tableTaxTotal);

                $body.append('<tr class="order-shipping-line">'
                    + '<td rowspan="2" class="text-center"></td>'
                    + '<td class="product-name">{{ translate('Shipping / Freight') }}</td>'
                    + '<td class="text-center">—</td>'
                    + '<td class="text-center">—</td>'
                    + '<td colspan="2" class="text-center">0</td>'
                    + '<td class="num">' + money(0) + '</td>'
                    + '<td class="num">' + money(shippingBase) + '</td>'
                    + '<td class="num">—</td>'
                    + '<td class="num">' + money(0) + '</td>'
                    + '<td class="num">' + money(0) + '</td>'
                    + '<td rowspan="2" class="num">' + money(shippingBase) + '</td>'
                    + '<td class="num">' + money(shippingSgst) + '</td>'
                    + '<td class="num">' + money(shippingCgst) + '</td>'
                    + '<td class="num">' + money(shippingIgst) + '</td>'
                    + '<td class="num">' + money(shippingGst) + '</td>'
                    + '<td rowspan="2" class="num">' + money(shippingGross) + '</td>'
                    + '<td rowspan="2"></td>'
                    + '</tr>'
                    + '<tr class="order-shipping-line">'
                    + '<td class="text-center">—</td>'
                    + '<td class="text-center">—</td>'
                    + '<td class="text-center">—</td>'
                    + '<td class="text-center">0</td>'
                    + '<td class="text-center">0</td>'
                    + '<td class="num">' + money(0) + '</td>'
                    + '<td class="num">—</td>'
                    + '<td class="text-center">—</td>'
                    + '<td class="text-center">0</td>'
                    + '<td class="num">' + money(0) + '</td>'
                    + '<td class="text-center">' + money(shippingSgstPercent) + '</td>'
                    + '<td class="text-center">' + money(shippingCgstPercent) + '</td>'
                    + '<td class="text-center">' + money(shippingIgstPercent) + '</td>'
                    + '<td class="text-center">' + money(shippingGstPercent) + '</td>'
                    + '</tr>'
                    + '<tr class="order-totals-line">'
                    + '<td colspan="11"></td>'
                    + '<td class="num label">' + money(tableTaxableTotal) + '</td>'
                    + '<td colspan="3"></td>'
                    + '<td class="num label">' + money(tableTaxTotal) + '</td>'
                    + '<td class="num label">' + money(tableGrossTotal) + '</td>'
                    + '<td></td>'
                    + '</tr>');
            }

            function firstSellerId() {
                return lines.length ? lines[0].owner_id : '';
            }

            function upsertCourierShippingItem(service) {
                var existing = shippingItems.find(function (item) { return item.source === 'courier'; });
                var description = ($('#courier-provider option:selected').text() + ' - ' + (service.name || '{{ translate('Courier Service') }}')).trim();
                if (existing) {
                    existing.description = description;
                    existing.amount = Number(service.price || 0);
                    existing.seller_id = existing.seller_id || firstSellerId();
                    existing.tax_inclusive = true;
                } else {
                    shippingItems.push({
                        id: nextShippingItemId++,
                        source: 'courier',
                        description: description,
                        amount: Number(service.price || 0),
                        seller_id: firstSellerId(),
                        tax_inclusive: true
                    });
                }
                renderShippingItems();
                refreshSummary(false);
            }

            function loadCourierServices() {
                var providerId = $('#courier-provider').val();
                var $service = $('#courier-service');
                courierServices = [];
                $service.prop('disabled', true).html('<option value="">{{ translate('Loading services...') }}</option>');
                $('#courier-service-message').removeClass('text-danger').addClass('text-muted').text('');

                if (!providerId) {
                    $service.html('<option value="">{{ translate('Select provider to load services') }}</option>');
                    return;
                }
                if (!$('#selected-customer-id').val() || !lines.length) {
                    $service.html('<option value="">{{ translate('Add customer and products first') }}</option>');
                    $('#courier-service-message').text('{{ translate('Select a customer, address, and at least one product first.') }}');
                    return;
                }

                requestJson({
                    url: courierRatesUrl,
                    method: 'POST',
                    data: $('#backend-order-form').serialize()
                }).done(function (response) {
                    courierServices = response && response.success && Array.isArray(response.data) ? response.data : [];
                    $service.empty().append('<option value="">{{ translate('Select Courier Service') }}</option>');
                    courierServices.forEach(function (service, index) {
                        var price = service.price === null || service.price === undefined ? '' : ' - ' + money(service.price);
                        $service.append('<option value="' + escapeHtml(service.carrier_id || service.id || index) + '" data-index="' + index + '">' + escapeHtml(service.name || '{{ translate('Courier Service') }}') + price + '</option>');
                    });
                    $service.prop('disabled', !courierServices.length);
                    if (!courierServices.length) {
                        $('#courier-service-message').addClass('text-danger').text((response && response.message) || '{{ translate('No courier services are available.') }}');
                    }
                }).fail(function (xhr) {
                    var message = (xhr.responseJSON && xhr.responseJSON.message) || '{{ translate('Unable to load courier services.') }}';
                    $service.html('<option value="">{{ translate('No services available') }}</option>');
                    $('#courier-service-message').removeClass('text-muted').addClass('text-danger').text(message);
                });
            }

            // The five discounts are listed one by one, and one shows only when this bill has it.
            function showDiscountBreakdown(data) {
                var amounts = {
                    productwise: Number(data.productwise_discount || 0),
                    batchwise: Number(data.batchwise_discount || 0),
                    amountwise: Number(data.amountwise_discount || 0),
                    coupon: Number(data.coupon_code_discount || 0),
                    additional: Number(data.additional_discount_amount || 0)
                };
                Object.keys(amounts).forEach(function (key) {
                    $('#summary-' + key).text(money(amounts[key]))
                        .closest('tr').toggleClass('d-none', amounts[key] <= 0);
                });
                $('#sidebar-productwise-discount-display').val(money(amounts.productwise));
                $('#sidebar-batchwise-discount-display').val(money(amounts.batchwise));
                $('#discount-field-productwise').toggleClass('d-none', amounts.productwise <= 0);
                $('#discount-field-batchwise').toggleClass('d-none', amounts.batchwise <= 0);
            }

            function refreshSummary(validateDiscount) {
                $('#summary-message').text('');
                if (!$('#selected-customer-id').val() || !lines.length) {
                    $('.order-summary-value').text('0.000');
                    showDiscountBreakdown({});
                    $('#summary-product-tax, #summary-shipping-tax').text('0.000');
                    $('#scheme-quantity-notice').addClass('d-none').text('');
                    renderWalletRewardPreview(null);
                    return;
                }
                var requestData = $('#backend-order-form').serialize();
                if (validateDiscount) {
                    requestData += '&validate_additional_discount=1';
                }
                requestJson({
                    url: summaryUrl,
                    method: 'POST',
                    data: requestData
                }).done(function (response) {
                    var data = response.data || {};
                    var productDiscount = Number(data.product_discount || 0);
                    var couponDiscount = Number(data.coupon_discount || 0);
                    var shippingBase = Number(data.shipping || 0);
                    var productTax = Number(data.product_tax || 0);
                    var shippingTax = Number(data.shipping_tax || 0);
                    var totalTax = Number(data.tax || 0);
                    var netProduct = data.net_product_subtotal !== undefined
                        ? Number(data.net_product_subtotal || 0)
                        : Math.max(0, Number(data.subtotal || 0) - productDiscount);
                    var taxableValue = data.taxable_value !== undefined
                        ? Number(data.taxable_value || 0)
                        : Math.max(0, netProduct - couponDiscount) + shippingBase;

                    $('#summary-subtotal').text(money(data.subtotal));
                    showDiscountBreakdown(data);
                    $('#amountwise-auto-message').text(
                        Number($('input[name="amountwise_discount"]').val() || 0) <= 0 && Number(data.amountwise_discount || 0) > 0
                            ? '{{ translate('Applied from Discount Master') }}: -' + money(data.amountwise_discount) : ''
                    );
                    $('#order-coupon-message')
                        .toggleClass('text-danger', Boolean(data.coupon_error))
                        .toggleClass('text-success', !data.coupon_error)
                        .text(data.coupon_error || (data.coupon_code && couponDiscount > 0 ? '{{ translate('Applied') }}: -' + money(couponDiscount) : ''));
                    $('#summary-shipping').text(money(shippingBase));
                    $('#summary-taxable-value').text(money(taxableValue));
                    $('#summary-product-tax').text(money(productTax));
                    $('#summary-shipping-tax').text(money(shippingTax));
                    $('#summary-tax').text(money(totalTax));
                    if (Number(data.scheme_quantity || 0) > 0) {
                        $('#scheme-quantity-notice')
                            .removeClass('d-none')
                            .html('<strong>{{ translate('Scheme applied') }}:</strong> ' + Number(data.scheme_quantity) + ' {{ translate('free unit(s) will be added to this order.') }}');
                    } else {
                        $('#scheme-quantity-notice').addClass('d-none').text('');
                    }
                    $('#summary-grand-total').text(money(data.grand_total));
                    renderWalletRewardPreview(data.wallet_reward_preview);
                    if (data.lines) {
                        data.lines.forEach(function (line, index) {
                            if (lines[index]) {
                                lines[index].quote = line;
                                var qty = line.quantity !== undefined ? Number(line.quantity) : (line.is_manual_scheme ? 0 : Number(lines[index].quantity || 0));
                                var schemeQty = Number(line.scheme_quantity || 0);
                                var totalQty = line.total_qty !== undefined ? Number(line.total_qty) : (qty + schemeQty);
                                var rate = Number(line.rate !== undefined ? line.rate : (line.before_productandbatch_discount !== undefined ? line.before_productandbatch_discount : (line.sale_price || 0)));
                                var productValue = Number(line.product_value !== undefined ? line.product_value : (rate * qty));
                                var discountedRate = Number(line.discounted_rate !== undefined ? line.discounted_rate : (line.sale_price || 0));
                                var taxable = Number(line.taxable !== undefined ? line.taxable : (discountedRate * qty));
                                var gst = Number(line.gst !== undefined ? line.gst : (line.gst_amount || line.tax || 0));
                                var gross = Number(line.gross !== undefined ? line.gross : (line.gross_amount || (taxable + gst)));
                                var mrp = Number(line.mrp_price || 0);
                                var mrpValue = Number(line.mrp_value !== undefined ? line.mrp_value : (mrp * totalQty));

                                $('.line-total-qty[data-index="' + index + '"]').text(totalQty);
                                $('.line-qty[data-index="' + index + '"]').text(qty);
                                $('.line-scheme[data-index="' + index + '"]').text(schemeQty);
                                $('.line-rate[data-index="' + index + '"]').text(money(rate));
                                $('.line-product-value[data-index="' + index + '"]').text(money(productValue));
                                $('.line-bd-unit[data-index="' + index + '"]').text(money(line.bd_unit));
                                $('.line-pd-unit[data-index="' + index + '"]').text(money(line.pd_unit));
                                $('.line-discounted-rate[data-index="' + index + '"]').text(money(discountedRate));
                                $('.line-taxable[data-index="' + index + '"]').text(money(taxable));
                                $('.line-sgst[data-index="' + index + '"]').text(money(line.sgst));
                                $('.line-cgst[data-index="' + index + '"]').text(money(line.cgst));
                                $('.line-igst[data-index="' + index + '"]').text(money(line.igst));
                                $('.line-tax[data-index="' + index + '"]').text(money(gst));
                                $('.line-gross[data-index="' + index + '"]').text(money(gross));
                                $('.line-mrp[data-index="' + index + '"]').text(money(mrp));
                                $('.line-mrp-value[data-index="' + index + '"]').text(money(mrpValue));
                                $('.line-bd-percent[data-index="' + index + '"]').text(money(line.bd_percent));
                                $('.line-pd-percent[data-index="' + index + '"]').text(money(line.pd_percent));
                                $('.line-discount-amount[data-index="' + index + '"]').text(money(line.discount_amount));
                                $('.line-sgst-percent[data-index="' + index + '"]').text(money(line.sgst_percent));
                                $('.line-cgst-percent[data-index="' + index + '"]').text(money(line.cgst_percent));
                                $('.line-igst-percent[data-index="' + index + '"]').text(money(line.igst_percent));
                                $('.line-gst-percent[data-index="' + index + '"]').text(money(line.gst_percent));
                            }
                        });
                    }
                    renderOrderShippingRows(data.shipping_lines || [], data);
                    if (validateDiscount) {
                        var discount = data.additional_discount || {};
                        var typeLabel = discount.discount_type === 'percent'
                            ? money(discount.discount_value) + '%'
                            : money(discount.discount_value);
                        $('#additional-discount-message')
                            .removeClass('text-danger')
                            .addClass('text-success')
                            .text('{{ translate('Applied') }} (' + typeLabel + '): -' + money(data.coupon_discount));
                        notify('success', '{{ translate('Additional discount applied successfully.') }}');
                    }
                }).fail(function (xhr) {
                    var message = (xhr.responseJSON && xhr.responseJSON.message) || '{{ translate('Unable to calculate order summary.') }}';
                    $('#summary-message').text(message);
                    renderWalletRewardPreview(null);
                    if (validateDiscount) {
                        $('#additional-discount-enabled').val('0');
                        $('#additional-discount-message').removeClass('text-success').addClass('text-danger').text(message);
                    }
                });
            }

            $('#weight-grams').on('input change', updateWeightDisplay);
            $(document).on('input change', '.js-case-dim-input', updateManualCbm);
            var nextExtraCaseIndex = $('#extra-case-dimensions-list .extra-case-row').length;
            $('#add-more-case-dimension-btn').on('click', function () {
                var idx = nextExtraCaseIndex++;
                $('#extra-case-dimensions-list').append(
                    '<div class="extra-case-row mt-2">'
                    + '<div class="dimension-inputs">'
                    + '<input type="number" min="0" step="0.01" class="form-control js-case-dim-input extra-case-length" name="extra_cases[' + idx + '][length_cm]" placeholder="{{ translate('Length') }}">'
                    + '<span class="dimension-separator">×</span>'
                    + '<input type="number" min="0" step="0.01" class="form-control js-case-dim-input extra-case-width" name="extra_cases[' + idx + '][width_cm]" placeholder="{{ translate('Width') }}">'
                    + '<span class="dimension-separator">×</span>'
                    + '<input type="number" min="0" step="0.01" class="form-control js-case-dim-input extra-case-height" name="extra_cases[' + idx + '][height_cm]" placeholder="{{ translate('Height') }}">'
                    + '<button type="button" class="btn btn-xs btn-soft-danger remove-extra-case-btn" aria-label="{{ translate('Remove') }}">&times;</button>'
                    + '</div>'
                    + '<small class="text-muted d-block mt-1 extra-case-cbm-label">0.000000 CBM</small>'
                    + '</div>'
                );
                updateManualCbm();
            });
            $(document).on('click', '.remove-extra-case-btn', function () {
                $(this).closest('.extra-case-row').remove();
                updateManualCbm();
            });
            $(document).on('change', '.js-section-toggle', function () {
                syncSectionSwitch($(this));
            });
            $('.js-market-switch').on('click', function () {
                var newMarket = $(this).data('market');
                if (newMarket === $('#sales-market-input').val()) return;
                selectedCustomer = null;
                $('#selected-customer-id').val('');
                $('#selected-customer-card').addClass('d-none').empty();
                syncCreditSale();
                $('#customer-search').val('');
                $('#customer-results').empty();
                $('#billing-address-list,#shipping-address-list').empty();
                applyMarketSelection(newMarket, true);
                refreshSummary(false);
            });
            updateWeightDisplay();
            updateManualCbm();
            $('#order-company-id,#order-series,#document-type,#document-type-custom,input[name="order_date"]').on('input change', function () {
                if (this.id === 'document-type' || this.id === 'document-type-custom') {
                    applyDocumentSeries();
                    syncDocumentTypeRules();
                    refreshSummary(false);
                    return;
                }
                updateOrderCodePreview();
            });
            applyDocumentSeries();

            $(document).on('blur', '.auto-capitalize-first', function () {
                $(this).val(capitalizeFirst($(this).val()));
            });

            $('.multi-file-input').on('change', function () {
                renderSelectedFiles(this);
                if (this.id === 'cc-attachments' && this.files.length) {
                    $('#consignee-copy-status').val('attached').trigger('change');
                }
            });

            $(document).on('click', '.remove-selected-file', function () {
                var input = document.getElementById($(this).data('input'));
                var removeIndex = Number($(this).data('index'));
                if (!input || typeof DataTransfer === 'undefined') return;
                var transfer = new DataTransfer();
                Array.prototype.slice.call(input.files || []).forEach(function (file, index) {
                    if (index !== removeIndex) transfer.items.add(file);
                });
                input.files = transfer.files;
                renderSelectedFiles(input);
                if (input.id === 'cc-attachments' && !input.files.length) {
                    $('#consignee-copy-status').val('not_attached').trigger('change');
                }
            });

            $('#consignee-copy-status').on('change', function () {
                var attached = $(this).val() === 'attached';
                $('#consignee-copy-files-wrap').toggleClass('d-none', !attached);
                $('#cc-attachments').prop('required', attached);
                if (!attached && document.getElementById('cc-attachments').files.length) {
                    document.getElementById('cc-attachments').value = '';
                    renderSelectedFiles(document.getElementById('cc-attachments'));
                }
            }).trigger('change');

            $(document).on('input', '.pincode-lookup', function () {
                var input = this;
                clearTimeout($(input).data('lookup-timer'));
                $(input).data('lookup-timer', setTimeout(function () { lookupPincode(input); }, 450));
            });

            $('#shipping-cost-type').on('change', function () {
                syncFreeShippingControls();
                renderOrderShippingRows();
                refreshSummary(false);
            });
            syncFreeShippingControls();

            $('#customer-search').on('input', function () {
                var q = $(this).val();
                debounce(function () {
                    if (q.length < 2) {
                        $('#customer-results').empty();
                        return;
                    }
                    requestJson({
                        url: customerSearchUrl,
                        method: 'GET',
                        data: {q: q, market: $('#sales-market-input').val() || 'domestic'}
                    }).done(renderCustomerResults);
                });
            });

            $('#product-search').on('input', function () {
                var q = $(this).val();
                debounce(function () {
                    if (q.length < 2) {
                        $('#product-results').empty().removeData('products').removeClass('has-results');
                        return;
                    }
                    requestJson({url: productSearchUrl, method: 'GET', data: {q: q}}).done(renderProductResults);
                });
            });

            $(document).on('click', function (event) {
                if (!$(event.target).closest('.backend-product-search-wrap').length) {
                    $('#product-results').empty().removeData('products').removeClass('has-results');
                }
            });

            $(document).on('click', '.product-select', function () {
                var products = $('#product-results').data('products') || [];
                selectProduct(products[Number($(this).data('index'))]);
            });

            $('#picker-stock').on('change', function () {
                salePriceEdited = false;
                $('#picker-sale-price').val('');
                syncBatchOptions();
                syncProductInformation();
                quoteCurrentProduct();
            });
            $('#picker-batch').on('change', function () {
                salePriceEdited = false;
                $('#picker-sale-price').val('');
                syncProductInformation();
                quoteCurrentProduct();
            });
            $('#picker-quantity').on('input', function () {
                quoteCurrentProduct();
                syncProductInformation();
            });
            $('#picker-sale-price').on('input change keyup', function () {
                salePriceEdited = $(this).val() !== '';
                quoteCurrentProduct();
            });

            $('#add-line-btn').on('click', function () {
                if (!syncQuantityBounds()) {
                    notify('warning', $('#picker-quote').text());
                    return;
                }
                if (!currentProduct || !currentQuote) {
                    notify('warning', '{{ translate('Please select a valid product quote.') }}');
                    return;
                }
                var stock = selectedStock();
                var batchText = $('#picker-batch option:selected').text();
                lines.push({
                    product_id: currentProduct.id,
                    owner_id: currentProduct.owner_id,
                    owner_name: currentProduct.owner_name,
                    product_name: currentProduct.name,
                    stock_id: stock.id,
                    variation: stock.raw_variant || '',
                    id_variant: stock.id_variant || '',
                    stock_label: stock.variant,
                    batch_id: $('#picker-batch').val(),
                    batch_label: $('#picker-batch').val() ? batchText : '',
                    quantity: $('#picker-quantity').val(),
                    base_sale_price: salePriceEdited ? $('#picker-sale-price').val() : '',
                    quote: currentQuote
                });
                renderLines();
            });

            $(document).on('click', '.remove-line', function () {
                lines.splice(Number($(this).data('index')), 1);
                renderLines();
            });

            $(document).on('input change', '.seller-shipping-input,.seller-shipping-tax-inclusive', function () {
                renderOrderShippingRows();
                refreshSummary(false);
            });

            $('#add-shipping-item-btn').on('click', function () {
                if (!lines.length) {
                    notify('warning', '{{ translate('Please add at least one product first.') }}');
                    return;
                }
                shippingItems.push({
                    id: nextShippingItemId++,
                    source: 'manual',
                    description: '{{ translate('Shipping') }}',
                    amount: 0,
                    seller_id: firstSellerId(),
                    tax_inclusive: false
                });
                renderShippingItems();
            });

            $(document).on('input change', '.shipping-item-description,.shipping-item-seller,.shipping-item-amount,.shipping-item-tax-inclusive', function () {
                var $row = $(this).closest('.shipping-item-row');
                var item = shippingItems.find(function (entry) { return Number(entry.id) === Number($row.data('id')); });
                if (!item) return;
                item.description = $row.find('.shipping-item-description').val();
                item.seller_id = $row.find('.shipping-item-seller').val();
                item.amount = Number($row.find('.shipping-item-amount').val() || 0);
                item.tax_inclusive = item.source === 'courier' || $row.find('.shipping-item-tax-inclusive').is(':checked');
                renderOrderShippingRows();
                refreshSummary(false);
            });

            $(document).on('click', '.remove-shipping-item', function () {
                var id = Number($(this).closest('.shipping-item-row').data('id'));
                shippingItems = shippingItems.filter(function (item) { return Number(item.id) !== id; });
                renderShippingItems();
                refreshSummary(false);
            });

            $(document).on('click', '.remove-shipping-item-from-line', function () {
                var id = Number($(this).data('id'));
                shippingItems = shippingItems.filter(function (item) { return Number(item.id) !== id; });
                renderShippingItems();
                refreshSummary(false);
            });

            $('#courier-provider').on('change', function () {
                shippingItems = shippingItems.filter(function (item) { return item.source !== 'courier'; });
                renderShippingItems();
                refreshSummary(false);
                loadCourierServices();
            });

            $('#courier-service').on('change', function () {
                var selectedIndex = Number($(this).find('option:selected').data('index'));
                if (!Number.isFinite(selectedIndex) || !courierServices[selectedIndex]) return;
                upsertCourierShippingItem(courierServices[selectedIndex]);
            });

            $('select[name="payment_type"]').on('change', function () {
                syncCreditSale();
                if ($('#shipping-method').val() !== 'courier' || !$('#courier-provider').val()) return;
                shippingItems = shippingItems.filter(function (item) { return item.source !== 'courier'; });
                renderShippingItems();
                refreshSummary(false);
                loadCourierServices();
            });

            $(document).on('change', '.logistics-country-select', function () {
                var prefix = $(this).data('prefix');
                var mode = $('select[name="fod_mode"]').val();
                renderLogisticsLocations(prefix, mode);
            });

            $(document).on('change', '.logistics-location-select', function () {
                var prefix = $(this).data('prefix');
                var kind = $(this).data('kind');
                selectedLocationIds[prefix][kind] = String($(this).val() || '');
                renderLocationDetail(prefix, kind, $(this).val());
            });

            $('#additional-discount,#additional-discount-type').on('input change', function () {
                $('#additional-discount-enabled').val('0');
                $('#additional-discount-message').removeClass('text-success text-danger').text('');
                debounce(function () {
                    refreshSummary(false);
                });
            }).on('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    $('#apply-additional-discount-btn').trigger('click');
                }
            });

            $('#order-coupon-code, input[name="amountwise_discount"]').on('input change', function () {
                debounce(function () {
                    refreshSummary(false);
                });
            }).on('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });

            $('#apply-additional-discount-btn').on('click', function () {
                var value = Number($('#additional-discount').val());
                var type = $('#additional-discount-type').val();
                if (!Number.isFinite(value) || value <= 0) {
                    $('#additional-discount-message').removeClass('text-success').addClass('text-danger').text('{{ translate('Discount must be greater than zero.') }}');
                    return;
                }
                if (type === 'percent' && value > 100) {
                    $('#additional-discount-message').removeClass('text-success').addClass('text-danger').text('{{ translate('Percentage discount cannot exceed 100%.') }}');
                    return;
                }
                if (!lines.length) {
                    $('#additional-discount-message').removeClass('text-success').addClass('text-danger').text('{{ translate('Please add at least one product.') }}');
                    return;
                }
                $('#additional-discount-enabled').val('1');
                refreshSummary(true);
            });

            $('#shipping-method').on('change', function () {
                var value = $(this).val();
                $('#courier-fields').toggleClass('d-none', value !== 'courier');
                $('#transport-fields').toggleClass('d-none', value !== 'transport');
                $('#local-fields').toggleClass('d-none', value !== 'local');
                if (value === 'local' && $('select[name="fod_mode"]').val() !== 'surface') {
                    $('select[name="fod_mode"]').val('surface');
                }
                syncSubModeOptions();
                syncTransportLogistics();
                if (value !== 'courier') {
                    shippingItems = shippingItems.filter(function (item) { return item.source !== 'courier'; });
                    renderShippingItems();
                    refreshSummary(false);
                }
                if (value === 'courier' && $('#courier-provider').val()) {
                    loadCourierServices();
                }
            });

            $('#transport-id').on('change', function () {
                fillBookedLocationSelect($('#booked-from-id'), $(this).val(), '{{ translate('Select Source (From)') }}');
                fillBookedLocationSelect($('#booked-to-id'), $(this).val(), '{{ translate('Select Booked To') }}');
            });

            function isOtherValue(value) {
                return String(value) === 'other';
            }

            function otherEnterInput($select) {
                return $select.siblings('.other-enter-input');
            }

            function syncOtherEnter($select) {
                var $input = otherEnterInput($select);
                var isOther = isOtherValue($select.val());
                $input.toggleClass('d-none', !isOther);
                if (!isOther) {
                    $input.val('');
                }
            }

            function appendOtherOption($select) {
                if ($select.length && !$select.find('option[value="other"]').length) {
                    $select.append('<option value="other">{{ translate('Not in List') }}</option>');
                }
            }

            $(document).on('change', '.js-other-select', function () {
                syncOtherEnter($(this));
            });

            function renderBookedBranchDetail($select) {
                if (!$select.length || $select.attr('id') !== 'booked-to-id') {
                    return;
                }
                var $detail = $('#booked-to-detail');
                var selected = bookedToOptions.find(function (option) {
                    return String(option.id) === String($select.val() || '');
                });
                if (!selected) {
                    $detail.addClass('d-none').find('.selected-location-card').empty();
                    return;
                }
                var rows = [
                    ['{{ translate('Branch Name') }}', selected.branch_name],
                    ['{{ translate('Branch Address') }}', selected.branch_address],
                    ['{{ translate('Branch Code') }}', selected.branch_code],
                    ['{{ translate('GST Number') }}', selected.branch_gst_number],
                    ['{{ translate('Mobile') }}', selected.branch_mobile_number],
                    ['{{ translate('Alternate Mobile') }}', selected.branch_alternate_mobile_number],
                    ['{{ translate('Contact Incharge') }}', selected.contact_incharge],
                    ['{{ translate('Email') }}', selected.branch_email]
                ];
                var html = '';
                rows.forEach(function (row) {
                    if (row[1] === null || row[1] === undefined || String(row[1]).trim() === '') {
                        return;
                    }
                    html += '<div class="selected-location-detail-row">'
                        + '<span class="selected-location-detail-label">' + escapeHtml(row[0]) + '</span>'
                        + '<span>' + escapeHtml(row[1]) + '</span></div>';
                });
                if (!html) {
                    html = '<div class="selected-location-detail-row"><span>{{ translate('No branch details saved for this location.') }}</span></div>';
                }
                $detail.removeClass('d-none').find('.selected-location-name span').text(selected.name || '');
                $detail.find('.selected-location-card').html(html);
            }

            function fillBookedLocationSelect($select, transportId, readyPlaceholder) {
                if (!$select.length) {
                    return;
                }
                var transportIsOther = isOtherValue(transportId);
                var hasTransport = transportIsOther || Number(transportId) > 0;
                var selected = String($select.data('selected') || $select.val() || '');
                var matches = transportIsOther ? [] : bookedToOptions.filter(function (option) {
                    return Number(option.transport_id) === Number(transportId);
                });
                $select.empty().append('<option value="">' + (hasTransport ? readyPlaceholder : '{{ translate('Select transport first') }}') + '</option>');
                matches.forEach(function (option) {
                    $select.append('<option value="' + option.id + '">' + escapeHtml(option.name) + '</option>');
                });
                if (hasTransport) {
                    appendOtherOption($select);
                }
                $select.prop('disabled', !hasTransport);
                if (isOtherValue(selected) || (selected && matches.some(function (option) { return String(option.id) === selected; }))) {
                    $select.val(selected);
                } else {
                    $select.val('');
                }
                $select.data('selected', $select.val() || '');
                syncOtherEnter($select);
                renderBookedBranchDetail($select);
            }

            $('#booked-from-id,#booked-to-id').on('change', function () {
                $(this).data('selected', $(this).val() || '');
                renderBookedBranchDetail($(this));
            });

            function syncSubModeOptions() {
                var mode = $('select[name="fod_mode"]').val();
                var $select = $('#transport-surface-mode');
                var current = String($select.data('old') || $select.val() || '');
                var options = [];
                var label = '{{ translate('Surface Mode') }}';
                if (mode === 'sea') {
                    label = '{{ translate('Shipment Type') }}';
                    options = [{ value: 'lcl', label: 'LCL' }, { value: 'fcl', label: 'FCL' }];
                } else if (mode === 'air') {
                    label = '{{ translate('Shipment Type') }}';
                    Object.keys(airCargoTypes).forEach(function (key) {
                        options.push({ value: key, label: airCargoTypes[key] });
                    });
                } else {
                    options = [
                        { value: 'road', label: '{{ translate('Road') }}' },
                        { value: 'train', label: '{{ translate('Train') }}' }
                    ];
                }
                $('#transport-surface-mode-label').text(label);
                $select.prop('disabled', false).empty();
                options.forEach(function (option) {
                    $select.append($('<option></option>').val(option.value).text(option.label));
                });
                if (options.some(function (option) { return option.value === current; })) {
                    $select.val(current);
                } else {
                    $select.val(options[0] ? options[0].value : '');
                }
                $select.data('old', $select.val());
            }

            function filterTransportsByMode(mode) {
                var $transport = $('#transport-id');
                var selectedMode = String(mode || '');
                var selectedIsAvailable = false;

                $transport.find('option').each(function () {
                    var optionMode = String($(this).data('mode') || '');
                    var visible = !this.value || this.value === 'other' || optionMode === selectedMode;
                    $(this).prop('disabled', !visible).toggle(visible);

                    if (visible && this.selected && this.value) {
                        selectedIsAvailable = true;
                    }
                });

                if ($transport.val() && !selectedIsAvailable) {
                    $transport.val('').trigger('change');
                }
            }

            $('select[name="fod_mode"]').on('change', function () {
                if ($('#shipping-method').val() === 'local' && $(this).val() !== 'surface') {
                    $(this).val('surface');
                }
                filterTransportsByMode($(this).val());
                syncSubModeOptions();
                syncTransportLogistics();
            }).trigger('change');

            $('#transport-surface-mode').on('change', function () {
                $(this).data('old', $(this).val() || '');
            });

            $('#final-destination-type').on('change', syncFinalDestination);

            $(document).on('input change', '#final-destination-custom-fields :input,#new-shipping-fields :input', function () {
                syncFinalDestination();
            });

            $('#new-shipping-toggle').on('change', function () {
                $('#new-shipping-fields').toggleClass('d-none', !this.checked);
                if (this.checked) {
                    $('input[name="shipping_address_id"]').prop('checked', false);
                } else if (!$('input[name="shipping_address_id"]:checked').length) {
                    $('input[name="shipping_address_id"]').first().prop('checked', true);
                }
                syncFinalDestination();
            });

            $(document).on('change', 'input[name="billing_address_id"]', function () {
                syncShippingSamePreview();
                syncFinalDestination();
                syncSurfaceOrigin();
                refreshSummary();
                if ($('#shipping-method').val() === 'courier' && $('#courier-provider').val()) loadCourierServices();
            });

            $(document).on('change', 'input[name="shipping_address_id"], input[name="shipping_same_as_billing"]', function () {
                if ($(this).is('input[name="shipping_address_id"]')) {
                    $('#new-shipping-toggle').prop('checked', false);
                    $('#new-shipping-fields').addClass('d-none');
                }
                syncShippingMode();
                syncFinalDestination();
                syncSurfaceOrigin();
                refreshSummary();
                if ($('#shipping-method').val() === 'courier' && $('#courier-provider').val()) loadCourierServices();
            });

            $(document).on('change', '.country-select', function () {
                var prefix = $(this).data('prefix');
                $.post(stateUrl, {_token: csrf, country_id: $(this).val()}, function (html) {
                    $('#' + prefix + '-state-id').html(JSON.parse(html));
                    $('#' + prefix + '-city-id').html('<option value="">{{ translate('Select City') }}</option>');
                    syncFinalDestination();
                });
            });

            $(document).on('change', '.state-select', function () {
                var prefix = $(this).data('prefix');
                $.post(cityUrl, {_token: csrf, state_id: $(this).val()}, function (html) {
                    $('#' + prefix + '-city-id').html(JSON.parse(html));
                    syncFinalDestination();
                });
            });

            $('#backend-order-form').on('submit', function (event) {
                syncFinalDestination();
                if (!$('#selected-customer-id').val()) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Please select an approved customer.') }}');
                    return;
                }
                if (selectedCustomer && selectedCustomer.credit_purchase_blocked) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Credit is overdue. Clear the outstanding credit before placing another order.') }}');
                    return;
                }
                if ($('select[name="payment_type"]').val() === 'credit' && selectedCustomer && !selectedCustomer.credit_can_use) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Credit is not available for this order.') }}');
                    return;
                }
                if (!$('input[name="billing_address_id"]:checked').length) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Please select a billing address.') }}');
                    return;
                }
                if ($('input[name="shipping_same_as_billing"]:checked').val() !== '1'
                    && !$('input[name="shipping_address_id"]:checked').length
                    && !$('#new-shipping-toggle').is(':checked')) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Please select or add a shipping address.') }}');
                    return;
                }
                if (!lines.length) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Please add at least one product.') }}');
                    return;
                }

                var carrierSectionOn = $('#section-carrier-details').is(':visible');
                var shippingSectionOn = $('#section-shipping-details').is(':visible');
                var sourceDestSectionOn = $('#section-source-destination').is(':visible');
                var shippingMethod = shippingSectionOn ? $('#shipping-method').val() : '';
                if (carrierSectionOn && shippingMethod === 'courier' && (!$('#courier-provider').val() || !$('#courier-service').val())) {
                    event.preventDefault();
                    notify('warning', '{{ translate('Please select a courier provider and service.') }}');
                    return;
                }
                if (carrierSectionOn && shippingMethod === 'transport') {
                    var transportValue = $('#transport-id').val();
                    var hasTransport = (transportValue && !isOtherValue(transportValue)) || $.trim($('input[name="transport_name"]').val());
                    var bookedToValue = $('#booked-to-id').val();
                    var hasBookedTo = !sourceDestSectionOn || usesPortLogistics() || (bookedToValue && !isOtherValue(bookedToValue)) || $.trim($('input[name="booked_to_name"]').val());
                    if (!hasTransport || !hasBookedTo) {
                        event.preventDefault();
                        notify('warning', '{{ translate('Please select a transport provider and booked-to destination.') }}');
                        return;
                    }
                    if (isOtherValue(transportValue) && !$.trim($('input[name="transport_name"]').val())) {
                        event.preventDefault();
                        notify('warning', '{{ translate('Please enter a transport name.') }}');
                        return;
                    }
                }
                if (carrierSectionOn && shippingMethod === 'local') {
                    var partnerValue = $('select[name="local_delivery_partner_id"]').val();
                    if ((!partnerValue || isOtherValue(partnerValue)) && !$.trim($('input[name="local_delivery_partner_name"]').val())) {
                        event.preventDefault();
                        notify('warning', '{{ translate('Please select or enter a local delivery partner.') }}');
                        return;
                    }
                }

                $('.js-other-select').each(function () {
                    if (isOtherValue($(this).val())) {
                        $(this).val('');
                    }
                });
            });

            $('.js-other-select').each(function () {
                syncOtherEnter($(this));
            });

            applyMarketSelection($('#sales-market-input').val() || 'domestic', false);
            $('#terms-of-delivery, #payment-terms').on('change', function () {
                renderInternationalTermDetail($(this));
            });
            $(document).on('click', '.term-detail .selected-location-name', function (event) {
                event.preventDefault();
                var $detail = $(this).closest('.term-detail');
                $detail.toggleClass('is-open');
                $(this).attr('aria-expanded', $detail.hasClass('is-open') ? 'true' : 'false');
            });
            $('#shipping-method').trigger('change');
            $('#transport-id').trigger('change');
        })();
    </script>
@endsection
