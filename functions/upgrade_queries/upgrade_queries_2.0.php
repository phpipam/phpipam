<?php

//
// Version 2.0 queries
//
$upgrade_queries['2.0.48'] = [];
$upgrade_queries['2.0.48'][] = '-- Version update';
$upgrade_queries['2.0.48'][] = "UPDATE `settings` set `version` = '2.0';";

// Location and rack attachments
$upgrade_queries['2.0.49'] = [];
$upgrade_queries['2.0.49'][] = "CREATE TABLE `objectAttachments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_type` enum('location','rack') NOT NULL,
  `object_id` int unsigned NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `stored_filename` varchar(80) NOT NULL,
  `description` text NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` int unsigned NOT NULL,
  `uploaded_by` int unsigned DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `stored_filename` (`stored_filename`),
  KEY `object` (`object_type`,`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
$upgrade_queries['2.0.49'][] = "UPDATE `settings` SET `dbversion` = '49';";
