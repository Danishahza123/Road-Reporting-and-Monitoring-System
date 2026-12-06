-- Additive update only. Back up the hosted database before importing.
-- Choose either this import OR php artisan migrate, not both.
CREATE TABLE IF NOT EXISTS `report_reposts` (
  `report_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`report_id`, `user_id`),
  KEY `report_reposts_user_id_index` (`user_id`),
  CONSTRAINT `report_reposts_report_id_foreign` FOREIGN KEY (`report_id`) REFERENCES `reports` (`id`) ON DELETE CASCADE,
  CONSTRAINT `report_reposts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_01_000000_create_report_reposts_table', COALESCE(MAX(`batch`), 0) + 1
FROM `migrations`
HAVING NOT EXISTS (
  SELECT 1 FROM `migrations` AS `existing_migration`
  WHERE `existing_migration`.`migration` = '2026_11_01_000000_create_report_reposts_table'
);
