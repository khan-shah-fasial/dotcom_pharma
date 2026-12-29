<?php

namespace App\Services;

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Color;
use App\Models\Product;
use App\Models\ProductStock;
use App\Utility\ProductUtility;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * A product's variations as a tree: each branch has its own values and can go as deep as it needs.
 * Only the end of a branch is sold, and that end is one product_stocks row (a "size").
 *
 * The tree is not stored anywhere else: it is read back from the sizes themselves (id_variant holds
 * the attribute value ids from the top of the branch to its end). So a combination nobody added does
 * not exist, on the product form or in the shop.
 *
 * A node is ['stock_id' => ?int, 'attribute' => ?string, 'options' => node[]]; an option also has
 * 'value' (attribute value id, or the color code). 'attribute' is an attribute id or 'color'.
 */
class VariationTree
{
    public const COLOR = 'color';

    private const MAX_DEPTH = 30;

    // ----- reading ---------------------------------------------------------------------

    /**
     * @return array{root: array, loose: array<int, array{stock: ProductStock, reason: string}>, paths: array<int, array>}
     *         'loose' are saved sizes that do not fit the tree; they are kept as they are.
     */
    public static function fromProduct(Product $product, bool $visibleOnly = false): array
    {
        $stocks = $product->stocks
            ->filter(fn ($stock) => !$visibleOnly || !$stock->is_hidden)
            ->sortBy(fn ($stock) => [(int) (trim((string) $stock->variant) === ''), (int) $stock->is_hidden, (int) $stock->id])
            ->values();

        $lookup = self::lookupFor($stocks, $product);
        $root = self::node();
        $loose = [];
        $paths = [];

        foreach ($stocks as $stock) {
            $path = self::pathOf($stock, $lookup);
            $reason = $path === null
                ? translate('Its values are not in the attribute master or in this product.')
                : self::insert($root, $path, (int) $stock->id);
            if ($reason !== null) {
                $loose[] = ['stock' => $stock, 'reason' => $reason];
                continue;
            }
            $paths[(int) $stock->id] = $path;
        }

        return compact('root', 'loose', 'paths');
    }

    /** What the shop needs to let a customer pick: one entry per size on sale, with its steps in order. */
    public static function shopSizes(Product $product, array $pills = []): array
    {
        $paths = self::fromProduct($product, true)['paths'];
        $names = self::attributeNames(collect($paths)->flatten(1)->pluck('attribute')->all());
        $byId = $product->stocks->keyBy('id');
        $sizes = [];

        foreach ($paths as $stockId => $path) {
            $variant = trim((string) $byId[$stockId]->variant);
            $sizes[] = [
                'stock_id' => $stockId,
                'steps' => array_map(fn ($step) => [
                    'key' => $step['attribute'] === self::COLOR ? 'color' : 'attribute_id_' . $step['attribute'],
                    'name' => str_replace('_', ' ', $names[$step['attribute']] ?? ''),
                    'value' => $step['text'],
                    'label' => str_replace('_', ' ', $step['text']),
                    'color' => $step['attribute'] === self::COLOR ? $step['value'] : null,
                ], $path),
                'offers' => array_values(array_unique(array_column(
                    array_filter($pills, fn ($pill) => $pill['variant'] === $variant),
                    'text'
                ))),
            ];
        }

        return $sizes;
    }

    /** The size the customer picked. Null when nothing was sent; false when it is not on sale. */
    public static function requestedSize(Product $product, Request $request): ProductStock|false|null
    {
        if (!$request->filled('product_stock_id')) {
            return null;
        }

        return $product->stocks()
            ->where('is_hidden', 0)
            ->whereKey((int) $request->input('product_stock_id'))
            ->first() ?: false;
    }

    /** @return array<string, string> attribute id (or 'color') => name */
    public static function attributeNames(array $attributes): array
    {
        $ids = array_filter(array_unique(array_map('strval', $attributes)), 'ctype_digit');
        $names = [self::COLOR => translate('Color')];
        foreach (Attribute::whereIn('id', $ids)->get() as $attribute) {
            $names[(string) $attribute->id] = (string) $attribute->getTranslation('name');
        }

        return $names;
    }

