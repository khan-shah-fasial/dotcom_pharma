<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Stands in for the package migration of the same name in vendor/sebacarrasco93/laravel-payku,
 * which the package loads on its own: a file with the same name here wins.
 * That table (if the app uses it) is in the baseline schema
 * (2026_12_04_000000_baseline_schema), so this does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
    }

    public function down(): void
    {
    }
};
