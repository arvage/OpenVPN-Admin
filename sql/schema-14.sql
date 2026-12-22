-- Migration 14: directory authentication (Active Directory / Entra ID)
-- OpenVPN allows usernames up to 64 characters, email-style names need more than 32
ALTER TABLE `user` MODIFY `user_id` varchar(128) COLLATE utf8_unicode_ci NOT NULL;
ALTER TABLE `log`  MODIFY `user_id` varchar(128) COLLATE utf8_unicode_ci NOT NULL;
ALTER TABLE `user` ADD COLUMN `user_auth_source` varchar(16) NOT NULL DEFAULT 'local';
ALTER TABLE `user` ADD COLUMN `user_directory_id` varchar(64) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `auth_settings` (
  `id` INT NOT NULL DEFAULT 1,
  `ad_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `ad_hosts` varchar(255) NOT NULL DEFAULT '',
  `ad_domain` varchar(64) NOT NULL DEFAULT '',
  `ad_base_dn` varchar(255) NOT NULL DEFAULT '',
  `ad_group_dn` varchar(512) NOT NULL DEFAULT '',
  `entra_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `entra_authority` varchar(255) NOT NULL DEFAULT 'https://login.microsoftonline.com',
  `entra_tenant_id` varchar(64) NOT NULL DEFAULT '',
  `entra_client_id` varchar(64) NOT NULL DEFAULT '',
  `entra_client_secret` varchar(255) NOT NULL DEFAULT '',
  `public_url` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

INSERT IGNORE INTO `auth_settings` (`id`) VALUES (1);

-- One row per VPN connection waiting for a browser sign-in. Tokens are stored hashed
CREATE TABLE IF NOT EXISTS `auth_request` (
  `request_hash` char(64) NOT NULL,
  `username` varchar(128) NOT NULL,
  `client_ip` varchar(45) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `reason` varchar(255) DEFAULT NULL,
  `state_hash` char(64) DEFAULT NULL,
  `browser_hash` char(64) DEFAULT NULL,
  `nonce` varchar(64) DEFAULT NULL,
  `code_verifier` varchar(128) DEFAULT NULL,
  `expires_at` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`request_hash`),
  KEY `state_hash` (`state_hash`),
  KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
