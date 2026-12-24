<?php

use App\Support\SchemaCatchUp;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds columns the baseline schema has and this database does not.
 *
 * The baseline only creates tables that are missing, so a database that already existed keeps its
 * gaps (columns from older sqlupdates files that were never run on it, e.g. orders.amountwise_discount).
 * The code expects those columns and later migrations build on them.
 *
 * Structure only and additive: ADD COLUMN with the baseline's definition. It never changes, renames
 * or drops a column and never touches rows. A database that already matches the baseline: no-op.
 * "php artisan schema:missing" lists what it would add.
 */
return new class extends Migration
{
    public function up(): void
    {
        $result = SchemaCatchUp::apply();

        foreach ($result['added'] as $column) {
            echo '  added ' . $column . PHP_EOL;
        }
        if ($result['failed'] !== []) {
            $lines = [];
            foreach ($result['failed'] as $column => $reason) {
                $lines[] = $column . ': ' . $reason;
            }
            // Stop here so the gap is seen and fixed; the columns that could be added stay added.
            throw new RuntimeException("Some baseline columns could not be added:\n" . implode("\n", $lines));
        }
    }

    /** Left in place: the columns may hold data by the time anyone rolls back. */
    public function down(): void
    {
    }
};
