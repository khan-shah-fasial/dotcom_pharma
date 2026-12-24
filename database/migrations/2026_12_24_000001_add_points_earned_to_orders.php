<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Points an order earns from a Discount Master Pointwise offer. Same as sqlupdates/orders_points_earned.sql. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'points_earned')) {
            Schema::table('orders', fn (Blueprint $t) => $t->decimal('points_earned', 20, 3)->default(0)->after('amountwise_discount'));
        }
    }

    /** Left in place: it holds what past orders earned. */
    public function down(): void
    {
    }
};