    // ----- saving ----------------------------------------------------------------------

    /**
     * Read the tree posted by the product form and check it against the masters and the saved sizes.
     *
     * @return array<int, array{key: string, stock_id: ?int, extended: bool, path: array, variant: string, id_variant: ?string}>|null
     *         null when the product has no variations and no size yet, so there is nothing to place
     * @throws InvalidArgumentException with a message for the person filling the form
     */
    public static function parse(?string $json, ?Product $product = null): ?array
    {
        $root = json_decode((string) $json, true, 512);
        if (!is_array($root)) {
            throw new InvalidArgumentException(translate('The variations could not be read. Reload the page and try again.'));
        }

        $saved = $product ? self::fromProduct($product)['paths'] : [];
        $stocks = $product ? $product->stocks->keyBy('id') : collect();
        if (($root['attribute'] ?? null) === null && ($root['stock_id'] ?? null) === null && $saved === []) {
            return $stocks->isEmpty() ? null : [];
        }

        $ends = [];
        self::walk($root, [], $ends);
        $ends = self::withMasterValues($ends);

        $kept = [];
        $texts = [];
        // Sizes that are not part of the tree still own their text.
        foreach ($stocks as $id => $stock) {
            if (!isset($saved[$id]) && trim((string) $stock->variant) !== '') {
                $texts[self::textKey($stock->variant)] = true;
            }
        }

        $leaves = [];
        foreach ($ends as $end) {
            $path = $end['path'];
            $stockId = $end['stock_id'];
            $variant = implode('-', array_map(fn ($step) => str_replace(' ', '', $step['text']), $path));
            $idVariant = $path === [] ? null : implode('-', array_map([self::class, 'idSegment'], $path));
            $extended = false;

            if ($stockId !== null) {
                if (!isset($saved[$stockId]) || isset($kept[$stockId])) {
                    throw new InvalidArgumentException(translate('A saved size does not match this product. Reload the page and try again.'));
                }
                $before = $saved[$stockId];
                if (self::pathKey(array_slice($path, 0, count($before))) !== self::pathKey($before)) {
                    throw new InvalidArgumentException(translate('A saved size cannot be moved to another branch. Reload the page and try again.'));
                }
                $kept[$stockId] = true;
                $extended = count($path) > count($before);
                $savedText = (string) $stocks[$stockId]->variant;
                if (!$extended) {
                    // Untouched: keep the exact text its carts and orders already use.
                    $variant = $savedText;
                    $idVariant = $stocks[$stockId]->id_variant ?: $idVariant;
                } elseif ($before !== []) {
                    $added = array_slice($path, count($before));
                    $variant = $savedText . '-' . implode('-', array_map(fn ($step) => str_replace(' ', '', $step['text']), $added));
                    $idVariant = ($stocks[$stockId]->id_variant ?: implode('-', array_map([self::class, 'idSegment'], $before)))
                        . '-' . implode('-', array_map([self::class, 'idSegment'], $added));
                }
            }

            $label = $variant === '' ? translate('This product') : $variant;
            if (strlen($variant) > 255 || strlen((string) $idVariant) > 191) {
                throw new InvalidArgumentException(translate('This branch is too long to save') . ': ' . $label);
            }
            // Saved sizes that already share a name are old data, and still save as they are.
            if (($stockId === null || $extended) && isset($texts[self::textKey($variant)])) {
                throw new InvalidArgumentException(translate('Two sizes would have the same name') . ': ' . $label);
            }
            $texts[self::textKey($variant)] = true;

            $leaves[] = [
                'key' => $stockId !== null ? 's' . $stockId : 'n' . substr(md5((string) $idVariant), 0, 16),
                'stock_id' => $stockId,
                'extended' => $extended,
                'path' => $path,
                'variant' => $variant,
                'id_variant' => $idVariant,
            ];
        }

        $missing = array_diff_key($saved, $kept);
        if ($missing !== []) {
            $names = array_map(fn ($id) => (string) $stocks[$id]->variant ?: translate('This product'), array_keys($missing));
            throw new InvalidArgumentException(translate('A saved size cannot be removed. Hide it instead') . ': ' . implode(', ', array_slice($names, 0, 5)));
        }

        return $leaves;
    }

