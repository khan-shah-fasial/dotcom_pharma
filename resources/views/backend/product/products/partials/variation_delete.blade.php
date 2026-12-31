{{--
    Inside of the box that asks before saved sizes are deleted (ProductController::variationDelete).
    Everything needed to decide is written out here, so nothing has to be remembered or looked up.
--}}
@php
    $go = $level ? $sizes->where('id', '!=', $level['keep'])->values() : $sizes;
    $keeps = $level ? $sizes->firstWhere('id', $level['keep']) : null;
    $used = $go->contains(fn ($size) => $size['uses'] !== []);
    $productName = $product->getTranslation('name');
    // Named one by one, so nobody has to work out which sizes are meant.
    $goShort = $go->take(5)->pluck('name')->implode(', ') . ($go->count() > 5 ? ' +' . ($go->count() - 5) . ' ' . translate('more') : '');
@endphp
<div class="modal-header">
    <h5 class="modal-title fs-17">
        @if ($level)
            {{ translate('Remove') }} “{{ $level['attribute'] }}” {{ translate('from') }} {{ $productName }}, {{ $level['stays'] }}?
        @else
            {{ translate('Delete') }} {{ $productName }}, {{ $goShort }}?
        @endif
    </h5>
    <button type="button" class="close" data-answer="cancel" aria-label="{{ translate('Go back') }}"><span aria-hidden="true">&times;</span></button>
</div>
<div class="modal-body vd-body" data-go="{{ $go->pluck('id')->toJson() }}" data-keep="{{ $level['keep'] ?? '' }}"
    data-label="{{ $level ? '“' . $level['attribute'] . '” ' . translate('under') . ' ' . $level['stays'] : $goShort }}" data-hide-label="{{ $goShort }}">
    @if ($level)
        <div class="vd-stays">
            <i class="las la-check-circle"></i>
            <div>
                <strong>{{ $level['stays'] }} {{ translate('stays') }}</strong>
                <div>
                    {{ translate('It keeps everything of') }} {{ $keeps['name'] }}:
                    {{ translate('SKU') }} {{ $keeps['sku'] ?: '—' }}, {{ number_format($keeps['pieces']) }} {{ translate('pieces in stock') }}, {{ translate('and all its discounts and other data') }}.
                </div>
            </div>
        </div>
    @endif

    @if ($go->isNotEmpty())
        <div class="vd-title">{{ $go->count() === 1 ? translate('This size will go') : translate('These sizes will go') }}</div>
        @foreach ($go as $size)
            <div class="vd-size">
                <div class="vd-size-head">
                    @if ($size['image'])
                        <img src="{{ uploaded_asset($size['image']) }}" alt="" onerror="this.remove()">
                    @endif
                    <div>
                        <div class="fw-700">{{ $productName }}</div>
                        <div class="fw-600">{{ $size['name'] }}</div>
                        <div class="text-muted">{{ translate('SKU') }} {{ $size['sku'] ?: '—' }} · {{ number_format($size['pieces']) }} {{ translate('pieces in stock') }}</div>
                    </div>
                </div>
                @if ($size['uses'] !== [])
                    <table class="vd-uses">
                        @foreach ($size['uses'] as $use)
                            <tr><th>{{ $use['place'] }}</th><td>{{ $use['detail'] }}</td></tr>
                        @endforeach
                    </table>
                @else
                    <div class="vd-none">{{ translate('Nothing else uses this size. It is safe to delete.') }}</div>
                @endif
            </div>
        @endforeach
    @endif

    @if ($used)
        <div class="vd-safe"><i class="las la-shield-alt"></i> <span>{{ translate('Deleting does not delete any of this data. It all stays where it is, and the masters show the size as Removed.') }}</span></div>
    @endif
    @if (!$level && $others !== [])
        <div class="vd-rest">{{ translate('Not touched') }}: {{ implode(', ', array_slice($others, 0, 6)) }}{{ count($others) > 6 ? ' +' . (count($others) - 6) . ' ' . translate('more') : '' }}</div>
    @endif
</div>
<div class="modal-footer vd-choices">
    @if ($used)
        <button type="button" class="vd-choice is-good" data-answer="hide">
            <strong>{{ translate('Hide') }} <span>{{ translate('Best choice') }}</span></strong>
            <small>{{ $go->count() === 1 ? translate('Customers stop seeing it. You keep everything and can show it again any time.') : translate('Customers stop seeing them. You keep everything and can show them again any time.') }}</small>
        </button>
    @endif
    <button type="button" class="vd-choice is-bad" data-answer="delete">
        <strong>{{ $level ? translate('Yes, remove') . ' “' . $level['attribute'] . '”' : translate('Delete') }}</strong>
        <small>
            @if ($level && $go->isEmpty())
                {{ translate('Only this level goes. No size and no data is lost.') }}
            @elseif ($used)
                {{ $go->count() === 1 ? translate('The size above leaves this product and the shop. Its discounts stop working. You can bring it back later.') : translate('The sizes above leave this product and the shop. Their discounts stop working. You can bring them back later.') }}
            @else
                {{ $go->count() === 1 ? translate('The size above leaves this product for good.') : translate('The sizes above leave this product for good.') }}
            @endif
        </small>
    </button>
    <button type="button" class="vd-choice" data-answer="cancel">
        <strong>{{ translate('Go back') }}</strong>
        <small>{{ translate('Nothing changes.') }}</small>
    </button>
</div>
