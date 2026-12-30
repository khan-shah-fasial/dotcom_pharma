{{--
    The customer's variation picker: one level at a time, and each level shows only what exists under
    the choice above it. The picked size is posted as product_stock_id; the server prices and sells
    that size. $sizes comes from App\Services\VariationTree::shopSizes().
--}}
@php
    $sizes = array_values(array_filter($sizes, fn ($size) => $size['steps'] !== []));
    // The customer's price group starts selected when it is itself one of the choices.
    $startValue = strtolower((string) get_user_subtype());
@endphp
@if ($sizes !== [])
    <div data-variation-picker>
        <input type="hidden" name="product_stock_id" value="{{ $sizes[0]['stock_id'] }}">
        <div data-variation-levels></div>
        <script type="text/javascript">
            (function () {
                // The popup's script runs outside its own markup, so find the picker that is not set up yet.
                var box = document.querySelector('[data-variation-picker]:not([data-ready])');
                box.setAttribute('data-ready', '1');
                var levels = box.querySelector('[data-variation-levels]');
                var picked = box.querySelector('[name="product_stock_id"]');
                var sizes = @json($sizes);
                var startValue = @json($startValue);

                function el(tag, className, content) {
                    var node = document.createElement(tag);
                    node.className = className;
                    if (content !== undefined) node.textContent = content;
                    return node;
                }

                function number(value) {
                    var found = String(value).match(/\d+(\.\d+)?/);
                    return found ? parseFloat(found[0]) : null;
                }

                // The sizes still possible after the first `depth` choices.
                function under(path, depth) {
                    return sizes.filter(function (size) {
                        for (var i = 0; i < depth; i++) {
                            if (!size.steps[i] || size.steps[i].value !== path[i]) return false;
                        }
                        return true;
                    });
                }

                // Draw every level below `depth`; the levels above stay as the customer left them.
                function draw(path, depth) {
                    while (levels.children.length > depth) levels.removeChild(levels.lastChild);
                    var left = under(path, depth);

                    while (left[0].steps.length > depth) {
                        var options = [];
                        left.forEach(function (size) {
                            var step = size.steps[depth];
                            if (!options.some(function (option) { return option.value === step.value; })) options.push(step);
                        });
                        options.sort(function (a, b) {
                            var x = number(a.label), y = number(b.label);
                            return x !== null && y !== null ? x - y : 0;
                        });
                        var wanted = path[depth];
                        if (!options.some(function (option) { return option.value === wanted; })) {
                            var start = options.filter(function (option) { return startValue && option.value.toLowerCase() === startValue; })[0];
                            wanted = (start || options[0]).value;
                        }
                        path = path.slice(0, depth).concat(wanted);
                        levels.appendChild(row(options, wanted, path, depth, left.length));
                        depth++;
                        left = under(path, depth);
                    }
                    picked.value = left[0].stock_id;
                    // The offers box under the picker follows the size.
                    box.dispatchEvent(new CustomEvent('size-picked', { bubbles: true, detail: picked.value }));
                }

                function row(options, wanted, path, depth, count) {
                    var wrap = el('div', 'product-variant-choices mt-2');
                    if (options[0].name.toLowerCase() === 'role') wrap.className += ' div_disable';
                    wrap.appendChild(el('div', 'text-dark fs-14 fw-500 mt-0 mb-2', options[0].name));
                    var list = wrap.appendChild(el('div', 'aiz-radio-inline d-flex flex-wrap align-items-start'));

                    options.forEach(function (option) {
                        var label = list.appendChild(el('label', 'aiz-megabox pl-0 mr-1 mb-2'));
                        var input = label.appendChild(document.createElement('input'));
                        input.type = 'radio';
                        input.name = option.key;
                        input.value = option.value;
                        input.checked = option.value === wanted;
                        input.setAttribute('data-level', depth);

                        var face = label.appendChild(el('span', 'aiz-megabox-elem d-flex align-items-center justify-content-center ' + (option.color ? 'p-1' : 'py-1 px-3'), option.color ? '' : option.label));
                        face.style.setProperty('border-radius', '5px', 'important');
                        if (option.color) {
                            var dot = face.appendChild(el('span', 'size-25px d-inline-block rounded'));
                            dot.style.background = option.color;
                            label.title = option.label;
                        }

                        // An offer goes on the button that decides the size.
                        var below = under(path.slice(0, depth).concat(option.value), depth + 1);
                        if (below.length === 1 && count > 1) {
                            below[0].offers.forEach(function (offer) { label.appendChild(el('span', 'variant-offer', offer)); });
                        }
                    });
                    return wrap;
                }

                function chosen() {
                    return Array.prototype.map.call(levels.querySelectorAll('input:checked'), function (input) { return input.value; });
                }

                levels.addEventListener('change', function (event) {
                    draw(chosen(), parseInt(event.target.getAttribute('data-level'), 10) + 1);
                });

                // Pick a size from code. Returns false when it is not one of these sizes.
                box.pickSize = function (stockId) {
                    var size = sizes.filter(function (item) { return String(item.stock_id) === String(stockId); })[0];
                    if (!size) return false;
                    draw(size.steps.map(function (step) { return step.value; }), 0);
                    return true;
                };

                draw([], 0);
            })();
        </script>
    </div>
@endif
