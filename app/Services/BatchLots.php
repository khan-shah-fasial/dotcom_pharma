<?php

namespace App\Services;

use App\Models\BatchAdjustment;
use App\Models\BatchMaster;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use Illuminate\Support\Facades\DB;

/**
 * Taking a batch off sale: switched off or deleted in Batch / Lot Master.
 * The master row keeps the quantity it held; the lot the shop sells from goes to zero.
 */
class BatchLots
{
    /** The lot a master row belongs to: the linked one, else the one with the same batch code. */
    public static function lotFor(BatchMaster $master): ?ProductBatch
    {
        $lots = fn () => ProductBatch::query()->where('product_stock_id', $master->product_stock_id);
        $lot = $master->source_product_batch_id
            ? $lots()->where('id', $master->source_product_batch_id)->first()
            : null;
        $code = strtoupper(trim((string) $master->batch_code));
        if (!$lot && $code !== '') {
            $lot = $lots()->whereRaw('UPPER(TRIM(batch)) = ?', [$code])->orderByDesc('id')->first();
        }

        return $lot;
    }

    /** Runs when a master row is saved while it is off or deleted. */
    public static function takeOffSale(BatchMaster $master): bool
    {
        $lot = self::lotFor($master);
        if (!$lot || self::hasActiveMaster($lot, (int) $master->id)) {
            return false;
        }

        $held = (int) $lot->qty;
        $typedMove = $master->lotQtyBaseline === null ? 0 : (float) $master->qty - $master->lotQtyBaseline;
        $master->lotQtyBaseline = null;
        $master->forceFill(['source_product_batch_id' => $lot->id]);
        if ($held > 0) {
            $master->forceFill(['qty' => max(0, $held + $typedMove)]);
        }
        if ($master->isDirty()) {
            $master->saveQuietly();
        }
        if ($held <= 0) {
            return false;
        }

        $lot->qty = 0;
        $lot->save();
        self::refreshStock((int) $lot->product_stock_id);

        return true;
    }

    /** Delete a batch from the master. A lot nothing refers to goes too; any other stays at zero for its records. */
    public static function delete(BatchMaster $master): void
    {
        DB::transaction(function () use ($master) {
            $master->removed_at = now();
            $master->status = false;
            $master->save();
            $deletedQty = $master->qty;

            $lot = self::lotFor($master);
            if ($lot && !self::hasActiveMaster($lot, (int) $master->id) && !self::isUsed($lot)) {
                $lot->delete();
                $master->forceFill(['source_product_batch_id' => null])->saveQuietly();
                self::refreshStock((int) $master->product_stock_id);
            }

            if (BatchMaster::adjustmentsReady()) {
                BatchAdjustment::create([
                    'batch_master_id' => $master->id,
                    'action' => 'delete',
                    'qty' => $deletedQty,
                    'user_id' => auth()->id(),
                ]);
            }
        });
        MasterPricing::bumpVersion();
    }

    /** Delete a lot that is on sale, with or without a master row. Without one, a row is made to keep the record. */
    public static function deleteLot(ProductBatch $lot): BatchMaster
    {
        return DB::transaction(function () use ($lot) {
            $code = strtoupper(trim((string) $lot->batch));
            $rows = fn () => BatchMaster::query()->where('product_stock_id', $lot->product_stock_id);
            $master = $rows()->where('source_product_batch_id', $lot->id)->orderByRaw('removed_at is null desc')->orderByDesc('status')->first()
                ?: $rows()->where('batch_code', $code)->first();
            if (!$master) {
                $master = new BatchMaster();
                $master->fill(BatchMaster::onlyExistingColumns(BatchMaster::normalize([
                    'product_id' => $lot->product_id,
                    'product_stock_id' => $lot->product_stock_id,
                    'batch_code' => $code,
                    'manufacturing_date' => $lot->manufacturing_date,
                    'expiry_date' => $lot->product_exp_date,
                    'mrp_price' => $lot->mrp_price,
                    'qty' => $lot->qty,
                    'role_price' => $lot->role_price,
                    'coa' => $lot->coa,
                    'source_product_batch_id' => $lot->id,
                ])));
                $master->copied_at = now();
            }
            $master->source_product_batch_id = $lot->id;
            self::delete($master);

            return $master;
        });
    }

