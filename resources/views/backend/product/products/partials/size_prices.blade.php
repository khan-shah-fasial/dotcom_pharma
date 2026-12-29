{{-- View only: prices are set per lot in Batch / Lot Master. --}}
@php
    $priceTable = $stock ? \App\Services\MasterPricing::priceTable($stock) : [];
    $hasPrices = collect($priceTable)->contains(fn ($row) => array_filter($row['prices']) !== []);
    $hasMrp = collect($priceTable)->contains(fn ($row) => $row['mrp'] !== null);
    $money = fn ($value) => $value === null ? '—' : single_price($value);
@endphp
<div class="border rounded p-3 mt-3 price-master-note">
    <h6 class="text-muted mb-2">
        {{ translate('Prices') }}
        <small>({{ translate('View only') }})</small>
    </h6>
    <p class="mb-2">
        {{ translate('Prices are set for each lot in Batch / Lot Master.') }}
        @can('view_all_batch_masters')
            <a href="{{ route('batch_masters.index', array_filter(['sku' => $stock->sku ?? null])) }}" target="_blank">{{ translate('Open Batch / Lot Master') }}</a>
        @endcan
    </p>
    @if ($hasPrices || $hasMrp)
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0 bg-white size-price-table">
                <thead>
                    <tr>
                        <th>{{ translate('Batch Code') }}</th>
                        <th class="text-right">{{ translate('MRP') }}</th>
                        @foreach (\App\Services\MasterPricing::PRICE_LISTS as $list)
                            <th class="text-right">{{ $roleLabels[$list] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($priceTable as $row)
                        <tr @if ($row['expired']) class="text-muted" @endif>
                            <td>
                                {{ $row['batch'] !== '' ? $row['batch'] : '—' }}
                                @if ($row['expired'])
                                    <span class="badge badge-inline badge-danger">{{ translate('Expired') }}</span>
                                @endif
                            </td>
                            <td class="text-right">{{ $money($row['mrp']) }}</td>
                            @foreach ($row['prices'] as $price)
                                <td class="text-right">{{ $money($price) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if (!$hasPrices)
        <div class="size-empty-note {{ $hasMrp ? 'mt-2' : '' }}">
            <i class="las la-tag"></i>
            <div>
                <strong>{{ translate('The master has not set prices for this variation yet.') }}</strong>
                <div class="text-muted">
                    @if (!$stock)
                        {{ translate('Save the product first, then add its lot and prices in Batch / Lot Master.') }}
                    @elseif ($priceTable === [])
                        {{ translate('It has no lot. Add a lot with its prices in Batch / Lot Master.') }}
                    @elseif ($hasMrp)
                        {{ translate('Only the MRP is saved. Add the price lists in Batch / Lot Master.') }}
                    @else
                        {{ translate('Its lots are saved without prices. Add them in Batch / Lot Master.') }}
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
