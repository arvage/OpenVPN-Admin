-- Migration 17: traffic history, failed sign-ins and retention settings
-- An empty user_id is the total for the whole tunnel. "seconds" is the time the bytes cover
CREATE TABLE IF NOT EXISTS `traffic_sample` (
  `user_id` varchar(128) NOT NULL DEFAULT '',
  `ts` INT UNSIGNED NOT NULL,
  `seconds` INT UNSIGNED NOT NULL,
  `down_bytes` BIGINT UNSIGNED NOT NULL,
  `up_bytes` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`user_id`, `ts`),
  KEY `ts` (`ts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- The same data in 5-minute steps, kept for the configured retention time
CREATE TABLE IF NOT EXISTS `traffic_history` (
  `user_id` varchar(128) NOT NULL DEFAULT '',
  `ts` INT UNSIGNED NOT NULL,
  `seconds` INT UNSIGNED NOT NULL,
  `down_bytes` BIGINT UNSIGNED NOT NULL,
  `up_bytes` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`user_id`, `ts`),
  KEY `ts` (`ts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `auth_failure` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ts` INT UNSIGNED NOT NULL,
  `username` varchar(128) NOT NULL,
  `client_ip` varchar(45) NOT NULL DEFAULT '',
  `reason` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ts` (`ts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- log_days = 0 keeps the connection log forever
CREATE TABLE IF NOT EXISTS `history_settings` (
  `id` INT NOT NULL DEFAULT 1,
  `traffic_days` INT NOT NULL DEFAULT 30,
  `log_days` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

INSERT IGNORE INTO `history_settings` (`id`) VALUES (1);
