<?php

namespace Tests\Feature;

use App\Support\SchemaCatchUp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A database that already existed can lack columns the baseline has (older SQL files never run on
 * it). The catch-up adds those columns and nothing else. Uses its own two tables, dropped afterwards.
 */
class SchemaCatchUpTest extends TestCase
{
    private string $baseline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropTables();
        // The database as it is: an older "orders"-like table with rows, missing three columns.
        DB::statement('CREATE TABLE `qa_catchup_orders` (`id` int(11) NOT NULL AUTO_INCREMENT, `code` varchar(50) DEFAULT NULL, `total` decimal(20,2) NOT NULL DEFAULT 0.00, `note` varchar(20) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB');
        DB::table('qa_catchup_orders')->insert([['code' => 'A-1', 'total' => 10.5, 'note' => 'keep me'], ['code' => 'A-2', 'total' => 20, 'note' => null]]);

        $this->baseline = storage_path('framework/testing/qa_baseline_' . uniqid() . '.sql');
        File::ensureDirectoryExists(dirname($this->baseline));
        File::put($this->baseline, <<<'SQL'
-- test baseline

CREATE TABLE IF NOT EXISTS `qa_catchup_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(50) DEFAULT NULL,
  `coupon_discount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `total` decimal(20,3) NOT NULL DEFAULT 0.000,
  `amountwise_discount` decimal(20,3) NOT NULL DEFAULT 0.000,
  `note` varchar(20) DEFAULT NULL,
  `eway_bill_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `qa_catchup_orders_code_index` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;

CREATE TABLE IF NOT EXISTS `qa_catchup_absent` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;
SQL);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
        File::delete($this->baseline);
        parent::tearDown();
    }

    private function dropTables(): void
    {
        Schema::dropIfExists('qa_catchup_orders');
        Schema::dropIfExists('qa_catchup_absent');
    }

    public function test_it_reports_then_adds_only_the_missing_columns_and_keeps_every_row(): void
    {
        $before = DB::table('qa_catchup_orders')->orderBy('id')->get(['id', 'code', 'total', 'note'])->toArray();

        $report = SchemaCatchUp::report($this->baseline);
        $this->assertSame(['qa_catchup_absent'], $report['missing_tables']);
        $this->assertSame(['coupon_discount', 'amountwise_discount', 'eway_bill_date'], array_column($report['missing_columns'], 'column'));
        // A column that exists with another type is reported and never changed.
        $this->assertSame([['table' => 'qa_catchup_orders', 'column' => 'total', 'baseline' => 'decimal(20,3)', 'here' => 'decimal(20,2)']], $report['different']);
        $this->assertFalse(Schema::hasColumn('qa_catchup_orders', 'amountwise_discount'), 'Reporting changes nothing.');

        $result = SchemaCatchUp::apply($this->baseline);
        $this->assertSame([], $result['failed']);
        $this->assertSame(['qa_catchup_orders.coupon_discount', 'qa_catchup_orders.amountwise_discount', 'qa_catchup_orders.eway_bill_date'], $result['added']);

        // In the baseline's order, with the baseline's defaults, and the rows are exactly as they were.
        $this->assertSame(['id', 'code', 'coupon_discount', 'total', 'amountwise_discount', 'note', 'eway_bill_date'], Schema::getColumnListing('qa_catchup_orders'));
        $this->assertEquals($before, DB::table('qa_catchup_orders')->orderBy('id')->get(['id', 'code', 'total', 'note'])->toArray());
        $this->assertEqualsWithDelta(0, (float) DB::table('qa_catchup_orders')->where('id', 1)->value('amountwise_discount'), 0.0001);
        $this->assertSame('decimal(20,2)', DB::selectOne("SHOW COLUMNS FROM `qa_catchup_orders` LIKE 'total'")->Type);

        // Running it again finds nothing to do.
        $this->assertSame(['added' => [], 'failed' => []], SchemaCatchUp::apply($this->baseline));
        $this->assertSame([], SchemaCatchUp::report($this->baseline)['missing_columns']);
    }

    public function test_the_real_baseline_parses_and_this_database_has_every_column(): void
    {
        $tables = SchemaCatchUp::baseline();
        $this->assertGreaterThan(150, count($tables));
        $this->assertContains('amountwise_discount', array_column($tables['orders'], 'column'));
        $this->assertNotContains('PRIMARY', array_column($tables['orders'], 'column'), 'Keys are not columns.');
        $this->assertSame([], SchemaCatchUp::report()['missing_columns'], 'Run "php artisan schema:missing" to see the gap.');
    }
}
