-- Run once in phpMyAdmin on the InfinityFree database.
-- Matches migration 2026_12_01_000000_add_location_indexes_to_reports_table.
ALTER TABLE `reports`
  ADD INDEX `reports_latitude_longitude_index` (`latitude`, `longitude`),
  ADD INDEX `reports_status_index` (`status`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_01_000000_add_location_indexes_to_reports_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`;
