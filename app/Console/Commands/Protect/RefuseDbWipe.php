<?php

namespace App\Console\Commands\Protect;

/** Replaces `db:wipe`, which would drop every table, view and type. */
class RefuseDbWipe extends RefusesDestructiveCommand
{
    protected $signature = 'db:wipe';

    protected $description = 'Disabled: would drop every table, view and type';

    protected string $wouldDo = 'drop every table, view and type';
}
