-- Migration 16: 12-hour or 24-hour clock per web admin
ALTER TABLE `admin` ADD COLUMN `admin_clock` varchar(2) NOT NULL DEFAULT '24';
