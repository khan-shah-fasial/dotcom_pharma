{{--
    The variation tree of the add and edit product page. Under any variation, pick an attribute and
    its values from the masters; each branch can differ and go as deep as needed. The tree is posted
    as JSON in "variation_tree" (see App\Services\VariationTree); the size cards below come from it.
--}}
@php
    $treeProduct = $product ?? null;
    $tree = $treeProduct ? \App\Services\VariationTree::fromProduct($treeProduct) : null;
    $savedTree = $tree ? json_encode($tree['root']) : '';
    $treeMasters = \App\Models\Attribute::with('attribute_values')->get()
        ->map(fn ($attribute) => [
            'id' => (string) $attribute->id,
            'name' => str_replace('_', ' ', (string) $attribute->getTranslation('name')),
            'values' => $attribute->attribute_values
                ->sortBy('value', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn ($value) => ['id' => (string) $value->id, 'name' => str_replace('_', ' ', (string) $value->value)])
                ->values(),
        ])
        ->push([
            'id' => \App\Services\VariationTree::COLOR,
            'name' => translate('Color'),
            'values' => \App\Models\Color::orderBy('name')->get()
                ->map(fn ($color) => ['id' => (string) $color->code, 'name' => (string) $color->name])
                ->values(),
        ])
        ->values();
    $treeText = [
        'attribute' => translate('Choose attribute'),
        'values' => translate('Choose values'),
        'add' => translate('Add a level under this'),
        'remove' => translate('Remove this level'),
        'copy' => translate('Use the same level for the other new values'),
        'saved' => translate('Saved'),
        'new' => translate('New'),
        'takes' => translate('This size already has a SKU, stock and lots. Which one keeps them?'),
        'choose' => translate('Choose'),
        'needValues' => translate('Pick at least one value for'),
        'needAttribute' => translate('Pick an attribute or remove the empty level under'),
        'needTakes' => translate('Choose which size keeps the stock of'),
        'wait' => translate('The sizes are still loading. Try again in a moment.'),
        'product' => translate('this product'),
    ];
