{{--
    Every Discount Master offer the customer looking at the page can get, for the size picked above.
    View only: MasterPricing and BillOffers decide what is charged. Needs $product.
--}}
@php
    $sizeOffers = \App\Services\MasterPricing::customerOffers($product);
    $offerIcons = ['productwise' => 'la-percent', 'batchwise' => 'la-layer-group', 'schemewise' => 'la-gift',
        'amount_wise' => 'la-receipt', 'couponwise' => 'la-ticket-alt', 'pointwise' => 'la-coins'];
@endphp
@if (array_filter($sizeOffers))
    <div class="size-offers-box mt-3" data-size-offers>
        <style>
            .size-offers-box { max-width: 520px; border: 1px solid #cfe8d5; border-radius: 8px; background: #f6fbf7; padding: 12px 14px; }
            .size-offers-box ul { list-style: none; margin: 0; padding: 0; }
            .size-offers-box li { display: flex; align-items: flex-start; padding: 7px 0; border-top: 1px solid #e1f0e5; }
            .size-offers-box li:first-child { border-top: 0; }
            .size-offers-box li i { color: #1b5e20; font-size: 20px; line-height: 1.1; margin-right: 10px; }
        </style>
        <div class="fs-14 fw-600 text-dark mb-1">{{ translate('Offers on this size') }}</div>
        @foreach ($sizeOffers as $stockId => $offers)
            @if ($offers !== [])
                <div data-offers-for="{{ $stockId }}" @if (!$loop->first) style="display:none" @endif>
                    <ul>
                        @foreach ($offers as $offer)
                            <li>
                                <i class="las {{ $offerIcons[$offer['kind']] ?? 'la-tag' }}" aria-hidden="true"></i>
                                <span>
                                    <span class="fs-14 fw-600 text-dark d-block">{{ $offer['text'] }}</span>
                                    <span class="fs-12 text-secondary d-block">{{ $offer['when'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if (collect($offers)->whereIn('kind', ['productwise', 'batchwise'])->count() > 1)
                        <div class="fs-12 text-secondary mt-1">{{ translate('Price discounts do not add up: you get the best one for your quantity.') }}</div>
                    @endif
                </div>
            @endif
        @endforeach
        <script type="text/javascript">
            (function () {
                // The popup's script runs outside its own markup, so find the box that is not set up yet.
                var box = document.querySelector('[data-size-offers]:not([data-ready])');
                box.setAttribute('data-ready', '1');
                var form = box.closest('form');
                function show(stockId) {
                    var any = false;
                    box.querySelectorAll('[data-offers-for]').forEach(function (list) {
                        var mine = list.getAttribute('data-offers-for') === String(stockId);
                        list.style.display = mine ? '' : 'none';
                        any = any || mine;
                    });
                    box.style.display = any ? '' : 'none';
                }
                var picked = form && form.querySelector('[name="product_stock_id"]');
                if (picked) show(picked.value);
                if (form) form.addEventListener('size-picked', function (event) { show(event.detail); });
            })();
        </script>
    </div>
@endif