    /**
     * The product-level lists (colors, attributes, values) that search, filters and renames read,
     * in the shape ProductService already takes. What the product already lists stays, in its order.
     */
    public static function choices(array $leaves, ?Product $product = null): array
    {
        $colors = [];
        $values = [];
        foreach ((array) json_decode($product->colors ?? '[]', true) as $code) {
            $colors[(string) $code] = (string) $code;
        }
        foreach ((array) json_decode($product->choice_options ?? '[]', true) as $choice) {
            foreach ((array) ($choice['values'] ?? []) as $text) {
                $values[(string) $choice['attribute_id']][(string) $text] = (string) $text;
            }
        }
        foreach ($leaves as $leaf) {
            foreach ($leaf['path'] as $step) {
                if ($step['attribute'] === self::COLOR) {
                    $colors[$step['value']] = $step['value'];
                } else {
                    $values[$step['attribute']][$step['text']] = $step['text'];
                }
            }
        }

        $choices = ['variation_leaves' => true];
        if ($values !== []) {
            $choices['choice_no'] = array_map('strval', array_keys($values));
            foreach ($values as $attribute => $texts) {
                $choices['choice_options_' . $attribute] = array_map('strval', array_values($texts));
            }
        }
        if ($colors !== []) {
            $choices['colors_active'] = 1;
            $choices['colors'] = array_values($colors);
        }

        return $choices;
    }

    // ----- internals -------------------------------------------------------------------

    private static function node(array $extra = []): array
    {
        return $extra + ['stock_id' => null, 'attribute' => null, 'options' => []];
    }

    /** Add one size to the tree. Returns why it does not fit, or null when it was added. */
    private static function insert(array &$root, array $path, int $stockId): ?string
    {
        $clash = translate('It clashes with another size of this product.');

        // Look first, so a size that does not fit leaves nothing half-made behind.
        $node = $root;
        foreach ($path as $step) {
            if ($node['stock_id'] !== null || ($node['attribute'] !== null && $node['attribute'] !== $step['attribute'])) {
                return $clash;
            }
            $index = self::optionIndex($node, $step['value']);
            if ($index === null) {
                $node = self::node();
                break;
            }
            $node = $node['options'][$index];
        }
        if ($node['stock_id'] !== null || $node['options'] !== []) {
            return $clash;
        }

        $at = &$root;
        foreach ($path as $step) {
            $at['attribute'] = $step['attribute'];
            $index = self::optionIndex($at, $step['value']);
            if ($index === null) {
                $at['options'][] = self::node(['value' => $step['value']]);
                $index = count($at['options']) - 1;
            }
            $at = &$at['options'][$index];
        }
        $at['stock_id'] = $stockId;

        return null;
    }

    private static function optionIndex(array $node, string $value): ?int
    {
        foreach ($node['options'] as $index => $option) {
            if ($option['value'] === $value) {
                return $index;
            }
        }

        return null;
    }

    private static function lookupFor($stocks, Product $product): array
    {
        $segments = [];
        foreach ($stocks as $stock) {
            $ids = trim((string) $stock->id_variant);
            if ($ids === '' && trim((string) $stock->variant) !== '') {
                // Older sizes hold only the text; read the ids from the product's options.
                $ids = (string) ProductUtility::resolve_id_variant_for_product_variant($product, (string) $stock->variant);
            }
            $segments[(int) $stock->id] = $ids === '' ? [] : explode('-', $ids);
        }

        $all = array_unique(array_merge([], ...array_values($segments)));
        $values = AttributeValue::whereIn('id', array_filter($all, 'ctype_digit'))->whereHas('attribute')->get()->keyBy('id');
        $colors = [];
        if (array_filter($all, fn ($segment) => str_starts_with($segment, 'color_')) !== []) {
            foreach (Color::all() as $color) {
                $colors[self::colorSegment((string) $color->code)] ??= $color;
                $colors[self::colorSegment((string) $color->name)] ??= $color;
            }
        }

        return compact('segments', 'values', 'colors');
    }