    /**
     * Goods came back to a lot that is off sale (a cancelled or returned order, a purchase entry).
     * They wait on its master row, switched off, and are not sold until staff switch the batch on.
     */
    public static function holdReturnedStock(ProductBatch $lot): bool
    {
        if ((int) $lot->getOriginal('qty') > 0 || (int) $lot->qty <= 0 || self::hasActiveMaster($lot)) {
            return false;
        }
        $row = DB::table('batch_masters')
            ->where('source_product_batch_id', $lot->id)
            ->where('product_stock_id', $lot->product_stock_id)
            ->orderByRaw('removed_at is null desc')->orderByDesc('id')->first();
        if (!$row) {
            return false;
        }

        DB::table('batch_masters')->where('id', $row->id)->update([
            'qty' => ($row->removed_at ? 0 : (float) $row->qty) + (int) $lot->qty,
            'removed_at' => null,
            'status' => 0,
        ]);
        DB::table('product_batches')->where('id', $lot->id)->update(['qty' => 0]);
        $lot->qty = 0;

        return true;
    }

    /** Lots kept only for old records because their batch was deleted. */
    public static function deletedLotIds(?int $stockId = null): array
    {
        return self::offSale($stockId === null ? [] : ['product_stock_id' => $stockId])->whereNotNull('removed_at')
            ->pluck('source_product_batch_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Lots switched off or deleted: at zero on purpose, so not "low stock". */
    public static function offSaleLotIds(int $productId): array
    {
        return self::offSale(['product_id' => $productId])->pluck('source_product_batch_id')->map(fn ($id) => (int) $id)->all();
    }

    private static function offSale(array $where)
    {
        $query = DB::table('batch_masters as m')->whereNotNull('m.source_product_batch_id')
            ->where(fn ($q) => $q->where('m.status', 0)->orWhereNotNull('m.removed_at'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('batch_masters as a')
                ->whereColumn('a.source_product_batch_id', 'm.source_product_batch_id')
                ->where('a.status', 1)->whereNull('a.removed_at'));
        foreach ($where as $column => $value) {
            $query->where('m.' . $column, $value);
        }

        return BatchMaster::extendedColumnsReady() ? $query : DB::table('batch_masters')->whereRaw('1 = 0');
    }

    private static function hasActiveMaster(ProductBatch $lot, int $exceptId = 0): bool
    {
        return DB::table('batch_masters')->where('source_product_batch_id', $lot->id)
            ->where('id', '!=', $exceptId)->where('status', 1)->whereNull('removed_at')->exists();
    }

    /** An order, a cart or a discount points at this lot. */
    private static function isUsed(ProductBatch $lot): bool
    {
        if (DB::table('order_details')->where('batch_id', $lot->id)->exists()
            || DB::table('carts')->where('batch_id', $lot->id)->exists()
            || DB::table('discount_masters')->where('batch_id', $lot->id)->exists()) {
            return true;
        }

        return DB::table('discount_masters')->where('sheet_payload', 'like', '%batch_ids%')->pluck('sheet_payload')
            ->contains(fn ($sheet) => in_array((int) $lot->id, array_map('intval', (array) (json_decode((string) $sheet, true)['batch_ids'] ?? [])), true));
    }

    private static function refreshStock(int $stockId): void
    {
        $stock = ProductStock::find($stockId);
        if ($stock) {
            $stock->qty = (int) ProductBatch::query()->where('product_stock_id', $stockId)->sum('qty');
            $stock->save();
        }
    }
}
