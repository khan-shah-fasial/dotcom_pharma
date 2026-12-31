{{--
    The variation trees of the add and edit product page (one for each way the product is sold). Under any variation, pick an attribute and
    its values from the masters; each branch can differ and go as deep as needed. They are posted
    as JSON in "variation_tree" (see App\Services\VariationTree); the size cards below come from it.
--}}
@php
    $treeProduct = $product ?? null;
    $tree = $treeProduct ? \App\Services\VariationTree::fromProduct($treeProduct) : null;
    $savedTree = $tree ? json_encode(['trees' => $tree['trees']]) : '';
    $removedSizes = [];
    $removedPaths = $treeProduct ? \App\Services\VariationTree::removedPaths($treeProduct) : [];
    // What the diagram says about each saved size, the deleted ones too.
    $diagramSizes = [];
    foreach ($treeProduct ? $treeProduct->stocks->loadMissing('batches') : [] as $diagramStock) {
        $diagramPath = $tree['paths'][$diagramStock->id] ?? $removedPaths[$diagramStock->id] ?? [];
        $diagramSizes[(int) $diagramStock->id] = [
            'sku' => trim((string) $diagramStock->sku, ' -'),
            'pieces' => \App\Services\VariationUse::pieces($diagramStock),
            'hidden' => (bool) $diagramStock->is_hidden,
            'path' => array_map(fn ($step) => ['attribute' => (string) $step['attribute'], 'value' => (string) $step['value']], $diagramPath),
        ];
    }
    $diagramLoose = array_map(fn ($size) => [
        'id' => (int) $size['stock']->id,
        'name' => trim((string) $size['stock']->variant) ?: translate('Size with no name'),
    ], $tree['loose'] ?? []);
    foreach ($removedPaths as $removedId => $removedPath) {
        $removedSizes[] = [
            'id' => $removedId,
            'name' => \App\Services\VariationTree::fullName($removedPath),
            'path' => array_map(fn ($step) => ['attribute' => $step['attribute'], 'value' => $step['value']], $removedPath),
        ];
    }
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
        'add' => translate('Add a level'),
        'remove' => translate('Remove level'),
        'copy' => translate('Copy to other new values'),
        'new' => translate('New'),
        'takes' => translate('This size already has a SKU, stock and lots. Which one keeps them?'),
        'choose' => translate('Choose'),
        'needValues' => translate('Pick at least one value for'),
        'needAttribute' => translate('Pick an attribute or remove the empty level under'),
        'needTakes' => translate('Choose which size keeps the stock of'),
        'wait' => translate('The sizes are still loading. Try again in a moment.'),
        'product' => translate('this product'),
        'size' => translate('size'),
        'sizes' => translate('sizes'),
        'newTree' => translate('New tree'),
        'addTree' => translate('Add another tree'),
        'removeTree' => translate('Remove tree'),
        'delete' => translate('Delete'),
        'only' => translate('This is the only size of this product, so it cannot be deleted. Add the right one first with "Add another tree", then delete this one.'),
        'willDelete' => translate('will be deleted when you click Update.'),
        'willRemove' => translate('will be removed when you click Update.'),
        'willHide' => translate('will be hidden when you click Update.'),
        'willRestore' => translate('will come back when you click Update.'),
        'undo' => translate('Undo'),
        'restore' => translate('Bring back'),
        'removedBefore' => translate('Deleted before'),
        'noPlace' => translate('It does not fit under the sizes there are now. Change those first.'),
        'failed' => translate('This could not be opened. Reload the page and try again.'),
        'diagram' => translate('Diagram of all sizes'),
        'close' => translate('Close'),
        'visible' => translate('Visible'),
        'hidden' => translate('Hidden'),
        'deleted' => translate('Deleted'),
        'goes' => translate('Will be deleted on Update'),
        'fresh' => translate('New, not saved yet'),
        'sku' => translate('SKU'),
        'pieces' => translate('pieces'),
        'loose' => translate('Not part of a tree'),
        'noSizes' => translate('No sizes picked yet'),
        'goneNote' => translate('Sizes that had no stock, orders or other data are deleted fully, so they cannot be shown here.'),
        'needTree' => translate('Pick an attribute for every tree, or remove the empty one'),
    ];
