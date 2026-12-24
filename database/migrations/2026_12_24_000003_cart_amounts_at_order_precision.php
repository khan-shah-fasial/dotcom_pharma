<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cart amounts at the precision orders use: 3-decimal rates, 6-decimal unit tax.
 * Same change as sqlupdates/cart_three_decimals.sql, for a database where that file was never run.
 *
 * With 2-decimal cart columns a rate such as 28.304 is stored as 28.30, so the cart, the product
 * page and the order disagree by fractions of a rupee.
 *
 * Structure only: the column types get wider, every stored value stays exactly as it is and no row
 * is added or removed. A column that already has the right type is left alone.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'price' => ['decimal(20,3)', "DECIMAL(20,3) NULL DEFAULT '0.000'"],
        'before_productandbatch_discount' => ['decimal(20,3)', 'DECIMAL(20,3) NULL DEFAULT NULL'],
        'mrp_price' => ['decimal(20,3)', 'DECIMAL(20,3) NULL DEFAULT NULL'],
        'sale_price' => ['decimal(20,3)', 'DECIMAL(20,3) NULL DEFAULT NULL'],
        'tax' => ['decimal(20,6)', "DECIMAL(20,6) NULL DEFAULT '0.000000'"],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('carts')) {
            return;
        }
        foreach (self::COLUMNS as $column => [$wanted, $definition]) {
            $row = DB::selectOne(
                'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['carts', $column]
            );
            if ($row && strtolower((string) $row->type) !== $wanted) {
                DB::statement('ALTER TABLE `carts` MODIFY `' . $column . '` ' . $definition);
            }
        }
    }

    /** Left as it is: narrowing the columns again would round saved amounts. */
    public function down(): void
    {
    }
};
