<?php

namespace App\Console\Commands\Protect;

/** Replaces `migrate:reset`, which would roll back every migration. */
class RefuseMigrateReset extends RefusesDestructiveCommand
{
    protected $signature = 'migrate:reset';

    protected $description = 'Disabled: would roll back every migration';

    protected string $wouldDo = 'roll back every migration';
}