    /** Steps from the top of the branch to this size; [] for a product with one size; null when unknown. */
    private static function pathOf(ProductStock $stock, array $lookup): ?array
    {
        $segments = $lookup['segments'][(int) $stock->id];
        if ($segments === []) {
            return trim((string) $stock->variant) === '' ? [] : null;
        }

        $path = [];
        foreach ($segments as $segment) {
            if (isset($lookup['colors'][$segment])) {
                $color = $lookup['colors'][$segment];
                $step = ['attribute' => self::COLOR, 'value' => (string) $color->code, 'text' => (string) $color->name];
            } elseif (ctype_digit($segment) && isset($lookup['values'][(int) $segment])) {
                $value = $lookup['values'][(int) $segment];
                $step = ['attribute' => (string) $value->attribute_id, 'value' => (string) $value->id, 'text' => (string) $value->value];
            } else {
                return null;
            }
            if (in_array($step['attribute'], array_column($path, 'attribute'), true)) {
                return null;
            }
            $path[] = $step;
        }

        return $path;
    }

    private static function walk(array $node, array $path, array &$ends): void
    {
        if (count($path) > self::MAX_DEPTH) {
            throw new InvalidArgumentException(translate('This branch is too long to save'));
        }

        $attribute = $node['attribute'] ?? null;
        if ($attribute === null || $attribute === '') {
            $stockId = $node['stock_id'] ?? null;
            $ends[] = ['path' => $path, 'stock_id' => is_numeric($stockId) ? (int) $stockId : null];

            return;
        }

        $attribute = is_scalar($attribute) ? (string) $attribute : '';
        if (in_array($attribute, array_column($path, 'attribute'), true)) {
            throw new InvalidArgumentException(translate('An attribute can be used only once in a branch'));
        }
        $options = array_filter((array) ($node['options'] ?? []), 'is_array');
        if ($options === []) {
            $name = self::attributeNames([$attribute])[$attribute] ?? translate('Attribute');
            throw new InvalidArgumentException(translate('Pick at least one value for') . ' ' . $name);
        }
        $seen = [];
        foreach ($options as $option) {
            $value = is_scalar($option['value'] ?? null) ? (string) $option['value'] : '';
            if (isset($seen[$value])) {
                throw new InvalidArgumentException(translate('The same value is picked twice in one level'));
            }
            $seen[$value] = true;
            self::walk($option, array_merge($path, [['attribute' => $attribute, 'value' => $value]]), $ends);
        }
    }

    /** Put the master's text on every step; anything not in the masters is refused. */
    private static function withMasterValues(array $ends): array
    {
        $steps = collect($ends)->pluck('path')->flatten(1);
        $values = AttributeValue::whereIn('id', $steps->where('attribute', '!=', self::COLOR)->pluck('value')->unique()->all())
            ->whereHas('attribute')->get()->keyBy('id');
        $colors = Color::whereIn('code', $steps->where('attribute', self::COLOR)->pluck('value')->unique()->all())->get()->keyBy('code');

        foreach ($ends as &$end) {
            foreach ($end['path'] as &$step) {
                $value = $step['attribute'] === self::COLOR ? $colors->get($step['value']) : $values->get((int) $step['value']);
                if (!$value || ($step['attribute'] !== self::COLOR && (string) $value->attribute_id !== $step['attribute'])) {
                    throw new InvalidArgumentException(translate('A value is not in the attribute master. Reload the page and pick it again.'));
                }
                $step['text'] = (string) ($step['attribute'] === self::COLOR ? $value->name : $value->value);
            }
            unset($step);
        }
        unset($end);

        return $ends;
    }

    private static function idSegment(array $step): string
    {
        return $step['attribute'] === self::COLOR ? self::colorSegment($step['value']) : $step['value'];
    }

    private static function colorSegment(string $value): string
    {
        return 'color_' . trim(preg_replace('/[^A-Za-z0-9_]/', '_', $value), '_');
    }

    private static function pathKey(array $path): string
    {
        return implode('|', array_map(fn ($step) => $step['attribute'] . ':' . $step['value'], $path));
    }

    /** Orders and carts find a size by its text, and the database compares it without case. */
    private static function textKey(?string $variant): string
    {
        return mb_strtolower(trim((string) $variant));
    }
}
