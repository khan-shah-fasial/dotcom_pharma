<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Brings an existing database up to the baseline schema by adding columns it lacks.
 *
 * The baseline (database/baseline/*.sql) only creates tables that do not exist, so a database that
 * was already there keeps any gaps: columns that older sqlupdates files added elsewhere but that
 * were never run on it. The code expects those columns, and a later migration can fail on them.
 *
 * Additive only. It adds missing columns with the baseline's own definition. It never changes,
 * renames or drops a column, never touches rows, and leaves a column whose type differs as it is
 * (those are only reported).
 */
class SchemaCatchUp
{
    /** @return array<string, array<int, array{column: string, definition: string, after: string|null}>> table => columns in baseline order */
    public static function baseline(?string $sqlFile = null): array
    {
        $sql = file_get_contents($sqlFile ?: database_path('baseline/2026_12_04_schema.sql'));
        $tables = [];
        if (!preg_match_all('/CREATE TABLE IF NOT EXISTS `([^`]+)` \((.*?)\n\) ENGINE=/s', $sql, $matches, PREG_SET_ORDER)) {
            return $tables;
        }
        foreach ($matches as $match) {
            $previous = null;
            foreach (explode("\n", $match[2]) as $line) {
                // Column lines start with a back-ticked name; keys and constraints do not.
                if (!preg_match('/^\s*`([^`]+)`\s+(.+?),?\s*$/', $line, $column)) {
                    continue;
                }
                $tables[$match[1]][] = ['column' => $column[1], 'definition' => $column[2], 'after' => $previous];
                $previous = $column[1];
            }
        }

        return $tables;
    }

    /**
     * What this database lacks compared with the baseline. Reads only.
     *
     * @return array{missing_tables: string[], missing_columns: array<int, array{table: string, column: string, definition: string, after: string|null}>, different: array<int, array{table: string, column: string, baseline: string, here: string}>}
     */
    public static function report(?string $sqlFile = null): array
    {
        $here = [];
        foreach (DB::select('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, COLUMN_TYPE AS ty FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()') as $row) {
            $here[$row->t][$row->c] = strtolower((string) $row->ty);
        }

        $report = ['missing_tables' => [], 'missing_columns' => [], 'different' => []];
        foreach (self::baseline($sqlFile) as $table => $columns) {
            if (!isset($here[$table])) {
                $report['missing_tables'][] = $table;
                continue;
            }
            foreach ($columns as $column) {
                if (!isset($here[$table][$column['column']])) {
                    $report['missing_columns'][] = ['table' => $table] + $column;
                    continue;
                }
                $baselineType = self::plainType($column['definition']);
                $hereType = self::plainType($here[$table][$column['column']]);
                if ($baselineType !== '' && $baselineType !== $hereType) {
                    $report['different'][] = ['table' => $table, 'column' => $column['column'], 'baseline' => $baselineType, 'here' => $hereType];
                }
            }
        }

        return $report;
    }

    /**
     * Add every missing column. One ALTER per column, so one that cannot be added does not stop the rest.
     *
     * @return array{added: string[], failed: array<string, string>}
     */
    public static function apply(?string $sqlFile = null): array
    {
        $result = ['added' => [], 'failed' => []];
        $added = [];
        foreach (self::report($sqlFile)['missing_columns'] as $column) {
            $name = $column['table'] . '.' . $column['column'];
            if (stripos($column['definition'], 'AUTO_INCREMENT') !== false) {
                $result['failed'][$name] = 'An AUTO_INCREMENT column cannot be added automatically.';
                continue;
            }
            // Keep the baseline's column order where the neighbour exists; otherwise add at the end.
            $position = '';
            if ($column['after'] !== null && self::hasColumn($column['table'], $column['after'], $added)) {
                $position = ' AFTER `' . $column['after'] . '`';
            }
            try {
                DB::statement('ALTER TABLE `' . $column['table'] . '` ADD COLUMN `' . $column['column'] . '` ' . $column['definition'] . $position);
                $result['added'][] = $name;
                $added[$name] = true;
            } catch (\Throwable $e) {
                $result['failed'][$name] = $e->getMessage();
            }
        }

        return $result;
    }

    /** "decimal(20,3) NOT NULL DEFAULT 0" => "decimal(20,3)". Integer display widths are dropped: MySQL 8 no longer reports them. */
    private static function plainType(string $definition): string
    {
        if (!preg_match('/^\s*(\w+)(\([^)]*\))?/', strtolower($definition), $type)) {
            return '';
        }

        return preg_match('/^(tiny|small|medium|big)?int(eger)?$/', $type[1]) ? $type[1] : $type[1] . ($type[2] ?? '');
    }

    private static function hasColumn(string $table, string $column, array $added): bool
    {
        if (isset($added[$table . '.' . $column])) {
            return true;
        }

        return DB::selectOne(
            'SELECT 1 AS ok FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) !== null;
    }
}
