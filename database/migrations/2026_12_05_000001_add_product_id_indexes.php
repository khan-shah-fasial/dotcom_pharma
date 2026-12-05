<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes on product_id for tables the storefront looks up per product.
 *
 * Without them the search page's sidebar counts re-scanned product_stocks and
 * product_translations for every product_categories row (~7 million row checks
 * for one keyword); the search page took ~17 s on staging. With them the same
 * query takes ~45 ms instead of ~2.2 s locally, with identical results.
 *
 * Structure only: adds indexes, never touches rows. Skips any index that already
 * exists. Same change as sqlupdates/product_id_indexes.sql.
 */
return new class extends Migration
{
    private const INDEXES = [
        'product_stocks' => 'product_stocks_product_id_index',
        'product_translations' => 'product_translations_product_id_index',
        'product_categories' => 'product_categories_product_id_index',
        'product_taxes' => 'product_taxes_product_id_index',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $index) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'product_id') || $this->hasIndexOn($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($index) {
                $t->index('product_id', $index);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $index) {
            if (Schema::hasTable($table) && $this->indexExists($table, $index)) {
                Schema::table($table, function (Blueprint $t) use ($index) {
                    $t->dropIndex($index);
                });
            }
        }
    }

    /** Any index whose first column is product_id (whatever its name). */
    private function hasIndexOn(string $table): bool
    {
        return DB::selectOne(
            'SELECT 1 AS found FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? AND seq_in_index = 1 LIMIT 1',
            [$table, 'product_id']
        ) !== null;
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::selectOne(
            'SELECT 1 AS found FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $index]
        ) !== null;
    }
};
