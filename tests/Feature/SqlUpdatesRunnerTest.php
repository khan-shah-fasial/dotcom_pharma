<?php

namespace Tests\Feature;

use App\Console\Commands\RunSqlUpdates;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * "php artisan sqlupdates:run" applies the data files named in run_list.txt once each, in order,
 * and never anything else. Runs on the local DB inside a transaction, with its own folder of files.
 */
class SqlUpdatesRunnerTest extends TestCase
{
    use DatabaseTransactions;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable(RunSqlUpdates::TABLE)) {
            $this->markTestSkipped('Run sqlupdates/sql_update_runs_table.sql (or the migration) first.');
        }
        $this->folder = storage_path('framework/testing/sqlupdates_' . uniqid());
        File::ensureDirectoryExists($this->folder);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function file(string $name, string $sql): void
    {
        File::put($this->folder . '/' . $name, $sql);
    }

    private function runList(string ...$lines): void
    {
        File::put($this->folder . '/' . RunSqlUpdates::LIST_FILE, implode("\n", $lines) . "\n");
    }

    /** A harmless row: a notification type no code uses. */
    private function addType(string $type): string
    {
        return "INSERT INTO `notification_types` (`user_type`, `type`, `name`, `default_text`, `status`, `created_at`, `updated_at`)\n"
            . "SELECT 'customer', '{$type}', 'QA runner', 'QA', 0, NOW(), NOW() FROM DUAL\n"
            . "WHERE NOT EXISTS (SELECT 1 FROM `notification_types` WHERE `type` = '{$type}');";
    }

    private function types(): array
    {
        return DB::table('notification_types')->where('type', 'like', 'qa_runner_%')->orderBy('id')->pluck('type')->all();
    }

    private function ran(): array
    {
        return DB::table(RunSqlUpdates::TABLE)->where('file', 'like', 'qa_%')->orderBy('id')->pluck('file')->all();
    }

    public function test_listed_files_run_once_in_order_and_unlisted_files_never_run(): void
    {
        $this->file('qa_second.sql', $this->addType('qa_runner_two'));
        $this->file('qa_first.sql', "-- a comment first\n" . $this->addType('qa_runner_one'));
        $this->file('qa_not_listed.sql', $this->addType('qa_runner_never'));
        $this->runList('# comments and blank lines are skipped', '', 'qa_first.sql   # trailing comment', 'qa_second.sql');

        // Listing only: nothing is run.
        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--pretend' => true])
            ->expectsOutputToContain('qa_first.sql')->assertExitCode(0);
        $this->assertSame([], $this->types());

        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])->assertExitCode(0);
        $this->assertSame(['qa_runner_one', 'qa_runner_two'], $this->types());
        $this->assertSame(['qa_first.sql', 'qa_second.sql'], $this->ran());

        // A second run does nothing, even if a row it added has since been removed.
        DB::table('notification_types')->where('type', 'qa_runner_one')->delete();
        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])
            ->expectsOutputToContain('Nothing to run')->assertExitCode(0);
        $this->assertSame(['qa_runner_two'], $this->types());

        // A file added to the list later is the only one that runs.
        $this->file('qa_third.sql', $this->addType('qa_runner_three'));
        $this->runList('qa_first.sql', 'qa_second.sql', 'qa_third.sql');
        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])->assertExitCode(0);
        $this->assertSame(['qa_runner_two', 'qa_runner_three'], $this->types());
    }

    public function test_a_statement_failing_in_the_middle_of_a_file_stops_the_run_and_is_not_recorded(): void
    {
        $this->file('qa_good.sql', $this->addType('qa_runner_good'));
        // The first statement works; the second fails. A one-shot send would report success.
        $this->file('qa_broken.sql', $this->addType('qa_runner_half') . "\nINSERT INTO `no_such_table_qa` (`a`) VALUES (1);");
        $this->file('qa_after.sql', $this->addType('qa_runner_after'));
        $this->runList('qa_good.sql', 'qa_broken.sql', 'qa_after.sql');

        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])
            ->expectsOutputToContain('FAILED: qa_broken.sql')->assertExitCode(1);

        $this->assertSame(['qa_good.sql'], $this->ran(), 'Only the file that finished is remembered.');
        $this->assertNotContains('qa_runner_after', $this->types(), 'Nothing after the failure is run.');

        // Fixed and run again: it picks up from the broken file.
        $this->file('qa_broken.sql', $this->addType('qa_runner_half'));
        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])->assertExitCode(0);
        $this->assertSame(['qa_good.sql', 'qa_broken.sql', 'qa_after.sql'], $this->ran());
        $this->assertSame(['qa_runner_good', 'qa_runner_half', 'qa_runner_after'], $this->types());
    }

    public function test_it_refuses_a_bad_run_list_and_asks_before_running(): void
    {
        $this->file('qa_one.sql', $this->addType('qa_runner_one'));

        $this->runList('qa_missing.sql');
        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])
            ->expectsOutputToContain('Listed but not found')->assertExitCode(1);

        $this->runList('../qa_one.sql');
        $this->artisan('sqlupdates:run', ['--path' => $this->folder, '--force' => true])
            ->expectsOutputToContain('Not a plain .sql file name')->assertExitCode(1);

        // Without --force it asks, and "no" runs nothing.
        $this->runList('qa_one.sql');
        $this->artisan('sqlupdates:run', ['--path' => $this->folder])
            ->expectsConfirmation('Run these 1 file(s) now?', 'no')->assertExitCode(1);
        $this->assertSame([], $this->types());
        $this->assertSame([], $this->ran());
    }

    public function test_the_real_run_list_names_only_existing_data_files(): void
    {
        $folder = base_path('sqlupdates');
        $names = array_filter(array_map(fn ($line) => trim(preg_replace('/#.*$/', '', $line)), file($folder . '/' . RunSqlUpdates::LIST_FILE)));
        $this->assertNotEmpty($names);
        foreach ($names as $name) {
            $this->assertFileExists($folder . '/' . $name);
            $this->assertDoesNotMatchRegularExpression('/^(demo_|report_)/', $name, 'Demo and report files are never run on a server.');
            $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($folder . '/' . $name));
            $this->assertDoesNotMatchRegularExpression('/\b(ALTER\s+TABLE|CREATE\s+TABLE|DROP\s+|TRUNCATE\b|DELIMITER\b)/i', $sql, $name . ': structure changes belong in migrations.');
        }
    }
}
