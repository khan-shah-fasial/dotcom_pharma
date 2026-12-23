<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The coupon an order used, for the invoice's Coupon Discount line. Same as sqlupdates/orders_coupon_code.sql. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'coupon_code')) {
            Schema::table('orders', fn (Blueprint $t) => $t->string('coupon_code', 80)->nullable()->after('coupon_discount'));
        }
    }

    /** Left in place: it holds which coupon past orders used. */
    public function down(): void
    {
    }
};