@endphp
<style>
    .vt-level { border: 1px solid #e2e5ec; border-radius: 6px; padding: 12px; background: #fff; }
    .vt-level .vt-level { margin-top: 10px; background: #fafbfc; }
    .vt-pickers { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .vt-pickers > .vt-attribute { flex: 1 1 200px; max-width: 280px; }
    .vt-pickers > .vt-values { flex: 2 1 260px; }
    .vt-option { border-left: 3px solid #d5dbe5; margin: 10px 0 0 6px; padding: 2px 0 2px 12px; }
    .vt-option-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; min-height: 32px; }
    .vt-takes { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; padding: 8px 10px; border-radius: 6px; background: #fff8e5; }
    .vt-takes select { max-width: 260px; }
    .vt-tag { font-size: 11px; line-height: 1; padding: 4px 7px; border-radius: 999px; background: #eef1f6; color: #4b5563; }
    .vt-tag-new { background: #e6f4ea; color: #1b5e20; }
    .size-empty-note { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border: 1px dashed #cfd6e2; border-radius: 6px; background: #f8f9fb; }
    .size-empty-note > i { font-size: 22px; line-height: 1; color: #8a94a6; }
    .size-price-table th, .size-price-table td { white-space: nowrap; }
    .size-offers { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px; }
    .size-offer { border: 1px solid #cfe8d5; border-radius: 8px; background: #f3faf5; padding: 10px 12px; font-size: 12px; line-height: 1.6; }
    .size-offer-top { display: flex; align-items: center; gap: 8px; color: #1b5e20; margin-bottom: 4px; }
    .size-offer-top i { font-size: 20px; }
    .size-offer-value { font-size: 17px; font-weight: 700; line-height: 1.2; }
</style>

<input type="hidden" name="variation_tree" id="variation_tree" value="{{ old('variation_tree', $savedTree) }}">

<div class="mb-2">
    <h6 class="fw-700 mb-1">{{ translate('Variations') }}</h6>
    <p class="text-muted mb-2">
        {{ translate('Pick an attribute and its values. Under any value you can add another level, and each value can have its own. Only the last level of each branch is sold.') }}
        @can('view_product_attributes')
            <a href="{{ route('attributes.index') }}" target="_blank">{{ translate('Open Attributes') }}</a>
        @endcan
    </p>
</div>
<div id="variation-tree" class="mb-4"></div>

@if ($tree && $tree['loose'] !== [])
    <div class="alert alert-warning" id="variation-loose">
        <strong>{{ translate('These saved sizes are not part of the tree') }}</strong>
        <div class="mb-1">{{ translate('They are kept as they are and are not changed when you save.') }}</div>
        <ul class="mb-0 pl-3">
            @foreach ($tree['loose'] as $loose)
                <li>
                    {{ trim((string) $loose['stock']->variant) !== '' ? $loose['stock']->variant : translate('Size with no name') }}
                    ({{ translate('SKU') }}: {{ trim((string) $loose['stock']->sku) !== '' ? $loose['stock']->sku : '—' }},
                    {{ translate('Stock') }}: {{ (int) $loose['stock']->qty }}) — {{ $loose['reason'] }}
                </li>
            @endforeach
        </ul>
    </div>
@endif

<script type="text/javascript">
    // Runs once the page's own scripts are ready; update_sku() reloads the size cards.
    window.initVariationTree = function (loadSizes) {
        var masters = @json($treeMasters);
        var text = @json($treeText);
        var editing = @json($treeProduct !== null);
        var byId = {};
        masters.forEach(function (attribute) {
            byId[attribute.id] = attribute;
            attribute.names = {};
            attribute.values.forEach(function (value) { attribute.names[value.id] = value.name; });
        });

        var $box = $('#variation-tree');
        var $field = $('#variation_tree');
        var root = read();

        function read() {
            var saved = null;
            try { saved = JSON.parse($field.val()); } catch (e) {}
            // A draft can name something deleted from the masters since: start clean then.
            if (!saved || (!editing && !known(saved))) saved = { stock_id: null, attribute: null, options: [] };
            saved.open = true;
            return saved;
        }

        function known(node) {
            return !node.attribute || !!byId[node.attribute] && node.options.every(function (option) {
                return byId[node.attribute].names[option.value] !== undefined && known(option);
            });
        }

        // A node keeps the size it was saved with. When a level is added below it, "takes" is the
        // value that carries that size on.
        function hasSaved(node) {
            return node.stock_id !== null && node.stock_id !== undefined || node.options.some(hasSaved);
        }

        function output(node, carried) {
            var id = node.stock_id !== null && node.stock_id !== undefined ? node.stock_id : carried;
            var out = { stock_id: node.attribute ? null : id, attribute: node.attribute || null, options: [] };
            if (node.value !== undefined) out.value = node.value;
            if (node.attribute) {
                out.options = node.options.map(function (option) {
                    return output(option, id !== null && String(option.value) === String(node.takes) ? id : null);
                });
            }
            return out;
        }

        function problem(node, name, carried) {
            var id = node.stock_id !== null && node.stock_id !== undefined ? node.stock_id : carried;
            if (!node.attribute) {
                return node.open && node !== root ? text.needAttribute + ' ' + name : '';
            }
            if (!node.options.length) return text.needValues + ' ' + byId[node.attribute].name;
            if (id !== null && !node.options.some(function (o) { return String(o.value) === String(node.takes); })) {
                return text.needTakes + ' ' + name;
            }
            for (var i = 0; i < node.options.length; i++) {
                var option = node.options[i];
                var takes = id !== null && String(option.value) === String(node.takes) ? id : null;
                var found = problem(option, byId[node.attribute].names[option.value] || '', takes);
                if (found) return found;
            }
            return '';
        }

        function changed() {
            var blank = !root.attribute && (root.stock_id === null || root.stock_id === undefined);
            $field.val(blank && !editing ? '' : JSON.stringify(output(root, null)));
            // The add page keeps a draft of the form; the tree is part of it.
            if (!editing && typeof storeTempdata === 'function') storeTempdata($field);
            if (!problem(root, text.product, null)) loadSizes();
        }

        // The draft puts its saved tree back this way.
        $field.on('change', function () {
            root = read();
            redraw();
            if (root.attribute) loadSizes();
        });

        function redraw() {
            $box.empty().append(level(root, [], null));
            AIZ.plugins.bootstrapSelect('refresh');
        }

        function removeButton(label, action) {
            return $('<button type="button" class="btn btn-sm btn-soft-danger"></button>').text(label).on('click', action);
        }

        function level(node, used, carried) {
            var id = node.stock_id !== null && node.stock_id !== undefined ? node.stock_id : carried;
            var locked = node.options.some(hasSaved);
            var $level = $('<div class="vt-level"></div>');
            var $pickers = $('<div class="vt-pickers"></div>').appendTo($level);

            var $attribute = $('<select class="form-control aiz-selectpicker" data-live-search="true"></select>')
                .attr('title', text.attribute).prop('disabled', locked);
            masters.forEach(function (attribute) {
                if (used.indexOf(attribute.id) !== -1) return;
                $('<option></option>').val(attribute.id).text(attribute.name)
                    .attr('selected', attribute.id === node.attribute ? 'selected' : null).appendTo($attribute);
            });
            if (!node.attribute) $attribute.val(null);
            $attribute.on('change', function () {
                node.attribute = $(this).val() || null;
                node.options = [];
                node.takes = null;
                redraw();
                changed();
            });
            $('<div class="vt-attribute"></div>').append($attribute).appendTo($pickers);

            if (node.attribute) {
                var picked = node.options.map(function (option) { return String(option.value); });
                var $values = $('<select class="form-control aiz-selectpicker" data-live-search="true" data-selected-text-format="count > 4" multiple></select>')
                    .attr('title', text.values);
                byId[node.attribute].values.forEach(function (value) {
                    var at = picked.indexOf(value.id);
                    $('<option></option>').val(value.id).text(value.name).attr('selected', at !== -1 ? 'selected' : null)
                        .prop('disabled', at !== -1 && hasSaved(node.options[at])).appendTo($values);
                });
                // Redraw when the list closes, so several values can be ticked in one go.
                $values.on('hidden.bs.select', function () {
                    var chosen = $(this).find('option:selected').map(function () { return this.value; }).get();
                    if (chosen.slice().sort().join() === picked.slice().sort().join()) return;
                    node.options = node.options.filter(function (option) { return chosen.indexOf(String(option.value)) !== -1; });
                    chosen.forEach(function (value) {
                        if (picked.indexOf(value) === -1) {
                            node.options.push({ value: value, stock_id: null, attribute: null, options: [] });
                        }
                    });
                    if (chosen.indexOf(String(node.takes)) === -1) node.takes = null;
                    if (id !== null && node.options.length === 1) node.takes = node.options[0].value;
                    redraw();
                    changed();
                });
                $('<div class="vt-values"></div>').append($values).appendTo($pickers);
            }

            if (!locked && (node !== root || node.attribute)) {
                removeButton(text.remove, function () {
                    node.attribute = null;
                    node.options = [];
                    node.takes = null;
                    node.open = node === root;
                    redraw();
                    changed();
                }).appendTo($pickers);
            }

            if (id !== null && node.attribute && node.options.length) {
                var $takes = $('<select class="form-control form-control-sm"></select>')
                    .append($('<option value=""></option>').text(text.choose));
                node.options.forEach(function (option) {
                    $('<option></option>').val(option.value).text(byId[node.attribute].names[option.value])
                        .prop('selected', String(option.value) === String(node.takes)).appendTo($takes);
                });
                $takes.on('change', function () {
                    node.takes = $(this).val() || null;
                    redraw();
                    changed();
                });
                $('<div class="vt-takes"></div>').append($('<span></span>').text(text.takes), $takes).appendTo($level);
            }

            node.options.forEach(function (option) {
                var takes = id !== null && String(option.value) === String(node.takes) ? id : null;
                var saved = takes !== null || hasSaved(option);
                var $option = $('<div class="vt-option"></div>').appendTo($level);
                var $head = $('<div class="vt-option-head"></div>').appendTo($option);
                $('<strong></strong>').text(byId[node.attribute].names[option.value] || option.value).appendTo($head);
                $('<span class="vt-tag"></span>').toggleClass('vt-tag-new', !saved).text(saved ? text.saved : text.new).appendTo($head);

                var below = used.concat(node.attribute);
                if (option.attribute || option.open) {
                    if (option.options.length && node.options.some(function (other) { return copyTarget(other, option); })) {
                        $('<button type="button" class="btn btn-sm btn-soft-secondary"></button>').text(text.copy).on('click', function () {
                            node.options.forEach(function (other) {
                                if (!copyTarget(other, option) || (id !== null && String(other.value) === String(node.takes))) return;
                                var copy = blankCopy(option);
                                other.attribute = copy.attribute;
                                other.options = copy.options;
                            });
                            redraw();
                            changed();
                        }).appendTo($head);
                    }
                    $option.append(level(option, below, takes));
                } else if (below.length < masters.length) {
                    $('<button type="button" class="btn btn-sm btn-soft-primary"></button>').text('+ ' + text.add).on('click', function () {
                        option.open = true;
                        redraw();
                    }).appendTo($head);
                }
            });

            return $level;
        }

        function copyTarget(other, from) {
            return other !== from && !other.attribute && !hasSaved(other);
        }

        function blankCopy(node) {
            return {
                value: node.value,
                stock_id: null,
                attribute: node.attribute,
                options: node.options.map(blankCopy),
            };
        }

        // The size cards.
        $(document).on('change', '.variant-hidden-toggle', function () { hiddenFields(this, true); });

        function hiddenFields(toggle, clicked) {
            var hidden = $(toggle).is(':checked');
            var $card = $(toggle).closest('.sku-card');
            var $sku = $card.find('.variant-sku-input');
            $card.find('input[type=hidden]').prop('disabled', hidden);
            if (hidden) {
                $sku.val('-');
            } else if (clicked && $sku.val() === '-') {
                $sku.val($sku.attr('data-saved-sku') || '');
            }
            $sku.prop('required', !hidden && !$sku.is('[data-optional]'));
        }

        window.variationSizesLoaded = function () {
            $('.variant-hidden-toggle').each(function () { hiddenFields(this, false); });
        };

        /** Why the form cannot be saved yet, or ''. */
        window.variationTreeProblem = function () {
            var found = problem(root, text.product, null);
            if (found) return found;
            if (window.variationSizesLoading) return text.wait;
            return $('#sku_combination [data-tree-error]').first().text();
        };

        // First of the pages' submit checks, so nothing is sent with a half-built tree. Bound with
        // jQuery because the edit page submits with $(form).submit(), which skips native listeners.
        $('#choice_form').on('submit', function (event) {
            var found = window.variationTreeProblem();
            if (!found) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            AIZ.plugins.notify('danger', found);
            $('a[data-target="#price_and_stocks"], a[href="#price_and_stocks"]').first().tab('show');
            setTimeout(function () { $('html,body').animate({ scrollTop: $box.offset().top - 120 }, 350); }, 250);
        });

        redraw();
    };
</script>
