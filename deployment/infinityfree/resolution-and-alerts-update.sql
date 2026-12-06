-- Run once in phpMyAdmin on the InfinityFree database (after indexes-update.sql).
-- Matches migrations 2026_12_01_000001 and 2026_12_01_000002.

ALTER TABLE `reports`
  ADD COLUMN `resolution_photo_path` varchar(255) NULL DEFAULT NULL AFTER `proof_photo_path`,
  ADD COLUMN `resolution_note` text NULL DEFAULT NULL AFTER `resolution_photo_path`,
  ADD COLUMN `resolved_at` timestamp NULL DEFAULT NULL AFTER `resolution_note`;

CREATE TABLE `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint unsigned NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`, `notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT m.name, (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`)
FROM (
  SELECT '2026_12_01_000001_add_resolution_proof_to_reports_table' AS name
  UNION ALL SELECT '2026_12_01_000002_create_notifications_table'
) AS m;
