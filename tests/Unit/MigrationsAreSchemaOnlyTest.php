<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Migrations change structure only. They never insert, update or delete rows,
 * and never drop, truncate or rename anything that holds data (in up() or down()).
 * Data changes are written as SQL in sqlupdates/ and applied by hand.
 *
 * Covers database/migrations/*.php (not archive/) and the baseline SQL.
 */
class MigrationsAreSchemaOnlyTest extends TestCase
{
    /** label => regex, matched against the PHP source with comments removed. */
    private const FORBIDDEN = [
        'DB::table() write' => '/DB::table\([^;]*?->\s*(insert\w*|update\w*|upsert|delete|truncate|increment|decrement)\s*\(/s',
        'DB::insert/update/delete' => '/DB::(insert|update|delete|affectingStatement)\s*\(/',
        'raw SQL that writes rows' => '/\b(INSERT\s+INTO|UPDATE\s+`?\w+`?\s+SET|DELETE\s+FROM|REPLACE\s+INTO|TRUNCATE\b|LOAD\s+DATA)/i',
        'model write' => '/\b(?!Schema\b)[A-Z]\w*::(create|insert\w*|update\w*|upsert|destroy|truncate|firstOrCreate|findOrCreate|query)\s*\(/',
        'query ->update()/->delete()' => '/->\s*(update|delete|forceDelete|increment|decrement)\s*\(/',
        '->save()' => '/->(save|push|saveQuietly)\s*\(/',
        'roles/permissions' => '/(givePermissionTo|syncPermissions|assignRole|syncRoles|revokePermissionTo)\s*\(/',
        'seeding / artisan' => '/(Artisan::call|->call\s*\(|\bSeeder\b|db:seed)/',
        'drop table' => '/Schema::(drop|dropIfExists|dropAllTables|dropAllViews)\s*\(|\bDROP\s+(TABLE|DATABASE|SCHEMA)\b/i',
        'drop / rename column' => '/->\s*(dropColumn|dropColumns|renameColumn|dropMorphs|dropTimestamps|dropSoftDeletes|dropRememberToken)\s*\(|\bDROP\s+COLUMN\b/i',
        'rename table' => '/Schema::rename\s*\(|\bRENAME\s+TABLE\b/i',
    ];

    public function test_every_migration_is_schema_only(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.php');
        $this->assertNotEmpty($files);

        $problems = [];
        foreach ($files as $file) {
            $code = $this->withoutComments(file_get_contents($file));
            foreach (self::FORBIDDEN as $label => $regex) {
                if (preg_match($regex, $code)) {
                    $problems[] = basename($file) . ': ' . $label;
                }
            }
        }

        $this->assertSame([], $problems, "Migrations must not change data. Put data changes in sqlupdates/*.sql.\n" . implode("\n", $problems));
    }

    public function test_the_baseline_sql_only_creates_tables(): void
    {
        foreach (glob(dirname(__DIR__, 2) . '/database/baseline/*.sql') as $file) {
            $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
            $statements = array_filter(array_map('trim', preg_split('/;\s*(\r?\n|$)/', $sql)));
            foreach ($statements as $statement) {
                $this->assertMatchesRegularExpression('/^CREATE TABLE IF NOT EXISTS `/', $statement, basename($file) . ' may only contain CREATE TABLE IF NOT EXISTS');
            }
        }
    }

    public function test_the_guard_catches_a_data_change(): void
    {
        $sample = $this->withoutComments("<?php Schema::table('x', fn (\$t) => \$t->string('y')); DB::table('orders')->update(['a' => 1]);");
        $hits = array_filter(self::FORBIDDEN, fn ($re) => preg_match($re, $sample));
        $this->assertNotEmpty($hits);
    }

    private function withoutComments(string $php): string
    {
        $out = '';
        foreach (token_get_all($php) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }
        return $out;
    }
}
