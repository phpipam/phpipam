<?php

//
// Version 1.9 queries
//
$upgrade_queries['1.9.46'] = [];
$upgrade_queries['1.9.46'][] = '-- Version update';
$upgrade_queries['1.9.46'][] = "UPDATE `settings` set `version` = '1.9';";

$upgrade_queries['1.9.47'] = [];
$upgrade_queries['1.9.47'][] = 'ALTER TABLE `settings` DROP `2fa_length`;';
$upgrade_queries['1.9.47'][] = "ALTER TABLE `users` CHANGE `2fa` `2fa` TINYINT(1) NOT NULL DEFAULT '0';";
$upgrade_queries['1.9.47'][] = '-- Database version bump';
$upgrade_queries['1.9.47'][] = "UPDATE `settings` SET `dbversion` = '47';";

$upgrade_queries['1.9.48'] = [];
$upgrade_queries['1.9.48'][] = '-- Add Ukrainian (uk_UA.UTF-8) translation';
$upgrade_queries['1.9.48'][] = "INSERT INTO `lang` (`l_name`, `l_code`) VALUES ('Ukrainian (Українська)', 'uk_UA.UTF-8');";
$upgrade_queries['1.9.48'][] = '-- Database version bump';
$upgrade_queries['1.9.48'][] = "UPDATE `settings` SET `dbversion` = '48';";

$upgrade_queries['1.91.48'] = [];
$upgrade_queries['1.91.48'][] = '-- Version update';
$upgrade_queries['1.91.48'][] = "UPDATE `settings` set `version` = '1.91';";

$upgrade_queries['1.92.48'] = [];
$upgrade_queries['1.92.48'][] = '-- Version update';
$upgrade_queries['1.92.48'][] = "UPDATE `settings` set `version` = '1.92';";

$upgrade_queries['1.93.48'] = [];
$upgrade_queries['1.93.48'][] = '-- Version update';
$upgrade_queries['1.93.48'][] = "UPDATE `settings` set `version` = '1.93';";

$upgrade_queries['1.94.48'] = [];
$upgrade_queries['1.94.48'][] = '-- Version update';
$upgrade_queries['1.94.48'][] = "UPDATE `settings` set `version` = '1.94';";

$upgrade_queries['1.95.48'] = [];
$upgrade_queries['1.95.48'][] = '-- Version update';
$upgrade_queries['1.95.48'][] = "UPDATE `settings` set `version` = '1.95';";
