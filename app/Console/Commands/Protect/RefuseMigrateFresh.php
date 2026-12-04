<?php

namespace App\Console\Commands\Protect;

/** Replaces `migrate:fresh`, which would drop every table and its data. */
class RefuseMigrateFresh extends RefusesDestructiveCommand
{
    protected $signature = 'migrate:fresh';

    protected $description = 'Disabled: would drop every table and its data';

    protected string $wouldDo = 'drop every table and its data';
}