@endphp
<style>
    .vt-tree { border: 1px solid #e2e5ec; border-radius: 8px; background: #fff; overflow: visible; }
    .vt-tree + .vt-tree { margin-top: 12px; }
    .vt-tree-head { display: flex; align-items: center; gap: 8px; padding: 8px 12px; border-bottom: 1px solid #e2e5ec; border-radius: 8px 8px 0 0; background: #f6f8fb; }
    .vt-tree-head .vt-btn { margin-left: auto; }
    .vt-number { width: 22px; height: 22px; border-radius: 50%; background: #1f3a93; color: #fff; font-size: 12px; font-weight: 600; line-height: 22px; text-align: center; flex: none; }
    .vt-count { font-size: 12px; color: #6b7280; }
    .vt-level { padding: 12px; }
    .vt-level .vt-level { margin-top: 8px; border-radius: 6px; background: #f8f9fb; padding: 10px; }
    .vt-pickers { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .vt-pickers > .vt-attribute { flex: 1 1 170px; max-width: 240px; }
    .vt-pickers > .vt-values { flex: 2 1 220px; }
    .vt-pickers .bootstrap-select > .dropdown-toggle { min-height: 36px; height: 36px; padding-top: 6px; padding-bottom: 6px; }
    .vt-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .vt-chip { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #d9dee8; border-radius: 6px; background: #fff; padding: 3px 4px 3px 10px; font-size: 13px; }
    .vt-chip.is-new { border-color: #a8d5b5; }
    .vt-option { border-left: 2px solid #c5cddb; margin: 12px 0 0 4px; padding-left: 12px; }
    .vt-option-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .vt-btn { display: inline-flex; white-space: nowrap; align-items: center; gap: 4px; border: 0; border-radius: 5px; background: transparent; color: #1f6fd1; font-size: 12px; line-height: 1.2; padding: 6px 8px; cursor: pointer; }
    .vt-btn:hover, .vt-btn:focus { background: #e8f1fd; }
    .vt-btn.is-danger { color: #c0392b; }
    .vt-btn.is-danger:hover, .vt-btn.is-danger:focus { background: #fdecea; }
    .vt-btn.is-main { border: 1px dashed #9dbfec; margin-top: 12px; padding: 9px 14px; font-size: 13px; }
    .vt-btn i { font-size: 15px; }
    .vt-btn.is-icon { padding: 5px 6px; }
    .vt-notice { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; padding: 8px 12px; border-radius: 6px; background: #fff4d6; color: #6b4a00; font-size: 13px; }
    .vt-notice .vt-btn { margin-left: auto; font-weight: 600; white-space: nowrap; }
    .vt-removed { margin-top: 12px; font-size: 13px; color: #6b7280; }
    .modal .modal-body.vd-body { max-height: 56vh !important; overflow-y: auto; font-size: 13px; }
    .vd-title { font-weight: 700; margin-bottom: 8px; }
    .vd-stays, .vd-safe { display: flex; gap: 8px; align-items: flex-start; padding: 10px 12px; margin-bottom: 12px; border-radius: 8px; background: #eaf7ee; color: #1b5e20; }
    .vd-stays i, .vd-safe i { font-size: 20px; line-height: 1; }
    .vd-size { border: 1px solid #e2e5ec; border-radius: 8px; margin-bottom: 12px; overflow: hidden; }
    .vd-size-head { display: flex; gap: 12px; align-items: center; padding: 10px 12px; }
    .vd-size-head img { width: 52px; height: 52px; object-fit: cover; border-radius: 6px; flex: none; }
    .vd-uses { width: 100%; border-top: 1px solid #e2e5ec; }
    .vd-uses th, .vd-uses td { padding: 6px 12px; vertical-align: top; border-bottom: 1px solid #f0f2f6; }
    .vd-uses tr:last-child th, .vd-uses tr:last-child td { border-bottom: 0; }
    .vd-uses th { width: 42%; font-weight: 600; background: #f8f9fb; }
    .vd-none { padding: 8px 12px; border-top: 1px solid #e2e5ec; color: #1b5e20; }
    .vd-rest { color: #6b7280; }
    .vd-choices { display: flex; flex-wrap: wrap; gap: 8px; align-items: stretch; }
    .vd-choices > .vd-choice { flex: 1 1 150px; margin: 0; padding: 10px 12px; border: 1px solid #cfd6e2; border-radius: 8px; background: #fff; text-align: left; cursor: pointer; }
    .vd-choice strong { display: block; font-size: 15px; }
    .vd-choice strong span { font-size: 11px; font-weight: 600; margin-left: 4px; padding: 2px 6px; border-radius: 999px; background: #fff; color: #1b5e20; }
    .vd-choice small { display: block; margin-top: 2px; line-height: 1.35; color: #4b5563; }
    .vd-choice.is-good { background: #1e7e34; border-color: #1e7e34; color: #fff; }
    .vd-choice.is-good small { color: #e6f4ea; }
    .vd-choice.is-bad { border-color: #c0392b; color: #c0392b; }
    @media (max-width: 575px) {
        .modal .modal-body.vd-body { max-height: 46vh !important; }
        .modal .vd-choices { padding: 10px; }
        .vd-choices > .vd-choice { flex-basis: 100%; padding: 8px 12px; }
    }
    .vd-choice:hover, .vd-choice:focus { box-shadow: 0 0 0 3px rgba(31, 111, 209, .2); outline: 0; }
    /* The diagram: left to right on a wide screen, top to bottom and indented on a phone. */
    .modal .modal-body.vg-body { max-height: 74vh !important; overflow: auto; }
    .vg-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-bottom: 16px; font-size: 13px; }
    .vg-legend span::before { content: ''; display: inline-block; width: 12px; height: 12px; margin-right: 6px; border-radius: 3px; border: 2px solid var(--vg-line); background: var(--vg-fill); vertical-align: -1px; }
    .vg { --vg-step: 24px; width: max-content; min-width: 100%; }
    .vg ul { list-style: none; margin: 0; padding: 0 0 0 var(--vg-step); position: relative; }
    .vg > ul { padding: 0; }
    .vg li { display: flex; align-items: center; position: relative; padding: 5px 0 5px var(--vg-step); }
    .vg > ul > li { padding-left: 0; }
    .vg ul ul::before, .vg li li::after { content: ''; position: absolute; left: 0; top: 50%; width: var(--vg-step); border-top: 2px solid #c3cad6; }
    .vg li li::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; border-left: 2px solid #c3cad6; }
    .vg li li:first-child::before { top: 50%; }
    .vg li li:last-child::before { bottom: 50%; }
    .vg-node { --vg-fill: #fff; --vg-line: #c3cad6; flex: none; position: relative; z-index: 1; min-width: 120px; max-width: 230px; padding: 7px 11px; border: 2px solid var(--vg-line); border-radius: 8px; background: var(--vg-fill); font-size: 12px; line-height: 1.4; color: #4b5563; }
    .vg-node small { display: block; font-size: 11px; }
    .vg-node strong { display: block; font-size: 14px; color: #1f2937; overflow-wrap: anywhere; }
    .vg-node em { font-style: normal; font-weight: 700; color: var(--vg-text); }
    .vg-node.is-top { --vg-fill: #1f3a93; --vg-line: #1f3a93; color: #dbe4ff; }
    .vg-node.is-top strong { color: #fff; }
    .vg-node.is-tree { --vg-fill: #e8edfb; --vg-line: #1f3a93; }
    .is-visible { --vg-fill: #eaf7ee; --vg-line: #1e7e34; --vg-text: #1b5e20; }
    .is-hidden { --vg-fill: #fff1cc; --vg-line: #d08700; --vg-text: #7a4b00; }
    .is-deleted { --vg-fill: #fdecea; --vg-line: #c0392b; --vg-text: #a02a1d; }
    .is-fresh { --vg-fill: #e6f2ff; --vg-line: #1f6fd1; --vg-text: #174f94; }
    .vg-node.is-deleted { border-style: dashed; }
    .vg-node.is-deleted strong { text-decoration: line-through; }
    .vg-note { margin: 14px 0 0; font-size: 12px; color: #6b7280; }
    @media (max-width: 767px) {
        .vg { --vg-step: 18px; width: auto; }
        .vg li { display: block; }
        .vg ul { padding-left: 12px; }
        .vg-node { max-width: none; }
        .vg ul ul::before { display: none; }
        .vg li li::after { top: 26px; }
        .vg li li:first-child::before { top: 0; }
        .vg li li:last-child::before { bottom: auto; height: 27px; }
    }
    .vt-takes { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; padding: 8px 10px; border-radius: 6px; background: #fff8e5; }
    .vt-takes select { max-width: 260px; }
    .vt-tag-new { font-size: 11px; line-height: 1; padding: 3px 6px; border-radius: 999px; background: #e6f4ea; color: #1b5e20; }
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
    <div class="d-flex align-items-center mb-1">
        <h6 class="fw-700 mb-0 mr-auto">{{ translate('Variations') }}</h6>
        <button type="button" class="vt-btn is-main" id="variation-diagram"><i class="las la-sitemap" aria-hidden="true"></i> <span>{{ translate('See diagram') }}</span></button>
    </div>
    <p class="text-muted mb-2">
        {{ translate('Pick an attribute and its values, and add levels under any value. Sold in more than one way, such as by volume and by weight? Add another tree.') }}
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
        var productId = @json($treeProduct->id ?? null);
        var deletedBefore = @json($removedSizes);
        var savedSizes = @json((object) $diagramSizes);
        var looseSizes = @json($diagramLoose);
        var removed = [];
        var steps = [];
        var trees = read();

        // Tags in this script are left open on purpose (jQuery closes them), so the page's own tags stay easy to read.
        function read() {
            var saved = null;
            try { saved = JSON.parse($field.val()); } catch (e) {}
            var list = saved ? saved.trees || [saved] : [];
            removed = saved && saved.removed || [];
            // A draft can name something deleted from the masters since: start clean then.
            if (!list.length || (!editing && !list.every(known))) list = [blankTree()];
            return list;
        }

        function blankTree() {
            return { stock_id: null, attribute: null, options: [] };
        }

        function isTree(node) {
            return trees.indexOf(node) !== -1;
        }

        // Why the trees cannot be saved yet, or ''.
        function treesProblem() {
            if (trees.length > 1 && trees.some(function (tree) { return !tree.attribute; })) return text.needTree;
            for (var i = 0; i < trees.length; i++) {
                var found = problem(trees[i], text.product, null);
                if (found) return found;
            }
            return '';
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
                return node.open && !isTree(node) ? text.needAttribute + ' ' + name : '';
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
            var blank = trees.length === 1 && !trees[0].attribute && !hasSaved(trees[0]);
            $field.val(blank && !editing ? '' : JSON.stringify({ trees: trees.map(function (tree) { return output(tree, null); }), removed: removed }));
            // The add page keeps a draft of the form; the trees are part of it.
            if (!editing && typeof storeTempdata === 'function') storeTempdata($field);
            if (!treesProblem()) loadSizes();
        }

        // The draft puts its saved trees back this way.
        $field.on('change', function () {
            trees = read();
            redraw();
            if (trees[0].attribute) loadSizes();
        });

        function redraw() {
            $box.empty();
            if (steps.length) {
                var last = steps[steps.length - 1];
                var $notice = $('<div class="vt-notice" role="status">').append($('<i class="las la-info-circle">'), $('<div>'));
                steps.forEach(function (step) { $('<div>').text(step.text).appendTo($notice.children('div')); });
                button('la-undo', text.undo, function () {
                    steps.pop();
                    trees = JSON.parse(last.trees);
                    removed = last.removed;
                    last.hidden.forEach(function (id) { hideSize(id, false); });
                    redraw();
                    changed();
                }).appendTo($notice);
                $box.append($notice);
            }
            trees.forEach(function (tree, index) {
                var $tree = $('<div class="vt-tree">').appendTo($box);
                if (trees.length > 1) {
                    var $head = $('<div class="vt-tree-head">').appendTo($tree);
                    var count = tree.attribute ? sizesIn(tree) : 0;
                    $('<span class="vt-number">').text(index + 1).appendTo($head);
                    $('<strong>').text(tree.attribute ? byId[tree.attribute].name : text.newTree).appendTo($head);
                    if (count) $('<span class="vt-count">').text(count + ' ' + (count === 1 ? text.size : text.sizes)).appendTo($head);
                    removeButton(text.removeTree, function () { removeTree(tree); }).appendTo($head);
                }
                $tree.append(level(tree, null, 0));
            });
            if (trees.length < masters.length && trees.every(function (tree) { return tree.attribute; })) {
                button('la-plus', text.addTree, function () {
                    trees.push(blankTree());
                    redraw();
                }).addClass('is-main').appendTo($box);
            }
            var gone = deletedBefore.filter(function (size) { return !trees.some(function (tree) { return savedIds(tree).indexOf(size.id) !== -1; }); });
            if (gone.length) {
                var $gone = $('<div class="vt-removed">').text(text.removedBefore + ':').appendTo($box);
                var $goneChips = $('<div class="vt-chips">').appendTo($gone);
                gone.forEach(function (size) {
                    $('<div class="vt-chip">').append($('<span>').text(size.name), button('la-undo', text.restore, function () { bringBack(size); })).appendTo($goneChips);
                });
            }
            AIZ.plugins.bootstrapSelect('refresh');
        }

        function button(icon, label, action) {
            return $('<button type="button" class="vt-btn">')
                .append($('<i class="las" aria-hidden="true">').addClass(icon), $('<span>').text(label)).on('click', action);
        }

        function removeButton(label, action) {
            return button('la-trash', label, action).addClass('is-danger');
        }

        function savedIds(node) {
            return (node.stock_id !== null && node.stock_id !== undefined ? [node.stock_id] : [])
                .concat(node.options.reduce(function (ids, option) { return ids.concat(savedIds(option)); }, []));
        }

        // One line above the trees for each thing asked for, and Undo takes back the last one.
        function remember(what, hidden) {
            steps.push({ text: what, trees: JSON.stringify(trees), removed: removed.slice(), hidden: hidden || [] });
        }

        function hideSize(id, hide) {
            var $toggle = $('#choice_form [name="is_hidden_s' + id + '"]');
            if ($toggle.length) {
                $toggle.prop('checked', hide);
                hiddenFields($toggle[0], true);
            }
        }

        /** Ask before saved sizes go. `level` = {depth} takes a level off and keeps the value above it. */
        function ask(ids, level, onDelete) {
            $.post(@json(route('products.variation_delete')), {
                _token: AIZ.data.csrf, id: productId, stock_ids: ids, level: level ? 1 : 0, depth: level ? level.depth : 0,
            }).done(function (html) {
                var $modal = $('<div class="modal fade" tabindex="-1" role="dialog" aria-modal="true">');
                $('<div class="modal-content">').html(html)
                    .appendTo($('<div class="modal-dialog modal-lg modal-dialog-centered" role="document">').appendTo($modal));
                var $body = $modal.find('.vd-body');
                var go = JSON.parse($body.attr('data-go'));
                $modal.on('click', '[data-answer]', function () {
                    var answer = $(this).attr('data-answer');
                    $modal.modal('hide');
                    if (answer === 'hide') {
                        var shown = go.filter(function (id) { return !$('#choice_form [name="is_hidden_s' + id + '"]').is(':checked'); });
                        remember($body.attr('data-hide-label') + ' ' + text.willHide, shown);
                        go.forEach(function (id) { hideSize(id, true); });
                        redraw();
                    } else if (answer === 'delete') {
                        remember($body.attr('data-label') + ' ' + (level ? text.willRemove : text.willDelete));
                        removed = removed.concat(go);
                        onDelete(parseInt($body.attr('data-keep'), 10) || null);
                        redraw();
                        changed();
                    }
                }).on('hidden.bs.modal', function () { $modal.remove(); }).appendTo('body').modal('show');
            }).fail(function () { AIZ.plugins.notify('danger', text.failed); });
        }

        function removeTree(tree) {
            var ids = savedIds(tree);
            var drop = function () { trees.splice(trees.indexOf(tree), 1); };
            if (!ids.length) {
                drop();
                redraw();
                changed();
            } else if (!trees.some(function (other) { return other !== tree && other.attribute && other.options.length; })) {
                AIZ.plugins.notify('warning', text.only);
            } else {
                ask(ids, null, drop);
            }
        }

        // The value above stays and is sold again itself, with the stock of one size of the level.
        function removeLevel(node, depth) {
            ask(savedIds(node), { depth: depth }, function (keep) {
                node.stock_id = keep;
                node.attribute = null;
                node.options = [];
                node.takes = null;
                node.open = false;
            });
        }

        function removeValue(node, option, depth) {
            var ids = savedIds(option);
            var drop = function () {
                node.options.splice(node.options.indexOf(option), 1);
                if (String(node.takes) === String(option.value)) node.takes = null;
            };
            if (!ids.length) {
                drop();
                redraw();
                changed();
            } else if (node.options.some(function (other) { return other !== option; })) {
                ask(ids, null, drop);
            } else if (isTree(node)) {
                removeTree(node);
            } else {
                removeLevel(node, depth);
            }
        }

        function bringBack(size) {
            var before = JSON.stringify(trees);
            var tree = trees.filter(function (item) { return item.attribute === size.path[0].attribute; })[0]
                || trees.filter(function (item) { return !item.attribute && !hasSaved(item); })[0];
            if (!tree) trees.push(tree = blankTree());
            var node = tree;
            var fits = size.path.every(function (step) {
                if (!node.attribute) {
                    if (hasSaved(node)) return false;
                    node.attribute = step.attribute;
                }
                if (node.attribute !== step.attribute) return false;
                var next = node.options.filter(function (option) { return String(option.value) === step.value; })[0];
                if (!next) node.options.push(next = { value: step.value, stock_id: null, attribute: null, options: [] });
                node = next;
                return true;
            });
            if (!fits || node.attribute || hasSaved(node)) {
                trees = JSON.parse(before);
                AIZ.plugins.notify('warning', text.noPlace);
                return;
            }
            var now = JSON.stringify(trees);
            trees = JSON.parse(before);
            remember(size.name + ' ' + text.willRestore);
            trees = JSON.parse(now);
            (function mark(list) {
                var at = null;
                size.path.forEach(function (step, index) {
                    at = index === 0 ? list.filter(function (item) { return item.attribute === step.attribute; })[0] : at;
                    at = at.options.filter(function (option) { return String(option.value) === step.value; })[0];
                });
                at.stock_id = size.id;
            })(trees);
            redraw();
            changed();
        }

        // Only the last level of each branch is a size.
        function sizesIn(node) {
            return node.attribute ? node.options.reduce(function (sum, option) { return sum + sizesIn(option); }, 0) : 1;
        }

        // `depth` is how many levels are above this one.
        function level(node, carried, depth) {
            var id = node.stock_id !== null && node.stock_id !== undefined ? node.stock_id : carried;
            var locked = node.options.some(hasSaved);
            var $level = $('<div class="vt-level">');
            var $pickers = $('<div class="vt-pickers">').appendTo($level);

            var $attribute = $('<select class="form-control aiz-selectpicker" data-live-search="true">')
                .attr('title', text.attribute).prop('disabled', locked);
            masters.forEach(function (attribute) {
                // Two trees starting with the same attribute would be one tree.
                if (isTree(node) && trees.some(function (tree) { return tree !== node && tree.attribute === attribute.id; })) return;
                $('<option>').val(attribute.id).text(attribute.name)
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
            $('<div class="vt-attribute">').append($attribute).appendTo($pickers);

            if (node.attribute) {
                var picked = node.options.map(function (option) { return String(option.value); });
                var $values = $('<select class="form-control aiz-selectpicker" data-live-search="true" data-selected-text-format="count > 4" multiple>')
                    .attr('title', text.values);
                byId[node.attribute].values.forEach(function (value) {
                    var at = picked.indexOf(value.id);
                    $('<option>').val(value.id).text(value.name).attr('selected', at !== -1 ? 'selected' : null)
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
                $('<div class="vt-values">').append($values).appendTo($pickers);
            }

            if (locked && !isTree(node)) {
                removeButton(text.remove, function () { removeLevel(node, depth); }).appendTo($pickers);
            } else if (!locked && (!isTree(node) || node.attribute && (trees.length === 1 || hasSaved(node)))) {
                removeButton(text.remove, function () {
                    node.attribute = null;
                    node.options = [];
                    node.takes = null;
                    node.open = false;
                    redraw();
                    changed();
                }).appendTo($pickers);
            }

            if (id !== null && node.attribute && node.options.length) {
                var $takes = $('<select class="form-control form-control-sm">')
                    .append($('<option value="">').text(text.choose));
                node.options.forEach(function (option) {
                    $('<option>').val(option.value).text(byId[node.attribute].names[option.value])
                        .prop('selected', String(option.value) === String(node.takes)).appendTo($takes);
                });
                $takes.on('change', function () {
                    node.takes = $(this).val() || null;
                    redraw();
                    changed();
                });
                $('<div class="vt-takes">').append($('<span>').text(text.takes), $takes).appendTo($level);
            }

            // Values that end here sit side by side; a value with a level below it gets its own block.
            var $chips = $('<div class="vt-chips">');
            node.options.forEach(function (option) {
                var takes = id !== null && String(option.value) === String(node.takes) ? id : null;
                var branch = option.attribute || option.open;
                var isNew = takes === null && !hasSaved(option);
                var $head = branch
                    ? $('<div class="vt-option-head">').appendTo($('<div class="vt-option">').appendTo($level))
                    : $('<div class="vt-chip">').toggleClass('is-new', isNew).appendTo($chips);
                $('<strong>').text(byId[node.attribute].names[option.value] || option.value).appendTo($head);
                if (isNew) $('<span class="vt-tag-new">').text(text.new).appendTo($head);

                if (!branch) {
                    button('la-plus', text.add, function () {
                        option.open = true;
                        redraw();
                    }).appendTo($head);
                }
                var name = byId[node.attribute].names[option.value] || option.value;
                removeButton('', function () { removeValue(node, option, depth); }).addClass('is-icon')
                    .attr({ title: text.delete + ' ' + name, 'aria-label': text.delete + ' ' + name }).appendTo($head);
                if (!branch) return;
                if (option.options.length && node.options.some(function (other) { return copyTarget(other, option); })) {
                    button('la-copy', text.copy, function () {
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
                $head.parent().append(level(option, takes, depth + 1));
            });
            if ($chips.children().length) $chips.insertAfter($level.children('.vt-pickers, .vt-takes').last());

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

        // ----- the diagram: the trees as they are on the form now, plus the deleted sizes still on record -----

        function isHidden(id) {
            var $toggle = $('#choice_form [name="is_hidden_s' + id + '"]');
            if ($toggle.length) return $toggle.is(':checked');
            var wasDeleted = deletedBefore.some(function (size) { return size.id === id; });
            return !wasDeleted && !!(savedSizes[id] && savedSizes[id].hidden);
        }

        function diagramNode(step) {
            var attribute = byId[step.attribute];
            return { step: step, top: attribute ? attribute.name : '', name: attribute && attribute.names[step.value] || step.value, id: null, state: '', kids: [] };
        }

        function diagramKids(node) {
            return node.options.map(function (option) {
                var item = diagramNode({ attribute: node.attribute, value: String(option.value) });
                item.kids = option.attribute ? diagramKids(option) : [];
                if (!item.kids.length) setSize(item, option.stock_id);
                return item;
            });
        }

        function setSize(item, id) {
            item.id = id;
            item.state = id === null ? 'fresh' : isHidden(id) ? 'hidden' : 'visible';
        }

        function addDeleted(top, id) {
            var path = savedSizes[id] ? savedSizes[id].path : [];
            if (!path.length) return;
            var list = top.kids.filter(function (item) { return item.tree === path[0].attribute; })[0];
            if (!list) top.kids.push(list = { tree: path[0].attribute, name: (byId[path[0].attribute] || {}).name || '', state: 'tree', kids: [] });
            path.forEach(function (step, index) {
                var last = index === path.length - 1;
                var next = list.kids.filter(function (item) { return item.step.attribute === step.attribute && item.step.value === step.value; })[0];
                // The same value picked again is that size coming back.
                if (last && next && next.state === 'fresh') return setSize(next, id);
                if (!next || last) {
                    list.kids.push(next = diagramNode(step));
                    if (last) {
                        next.id = id;
                        next.state = removed.indexOf(id) !== -1 ? 'goes' : 'deleted';
                    }
                }
                list = next;
            });
        }

        // A value with levels below has the colour of its sizes when they are all the same.
        function colour(item) {
            if (item.state && item.state !== 'tree') return item.state === 'goes' ? 'deleted' : item.state;
            var found = item.kids.map(colour).filter(function (state, index, all) { return all.indexOf(state) === index; });
            return found.length === 1 ? found[0] : '';
        }

        function drawNode(item, counts, under) {
            var state = item.state === 'top' || item.state === 'tree' ? item.state : colour(item);
            var $node = $('<div class="vg-node">').addClass(state ? 'is-' + state : '');
            // Right under its tree the attribute's name is already there.
            if (item.top && !(under && under.state === 'tree')) $('<small>').text(item.top).appendTo($node);
            $('<strong>').text(item.name).appendTo($node);
            var size = item.id ? savedSizes[item.id] : null;
            if (size) $('<div>').text(text.sku + ' ' + (size.sku || '—') + ' · ' + Number(size.pieces).toLocaleString() + ' ' + text.pieces).appendTo($node);
            if (item.note) $('<div>').text(item.note).appendTo($node);
            if (text[item.state] && item.state !== 'top') {
                $('<em>').text(text[item.state]).appendTo($node);
                counts[state] = (counts[state] || 0) + 1;
            }
            var $item = $('<li>').append($node);
            if (item.kids.length) $('<ul>').append(item.kids.map(function (kid) { return drawNode(kid, counts, item); })).appendTo($item);
            return $item;
        }

        function showDiagram() {
            var top = { name: $('#choice_form [name="name"]').val() || text.product, state: 'top', kids: [] };
            var now = trees.map(function (tree) { return output(tree, null); });
            now.forEach(function (tree) {
                if (tree.attribute) {
                    top.kids.push({ tree: tree.attribute, name: byId[tree.attribute].name, state: 'tree', kids: diagramKids(tree) });
                } else if (tree.stock_id !== null) {
                    // One size only: the product is the size.
                    setSize(top, tree.stock_id);
                }
            });
            var shown = now.reduce(function (ids, tree) { return ids.concat(savedIds(tree)); }, []);
            deletedBefore.map(function (size) { return size.id; }).concat(removed)
                .filter(function (id, index, all) { return shown.indexOf(id) === -1 && all.indexOf(id) === index; })
                .forEach(function (id) { addDeleted(top, id); });
            if (looseSizes.length) {
                top.kids.push({ name: text.loose, state: 'tree', kids: looseSizes.map(function (size) {
                    var item = { step: {}, name: size.name, kids: [] };
                    setSize(item, size.id);
                    return item;
                }) });
            }
            if (!top.kids.length && !top.id) top.note = text.noSizes;

            var counts = {};
            var $list = $('<ul>').append(drawNode(top, counts));
            var $legend = $('<div class="vg-legend">');
            ['visible', 'hidden', 'deleted', 'fresh'].forEach(function (state) {
                if (state !== 'fresh' || counts.fresh) $('<span>').addClass('is-' + state).text(text[state] + ' (' + (counts[state] || 0) + ')').appendTo($legend);
            });
            var $modal = $('<div class="modal fade" tabindex="-1" role="dialog" aria-modal="true">').attr('aria-label', text.diagram);
            $('<div class="modal-content">').append(
                $('<div class="modal-header">').append(
                    $('<h5 class="modal-title fs-17">').text(text.diagram),
                    $('<button type="button" class="close" data-dismiss="modal">').attr('aria-label', text.close).text('×')
                ),
                $('<div class="modal-body vg-body">').append($legend, $('<div class="vg">').append($list), editing ? $('<p class="vg-note">').text(text.goneNote) : '')
            ).appendTo($('<div class="modal-dialog modal-xl modal-dialog-centered" role="document">').appendTo($modal));
            $modal.on('hidden.bs.modal', function () { $modal.remove(); }).appendTo('body').modal('show');
        }

        $('#variation-diagram').on('click', showDiagram);

        // The size cards.
        $(document).on('change', '.variant-hidden-toggle', function () { hiddenFields(this, true); });

        function hiddenFields(toggle, clicked) {
            var hidden = $(toggle).is(':checked');
            var $card = $(toggle).closest('.sku-card');
            var $sku = $card.find('.variant-sku-input');
            $card.find('input[type=hidden]').prop('disabled', hidden);
            if (hidden) {
                $sku.val($sku.attr('data-saved-sku') || '-');
            } else if (clicked && $sku.val() === '-') {
                $sku.val($sku.attr('data-saved-sku') || '');
            }
            $sku.prop('required', !hidden && !$sku.is('[data-optional]'));
        }

        // The cards reload when a tree changes: one the user opened or closed stays that way.
        var cardOpen = {};
        $(document).on('shown.bs.collapse hidden.bs.collapse', '#skuAccordion .size-body', function (event) {
            if (event.target === this) cardOpen[this.id] = event.type === 'shown';
        });
        $(document).on('click', '[data-size-cards]', function () {
            $('#skuAccordion .size-body').collapse($(this).attr('data-size-cards'));
        });

        window.variationSizesLoaded = function () {
            $('.variant-hidden-toggle').each(function () { hiddenFields(this, false); });
            $('#skuAccordion .size-body').each(function () {
                if (cardOpen[this.id] === undefined) return;
                $(this).toggleClass('show', cardOpen[this.id]);
                $('[data-target="#' + this.id + '"]').attr('aria-expanded', String(cardOpen[this.id])).toggleClass('collapsed', !cardOpen[this.id]);
            });
        };

        // A field the browser refuses must be in sight: open its card.
        document.getElementById('choice_form').addEventListener('invalid', function (event) {
            $(event.target).closest('.size-body').addClass('show');
        }, true);

        /** Why the form cannot be saved yet, or ''. */
        window.variationTreeProblem = function () {
            var found = treesProblem();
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
