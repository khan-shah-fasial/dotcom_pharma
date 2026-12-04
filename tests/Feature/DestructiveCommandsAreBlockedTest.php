<?php

namespace Tests\Feature;

use App\Console\Commands\Protect\RefuseDbWipe;
use App\Console\Commands\Protect\RefuseMigrateFresh;
use App\Console\Commands\Protect\RefuseMigrateRefresh;
use App\Console\Commands\Protect\RefuseMigrateReset;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * migrate:fresh, migrate:refresh, migrate:reset and db:wipe would delete tables or
 * data. They are replaced by commands that refuse. This test never runs them by
 * name (if the block were broken, that would wipe the database): it checks which
 * class each name resolves to, and runs those classes directly.
 */
class DestructiveCommandsAreBlockedTest extends TestCase
{
    private const BLOCKED = [
        'migrate:fresh' => RefuseMigrateFresh::class,
        'migrate:refresh' => RefuseMigrateRefresh::class,
        'migrate:reset' => RefuseMigrateReset::class,
        'db:wipe' => RefuseDbWipe::class,
    ];

    public function test_each_destructive_command_name_resolves_to_the_blocker(): void
    {
        $all = $this->app->make(Kernel::class)->all();

        foreach (self::BLOCKED as $name => $class) {
            $this->assertArrayHasKey($name, $all);
            $this->assertInstanceOf($class, $all[$name], "$name is not blocked");
        }
    }

    public function test_the_blockers_refuse_whatever_options_are_passed(): void
    {
        foreach (self::BLOCKED as $name => $class) {
            $command = new $class;
            $command->setLaravel($this->app);
            $output = new BufferedOutput;

            $code = $command->run(new ArrayInput(['--force' => true, '--seed' => true, '--database' => 'mysql']), $output);

            $this->assertSame(1, $code, "$name did not fail");
            $this->assertStringContainsString('disabled in this app', $output->fetch());
        }
    }
}
