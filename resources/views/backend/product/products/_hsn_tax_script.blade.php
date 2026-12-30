<script type="text/javascript">
(function () {
    var lookupTimer = null;

    // One line under the HSN box: which master provides the tax, or that none does.
    function showCharged(row) {
        var provided = !!(row && row.found && row.source);
        var text = provided
            ? @json(translate('Tax provided by')) + ' ' + row.source + ': ' + row.display_tax_percent + '%'
            : @json(translate('Tax not provided by HSN Master or Tax Master'));
        $('#product_tax_charged').text(text).toggleClass('text-success', provided).toggleClass('text-danger', !provided);
    }

    function fillTaxMaster(row, overwriteHs) {
        showCharged(row);
        if (!row || !row.found) {
            $('#product_tax_type_display, #product_purchase_tax_percent_display, #product_sale_tax_percent_display, #product_tax_code_display').val('');
            $('#product_tax_description_display').text('');
            return;
        }
        if (overwriteHs || !$('#product_hs').val()) {
            $('#product_hs').val(row.hs_code || '');
        }
        $('#product_tax_type_display').val(row.kind_label || '');
        $('#product_purchase_tax_percent_display').val(row.tax_percent || '');
        $('#product_sale_tax_percent_display').val(row.display_tax_percent || '');
        $('#product_tax_code_display').val(row.tax_code || '');
        $('#product_tax_description_display').text(row.description || '');
    }

    function lookupHsn(overwriteHs) {
        var code = $('#product_hsn').val();
        if (!code) {
            fillTaxMaster(null, false);
            return;
        }
        $.get('{{ $lookupRoute ?? route('products.tax_master_lookup') }}', { hsn: code }).done(function (row) {
            if (code === $('#product_hsn').val()) { // a slower answer for an earlier code is ignored
                fillTaxMaster(row, overwriteHs);
            }
        });
    }

    $('#product_hsn').on('input', function () {
        clearTimeout(lookupTimer);
        lookupTimer = setTimeout(function () {
            lookupHsn(true);
        }, 300);
    });

    lookupHsn(false);
})();
</script>
