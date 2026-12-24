<?php

namespace App\Console\Commands;

use App\Support\SchemaCatchUp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Lists what this database lacks compared with the baseline schema. Reads only, changes nothing.
 * "php artisan migrate" adds the missing columns (2026_12_04_000001_add_columns_missing_from_baseline).
 */
class ShowMissingSchema extends Command
{
    protected $signature = 'schema:missing';

    protected $description = 'List tables and columns the baseline schema has and this database does not (changes nothing)';

    public function handle(): int
    {
        $report = SchemaCatchUp::report();
        $this->line('Database "' . DB::connection()->getDatabaseName() . '" compared with the baseline schema:');

        $this->line('');
        $this->line('Missing tables: ' . count($report['missing_tables']));
        foreach ($report['missing_tables'] as $table) {
            $this->line('  - ' . $table);
        }

        $this->line('');
        $this->line('Missing columns: ' . count($report['missing_columns']));
        foreach ($report['missing_columns'] as $column) {
            $this->line('  - ' . $column['table'] . '.' . $column['column'] . '   ' . $column['definition']);
        }

        $this->line('');
        $this->line('Columns with a different type (left as they are): ' . count($report['different']));
        foreach ($report['different'] as $column) {
            $this->line('  - ' . $column['table'] . '.' . $column['column'] . '   baseline ' . $column['baseline'] . ', here ' . $column['here']);
        }

        $this->line('');
        if ($report['missing_tables'] === [] && $report['missing_columns'] === []) {
            $this->info('Nothing is missing.');
        } else {
            $this->warn('Run "php artisan migrate --force" to add the missing tables and columns. No rows are changed.');
        }

        return self::SUCCESS;
    }
}
