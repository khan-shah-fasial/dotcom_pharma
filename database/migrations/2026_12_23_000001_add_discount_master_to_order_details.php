<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which Discount Master offer each order line used, for the invoice's Batchwise / Productwise lines.
 * Structure only. Same change as sqlupdates/order_details_discount_master.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('order_details', 'discount_master_id')) {
            Schema::table('order_details', fn (Blueprint $t) => $t->unsignedBigInteger('discount_master_id')->nullable()->after('discount_amount'));
        }
        if (!Schema::hasColumn('order_details', 'discount_master_type')) {
            Schema::table('order_details', fn (Blueprint $t) => $t->string('discount_master_type', 20)->nullable()->after('discount_master_id'));
        }
    }

    /** Left in place: they hold which offer past orders used. */
    public function down(): void
    {
    }
};
