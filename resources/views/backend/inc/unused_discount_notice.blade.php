@unless (legacy_discounts_apply())
    <div class="alert alert-warning">
        {{ translate('Discounts entered here are saved but do not change any price. Use Discount Master.') }}
        @can('view_all_discount_masters')
            <a href="{{ route('discount_masters.index') }}" class="alert-link">{{ translate('Open Discount Master') }}</a>
        @endcan
    </div>
@endunless
