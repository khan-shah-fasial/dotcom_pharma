<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Shared checks for the simple product masters (category, group, brand):
 * slug clean-up and uniqueness, and "is this row still used anywhere"
 * before a delete.
 */
class MasterGuard
{
    public static function cleanSlug(?string $value): string
    {
        $slug = str_replace(' ', '-', trim((string) $value));
        $slug = preg_replace('/[^A-Za-z0-9\-]/', '', $slug) ?? '';
        $slug = preg_replace('/-+/', '-', $slug) ?? '';

        return strtolower(trim($slug, '-'));
    }

    /**
     * Slug for a save: the typed slug if given, otherwise name + random suffix.
     * Returns null when a typed slug is already taken by another row.
     */
    public static function resolveSlug(string $table, ?string $typed, string $name, $ignoreId = null): ?string
    {
        $typed = self::cleanSlug($typed);
        if ($typed !== '') {
            return self::slugTaken($table, $typed, $ignoreId) ? null : $typed;
        }

        $base = self::cleanSlug($name);
        if ($base === '') {
            $base = Str::random(8);
        }
        do {
            $slug = $base . '-' . Str::random(5);
        } while (self::slugTaken($table, $slug, $ignoreId));

        return $slug;
    }

    public static function slugTaken(string $table, string $slug, $ignoreId = null): bool
    {
        return DB::table($table)
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();
    }

    public static function wholeNumberOrBlank($value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return ctype_digit(trim((string) $value));
    }

    public static function percentOrBlank($value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return is_numeric($value) && (float) $value >= 0 && (float) $value <= 100;
    }

    /**
     * Runs [label => fn(query)] checks against tables and returns
     * ["3 products", ...] for every table that still has rows.
     *
     * @param array<string, array{0:string, 1:callable}> $checks table => [label, scope]
     */
    public static function usage(array $checks): array
    {
        $usage = [];
        foreach ($checks as $key => [$label, $scope]) {
            $table = explode(':', $key)[0];
            if (!Schema::hasTable($table)) {
                continue;
            }
            $query = DB::table($table);
            $scope($query);
            $count = $query->count();
            if ($count > 0) {
                $usage[] = $count . ' ' . $label;
            }
        }

        return $usage;
    }
}
