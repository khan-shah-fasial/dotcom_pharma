<?php

namespace App\Services;

use App\Models\BatchMaster;
use App\Models\Cart;
use App\Models\DiscountMaster;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseHistory;
use App\Models\TaxMaster;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Where a size of a product has data: the masters, carts and orders. Deleting a size reads this twice:
 * to tell the person what is there, and to decide if the size can really go or must only be put away
 * (ProductStock::REMOVED) so that none of that data loses its size.
 */
class VariationUse
{
    /** @return array<int, array{place: string, detail: string}> [] when nothing uses this size */
    public static function of(Product $product, ProductStock $stock): array
    {
        $places = [
            translate('Batch / Lot Master') => self::batchMasters($stock),
            translate('Stock not in Batch Master') => self::oldBatches($stock),
            translate('Discount Master') => self::discounts($stock),
            translate('Tax Master') => self::taxes($stock),
            translate('Weight And Dimension Master') => self::dimensions($stock),
            translate('Customer carts') => self::carts($product, $stock),
            translate('Past orders') => self::orders($product, $stock),
            translate('Purchase History') => self::purchases($stock),
        ];
        $uses = [];
        foreach (array_filter($places) as $place => $detail) {
            $uses[] = compact('place', 'detail');
        }

        return $uses;
    }

    /** Can the row itself go? Not while anything points at it, a batch taken out of Batch Master included. */
    public static function none(Product $product, ProductStock $stock): bool
    {
        return self::of($product, $stock) === []
            && !(BatchMaster::tableReady() && BatchMaster::query()->where('product_stock_id', $stock->id)->exists());
    }

    public static function pieces(ProductStock $stock): int
    {
        return (int) $stock->batches->sum('qty');
    }

    /** What Batch Master itself lists for this size. */
    private static function batchMasters(ProductStock $stock): string
    {
        $masters = self::masterRows($stock);

        return $masters->isEmpty() ? '' : self::batchText($masters->pluck('batch_code'), (int) $masters->sum('qty'), $masters->pluck('expiry_date'));
    }

    /** Stock from before Batch Master, which that master does not list. */
    private static function oldBatches(ProductStock $stock): string
    {
        $lots = $stock->batches->whereNotIn('id', self::masterRows($stock)->pluck('source_product_batch_id')->filter()->all());

        return $lots->isEmpty() ? '' : self::batchText($lots->pluck('batch'), (int) $lots->sum('qty'), $lots->pluck('product_exp_date'));
    }

    private static function masterRows(ProductStock $stock)
    {
        if (!BatchMaster::tableReady()) {
            return collect();
        }

        return BatchMaster::query()->where('product_stock_id', $stock->id)
            ->when(BatchMaster::extendedColumnsReady(), fn ($query) => $query->whereNull('removed_at'))->get();
    }

    private static function batchText($names, int $pieces, $expiries): string
    {
        $count = $names->count();
        $names = $names->map(fn ($name) => trim((string) $name))->filter(fn ($name) => trim($name, '-0 ') !== '');
        $expiry = $expiries->filter()->max();

        return $count . ' ' . ($count === 1 ? translate('batch') : translate('batches'))
            . ($names->isNotEmpty() ? ' (' . self::short($names->all()) . ')' : '')
            . ', ' . number_format($pieces) . ' ' . translate('pieces')
            . ($expiry ? ', ' . translate('expiry') . ' ' . Carbon::parse($expiry)->format('M Y') : '');
    }

