<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;
use Illuminate\Support\Facades\Schema;

class OrderDetail extends Model
{
    use PreventDemoModeChanges;

    private static ?bool $storesDiscountMaster = null;

    /** False until sqlupdates/order_details_discount_master.sql (or its migration) has been run. */
    public static function storesDiscountMaster(): bool
    {
        return self::$storesDiscountMaster ??= Schema::hasColumn('order_details', 'discount_master_type');
    }

    /** One unit's discount for the invoice: only one offer applies, so it is batchwise or productwise. */
    public static function discountSplit(float $rate, float $gap, ?string $masterType): array
    {
        $unit = $gap > 0.0005 ? $gap : 0.0;
        $percent = $unit > 0 && $rate > 0 ? ($unit / $rate) * 100 : 0.0;
        $batchwise = $masterType === 'batchwise';

        return [
            'bd_percent' => $batchwise ? $percent : 0.0,
            'pd_percent' => $batchwise ? 0.0 : $percent,
            'bd_unit' => $batchwise ? $unit : 0.0,
            'pd_unit' => $batchwise ? 0.0 : $unit,
            'stacked' => false,
        ];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function pickup_point()
    {
        return $this->belongsTo(PickupPoint::class);
    }

    public function refund_request()
    {
        return $this->hasOne(RefundRequest::class);
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }

    public function batch()
    {
        return $this->belongsTo(ProductBatch::class, 'batch_id');
    }
}
