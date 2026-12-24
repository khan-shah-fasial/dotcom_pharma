<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;

/**
 * Applies the data files listed in sqlupdates/run_list.txt, each one once, in the order listed.
 *
 * Migrations change structure only (tests/Unit/MigrationsAreSchemaOnlyTest), so anything that
 * adds or changes rows lives in sqlupdates/*.sql. This runs those files so they do not have to
 * be pasted in by hand, and remembers which ones ran in the sql_update_runs table.
 *
 * Only files named in the run list are ever run. Every listed file must be safe to run twice.
 */
class RunSqlUpdates extends Command
{
    protected $signature = 'sqlupdates:run
        {--pretend : Only list what would run}
        {--force : Do not ask before running}
        {--path= : Folder holding the SQL files and run_list.txt (default: sqlupdates)}';

    protected $description = 'Run the SQL files listed in sqlupdates/run_list.txt that have not been run on this database';

    public const TABLE = 'sql_update_runs';
    public const LIST_FILE = 'run_list.txt';

    public function handle(): int
    {
        $folder = rtrim($this->option('path') ?: base_path('sqlupdates'), '/\\');
        $listFile = $folder . DIRECTORY_SEPARATOR . self::LIST_FILE;
        if (!is_file($listFile)) {
            $this->error('Run list not found: ' . $listFile);

            return self::FAILURE;
        }
        if (!Schema::hasTable(self::TABLE)) {
            $this->error('The ' . self::TABLE . ' table is missing. Run "php artisan migrate" first, then this command again.');

            return self::FAILURE;
        }

        $done = DB::table(self::TABLE)->pluck('checksum', 'file');
        $pending = [];
        foreach ($this->listed($listFile) as $name) {
            $path = $folder . DIRECTORY_SEPARATOR . $name;
            if (basename($name) !== $name || !str_ends_with(strtolower($name), '.sql')) {
                $this->error('Not a plain .sql file name in the run list: ' . $name);

                return self::FAILURE;
            }
            if (!is_file($path)) {
                $this->error('Listed but not found: ' . $name);

                return self::FAILURE;
            }
            $checksum = hash_file('sha256', $path);
            if (isset($done[$name])) {
                if ($done[$name] !== $checksum) {
                    $this->warn('Changed since it was run, not run again: ' . $name);
                }
                continue;
            }
            $pending[$name] = [$path, $checksum];
        }

        if ($pending === []) {
            $this->info('Nothing to run. Every listed file has already been run on this database.');

            return self::SUCCESS;
        }

        $this->line('To run on database "' . DB::connection()->getDatabaseName() . '", in this order:');
        foreach (array_keys($pending) as $name) {
            $this->line('  - ' . $name);
        }
        if ($this->option('pretend')) {
            return self::SUCCESS;
        }
        if (!$this->option('force') && !$this->confirm('Run these ' . count($pending) . ' file(s) now?')) {
            $this->warn('Nothing was run.');

            return self::FAILURE;
        }

        foreach ($pending as $name => [$path, $checksum]) {
            try {
                $this->runFile($path);
            } catch (\Throwable $e) {
                $this->error('FAILED: ' . $name);
                $this->error($e->getMessage());
                $this->warn('Stopped here. Files before this one are recorded as run; this one and the rest are not. Fix it and run the command again.');

                return self::FAILURE;
            }
            DB::table(self::TABLE)->insert(['file' => $name, 'checksum' => $checksum, 'ran_at' => now()]);
            $this->info('Ran: ' . $name);
        }

        $this->info('Done. Clear the site cache if any of these changed settings or prices.');

        return self::SUCCESS;
    }

    /** File names from the run list: one per line, blank lines and # comments skipped. */
    private function listed(string $listFile): array
    {
        $names = [];
        foreach (file($listFile, FILE_IGNORE_NEW_LINES) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line !== '' && !in_array($line, $names, true)) {
                $names[] = $line;
            }
        }

        return $names;
    }

    /**
     * Run every statement in the file. Each result is walked so that a statement failing in the
     * middle of the file is reported; sending the file in one go would only report the first.
     */
    private function runFile(string $path): void
    {
        $sql = trim((string) file_get_contents($path));
        if ($sql === '') {
            return;
        }

        $pdo = DB::connection()->getPdo();
        $emulate = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true); // several statements need this
        try {
            $statement = $pdo->query($sql);
            do {
                if ($statement->columnCount() > 0) {
                    $statement->fetchAll();
                }
            } while ($statement->nextRowset());
            $statement->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, $emulate);
        }
    }
}
