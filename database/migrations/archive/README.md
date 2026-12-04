# Archived migrations (before 2026-12-04)

History only. Laravel does not load this folder.

These never described the full database: most tables came from the original dump
and `sqlupdates/*.sql`, and 24 of these files also changed data (seeds, backfills,
expiry-date rewrites). The schema they built, plus everything applied by SQL, is in
`database/baseline/2026_12_04_schema.sql`, loaded by
`database/migrations/2026_12_04_000000_baseline_schema.php`.

Do not move them back. New migrations: structure only, never data
(enforced by `tests/Unit/MigrationsAreSchemaOnlyTest.php`).
