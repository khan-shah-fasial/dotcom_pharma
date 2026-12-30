<script type="text/javascript">
(function () {
    var lookupUrl = '{{ route('batch_masters.lookup.stocks') }}';
    var stockUrl = '{{ route('batch_masters.lookup.stock') }}';
    var revealUrl = '{{ route('batch_masters.reveal_rate') }}';
    var searchTimer = null;
    var lastPurchase = {};
    var isEdit = {{ isset($batch) && $batch ? 'true' : 'false' }};
    var showPurchaseRate = {{ !empty($showPurchaseRate) ? 'true' : 'false' }};
    var companyOptions = $('#batch-row-template .company-select').html() || '';

    function dash(value) {
        return (value === null || value === undefined || value === '') ? '—' : value;
    }

    function amount(qty, rate) {
        if (rate === null || rate === undefined || rate === '') {
            return '';
        }
        return (parseFloat(qty || 0) * parseFloat(rate)).toFixed(4);
    }

    function entryRows() {
        return $('#batch-rows-body tr.batch-entry-row, #live-lots-blocks tr.batch-entry-row');
    }

    function refreshAmounts() {
        entryRows().each(function () {
            var qty = $(this).find('.qty-input').val();
            var rate = $(this).find('.rate-input').val();
            $(this).find('.amount-output').val(amount(qty, rate));
        });
    }

    function renumber() {
        entryRows().each(function (index) {
            $(this).find('.sr-no').text(index + 1);
            $(this).find('[data-name]').each(function () {
                var key = $(this).attr('data-name');
                if (!key) {
                    return;
                }
                $(this).attr('name', 'rows[' + index + '][' + key + ']');
            });
        });
    }

    function purchaseMonth(dateValue) {
        if (!dateValue) {
            return '';
        }
        var text = String(dateValue).substring(0, 10);
        var parts = text.split('-');
        if (parts.length === 3 && parts[0].length === 4) {
            return parts[0] + '-' + parts[1];
        }
        if (parts.length === 3 && parts[2] && parts[2].length === 4) {
            var month = parts[1].length === 1 ? '0' + parts[1] : parts[1];
            return parts[2] + '-' + month;
        }
        return '';
    }

    function purchaseCode(dateValue) {
        if (!dateValue) {
            return '';
        }
        var text = String(dateValue).substring(0, 10);
        var parts = text.split('-');
        if (parts.length === 3 && parts[0].length === 4) {
            return parts[0] + parts[1] + parts[2];
        }
        var dmy = text.split('-');
        if (dmy.length === 3 && dmy[2] && dmy[2].length === 4) {
            return dmy[2] + dmy[1] + dmy[0];
        }
        return '';
    }

    function applyNonBatch() {
        var checked = $('#is_non_batch').is(':checked');
        try {
            localStorage.setItem('bm_non_batch', checked ? '1' : '0');
        } catch (e) {}
        if (!checked) {
            return;
        }
        var code = purchaseCode($('#purchase_date').val());
        var month = purchaseMonth($('#purchase_date').val());
        $('#batch-rows-body tr').each(function () {
            var $code = $(this).find('.batch-code');
            if (!$code.val() && code) {
                $code.val(code);
            }
            var $mfg = $(this).find('.mfg-input');
            if (month && !$mfg.val()) {
                $mfg.val(month);
            }
        });
    }

    function fillRow($tr, row) {
        var map = {
            id: row.id || '',
            batch_code: (row.batch_code || '').toString().toUpperCase(),
            manufacturing_date: (row.manufacturing_date || '').toString().substring(0, 7),
            expiry_date: (row.expiry_date || '').toString().substring(0, 7),
            qty: row.qty ?? 0,
            qty_loaded: row.qty_loaded ?? row.qty ?? '',
            free_qty: row.free_qty ?? '',
            mrp_price: row.mrp_price ?? '',
            purchase_rate: row.purchase_rate ?? '',
            tax_percent: row.tax_percent ?? '',
            tax_code: row.tax_code || '',
            scheme: row.scheme ?? '',
            company_id: row.company_id || '',
            coa: row.coa || '',
            source_coa: row.source_coa || '',
            source_purchase_history_id: row.source_purchase_history_id || '',
            source_product_batch_id: row.source_product_batch_id || '',
            batch_discount_percent: row.batch_discount_percent ?? '',
            product_discount_percent: row.product_discount_percent ?? '',
            scheme_discount_percent: row.scheme_discount_percent ?? '',
            price_pts: row.price_pts ?? '',
            price_ptr: row.price_ptr ?? '',
            price_ptd: row.price_ptd ?? '',
            price_gov: row.price_gov ?? '',
            price_expo: row.price_expo ?? '',
            price_customer: row.price_customer ?? ''
        };
        Object.keys(map).forEach(function (key) {
            var $input = $tr.find('[data-name="' + key + '"], [name$="[' + key + ']"], [name="' + key + '"]');
            if ($input.length && key !== 'company_id') {
                $input.val(map[key]);
            }
        });
        $tr.find('select').val(map.company_id || '');
        if (row.id) {
            if (!$tr.find('input[name$="[id]"]').length) {
                $tr.find('td').eq(1).prepend('<input type="hidden" data-name="id" value="' + row.id + '">');
            }
        }
    }

    function addRow(row) {
        var $tr = $($('#batch-row-template').html());
        if (companyOptions) {
            $tr.find('.company-select').html(companyOptions);
        }
        $('#batch-rows-body').append($tr);
        if (row) {
            fillRow($tr, row);
        } else if (lastPurchase && (lastPurchase.mrp_price || lastPurchase.purchase_rate)) {
            fillRow($tr, lastPurchase);
        }
        renumber();
        refreshAmounts();
        filterCompanySelects();
    }

    function pv(price, value, hide) {
        if (hide) {
            return '<div class="bm-pv"><div>{{ translate('Price') }}: ••••</div><div class="text-muted">{{ translate('Value') }}: ••••</div></div>';
        }
        return '<div class="bm-pv"><div>{{ translate('Price') }}: ' + dash(price) + '</div><div class="text-muted">{{ translate('Value') }}: ' + dash(value) + '</div></div>';
    }

    function selectedMfgIds() {
        var values = $('#manufactured_by_ids').val();
        if (!values) {
            return [];
        }
        return $.isArray(values) ? values.map(String) : [String(values)];
    }

    function filterCompanySelects() {
        var ids = selectedMfgIds();
        $('#batch-rows-body .company-select, #live-lots-blocks .company-select').each(function () {
            var $sel = $(this);
            var current = String($sel.val() || '');
            $sel.find('option').each(function () {
                var val = String($(this).val());
                if (val === '') {
                    return;
                }
                $(this).prop('hidden', ids.length > 0 && ids.indexOf(val) === -1);
            });
            if (ids.length === 1 && (!current || (ids.indexOf(current) === -1))) {
                $sel.val(ids[0]);
            }
        });
    }

    function liveLotRow(lot) {
        var prices = lot.prices || {};
        var discounts = lot.discounts || {};
        return {
            id: lot.batch_master_id || '',
            batch_code: lot.batch || '',
            manufacturing_date: lot.manufacturing_date || '',
            expiry_date: lot.expiry_date || '',
            qty: lot.qty ?? 0,
            qty_loaded: lot.qty ?? 0,
            free_qty: lot.free_qty ?? '',
            mrp_price: lot.mrp_price ?? '',
            purchase_rate: showPurchaseRate ? (lot.purchase_rate ?? '') : '',
            tax_percent: lot.tax_percent ?? '',
            tax_code: lot.tax_code || '',
            scheme: lot.scheme ?? '',
            company_id: lot.company_id || '',
            coa: lot.coa || '',
            source_coa: lot.coa || '',
            source_purchase_history_id: '',
            source_product_batch_id: lot.id || '',
            batch_discount_percent: discounts.batchwise ?? '',
            product_discount_percent: discounts.productwise ?? '',
            scheme_discount_percent: discounts.schemewise ?? '',
            price_pts: prices.pts ?? '',
            price_ptr: prices.ptr ?? '',
            price_ptd: prices.ptd ?? '',
            price_gov: prices.gov ?? '',
            price_expo: prices.expo ?? '',
            price_customer: prices.customer ?? ''
        };
    }

    function renderLots(lots) {
        var $wrap = $('#live-lots-blocks').empty();
        (lots || []).forEach(function (lot) {
            var prices = lot.prices || {};
            var values = lot.values || {};
            var discounts = lot.discounts || {};
            var coa = lot.coa_url ? '<a href="#" class="bm-coa-zoom" data-src="' + lot.coa_url + '">{{ translate('Zoom') }}</a>' : '—';
            var $block = $('<div class="bm-live-lot"></div>');
            $block.data('lot', lot);
            if (!isEdit) {
                var $actions = $('<div class="text-right mb-2"></div>');
                $actions.append($('<button type="button" class="btn btn-soft-primary btn-sm bm-edit-live-lot"></button>').text('{{ translate('Edit') }}'));
                @can('delete_batch_master')
                    $actions.append($('<button type="button" class="btn btn-soft-danger btn-sm ml-2 bm-delete"></button>')
                        .attr({ 'data-url': '{{ route('batch_masters.lots.destroy', ':lot') }}'.replace(':lot', lot.id), 'data-code': lot.batch })
                        .text('{{ translate('Delete') }}'));
                @endcan
                $block.append($actions);
            }
            var $readonly = $('<div class="bm-live-readonly"></div>');
            $readonly.append(
                '<div class="table-responsive"><table class="table table-sm table-bordered">' +
                '<thead><tr>' +
                '<th>{{ translate('Batch') }}</th><th>{{ translate('Mfg.') }}</th><th>{{ translate('Expiry') }}</th><th>{{ translate('Qty') }}</th>' +
                '<th>{{ translate('Scheme') }}</th><th>{{ translate('MRP') }}</th><th class="bm-prate">{{ translate('P-Rate') }}</th>' +
                '<th>{{ translate('Tax') }}</th><th>{{ translate('Amount') }}</th><th>{{ translate('Company Code') }}</th>' +
                '<th>{{ translate('COA Image') }}</th><th>{{ translate('Upload Date') }}</th><th>{{ translate('Status') }}</th>' +
                '</tr></thead><tbody><tr>' +
                '<td>' + dash(lot.batch) + '</td><td>' + dash(lot.manufacturing_date) + '</td><td>' + dash(lot.expiry_date) + '</td>' +
                '<td>' + dash(lot.qty) + '</td><td>' + dash(lot.scheme) + '</td><td>' + dash(lot.mrp_price) + '</td>' +
                '<td class="bm-prate">' + (showPurchaseRate ? dash(lot.purchase_rate) : '••••') + '</td>' +
                '<td>' + dash(lot.tax_percent) + '</td><td>' + dash(lot.amount) + '</td><td>' + dash(lot.company_code || lot.company_id) + '</td>' +
                '<td>' + coa + '</td><td>' + dash(lot.upload_date) + '</td><td>' + (lot.status ? '{{ translate('On') }}' : '{{ translate('Off') }}') + '</td>' +
                '</tr></tbody></table></div>'
            );
            $readonly.append(
                '<div class="bm-live-lot-values table-responsive"><table class="table table-sm table-bordered">' +
                '<thead><tr>' +
                '<th class="bm-prate">{{ translate('P-Rate') }}</th><th>{{ translate('PTS') }}</th><th>{{ translate('PTR') }}</th>' +
                '<th>{{ translate('PTD') }}</th><th>{{ translate('Govt.') }}</th><th>{{ translate('Export') }}</th>' +
                '<th>{{ translate('Customer (B2C)') }}</th><th>{{ translate('MRP') }}</th><th>{{ translate('Batchwise Discount') }}</th>' +
                '<th>{{ translate('Productwise Discount') }}</th><th>{{ translate('Schemewise Discount') }}</th>' +
                '</tr></thead><tbody><tr>' +
                '<td class="bm-prate">' + pv(prices.prate, values.prate, !showPurchaseRate) + '</td>' +
                '<td>' + pv(prices.pts, values.pts) + '</td>' +
                '<td>' + pv(prices.ptr, values.ptr) + '</td>' +
                '<td>' + pv(prices.ptd, values.ptd) + '</td>' +
                '<td>' + pv(prices.gov, values.gov) + '</td>' +
                '<td>' + pv(prices.expo, values.expo) + '</td>' +
                '<td>' + pv(prices.customer, values.customer) + '</td>' +
                '<td><div class="bm-pv"><div>{{ translate('Rate') }}: ' + dash(prices.mrp) + '</div><div class="text-muted">{{ translate('Value') }}: ' + dash(values.mrp) + '</div></div></td>' +
                '<td>' + (discounts.batchwise === null || discounts.batchwise === undefined || discounts.batchwise === '' ? '—' : dash(discounts.batchwise) + '%') + '</td>' +
                '<td>' + (discounts.productwise === null || discounts.productwise === undefined || discounts.productwise === '' ? '—' : dash(discounts.productwise) + '%') + '</td>' +
                '<td>' + (discounts.schemewise === null || discounts.schemewise === undefined || discounts.schemewise === '' ? '—' : dash(discounts.schemewise) + '%') + '</td>' +
                '</tr></tbody></table></div>'
            );
            $block.append($readonly);
            $wrap.append($block);
        });
        if (!(lots || []).length) {
            $wrap.append('<p class="text-muted mb-0">{{ translate('No live lots for this SKU.') }}</p>');
        }
    }

    function selectIds(selector, ids) {
        var values = (ids || []).map(String);
        $(selector + ' option').each(function () {
            $(this).prop('selected', values.indexOf(String($(this).val())) !== -1);
        });
    }

    function partyPayload(data) {
        if (data && data.parties) {
            return data.parties;
        }
        data = data || {};
        function pack(ids, names) {
            if (!$.isArray(ids)) {
                ids = ids ? [ids] : [];
            }
            names = names || '';
            return {
                locked: ids.length > 0 || String(names) !== '',
                ids: ids,
                names: names
            };
        }
        return {
            marketed: pack(data.marketed_by_id ? [data.marketed_by_id] : [], data.marketed_by_name),
            import: pack(data.import_by_ids, data.import_by_names),
            manufactured: pack(data.manufactured_by_ids, data.manufactured_by_names)
        };
    }

    function stripPartyTooltip($picker) {
        var $btn = $picker.parent('.bootstrap-select').find('.dropdown-toggle');
        if (!$btn.length) {
            return;
        }
        if ($btn.data('ui-tooltip')) {
            try {
                $btn.tooltip('close');
                $btn.tooltip('destroy');
            } catch (e) {}
        }
        $btn.removeAttr('title');
    }

    function setParty(role, party) {
        party = party || { locked: false, ids: [], names: '' };
        var locked = !!party.locked;
        var ids = (party.ids || []).map(String).filter(function (id) { return id !== ''; });
        var names = party.names || '';
        var $cell = $('.bm-party[data-role="' + role + '"]');
        if (role !== 'marketed') {
            var selectId = role === 'import' ? '#import_by_ids' : '#manufactured_by_ids';
            var namesId = role === 'import' ? '#import_by_names' : '#manufactured_by_names';
            $(namesId).val(names);
            $cell.find('.bm-party-locked').val('0');
            var $picker = $(selectId);
            $picker.prop('hidden', false).prop('disabled', false);
            $picker.parent('.bootstrap-select').prop('hidden', false);
            selectIds(selectId, ids);
            if ($picker.parent().hasClass('bootstrap-select')) {
                $picker.selectpicker('val', ids);
            }
            stripPartyTooltip($picker);
            return;
        }
        $cell.find('.bm-party-locked').val(locked ? '1' : '0');
        $cell.find('.bm-party-text').val(names).prop('hidden', !locked);
        var $select = $cell.find('.bm-party-select');
        $select.prop('hidden', locked).prop('disabled', locked);
        $cell.find('.bm-party-id-hiddens').empty();
        $('#marketed_by_id').val(ids[0] || '');
        $('#marketed_by_name').val(names);
        $select.val(ids[0] || '');
    }

    function applyParties(data) {
        var parties = partyPayload(data);
        setParty('marketed', parties.marketed);
        setParty('import', parties.import);
        setParty('manufactured', parties.manufactured);
        filterCompanySelects();
    }

    function selectedOptionNames($select) {
        var names = [];
        $select.find('option:selected').each(function () {
            var name = $(this).data('name');
            if (name) {
                names.push(name);
            }
        });
        return names.join(', ');
    }

    function selectStock(item) {
        $('#product_id').val(item.product_id);
        $('#product_stock_id').val(item.id);
        $('#sku_search').val(item.label);
        $('#sku_display').val(item.sku || '');
        $('#variant_display').val(item.expanded_variant || item.variant || '').attr('title', item.expanded_variant || item.variant || '');
        $('#sku_results').empty();
        $.get(stockUrl, { product_stock_id: item.id }, function (data) {
            if (!data || !data.found) {
                return;
            }
            if (data.variant) {
                $('#variant_display').val(data.variant).attr('title', data.variant);
            }
            $('#drug_name').val(data.drug_name || '');
            $('#drug_name_label').text(data.drug_name || '');
            applyParties(data);
            $('#purchase_date').val(data.purchase_date || '');
            lastPurchase = {
                mrp_price: data.last_mrp || '',
                purchase_rate: data.last_rate || '',
                tax_percent: data.last_tax_percent || '',
                tax_code: data.last_tax_code || ''
            };
            if (!isEdit) {
                $('#batch-rows-body').empty();
                renumber();
            }
            renderLots(data.live_lots || []);
            $('#live-lots-wrap').removeClass('d-none');
        });
    }

    if (!isEdit) {
        $('#sku_search').on('input', function () {
            var q = $(this).val();
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                $.get(lookupUrl, { q: q }, function (rows) {
                    var $box = $('#sku_results').empty();
                    (rows || []).forEach(function (row) {
                        var variantText = row.expanded_variant || row.variant || '';
                        var $a = $('<a href="#" class="list-group-item list-group-item-action"></a>');
                        $a.append($('<div class="fw-600"></div>').text(row.product_name || row.label || ''));
                        var detail = [row.brand, row.sku].filter(function (part) {
                            return part !== null && part !== undefined && String(part) !== '';
                        }).join(' / ');
                        if (detail) {
                            $a.append($('<small class="text-muted d-block"></small>').text(detail));
                        }
                        if (variantText) {
                            $a.append($('<small class="d-block"></small>').text('{{ translate('Full Variant') }}: ' + variantText));
                        }
                        $a.on('click', function (e) {
                            e.preventDefault();
                            selectStock(row);
                        });
                        $box.append($a);
                    });
                });
            }, 250);
        });

        $('#add-batch-row').on('click', function () {
            addRow(null);
            applyNonBatch();
        });

        try {
            if (localStorage.getItem('bm_non_batch') === '1' && !$('#is_non_batch').is(':checked')) {
                $('#is_non_batch').prop('checked', true);
                applyNonBatch();
            }
        } catch (e) {}
    }

    $('#is_non_batch').on('change', applyNonBatch);
    $('#marketed_by_select').on('change', function () {
        var id = $(this).val() || '';
        $('#marketed_by_id').val(id);
        $('#marketed_by_name').val(id ? ($(this).find('option:selected').data('name') || '') : '');
    });
    $('#import_by_ids, #manufactured_by_ids').on('loaded.bs.select changed.bs.select rendered.bs.select shown.bs.select', function () {
        stripPartyTooltip($(this));
    }).each(function () {
        stripPartyTooltip($(this));
    });
    $('#import_by_ids').on('change', function () {
        $('#import_by_names').val(selectedOptionNames($(this)));
    });
    $('#manufactured_by_ids').on('change', function () {
        $('#manufactured_by_names').val(selectedOptionNames($(this)));
        filterCompanySelects();
    });
    $('#batch-rows-body, #live-lots-blocks').on('input', '.qty-input, .rate-input', refreshAmounts);
    $('#live-lots-blocks').on('click', '.bm-edit-live-lot', function () {
        var $button = $(this);
        var $block = $button.closest('.bm-live-lot');
        var $editor = $block.children('.bm-live-editor');
        if ($editor.length) {
            $editor.remove();
            $block.children('.bm-live-readonly').prop('hidden', false);
            $button.text('{{ translate('Edit') }}');
            renumber();
            refreshAmounts();
            return;
        }
        var lot = $block.data('lot') || {};
        var $tr = $($('#batch-row-template').html());
        if (companyOptions) {
            $tr.find('.company-select').html(companyOptions);
        }
        $tr.find('.bm-remove-row').remove(); // Close and Delete above do this for a live lot
        fillRow($tr, liveLotRow(lot));
        if (!showPurchaseRate) {
            $tr.find('.rate-input').val('').removeAttr('data-name').prop('readonly', true).attr('placeholder', '••••');
        }
        var $table = $('<table class="table table-bordered table-sm mb-0"></table>');
        $table.append($('#batch-rows-table thead').clone());
        $table.append($('<tbody></tbody>').append($tr));
        var $editorWrap = $('<div class="bm-live-editor table-responsive mt-2"></div>').append($table);
        $block.children('.bm-live-readonly').prop('hidden', true);
        $block.append($editorWrap);
        $button.text('{{ translate('Close') }}');
        renumber();
        refreshAmounts();
        filterCompanySelects();
    });
    $('#batch-rows-body').on('input', '.batch-code', function () {
        var start = this.selectionStart;
        var end = this.selectionEnd;
        this.value = this.value.toUpperCase();
        if (start !== null) {
            this.setSelectionRange(start, end);
        }
    });
    $('#toggle-live-lots').on('click', function () {
        $('#live-lots-wrap').toggleClass('d-none');
    });
    $(document).on('click', '.bm-coa-zoom', function (e) {
        e.preventDefault();
        $('#bm-coa-preview').attr('src', $(this).data('src'));
        $('#bmCoaModal').modal('show');
    });
    $('#reveal-prate').on('click', function () {
        $('#reveal-prate-box').removeClass('d-none');
    });
    $('#reveal-prate-submit').on('click', function () {
        $.post(revealUrl, {
            _token: '{{ csrf_token() }}',
            password: $('#reveal-prate-password').val()
        }).done(function () {
            showPurchaseRate = true;
            if ($('#product_stock_id').val()) {
                $.get(stockUrl, { product_stock_id: $('#product_stock_id').val() }, function (data) {
                    renderLots((data && data.live_lots) || []);
                });
            }
        }).fail(function (xhr) {
            var message = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : '{{ translate('Password does not match.') }}';
            AIZ.plugins.notify('danger', message);
        });
    });

    $('#batch-rows-body').on('click', '.bm-remove-row', function () {
        $(this).closest('tr').remove();
        renumber();
        refreshAmounts();
    });
    $('#live-lots-blocks').on('bm:deleted', '.bm-live-lot', function () {
        var id = String(($(this).data('lot') || {}).id || '');
        $(this).remove();
        // The same batch may also sit in the rows above after a failed save.
        $('#batch-rows-body tr').filter(function () {
            return id !== '' && $(this).find('[data-name="source_product_batch_id"]').val() === id;
        }).remove();
        if (!$('#live-lots-blocks .bm-live-lot').length) {
            renderLots([]);
        }
        renumber();
    });
    if (!isEdit) {
        // Rows the page came with get the same numbering as added ones, so removing one never mixes two rows up.
        $('#batch-rows-body [name^="rows["]').each(function () {
            $(this).attr('data-name', this.name.replace(/^rows\[\d+\]\[(.+)\]$/, '$1'));
        });
        $('#batch-master-form').on('submit', function (e) {
            if (!entryRows().length) {
                e.preventDefault();
                AIZ.plugins.notify('warning', '{{ translate('Add at least one batch row.') }}');
            }
        });
    }

    refreshAmounts();
    filterCompanySelects();
    if (!isEdit) {
        renumber();
    }
    if ($('#product_stock_id').val()) {
        $.get(stockUrl, { product_stock_id: $('#product_stock_id').val() }, function (data) {
            if (data && data.found) {
                renderLots(data.live_lots || []);
            }
        });
    }
})();
</script>
