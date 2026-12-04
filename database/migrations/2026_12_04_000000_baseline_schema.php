<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Baseline: the whole schema as it stood on 2026-12-04 (158 tables), from the
 * live database. Most tables never had a migration (they came from the original
 * dump and sqlupdates/*.sql), so this file is now the starting point:
 *
 *  - Empty database: creates every table, exactly as it is live.
 *  - Existing database: does nothing (CREATE TABLE IF NOT EXISTS).
 *
 * Structure only. It never inserts, updates or deletes rows, and down() refuses
 * to drop anything. The migrations from before this baseline are kept for
 * history in database/migrations/archive/ and are not loaded.
 *
 * Rule for every migration after this one (tests/Unit/MigrationsAreSchemaOnlyTest):
 * schema only, never data. Data changes go to sqlupdates/*.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('baseline/2026_12_04_schema.sql'));

        DB::unprepared('SET @baseline_fk = @@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS = 0');
        try {
            DB::unprepared($sql);
        } finally {
            DB::unprepared('SET FOREIGN_KEY_CHECKS = @baseline_fk');
        }
    }

    public function down(): void
    {
        // Rolling back the baseline would drop every table and its data.
        throw new RuntimeException('The baseline schema cannot be rolled back.');
    }
};
