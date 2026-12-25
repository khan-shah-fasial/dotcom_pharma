<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\PreventDemoModeChanges;

class Order extends Model
{
    use PreventDemoModeChanges;

    private static ?bool $storesPoints = null;

    /** False until sqlupdates/orders_points_earned.sql (or its migration) has been run. */
    public static function storesPoints(): bool
    {
        return self::$storesPoints ??= \Illuminate\Support\Facades\Schema::hasColumn('orders', 'points_earned');
    }

    protected $casts = [
        'freight_paid' => 'boolean',
        'free_shipping' => 'boolean',
        'reverse_charge' => 'boolean',
        'lr_date' => 'date',
        'po_date' => 'date',
        'order_date' => 'date',
        'weight_grams' => 'decimal:3',
        'weight_kg' => 'decimal:6',
        'net_weight_kg' => 'decimal:6',
        'gross_weight_kg' => 'decimal:6',
        'total_volume_cbm' => 'decimal:6',
    ];

    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class);
    }

    /**
     * The five discounts on this order as separate amounts, for screens that list them one by one.
     * A line's own discount is Batchwise or Productwise (only one offer applies to a line). The order
     * saves one amount for coupon and additional discount: it is a coupon when a code was saved with it.
     */
    public function discountBreakdown(): array
    {
        $productwise = 0.0;
        $batchwise = 0.0;
        foreach ($this->orderDetails as $detail) {
            if ((bool) ($detail->is_scheme ?? false)) {
                continue;
            }
            $rate = (float) ($detail->before_productandbatch_discount ?? $detail->sale_price ?? 0);
            $gap = max(0, $rate - (float) ($detail->sale_price ?? 0));
            $split = OrderDetail::discountSplit($rate, $gap, $detail->discount_master_type ?? null);
            $quantity = (int) ($detail->quantity ?? 0);
            $productwise += $split['pd_unit'] * $quantity;
            $batchwise += $split['bd_unit'] * $quantity;
        }

        $billDiscount = (float) ($this->coupon_discount ?? 0);
        $hasCouponCode = filled($this->coupon_code ?? null);

        return [
            'productwise' => round($productwise, 3),
            'batchwise' => round($batchwise, 3),
            'amountwise' => round((float) ($this->amountwise_discount ?? 0), 3),
            'coupon' => $hasCouponCode ? round($billDiscount, 3) : 0.0,
            'additional' => $hasCouponCode ? 0.0 : round($billDiscount, 3),
        ];
    }

    public function refund_requests()
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shop()
    {
        return $this->hasOne(Shop::class, 'user_id', 'seller_id');
    }

    public function pickup_point()
    {
        return $this->belongsTo(PickupPoint::class);
    }

    public function carrier()
    {
        return $this->belongsTo(Carrier::class);
    }

    public function transport()
    {
        return $this->belongsTo(Transport::class);
    }

    public function bookedTo()
    {
        return $this->belongsTo(BookedTo::class, 'booked_to_id');
    }

    public function bookedFrom()
    {
        return $this->belongsTo(BookedTo::class, 'booked_from_id');
    }

    public function localDeliveryPartner()
    {
        return $this->belongsTo(LocalDeliveryPartner::class);
    }

    public function loadingSeaPort()
    {
        return $this->belongsTo(SeaPort::class, 'loading_sea_port_id');
    }

    public function loadingAirport()
    {
        return $this->belongsTo(Airport::class, 'loading_airport_id');
    }

    public function dischargeSeaPort()
    {
        return $this->belongsTo(SeaPort::class, 'discharge_sea_port_id');
    }

    public function dischargeAirport()
    {
        return $this->belongsTo(Airport::class, 'discharge_airport_id');
    }

    public function affiliate_log()
    {
        return $this->hasMany(AffiliateLog::class);
    }

    public function club_point()
    {
        return $this->hasMany(ClubPoint::class);
    }

    public function delivery_boy()
    {
        return $this->belongsTo(User::class, 'assign_delivery_boy', 'id');
    }

    public function salesPerson()
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    public function salesExecutive()
    {
        return $this->belongsTo(User::class, 'sales_executive_id');
    }

    public function packedByStaff()
    {
        return $this->belongsTo(User::class, 'packed_by');
    }

    public function checkedByStaff()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function billingByStaff()
    {
        return $this->belongsTo(User::class, 'billing_by');
    }

    public function attachments()
    {
        return $this->hasMany(OrderAttachment::class);
    }

    public function proxy_cart_reference_id()
    {
        return $this->hasMany(ProxyPayment::class)->select('reference_id');
    }

    public function commissionHistory()
    {
        return $this->hasOne(CommissionHistory::class);
    }

    /**
     * One-to-one relation to order_shipments table
     */
    public function shipment()
    {
        return $this->hasOne(OrderShipment::class, 'order_id', 'id');
    }
}