    private static function discounts(ProductStock $stock): string
    {
        $lots = $stock->batches->pluck('id')->map(fn ($id) => (string) $id)->all();
        $masterLots = BatchMaster::tableReady()
            ? BatchMaster::query()->where('product_stock_id', $stock->id)->pluck('id')->map(fn ($id) => 'bm-' . $id)->all()
            : [];
        $freeIn = DB::table('discount_master_slabs')
            ->join('discount_master_roles', 'discount_master_roles.id', '=', 'discount_master_slabs.discount_master_role_id')
            ->where('scheme_product_stock_id', $stock->id)->pluck('discount_master_id')->all();

        $found = DiscountMaster::query()->get()->filter(function ($discount) use ($stock, $lots, $masterLots, $freeIn) {
            $sheet = $discount->sheetPayload();

            return in_array($stock->id, [(int) $discount->product_stock_id, (int) $discount->scheme_product_stock_id], true)
                || in_array((string) $discount->batch_id, $lots, true)
                || in_array($discount->id, $freeIn)
                || in_array((string) $stock->id, array_map('strval', (array) ($sheet['scope_products'] ?? [])), true)
                || array_intersect(array_map('strval', (array) ($sheet['batch_ids'] ?? [])), array_merge($lots, $masterLots)) !== [];
        });
        if ($found->isEmpty()) {
            return '';
        }

        return $found->count() . ' ' . ($found->count() === 1 ? translate('discount') : translate('discounts'))
            . ' (' . self::short($found->map(fn ($discount) => trim($discount->discountTypeLabel() . ' ' . $discount->discount_code))->all()) . ')';
    }

    private static function taxes(ProductStock $stock): string
    {
        if (!TaxMaster::tableReady()) {
            return '';
        }
        $codes = TaxMaster::query()->get()->filter(function ($tax) use ($stock) {
            foreach (['applied_on_sku', 'applied_on_variant'] as $column) {
                foreach (TaxMaster::appliedItems($tax->getAttributes()[$column] ?? null) as $item) {
                    if ((string) (is_array($item) ? ($item['id'] ?? '') : $item) === (string) $stock->id) {
                        return true;
                    }
                }
            }

            return false;
        })->map(fn ($tax) => (string) $tax->tax_code)->all();

        return $codes === [] ? '' : translate('Tax set for this size') . ' (' . self::short($codes) . ')';
    }

    private static function dimensions(ProductStock $stock): string
    {
        $filled = array_filter(
            ['weight', 'length', 'width', 'height', 'weight_buffer_box', 'weight_case', 'qty_per_buffer_box', 'total_qty_per_case'],
            fn ($field) => (float) $stock->{$field} > 0
        );

        return $filled !== [] || $stock->dimensionSheet()->exists() ? translate('Its weight, size and packing are saved') : '';
    }

    private static function carts(Product $product, ProductStock $stock): string
    {
        $count = Cart::where('product_id', $product->id)->where(function ($query) use ($stock) {
            $query->where('variation', (string) $stock->variant);
            if ($stock->id_variant) {
                $query->orWhere('id_variant', $stock->id_variant);
            }
        })->count();

        return $count === 0 ? '' : $count . ' ' . ($count === 1 ? translate('customer has it in the cart') : translate('customers have it in the cart'));
    }

    private static function orders(Product $product, ProductStock $stock): string
    {
        $count = OrderDetail::where('product_id', $product->id)
            ->where(fn ($query) => $query->where('variation', (string) $stock->variant)->orWhereIn('batch_id', $stock->batches->pluck('id')))
            ->distinct()->count('order_id');

        return $count === 0 ? '' : $count . ' ' . ($count === 1 ? translate('order') : translate('orders'));
    }

    private static function purchases(ProductStock $stock): string
    {
        $sku = trim((string) $stock->sku);
        $count = in_array($sku, ['', '-'], true) ? 0 : PurchaseHistory::where('product_sku', $sku)->count();

        if ($count === 0) {
            return '';
        }
        // The history only knows the SKU, and some SKUs are on more than one size.
        $also = ProductStock::with('product')->where('sku', $sku)->where('id', '!=', $stock->id)->get()
            ->map(fn ($other) => trim(($other->product?->getTranslation('name') ?? '') . ' ' . $other->variant))->filter()->all();

        return $count . ' ' . ($count === 1 ? translate('entry') : translate('entries')) . ' ' . translate('with SKU') . ' ' . $sku
            . ($also ? ' (' . translate('SKU also used by') . ' ' . self::short($also) . ')' : '');
    }

    /** The first three, then how many more. */
    private static function short(array $names): string
    {
        $names = array_values(array_unique($names));
        $more = count($names) - 3;

        return implode(', ', array_slice($names, 0, 3)) . ($more > 0 ? ' +' . $more . ' ' . translate('more') : '');
    }
}
