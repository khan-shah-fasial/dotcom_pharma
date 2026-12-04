<?php

namespace App\Console\Commands\Protect;

use Illuminate\Console\Command;

/**
 * Takes the name of a framework command that would delete tables or data and
 * refuses to run. App commands are registered after the framework's, so a
 * command with the same name here replaces the original.
 *
 * Laravel 10 has no built-in way to switch these off (prohibitDestructiveCommands
 * came later). Data changes in this app are applied by hand from sqlupdates/*.sql;
 * the schema is in the baseline migration (2026_12_04_000000_baseline_schema).
 */
abstract class RefusesDestructiveCommand extends Command
{
    /** What the original command would have done, for the message. */
    protected string $wouldDo = '';

    public function __construct()
    {
        parent::__construct();
        // Accept whatever options the real command takes (--seed, --force, --database …),
        // so the refusal is always this message and never "option does not exist".
        $this->ignoreValidationErrors();
    }

    public function handle(): int
    {
        $this->components->error(sprintf(
            '`%s` is disabled in this app: it would %s.',
            $this->getName(),
            $this->wouldDo
        ));
        $this->line('  Restore a database from a backup with the mysql client, and apply data changes from sqlupdates/*.sql.');

        return self::FAILURE;
    }
}
