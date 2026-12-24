-- Remembers which data files "php artisan sqlupdates:run" has run on this database, so each runs once.
--
-- Structure only: creates one empty table. Same change as
-- database/migrations/2026_12_24_000002_create_sql_update_runs_table.php (use one or the other).
-- Safe to run twice.

CREATE TABLE IF NOT EXISTS `sql_update_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `file` VARCHAR(191) NOT NULL,
  `checksum` CHAR(64) NOT NULL,
  `ran_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sql_update_runs_file_unique` (`file`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
