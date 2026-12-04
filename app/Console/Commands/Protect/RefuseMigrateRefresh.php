<?php

namespace App\Console\Commands\Protect;

/** Replaces `migrate:refresh`, which would roll back every migration and run them again. */
class RefuseMigrateRefresh extends RefusesDestructiveCommand
{
    protected $signature = 'migrate:refresh';

    protected $description = 'Disabled: would roll back every migration and run them again';

    protected string $wouldDo = 'roll back every migration and run them again';
}
