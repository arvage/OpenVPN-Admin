-- Migration 15: display timezone per web admin. NULL means the browser's own timezone
ALTER TABLE `admin` ADD COLUMN `admin_timezone` varchar(64) DEFAULT NULL;
