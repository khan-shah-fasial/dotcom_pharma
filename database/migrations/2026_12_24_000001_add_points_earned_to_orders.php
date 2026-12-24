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
            // Placed after amountwise_discount when that column is there; a database without it must not fail.
            $after = Schema::hasColumn('orders', 'amountwise_discount') ? 'amountwise_discount' : null;
            Schema::table('orders', function (Blueprint $t) use ($after) {
                $column = $t->decimal('points_earned', 20, 3)->default(0);
                if ($after) {
                    $column->after($after);
                }
            });
        }
    }

    /** Left in place: it holds what past orders earned. */
    public function down(): void
    {
    }
};
