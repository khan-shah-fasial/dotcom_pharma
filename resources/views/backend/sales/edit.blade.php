@extends('backend.layouts.app')

@section('content')
    @php
        $shippingChoice = $order->shipping_choice ?: 'transport';
        $isInternational = $invoiceType === \App\Support\InvoiceType::INTERNATIONAL;
        $hasExistingConsigneeCopy = $order->attachments->where('category', 'consignee_copy')->isNotEmpty() || filled($order->cc_attached_path);
        $hasExistingOrderAttachments = $order->attachments->where('category', 'order_attachment')->isNotEmpty();
        $editDocTypeKey = \App\Support\DocumentType::canonicalKey($order->document_type, $order->document_type_custom);
        $isDispatchedDelivery = in_array((string) $order->delivery_status, ['picked_up', 'on_the_way', 'delivered'], true);
        $requireDispatchFieldsOnEdit = $isDispatchedDelivery
            && in_array($editDocTypeKey, \App\Support\DocumentType::GOODS_TYPES, true);
        $storedPackingCases = [];
        if (isset($order->packing_cases) && $order->packing_cases) {
            $decodedCases = is_array($order->packing_cases)
                ? $order->packing_cases
                : json_decode((string) $order->packing_cases, true);
            if (is_array($decodedCases)) {
                $storedPackingCases = $decodedCases;
            }
        }
        $extraPackingCases = old('extra_cases', $storedPackingCases);
        if (!is_array($extraPackingCases)) {
            $extraPackingCases = [];
        }
        $discountBreakdown = $order->discountBreakdown();
    @endphp

    <style>
        .apple-green-order-box {
            border: 1px solid #86efac;
            border-radius: 12px;
            background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 100%);
            box-shadow: 0 2px 8px rgba(34, 197, 94, .10);
        }
        .selected-file-list {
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
        .selected-file-chip:last-child {
            margin-bottom: 0;
        }
        .existing-attachment-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 7px 9px;
            margin-bottom: 5px;
            border: 1px solid #e2e5ec;
            border-radius: 6px;
            background: #fff;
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
        }
        .selected-location-name span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        #edit-booked-to-detail:hover .selected-location-card,
        #edit-booked-to-detail:focus-within .selected-location-card {
            display: block;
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
        .selected-location-detail-row {
            display: grid;
            grid-template-columns: minmax(105px, 38%) minmax(0, 1fr);
            gap: 8px;
            padding: 4px 0;
            border-bottom: 1px solid #eef2f7;
            font-size: 12px;
        }
        .selected-location-detail-row:last-child { border-bottom: 0; }
        .selected-location-detail-label { color: #64748b; font-weight: 600; }
        .term-detail .selected-location-name { cursor: pointer; }
        .term-detail.is-open .selected-location-card,
        .term-detail.is-open:hover .selected-location-card,
        .term-detail.is-open:focus-within .selected-location-card { display: block; }
        .order-section-card {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
            margin-bottom: 12px;
        }
        .order-section-header {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            padding: 10px 14px;
            background: #f8fafc;
            border-bottom: 1px solid #eef2f7;
            border-radius: 8px 8px 0 0;
        }
        .order-section-title {
            margin: 0;
            color: #111827;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .01em;
        }
        .dimension-inputs {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .dimension-inputs .dimension-separator {
            font-weight: 600;
            color: #64748b;
        }
    </style>

    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0 h6">{{ translate('Edit Order') }}: {{ $order->code }}</h5>
            <a href="{{ route('all_orders.show', encrypt($order->id)) }}" class="btn btn-sm btn-soft-secondary">
                {{ translate('Back to Order') }}
            </a>
        </div>
        <div class="card-body">
            <form action="{{ route('orders.update', $order->id) }}" method="POST" enctype="multipart/form-data" id="edit-order-form">
                @csrf
                @method('PUT')

                @if ($errors->any())
                    <div class="alert alert-danger">
                        <div class="fw-600 mb-1">{{ translate('The order could not be updated. Please correct the following fields:') }}</div>
                        <ul class="mb-0 pl-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="row gutters-10">
                    <div class="col-lg-7">
                        <div class="apple-green-order-box p-3 mb-3">
                            <div class="row gutters-10">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        @include('backend.sales.partials.document_type_field', ['order' => $order, 'salesMarket' => $invoiceType])
                                    </div>
                                </div>
                                @if(!$isInternational)
                                    <div class="col-md-6" id="edit-reverse-charge-wrap">
                                        <div class="form-group">
                                            <label>{{ translate('Reverse Charges') }}</label>
                                            @php
                                                $reverseChargeValue = old('reverse_charge', $order->reverse_charge === null ? '' : (string) (int) $order->reverse_charge);
                                            @endphp
                                            <select class="form-control" name="reverse_charge">
                                                <option value="" @selected($reverseChargeValue === '')>{{ translate('None') }}</option>
                                                <option value="0" @selected($reverseChargeValue === '0')>{{ translate('No') }}</option>
                                                <option value="1" @selected($reverseChargeValue === '1')>{{ translate('Yes') }}</option>
                                            </select>
                                            @error('reverse_charge') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                @endif
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label id="edit-order-no-heading">{{ translate(\App\Support\DocumentType::numberHeading($order->document_type, $order->document_type_custom)) }}</label>
                                        <input type="text" class="form-control" value="{{ $order->code }}" readonly>
                                        <small class="text-muted">{{ translate('Existing order numbers are never regenerated during edit.') }}</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label id="edit-order-date-heading">{{ translate(\App\Support\DocumentType::dateHeading($order->document_type, $order->document_type_custom)) }}</label>
                                        <input type="text" class="form-control" value="{{ $order->order_date ? \Carbon\Carbon::parse($order->order_date)->format('Y-m-d') : ($order->date ? date('Y-m-d', (int) $order->date) : '') }}" readonly>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label id="edit-order-time-heading">{{ translate(\App\Support\DocumentType::timeHeading($order->document_type, $order->document_type_custom)) }}</label>
                                        <input type="text" class="form-control" value="{{ $order->order_time ? substr((string) $order->order_time, 0, 5) : ($order->date ? date('H:i', (int) $order->date) : '') }}" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-shipping-details">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Shipping Details') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-shipping-details" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-shipping-details" class="p-3">
                                <div class="form-group">
                                    <label>{{ translate('Shipping Method') }}</label>
                                    <input type="text" class="form-control" value="{{ ucfirst(str_replace('_', ' ', $shippingChoice)) }}" readonly>
                                </div>
                                <div class="form-group">
                                    <label>{{ translate('Transport Mode') }}</label>
                                    <select class="form-control" name="fod_mode" id="edit-fod-mode">
                                        <option value="surface" @selected(old('fod_mode', $order->fod_mode ?: $order->transport_mode ?: 'surface') === 'surface')>{{ translate('Surface') }}</option>
                                        <option value="sea" @selected(old('fod_mode', $order->fod_mode ?: $order->transport_mode) === 'sea')>{{ translate('Sea') }}</option>
                                        <option value="air" @selected(old('fod_mode', $order->fod_mode ?: $order->transport_mode) === 'air')>{{ translate('Air') }}</option>
                                    </select>
                                    @error('fod_mode') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                <div class="form-group mb-0" id="edit-transport-surface-mode-wrap">
                                    <label id="edit-surface-mode-label">{{ translate('Surface Mode') }}</label>
                                    <select class="form-control" name="transport_surface_mode" id="edit-transport-surface-mode"
                                        data-old="{{ old('transport_surface_mode', $order->transport_surface_mode) }}">
                                        <option value="road" @selected(old('transport_surface_mode', $order->transport_surface_mode ?: 'road') === 'road')>{{ translate('Road') }}</option>
                                        <option value="train" @selected(old('transport_surface_mode', $order->transport_surface_mode) === 'train')>{{ translate('Train') }}</option>
                                    </select>
                                    @error('transport_surface_mode') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-source-destination">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Source And Destination') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-source-destination" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-source-destination" class="p-3">
                                @if($shippingChoice === 'transport')
                                    <div class="form-group">
                                        <label>{{ translate('Source (From)') }}</label>
                                        <select class="form-control js-other-select" name="booked_from_id" id="edit-booked-from-id" data-selected="{{ old('booked_from_id') === 'other' || (filled(old('booked_from_name')) && !old('booked_from_id')) ? 'other' : (string) old('booked_from_id', $order->booked_from_id) }}">
                                            <option value="">{{ translate('Select transport first') }}</option>
                                        </select>
                                        <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('booked_from_id') === 'other' || filled(old('booked_from_name')) ? '' : 'd-none' }}" name="booked_from_name" placeholder="{{ translate('Enter source (from)') }}" value="{{ old('booked_from_name') }}">
                                        @error('booked_from_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                    </div>

                                    <div class="form-group">
                                        <label>{{ translate('Booked To') }}</label>
                                        <select class="form-control js-other-select" name="booked_to_id" id="edit-booked-to-id" data-selected="{{ old('booked_to_id') === 'other' || (filled(old('booked_to_name')) && !old('booked_to_id')) ? 'other' : (string) old('booked_to_id', $order->booked_to_id) }}">
                                            <option value="">{{ translate('Select transport first') }}</option>
                                        </select>
                                        <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('booked_to_id') === 'other' || filled(old('booked_to_name')) ? '' : 'd-none' }}" name="booked_to_name" placeholder="{{ translate('Enter booked to') }}" value="{{ old('booked_to_name') }}">
                                        <div class="selected-location-hover d-none mb-2" id="edit-booked-to-detail" tabindex="0">
                                            <div class="selected-location-name">
                                                <i class="las la-info-circle mr-1"></i><span></span>
                                            </div>
                                            <div class="selected-location-card"></div>
                                        </div>
                                        @error('booked_to_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                    </div>
                                @endif

                                @if($shippingChoice !== 'local')
                                    <input type="hidden" name="loading_location_type" id="edit-loading-location-type" value="{{ old('loading_location_type', $order->loading_location_type ?: ($order->fod_mode ?: 'sea')) }}">
                                    <input type="hidden" name="discharge_location_type" id="edit-discharge-location-type" value="{{ old('discharge_location_type', $order->discharge_location_type ?: ($order->fod_mode ?: 'sea')) }}">

                                    <div id="edit-port-logistics-wrap">
                                        <div id="edit-sea-logistics-fields">
                                            <div class="form-group">
                                                <label>{{ translate('Port Of Loading') }}</label>
                                                <select class="form-control" name="loading_sea_port_id" id="edit-loading-sea-port-id">
                                                    <option value="">{{ translate('Select Sea Port') }}</option>
                                                    @foreach($seaPorts as $port)
                                                        <option value="{{ $port->id }}" @selected((string) old('loading_sea_port_id', $order->loading_sea_port_id) === (string) $port->id)>{{ $port->country ? $port->country . ' - ' : '' }}{{ $port->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('loading_sea_port_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="form-group">
                                                <label>{{ translate('Destination Port Of Discharge') }}</label>
                                                <select class="form-control" name="discharge_sea_port_id" id="edit-discharge-sea-port-id">
                                                    <option value="">{{ translate('Select Sea Port') }}</option>
                                                    @foreach($seaPorts as $port)
                                                        <option value="{{ $port->id }}" @selected((string) old('discharge_sea_port_id', $order->discharge_sea_port_id) === (string) $port->id)>{{ $port->country ? $port->country . ' - ' : '' }}{{ $port->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('discharge_sea_port_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                            </div>
                                        </div>

                                        <div id="edit-air-logistics-fields">
                                            <div class="form-group">
                                                <label>{{ translate('Departure') }}</label>
                                                <select class="form-control" name="loading_airport_id" id="edit-loading-airport-id">
                                                    <option value="">{{ translate('Select Airport') }}</option>
                                                    @foreach($airports as $airport)
                                                        <option value="{{ $airport->id }}" @selected((string) old('loading_airport_id', $order->loading_airport_id) === (string) $airport->id)>{{ $airport->country ? $airport->country . ' - ' : '' }}{{ $airport->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('loading_airport_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="form-group">
                                                <label>{{ translate('Arrival') }}</label>
                                                <select class="form-control" name="discharge_airport_id" id="edit-discharge-airport-id">
                                                    <option value="">{{ translate('Select Airport') }}</option>
                                                    @foreach($airports as $airport)
                                                        <option value="{{ $airport->id }}" @selected((string) old('discharge_airport_id', $order->discharge_airport_id) === (string) $airport->id)>{{ $airport->country ? $airport->country . ' - ' : '' }}{{ $airport->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('discharge_airport_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <div class="form-group mb-0">
                                    <label>{{ translate('Final Destination') }}</label>
                                    <input type="text" class="form-control" name="final_destination" value="{{ old('final_destination', $order->final_destination) }}">
                                    @error('final_destination') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-carrier-details">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Carrier Details') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-carrier-details" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-carrier-details" class="p-3">
                                @if($shippingChoice === 'transport')
                                    <div class="form-group">
                                        <label>{{ translate('Transport') }}</label>
                                        <select class="form-control js-other-select" name="transport_id" id="edit-transport-id">
                                            <option value="">{{ translate('Select Transport') }}</option>
                                            @foreach($transports as $transport)
                                                <option value="{{ $transport->id }}" @selected((string) old('transport_id', $order->transport_id) === (string) $transport->id)>{{ $transport->name }}</option>
                                            @endforeach
                                            <option value="other" @selected(old('transport_id') === 'other' || (filled(old('transport_name')) && !old('transport_id')))>{{ translate('Not in List') }}</option>
                                        </select>
                                        <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('transport_id') === 'other' || (filled(old('transport_name')) && !old('transport_id')) ? '' : 'd-none' }}" name="transport_name" placeholder="{{ translate('Enter transport name') }}" value="{{ old('transport_name') }}">
                                        @error('transport_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                        @error('transport_name') <div class="text-danger small">{{ $message }}</div> @enderror
                                    </div>
                                @elseif($shippingChoice === 'local')
                                    <div class="form-group">
                                        <label>{{ translate('Local Delivery Partner') }}</label>
                                        <select class="form-control js-other-select" name="local_delivery_partner_id">
                                            <option value="">{{ translate('Select Partner') }}</option>
                                            @foreach($localDeliveryPartners as $partner)
                                                <option value="{{ $partner->id }}" @selected((string) old('local_delivery_partner_id', $order->local_delivery_partner_id) === (string) $partner->id)>{{ $partner->name }}</option>
                                            @endforeach
                                            <option value="other" @selected(old('local_delivery_partner_id') === 'other' || (filled(old('local_delivery_partner_name')) && !old('local_delivery_partner_id')))>{{ translate('Not in List') }}</option>
                                        </select>
                                        <input type="text" class="form-control mt-2 auto-capitalize-first other-enter-input {{ old('local_delivery_partner_id') === 'other' || (filled(old('local_delivery_partner_name')) && !old('local_delivery_partner_id')) ? '' : 'd-none' }}" name="local_delivery_partner_name" placeholder="{{ translate('Enter partner name') }}" value="{{ old('local_delivery_partner_name') }}">
                                        @error('local_delivery_partner_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                    </div>
                                @else
                                    @if($courierConfigurationLocked)
                                        <div class="alert alert-soft-warning mb-3">
                                            {{ translate('Courier provider and service are locked because this order already has a booked shipment.') }}
                                        </div>
                                        <div class="row gutters-10">
                                            <div class="col-md-6 form-group">
                                                <label>{{ translate('Courier Provider') }}</label>
                                                <input type="text" class="form-control" value="{{ optional($currentShippingMethod)->name ?: $order->shipping_by }}" readonly>
                                            </div>
                                            <div class="col-md-6 form-group">
                                                <label>{{ translate('Courier Service') }}</label>
                                                <input type="text" class="form-control" value="{{ $order->shipping_courier_id }}" readonly>
                                            </div>
                                        </div>
                                    @else
                                        <div class="form-group">
                                            <label>{{ translate('Courier Provider') }}</label>
                                            <select class="form-control" name="shipping_method_id" id="edit-courier-provider">
                                                <option value="">{{ translate('Select Courier Provider') }}</option>
                                                @foreach($shippingMethods as $method)
                                                    <option value="{{ $method->id }}" @selected((string) old('shipping_method_id', optional($currentShippingMethod)->id) === (string) $method->id)>
                                                        {{ $method->name }}{{ !$method->is_active ? ' (' . translate('Inactive') . ')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error('shipping_method_id') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="form-group">
                                            <label>{{ translate('Courier Service') }}</label>
                                            <div class="input-group">
                                                <select class="form-control" name="courier_service" id="edit-courier-service"
                                                    data-selected="{{ old('courier_service', $order->shipping_courier_id) }}">
                                                    <option value="{{ old('courier_service', $order->shipping_courier_id) }}">
                                                        {{ old('courier_service', $order->shipping_courier_id) ?: translate('Load available services') }}
                                                    </option>
                                                </select>
                                                <div class="input-group-append">
                                                    <button type="button" class="btn btn-soft-primary" id="edit-load-courier-services">
                                                        {{ translate('Load Services') }}
                                                    </button>
                                                </div>
                                            </div>
                                            <div id="edit-courier-service-message" class="small text-muted mt-1"></div>
                                            @error('courier_service') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    @endif
                                @endif

                                <div class="form-group">
                                    <label>{{ translate('Carrier GST No.') }}</label>
                                    <input type="text" class="form-control" name="carrier_tax_number" value="{{ old('carrier_tax_number', $order->carrier_tax_number) }}">
                                    @error('carrier_tax_number') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>

                                <div class="form-group mb-0">
                                    <label>{{ translate('Delivery Type') }}</label>
                                    <select class="form-control aiz-selectpicker js-delivery-term-select" name="transport_delivery_type" id="edit-terms-of-delivery" data-live-search="true" data-hide-disabled="true" data-term-kind="delivery" data-detail-target="edit-terms-of-delivery-detail">
                                        <option value="">{{ translate('Select Delivery Type') }}</option>
                                        @foreach(\App\Support\InvoiceType::deliveryTerms($invoiceType) as $value => $label)
                                            <option value="{{ $value }}" @selected(old('transport_delivery_type', $order->transport_delivery_type) === $value)>{{ translate($label) }}</option>
                                        @endforeach
                                    </select>
                                    @if($invoiceType === \App\Support\InvoiceType::INTERNATIONAL)
                                        <div class="selected-location-hover term-detail d-none mb-2" id="edit-terms-of-delivery-detail" tabindex="0">
                                            <div class="selected-location-name">
                                                <i class="las la-info-circle mr-1"></i><span></span>
                                            </div>
                                            <div class="selected-location-card"></div>
                                        </div>
                                    @endif
                                    @error('transport_delivery_type') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-other-charges">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Other Charges') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-other-charges" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-other-charges" class="p-3">
                                <div class="form-group">
                                    <label>{{ translate('Shipping Cost') }}</label>
                                    <select class="form-control" name="shipping_cost_type" id="edit-shipping-cost-type">
                                        <option value="by_seller" @selected(old('shipping_cost_type', $order->free_shipping ? 'free_shipping' : 'by_seller') === 'by_seller')>{{ translate('By Seller') }}</option>
                                        <option value="free_shipping" @selected(old('shipping_cost_type', $order->free_shipping ? 'free_shipping' : 'by_seller') === 'free_shipping')>{{ translate('Free Shipping') }}</option>
                                    </select>
                                    @error('shipping_cost_type') <div class="text-danger small">{{ $message }}</div> @enderror
                                    <input type="hidden" name="free_shipping" id="edit-free-shipping" value="{{ old('shipping_cost_type', $order->free_shipping ? 'free_shipping' : 'by_seller') === 'free_shipping' ? 1 : 0 }}">
                                </div>
                                <div class="form-group" id="edit-sell-amount-wrap">
                                    <label>{{ translate('Sell Amount') }}</label>
                                    <input type="number" min="0" step="0.01" class="form-control" name="sell_amount"
                                        id="edit-sell-amount" value="{{ old('sell_amount', $sellAmount) }}">
                                    @error('sell_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                <div class="form-group">
                                    <label>{{ translate('Freight') }}</label>
                                    <select class="form-control" name="freight_type">
                                        <option value="">{{ translate('Select Freight') }}</option>
                                        <option value="pre_paid" @selected(old('freight_type', $order->freight_type) === 'pre_paid')>{{ translate('Pre-Paid') }}</option>
                                        <option value="to_pay" @selected(old('freight_type', $order->freight_type) === 'to_pay')>{{ translate('To Pay') }}</option>
                                        <option value="fod" @selected(old('freight_type', $order->freight_type) === 'fod')>{{ translate('FOD') }}</option>
                                    </select>
                                    @error('freight_type') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                <div class="row gutters-10">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>{{ translate('Pack & Forwarding') }}</label>
                                            <input type="number" min="0" step="0.001" class="form-control" name="pack_forwarding_amount" value="{{ old('pack_forwarding_amount', $order->pack_forwarding_amount ?? 0) }}">
                                            @error('pack_forwarding_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>{{ translate('Insurance Charges') }}</label>
                                            <input type="number" min="0" step="0.001" class="form-control" name="insurance_amount" value="{{ old('insurance_amount', $order->insurance_amount ?? 0) }}">
                                            @error('insurance_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>{{ translate('Other Charges') }}</label>
                                            <input type="number" min="0" step="0.001" class="form-control" name="other_charges_amount" value="{{ old('other_charges_amount', $order->other_charges_amount ?? 0) }}">
                                            @error('other_charges_amount') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group mb-0">
                                    <label>{{ translate('CR/DB Adjustment') }}</label>
                                    <input type="number" step="0.001" class="form-control" name="cr_db_adjustment" value="{{ old('cr_db_adjustment', $order->cr_db_adjustment ?? 0) }}">
                                    @error('cr_db_adjustment') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-payment">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Payment') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-payment" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-payment" class="p-3">
                                <div class="form-group">
                                    <label>{{ translate('Payment Terms') }}</label>
                                    <select class="form-control aiz-selectpicker js-payment-term-select" name="payment_type" id="edit-payment-terms" data-live-search="true" data-term-kind="payment" data-detail-target="edit-payment-terms-detail">
                                        <option value="">{{ translate('Select Payment Terms') }}</option>
                                        @foreach(\App\Support\InvoiceType::paymentTerms($invoiceType) as $value => $label)
                                            <option value="{{ $value }}" @selected(old('payment_type', $order->payment_type) === $value)>{{ translate($label) }}</option>
                                        @endforeach
                                    </select>
                                    @if($invoiceType === \App\Support\InvoiceType::INTERNATIONAL)
                                        <div class="selected-location-hover term-detail d-none mb-2" id="edit-payment-terms-detail" tabindex="0">
                                            <div class="selected-location-name">
                                                <i class="las la-info-circle mr-1"></i><span></span>
                                            </div>
                                            <div class="selected-location-card"></div>
                                        </div>
                                    @endif
                                    @error('payment_type') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                <div class="form-group mb-0">
                                    <label>{{ translate('Additional Info') }}</label>
                                    <textarea class="form-control" name="additional_info" rows="3">{{ old('additional_info', $order->additional_info) }}</textarea>
                                    @error('additional_info') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="order-section-card" id="edit-card-additional-details">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Additional Details') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-additional-details" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-additional-details" class="p-3">
                                <div class="form-group">
                                    <label>{{ translate('Sales Executive Name') }}</label>
                                    <select class="form-control aiz-selectpicker" name="sales_executive_id" data-live-search="true">
                                        <option value="">{{ translate('Select Sales Executive') }}</option>
                                        @foreach($salesPeople as $staff)
                                            <option value="{{ $staff->user_id }}" @selected((string) old('sales_executive_id', $order->sales_executive_id ?: $order->sales_person_id) === (string) $staff->user_id)>
                                                {{ optional($staff->user)->name }}{{ $staff->designation ? ' - ' . $staff->designation : '' }}{{ !$staff->status ? ' (' . translate('Inactive') . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>{{ translate('Sales Man Code') }}</label>
                                    <input type="text" class="form-control" value="{{ $order->sales_man_code ?: optional(optional($order->user)->user_details)->salesman }}" readonly>
                                </div>

                                <div id="edit-staff-handling-fields">
                                    @foreach([
                                        ['name' => 'packed_by', 'label' => 'Packed By', 'staff' => $packedStaff],
                                        ['name' => 'checked_by', 'label' => 'Checked By', 'staff' => $checkedStaff],
                                        ['name' => 'billing_by', 'label' => 'Billing By', 'staff' => $billingStaff],
                                    ] as $staffField)
                                        <div class="form-group">
                                            <label>{{ translate($staffField['label']) }}</label>
                                            <select class="form-control aiz-selectpicker" name="{{ $staffField['name'] }}" data-live-search="true">
                                                <option value="">{{ translate('Select Staff') }}</option>
                                                @foreach($staffField['staff'] as $staff)
                                                    <option value="{{ $staff->user_id }}" @selected((string) old($staffField['name'], $order->{$staffField['name']}) === (string) $staff->user_id)>
                                                        {{ optional($staff->user)->name }}{{ $staff->designation ? ' - ' . $staff->designation : '' }}{{ !$staff->status ? ' (' . translate('Inactive') . ')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                            @error($staffField['name']) <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-po-details">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('P.O. Details') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-po-details" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-po-details" class="p-3">
                                <div class="row gutters-10">
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label>{{ translate('P.O. No.') }}</label>
                                            <input type="text" class="form-control" name="po_number" value="{{ old('po_number', $order->po_number) }}">
                                            @error('po_number') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label>{{ translate('P.O. Date') }}</label>
                                            <input type="date" class="form-control" name="po_date" value="{{ old('po_date', optional($order->po_date)->format('Y-m-d')) }}">
                                            @error('po_date') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-weight-dimension">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Weight & Dimension') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-weight-dimension" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-weight-dimension" class="p-3">
                                <div class="row gutters-10">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>{{ translate('Total Cases') }}</label>
                                            <input type="number" min="0" class="form-control" name="cases" value="{{ old('cases', $order->cases) }}">
                                            @error('cases') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>{{ translate('Net Weight (KG)') }}</label>
                                            <input type="number" min="0" step="0.000001" class="form-control" name="net_weight_kg" value="{{ old('net_weight_kg', $order->net_weight_kg) }}">
                                            @error('net_weight_kg') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>{{ translate('Gross Weight (KG)') }}</label>
                                            <input type="number" min="0" step="0.000001" class="form-control" name="gross_weight_kg" value="{{ old('gross_weight_kg', $order->gross_weight_kg) }}">
                                            @error('gross_weight_kg') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label>{{ translate('Total Volume / CBM') }}</label>
                                            <input type="number" min="0" step="0.000001" class="form-control" name="total_volume_cbm" value="{{ old('total_volume_cbm', $order->total_volume_cbm) }}">
                                            @error('total_volume_cbm') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>
                                <p class="text-muted small">{{ translate('The invoice calculates net weight and CBM from piece weight and size when those are set.') }}</p>

                                <div class="form-group">
                                    <label>{{ translate('Weight (Gram)') }}</label>
                                    <input type="number" min="0" step="0.001" class="form-control" name="weight_grams"
                                        id="edit-weight-grams" value="{{ old('weight_grams', $order->weight_grams) }}">
                                    <small class="apple-green-highlight mt-1" id="edit-weight-kg-display">0 KG</small>
                                    @error('weight_grams') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>

                                <div class="form-group">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <label class="mb-0">{{ translate('Dimensions (CM)') }}</label>
                                        <button type="button" class="btn btn-xs btn-soft-primary" id="edit-add-more-case-btn">
                                            <i class="las la-plus"></i> {{ translate('Add More') }}
                                        </button>
                                    </div>
                                    <div class="dimension-inputs">
                                        <input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input" id="edit-length-cm" name="length_cm"
                                            value="{{ old('length_cm', $order->length_cm) }}" placeholder="{{ translate('Length') }}">
                                        <span class="dimension-separator">×</span>
                                        <input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input" id="edit-width-cm" name="width_cm"
                                            value="{{ old('width_cm', $order->width_cm) }}" placeholder="{{ translate('Width') }}">
                                        <span class="dimension-separator">×</span>
                                        <input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input" id="edit-height-cm" name="height_cm"
                                            value="{{ old('height_cm', $order->height_cm) }}" placeholder="{{ translate('Height') }}">
                                        <span class="dimension-separator">CM</span>
                                    </div>
                                    <small class="text-muted d-block mt-1" id="edit-manual-cbm-display">0.000000 CBM</small>
                                    <div id="edit-extra-case-dimensions-list" class="mt-2">
                                        @foreach ($extraPackingCases as $caseIdx => $extraCase)
                                            <div class="extra-case-row mt-2">
                                                <div class="dimension-inputs">
                                                    <input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input extra-case-length" name="extra_cases[{{ $caseIdx }}][length_cm]" value="{{ $extraCase['length_cm'] ?? ($extraCase['length'] ?? '') }}" placeholder="{{ translate('Length') }}">
                                                    <span class="dimension-separator">×</span>
                                                    <input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input extra-case-width" name="extra_cases[{{ $caseIdx }}][width_cm]" value="{{ $extraCase['width_cm'] ?? ($extraCase['width'] ?? '') }}" placeholder="{{ translate('Width') }}">
                                                    <span class="dimension-separator">×</span>
                                                    <input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input extra-case-height" name="extra_cases[{{ $caseIdx }}][height_cm]" value="{{ $extraCase['height_cm'] ?? ($extraCase['height'] ?? '') }}" placeholder="{{ translate('Height') }}">
                                                    <button type="button" class="btn btn-xs btn-soft-danger remove-edit-extra-case-btn" aria-label="{{ translate('Remove') }}">&times;</button>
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
                                    <input type="text" class="form-control" id="edit-all-dimensions-total-cbm" value="0.000000 CBM" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-dispatched-details">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Dispatched Details') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-dispatched-details" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-dispatched-details" class="p-3">
                                <div class="form-group">
                                    <label>{{ translate('LR / GR / Doc / Vehicle / AWB No.') }} <span class="text-danger dispatch-required-star {{ $requireDispatchFieldsOnEdit ? '' : 'd-none' }}">*</span></label>
                                    <input type="text" class="form-control" name="lr_number" id="edit-lr-number" value="{{ old('lr_number', $order->lr_number) }}">
                                    @error('lr_number') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>

                                <div class="form-group">
                                    <label>{{ translate('LR Date') }} <span class="text-danger dispatch-required-star {{ $requireDispatchFieldsOnEdit ? '' : 'd-none' }}">*</span></label>
                                    <input type="date" class="form-control" name="lr_date" id="edit-lr-date" value="{{ old('lr_date', optional($order->lr_date)->format('Y-m-d')) }}">
                                    @error('lr_date') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>

                                <div class="form-group">
                                    <label>{{ translate('Carrier Pvt. Mark') }} <span class="text-danger dispatch-required-star {{ $requireDispatchFieldsOnEdit ? '' : 'd-none' }}">*</span></label>
                                    <input type="text" class="form-control" name="pm_accountant_name" id="edit-pm-accountant-name" value="{{ old('pm_accountant_name', $order->pm_accountant_name ?? '') }}">
                                    @error('pm_accountant_name') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>

                                <div class="form-group">
                                    <label>{{ translate('Consignee Copy') }}</label>
                                    <select class="form-control" name="consignee_copy_status" id="edit-consignee-copy-status">
                                        <option value="attached" @selected(old('consignee_copy_status', $order->consignee_copy_status ?: ($hasExistingConsigneeCopy ? 'attached' : 'not_attached')) === 'attached')>{{ translate('Attached') }}</option>
                                        <option value="not_attached" @selected(old('consignee_copy_status', $order->consignee_copy_status ?: ($hasExistingConsigneeCopy ? 'attached' : 'not_attached')) === 'not_attached')>{{ translate('Not Attached') }}</option>
                                    </select>
                                    @error('consignee_copy_status') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                <div class="form-group" id="edit-consignee-files-wrap">
                                    <label>{{ translate('LR / Consignee Copy Files') }}</label>
                                    <input type="file" class="form-control multi-file-input" name="cc_attachments[]" id="edit-cc-attachments" multiple
                                        accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv" data-list="#edit-cc-attachment-names">
                                    <div class="selected-file-list mt-1" id="edit-cc-attachment-names">
                                        <span class="text-muted">{{ translate('No files selected') }}</span>
                                    </div>
                                    @error('cc_attachments') <div class="text-danger small">{{ $message }}</div> @enderror
                                    @if($hasExistingConsigneeCopy)
                                        <small class="text-success d-block mt-1">{{ translate('An existing consignee copy is already stored.') }}</small>
                                    @endif
                                </div>

                                <div class="form-group">
                                    <label>{{ translate('Attached File Name') }} <span class="text-danger dispatch-required-star {{ $requireDispatchFieldsOnEdit ? '' : 'd-none' }}">*</span></label>
                                    <input type="text" class="form-control" name="attached_file_name" id="edit-attached-file-name" value="{{ old('attached_file_name', $order->attached_file_name) }}">
                                    @error('attached_file_name') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>

                                @if($order->attachments->isNotEmpty())
                                    <div class="form-group">
                                        <label>{{ translate('Existing Attachments') }}</label>
                                        @foreach($order->attachments as $attachment)
                                            <div class="existing-attachment-row">
                                                <div class="text-truncate">
                                                    <span class="badge badge-soft-secondary mr-1">
                                                        {{ $attachment->category === 'consignee_copy' ? translate('Consignee Copy') : translate('Order Attachment') }}
                                                    </span>
                                                    <a href="{{ asset('storage/' . $attachment->path) }}" target="_blank" rel="noopener">
                                                        {{ $attachment->original_name }}
                                                    </a>
                                                </div>
                                                <button type="button" class="btn btn-xs btn-soft-danger delete-existing-attachment"
                                                    data-url="{{ route('orders.attachments.destroy', [$order, $attachment]) }}"
                                                    data-name="{{ $attachment->original_name }}">
                                                    <i class="las la-trash"></i>
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="form-group mb-0">
                                    <label>{{ translate('Attachment Option') }} <span class="text-danger dispatch-required-star {{ $requireDispatchFieldsOnEdit && !$hasExistingOrderAttachments ? '' : 'd-none' }}">*</span></label>
                                    <input type="file" class="form-control multi-file-input" name="order_attachments[]" id="edit-order-attachments" multiple
                                        accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv" data-list="#edit-order-attachment-names">
                                    <div class="selected-file-list mt-1" id="edit-order-attachment-names">
                                        <span class="text-muted">{{ translate('No files selected') }}</span>
                                    </div>
                                    @error('order_attachments') <div class="text-danger small">{{ $message }}</div> @enderror
                                    @if($hasExistingOrderAttachments)
                                        <small class="text-success d-block mt-1">{{ translate('Existing order attachments are already stored.') }}</small>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-ewb-details">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('EWB Details') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-ewb-details" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-ewb-details" class="p-3">
                                <div class="row gutters-10">
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label>{{ translate('EWB No.') }}</label>
                                            <input type="text" class="form-control" name="eway_bill_number" value="{{ old('eway_bill_number', $order->eway_bill_number ?? '') }}">
                                            @error('eway_bill_number') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-0">
                                            <label>{{ translate('EWB Date') }}</label>
                                            <input type="date" class="form-control" name="eway_bill_date" value="{{ old('eway_bill_date', !empty($order->eway_bill_date) ? \Carbon\Carbon::parse($order->eway_bill_date)->format('Y-m-d') : '') }}">
                                            @error('eway_bill_date') <div class="text-danger small">{{ $message }}</div> @enderror
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="order-section-card" id="edit-card-discounts">
                            <div class="order-section-header">
                                <span class="order-section-title">{{ translate('Discounts') }}</span>
                                <label class="aiz-switch aiz-switch-success mb-0">
                                    <input type="checkbox" class="js-edit-section-toggle" data-target="#edit-section-discounts" checked>
                                    <span class="slider round"></span>
                                </label>
                            </div>
                            <div id="edit-section-discounts" class="p-3">
                                {{-- One field per discount; a view-only one shows only when this order has it. --}}
                                @if ($discountBreakdown['productwise'] > 0)
                                    <div class="form-group" id="edit-discount-productwise">
                                        <label>{{ translate('Productwise Discount') }}</label>
                                        <input type="text" class="form-control" value="{{ number_format($discountBreakdown['productwise'], 3, '.', '') }}" readonly>
                                    </div>
                                @endif
                                @if ($discountBreakdown['batchwise'] > 0)
                                    <div class="form-group" id="edit-discount-batchwise">
                                        <label>{{ translate('Batchwise Discount') }}</label>
                                        <input type="text" class="form-control" value="{{ number_format($discountBreakdown['batchwise'], 3, '.', '') }}" readonly>
                                    </div>
                                @endif
                                <div class="form-group {{ $discountBreakdown['coupon'] > 0 || $discountBreakdown['additional'] > 0 ? '' : 'mb-0' }}" id="edit-discount-amountwise">
                                    <label>{{ translate('Amountwise Discount') }}</label>
                                    <input type="number" min="0" step="0.001" class="form-control" name="amountwise_discount" value="{{ old('amountwise_discount', $order->amountwise_discount ?? 0) }}">
                                    @error('amountwise_discount') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                @if ($discountBreakdown['coupon'] > 0)
                                    <div class="form-group mb-0" id="edit-discount-coupon">
                                        <label>{{ translate('Coupon Discount') }}</label>
                                        <input type="text" class="form-control" value="{{ number_format($discountBreakdown['coupon'], 3, '.', '') }}" readonly>
                                        <small class="text-muted">{{ translate('Coupon Code') }}: {{ $order->coupon_code }}</small>
                                    </div>
                                @endif
                                @if ($discountBreakdown['additional'] > 0)
                                    <div class="form-group mb-0" id="edit-discount-additional">
                                        <label>{{ translate('Additional Discount') }}</label>
                                        <input type="text" class="form-control" value="{{ number_format($discountBreakdown['additional'], 3, '.', '') }}" readonly>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">{{ translate('Update Order') }}</button>
            </form>
        </div>
    </div>
@endsection

@section('script')
    <script>
        (function () {
            var shippingChoice = @json($shippingChoice);
            var hasExistingConsigneeCopy = @json($hasExistingConsigneeCopy);
            var courierRatesUrl = @json(route('orders.create.courier_rates'));
            var orderId = @json($order->id);
            var csrf = @json(csrf_token());
            var airCargoTypes = @json(\App\Support\ShippingPath::AIR_CARGO_TYPES);
            @php
                $bookedToOptionPayload = $bookedToOptions->map(function ($option) {
                    return [
                        'id' => (string) $option->id,
                        'transport_id' => (string) $option->transport_id,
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

            var internationalTermDetails = @json(\App\Support\InvoiceType::internationalTermDetails());

            function renderInternationalTermDetail($select) {
                if (!$select || !$select.length || !$select.data('detail-target')) {
                    return;
                }
                var kind = $select.data('term-kind');
                var rows = ((internationalTermDetails[kind] || {})[$select.val()]) || [];
                var $detail = $('#' + $select.data('detail-target'));
                if (!$detail.length || !rows.length) {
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

            function loadCourierServices() {
                if (shippingChoice !== 'courier' || !$('#edit-courier-provider').length) {
                    return;
                }

                var providerId = $('#edit-courier-provider').val();
                var $service = $('#edit-courier-service');
                var selected = String($service.data('selected') || $service.val() || '');
                var $message = $('#edit-courier-service-message')
                    .removeClass('text-danger')
                    .addClass('text-muted')
                    .text('');

                if (!providerId) {
                    $service.html('<option value="">{{ translate('Select provider to load services') }}</option>').prop('disabled', true);
                    return;
                }

                $service.html('<option value="">{{ translate('Loading services...') }}</option>').prop('disabled', true);
                $.ajax({
                    url: courierRatesUrl,
                    method: 'POST',
                    dataType: 'json',
                    headers: {'X-CSRF-TOKEN': csrf},
                    data: {
                        order_id: orderId,
                        shipping_method_id: providerId,
                        payment_type: $('select[name="payment_type"]').val(),
                        weight_grams: $('input[name="weight_grams"]').val(),
                        length_cm: $('input[name="length_cm"]').val(),
                        width_cm: $('input[name="width_cm"]').val(),
                        height_cm: $('input[name="height_cm"]').val()
                    }
                }).done(function (response) {
                    var services = response && response.success && Array.isArray(response.data) ? response.data : [];
                    $service.empty().append('<option value="">{{ translate('Select Courier Service') }}</option>');
                    services.forEach(function (service, index) {
                        var value = String(service.carrier_id || service.id || index);
                        var price = service.price === null || service.price === undefined
                            ? ''
                            : ' - ' + Number(service.price || 0).toFixed(3);
                        $service.append('<option value="' + escapeHtml(value) + '">' + escapeHtml(service.name || '{{ translate('Courier Service') }}') + price + '</option>');
                    });
                    $service.prop('disabled', !services.length);
                    if (selected && services.some(function (service, index) {
                        return String(service.carrier_id || service.id || index) === selected;
                    })) {
                        $service.val(selected);
                    }
                    if (!services.length) {
                        $message.removeClass('text-muted').addClass('text-danger')
                            .text((response && response.message) || '{{ translate('No courier services are available.') }}');
                    }
                }).fail(function (xhr) {
                    var message = xhr.responseJSON && xhr.responseJSON.message
                        ? xhr.responseJSON.message
                        : '{{ translate('Unable to load courier services.') }}';
                    $service.html('<option value="">{{ translate('No services available') }}</option>').prop('disabled', true);
                    $message.removeClass('text-muted').addClass('text-danger').text(message);
                });
            }

            function renderSelectedFiles(input) {
                var $input = $(input);
                var $list = $($input.data('list')).empty();
                var files = Array.prototype.slice.call(input.files || []);
                if (!files.length) {
                    $list.html('<span class="text-muted">{{ translate('No files selected') }}</span>');
                    return;
                }
                files.forEach(function (file, index) {
                    $list.append('<div class="selected-file-chip"><span class="text-truncate">' + escapeHtml(file.name) + '</span>'
                        + '<button type="button" class="btn btn-xs btn-soft-danger remove-selected-file" data-input="' + input.id + '" data-index="' + index + '" aria-label="{{ translate('Remove file') }}">&times;</button></div>');
                });
            }

            function syncConsigneeCopy() {
                var attached = $('#edit-consignee-copy-status').val() === 'attached';
                $('#edit-consignee-files-wrap').toggleClass('d-none', !attached);
                $('#edit-cc-attachments').prop('required', attached && !hasExistingConsigneeCopy);
            }

            function syncShippingCost() {
                var freeShipping = $('#edit-shipping-cost-type').val() === 'free_shipping';
                $('#edit-free-shipping').val(freeShipping ? 1 : 0);
                $('#edit-sell-amount-wrap').toggleClass('d-none', freeShipping);
                $('#edit-sell-amount').prop('disabled', freeShipping).prop('required', !freeShipping);
            }

            function updateWeightDisplay() {
                var grams = Number($('#edit-weight-grams').val());
                var kilograms = Number.isFinite(grams) && grams >= 0 ? grams / 1000 : 0;
                $('#edit-weight-kg-display').text((Math.round(kilograms * 1000000) / 1000000) + ' KG');
            }

            function updateEditManualCbm() {
                var cbm = ((Number($('#edit-length-cm').val()) || 0) * (Number($('#edit-width-cm').val()) || 0) * (Number($('#edit-height-cm').val()) || 0)) / 1000000;
                $('#edit-manual-cbm-display').text(cbm.toFixed(6) + ' CBM');
                var totalCbm = cbm;
                $('#edit-extra-case-dimensions-list .extra-case-row').each(function () {
                    var $row = $(this);
                    var rowCbm = ((Number($row.find('.extra-case-length').val()) || 0)
                        * (Number($row.find('.extra-case-width').val()) || 0)
                        * (Number($row.find('.extra-case-height').val()) || 0)) / 1000000;
                    $row.find('.extra-case-cbm-label').text(rowCbm.toFixed(6) + ' CBM');
                    totalCbm += rowCbm;
                });
                $('#edit-all-dimensions-total-cbm').val(totalCbm.toFixed(6) + ' CBM');
            }

            function currentEditCanonicalDocType() {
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

            function syncEditSectionSwitch($checkbox) {
                var targetSelector = $checkbox.data('target');
                var $target = $(targetSelector);
                if (!$target.length) return;
                var isOn = $checkbox.is(':checked') && !$target.closest('.order-section-card').hasClass('d-none');
                $target.toggleClass('d-none', !$checkbox.is(':checked'));
                $target.find(':input').prop('disabled', !isOn);
                if ($.fn.selectpicker) {
                    $target.find('.aiz-selectpicker').selectpicker('refresh');
                }
            }

            // Per invoice type: stock (none / plus / minus), number box title and the two field groups.
            var documentTypeRules = @json(\App\Support\DocumentType::screenRules());
            var isDispatchedDelivery = @json($isDispatchedDelivery);
            var hasExistingOrderAttachments = @json($hasExistingOrderAttachments);

            function syncEditDocumentTypeRules() {
                var docType = currentEditCanonicalDocType();
                // Performa and Order, and on the purchase side Inquiry, Counter Offer, Quotation and Purchase Order.
                var isPerformaOrOrder = documentTypeRules.beforeGoods.indexOf(docType) !== -1;
                // Sales, Bill Of Supply and Sales Return, and on the purchase side Purchase Invoice and Purchase Return.
                var isSalesBosReturn = documentTypeRules.goods.indexOf(docType) !== -1;
                var requireDispatch = isDispatchedDelivery && isSalesBosReturn;

                var numberHeadings = documentTypeRules.numberHeadings;
                var useShortDate = Boolean(numberHeadings[docType]);
                $('#edit-order-no-heading').text(numberHeadings[docType] || '{{ translate('Order No.') }}');
                $('#edit-order-date-heading').text(useShortDate ? '{{ translate('Date') }}' : '{{ translate('Order Date') }}');
                $('#edit-order-time-heading').text(useShortDate ? '{{ translate('Time') }}' : '{{ translate('Order Time') }}');

                $('#edit-reverse-charge-wrap').toggleClass('d-none', isPerformaOrOrder)
                    .find(':input').prop('disabled', isPerformaOrOrder);

                $('#edit-staff-handling-fields').toggleClass('d-none', isPerformaOrOrder)
                    .find(':input').prop('disabled', isPerformaOrOrder || !$('#edit-section-additional-details').is(':visible'));
                if ($.fn.selectpicker) {
                    $('#edit-staff-handling-fields .aiz-selectpicker').selectpicker('refresh');
                }

                var $ewbCard = $('#edit-card-ewb-details');
                $ewbCard.toggleClass('d-none', isPerformaOrOrder);
                syncEditSectionSwitch($ewbCard.find('.js-edit-section-toggle'));

                var $dispatchedCard = $('#edit-card-dispatched-details');
                $dispatchedCard.toggleClass('d-none', isPerformaOrOrder);
                syncEditSectionSwitch($dispatchedCard.find('.js-edit-section-toggle'));

                $('.dispatch-required-star').toggleClass('d-none', !requireDispatch);
                var dispatchSectionVisible = !isPerformaOrOrder && $('#edit-section-dispatched-details').is(':visible');
                $('#edit-lr-number,#edit-lr-date,#edit-pm-accountant-name,#edit-attached-file-name')
                    .prop('required', requireDispatch && dispatchSectionVisible);
                $('#edit-order-attachments')
                    .prop('required', requireDispatch && dispatchSectionVisible && !hasExistingOrderAttachments);
            }

            function filterBookedTo() {
                if (shippingChoice !== 'transport') {
                    return;
                }
                fillEditBookedLocation($('#edit-booked-from-id'), '{{ translate('Select Source (From)') }}');
                fillEditBookedLocation($('#edit-booked-to-id'), '{{ translate('Select Booked To') }}');
            }

            function isOtherValue(value) {
                return String(value) === 'other';
            }

            function syncOtherEnter($select) {
                var $input = $select.siblings('.other-enter-input');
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

            function renderBookedBranchDetail($select) {
                if (!$select.length || $select.attr('id') !== 'edit-booked-to-id') {
                    return;
                }
                var $detail = $('#edit-booked-to-detail');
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

            function fillEditBookedLocation($select, readyPlaceholder) {
                if (!$select.length) {
                    return;
                }
                var transportId = String($('#edit-transport-id').val() || '');
                var transportIsOther = isOtherValue(transportId);
                var hasTransport = transportIsOther || Number(transportId) > 0;
                var selected = String($select.data('selected') || $select.val() || '');
                var matches = transportIsOther ? [] : bookedToOptions.filter(function (option) {
                    return String(option.transport_id) === transportId;
                });
                $select.empty();
                $select.append('<option value="">' + (hasTransport ? readyPlaceholder : '{{ translate('Select transport first') }}') + '</option>');
                matches.forEach(function (option) {
                    $select.append('<option value="' + option.id + '">' + escapeHtml(option.name) + '</option>');
                });
                if (hasTransport) {
                    appendOtherOption($select);
                }
                $select.prop('disabled', !hasTransport);
                if (isOtherValue(selected) || (selected && matches.some(function (option) { return String(option.id) === selected; }))) {
                    $select.val(selected);
                } else if (selected) {
                    $select.val('');
                }
                $select.data('selected', $select.val() || '');
                syncOtherEnter($select);
                renderBookedBranchDetail($select);
            }

            function syncSurfaceMode() {
                var mode = $('#edit-fod-mode').val();
                var $select = $('#edit-transport-surface-mode');
                if (!$select.length) {
                    return;
                }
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
                $('#edit-surface-mode-label').text(label);
                $select.empty();
                options.forEach(function (option) {
                    $select.append($('<option></option>').val(option.value).text(option.label));
                });
                if (options.some(function (option) { return option.value === current; })) {
                    $select.val(current);
                } else {
                    $select.val(options[0] ? options[0].value : '');
                }
                $select.data('old', $select.val());
                $select.prop('disabled', false);
                $('#edit-transport-surface-mode-wrap').removeClass('d-none');
            }

            function syncPortLogistics() {
                if (shippingChoice === 'local') {
                    return;
                }
                var mode = $('#edit-fod-mode').val();
                var usesPorts = mode === 'sea' || mode === 'air';
                $('#edit-port-logistics-wrap').toggleClass('d-none', !usesPorts);
                $('#edit-sea-logistics-fields').toggleClass('d-none', mode !== 'sea');
                $('#edit-air-logistics-fields').toggleClass('d-none', mode !== 'air');
                $('#edit-loading-location-type').val(usesPorts ? mode : '');
                $('#edit-discharge-location-type').val(usesPorts ? mode : '');
                $('#edit-loading-sea-port-id, #edit-discharge-sea-port-id').prop('disabled', mode !== 'sea');
                $('#edit-loading-airport-id, #edit-discharge-airport-id').prop('disabled', mode !== 'air');
            }

            $('#edit-consignee-copy-status').on('change', syncConsigneeCopy);
            $('#edit-shipping-cost-type').on('change', syncShippingCost);
            $('#edit-weight-grams').on('input change', updateWeightDisplay);
            $(document).on('input change', '.js-edit-case-dim-input', updateEditManualCbm);
            var nextEditExtraCaseIdx = $('#edit-extra-case-dimensions-list .extra-case-row').length;
            $('#edit-add-more-case-btn').on('click', function () {
                var idx = nextEditExtraCaseIdx++;
                $('#edit-extra-case-dimensions-list').append(
                    '<div class="extra-case-row mt-2">'
                    + '<div class="dimension-inputs">'
                    + '<input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input extra-case-length" name="extra_cases[' + idx + '][length_cm]" placeholder="{{ translate('Length') }}">'
                    + '<span class="dimension-separator">×</span>'
                    + '<input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input extra-case-width" name="extra_cases[' + idx + '][width_cm]" placeholder="{{ translate('Width') }}">'
                    + '<span class="dimension-separator">×</span>'
                    + '<input type="number" min="0" step="0.01" class="form-control js-edit-case-dim-input extra-case-height" name="extra_cases[' + idx + '][height_cm]" placeholder="{{ translate('Height') }}">'
                    + '<button type="button" class="btn btn-xs btn-soft-danger remove-edit-extra-case-btn" aria-label="{{ translate('Remove') }}">&times;</button>'
                    + '</div>'
                    + '<small class="text-muted d-block mt-1 extra-case-cbm-label">0.000000 CBM</small>'
                    + '</div>'
                );
                updateEditManualCbm();
            });
            $(document).on('click', '.remove-edit-extra-case-btn', function () {
                $(this).closest('.extra-case-row').remove();
                updateEditManualCbm();
            });
            $(document).on('change', '.js-edit-section-toggle', function () {
                syncEditSectionSwitch($(this));
                syncEditDocumentTypeRules();
            });
            $('#document-type,#document-type-custom').on('input change', syncEditDocumentTypeRules);
            $('#edit-transport-id').on('change', function () {
                syncOtherEnter($(this));
                filterBookedTo();
            });
            $(document).on('change', '.js-other-select', function () {
                syncOtherEnter($(this));
            });
            $('#edit-booked-to-id,#edit-booked-from-id').on('change', function () {
                $(this).data('selected', $(this).val() || '');
                renderBookedBranchDetail($(this));
            });
            $('#edit-order-form').on('submit', function (event) {
                if (shippingChoice === 'transport' && isOtherValue($('#edit-transport-id').val()) && !$.trim($('input[name="transport_name"]').val())) {
                    event.preventDefault();
                    alert('{{ translate('Please enter a transport name.') }}');
                    return;
                }
                if (shippingChoice === 'local') {
                    var partnerValue = $('select[name="local_delivery_partner_id"]').val();
                    if (isOtherValue(partnerValue) && !$.trim($('input[name="local_delivery_partner_name"]').val())) {
                        event.preventDefault();
                        alert('{{ translate('Please enter a partner name.') }}');
                        return;
                    }
                }
                $('.js-other-select').each(function () {
                    if (isOtherValue($(this).val())) {
                        $(this).val('');
                    }
                });
            });
            $('#edit-fod-mode').on('change', function () {
                if (shippingChoice === 'local' && $(this).val() !== 'surface') {
                    $(this).val('surface');
                }
                syncSurfaceMode();
                syncPortLogistics();
            });
            $('#edit-transport-surface-mode').on('change', function () {
                $(this).data('old', $(this).val() || '');
            });
            $('#edit-courier-provider').on('change', function () {
                $('#edit-courier-service').data('selected', '');
                loadCourierServices();
            });
            $('#edit-load-courier-services').on('click', loadCourierServices);
            $('#edit-courier-service').on('change', function () {
                $(this).data('selected', $(this).val() || '');
            });
            $('.multi-file-input').on('change', function () {
                renderSelectedFiles(this);
            });
            $(document).on('click', '.remove-selected-file', function () {
                var input = document.getElementById($(this).data('input'));
                if (!input) {
                    return;
                }
                var files = Array.prototype.slice.call(input.files || []);
                var removeIndex = Number($(this).data('index'));
                if (Number.isNaN(removeIndex) || !files.length) {
                    return;
                }
                var nextFiles = new DataTransfer();
                files.forEach(function (file, index) {
                    if (index !== removeIndex) {
                        nextFiles.items.add(file);
                    }
                });
                input.files = nextFiles.files;
                renderSelectedFiles(input);
                syncConsigneeCopy();
            });
            $(document).on('click', '.delete-existing-attachment', function () {
                var url = $(this).data('url');
                var name = $(this).data('name') || '';
                if (!url || !window.confirm('{{ translate('Delete this attachment?') }}' + (name ? '\n' + name : ''))) {
                    return;
                }
                $('<form method="POST"></form>')
                    .attr('action', url)
                    .append($('<input type="hidden" name="_token">').val(csrf))
                    .append($('<input type="hidden" name="_method" value="DELETE">'))
                    .appendTo(document.body)
                    .trigger('submit');
            });

            syncConsigneeCopy();
            syncShippingCost();
            updateWeightDisplay();
            updateEditManualCbm();
            filterBookedTo();
            $('.js-other-select').each(function () {
                syncOtherEnter($(this));
            });
            syncSurfaceMode();
            syncPortLogistics();
            syncEditDocumentTypeRules();
            $('#edit-terms-of-delivery, #edit-payment-terms').on('change', function () {
                renderInternationalTermDetail($(this));
            });
            $(document).on('click', '.term-detail .selected-location-name', function (event) {
                event.preventDefault();
                var $detail = $(this).closest('.term-detail');
                $detail.toggleClass('is-open');
                $(this).attr('aria-expanded', $detail.hasClass('is-open') ? 'true' : 'false');
            });
            renderInternationalTermDetail($('#edit-terms-of-delivery'));
            renderInternationalTermDetail($('#edit-payment-terms'));
        })();
    </script>
@endsection
