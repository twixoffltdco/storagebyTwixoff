-- StreamLive Clans — schema (prefix sl_clans*)
-- Safe to re-run: CREATE IF NOT EXISTS

CREATE TABLE IF NOT EXISTS sl_clans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  tag VARCHAR(12) NOT NULL,
  slug VARCHAR(96) NOT NULL,
  description_short VARCHAR(255) NOT NULL DEFAULT '',
  description_full MEDIUMTEXT NULL,
  rules MEDIUMTEXT NULL,
  icon_key VARCHAR(64) NOT NULL DEFAULT 'shield',
  icon_svg_url VARCHAR(500) NULL,
  avatar_url VARCHAR(500) NULL,
  banner_url VARCHAR(500) NULL,
  access_type ENUM('open','apply','invite') NOT NULL DEFAULT 'apply',
  max_members INT UNSIGNED NOT NULL DEFAULT 50,
  level INT UNSIGNED NOT NULL DEFAULT 1,
  xp INT UNSIGNED NOT NULL DEFAULT 0,
  leader_id INT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_blocked TINYINT(1) NOT NULL DEFAULT 0,
  one_time_auto_accept TINYINT(1) NOT NULL DEFAULT 0,
  inactivity_days INT UNSIGNED NULL DEFAULT NULL,
  inactivity_exempt_roles VARCHAR(64) NOT NULL DEFAULT 'leader,deputy',
  join_requirements VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sl_clans_tag (tag),
  UNIQUE KEY uq_sl_clans_slug (slug),
  UNIQUE KEY uq_sl_clans_name (name),
  KEY idx_sl_clans_leader (leader_id),
  KEY idx_sl_clans_active (is_active, is_blocked),
  KEY idx_sl_clans_level (level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('leader','deputy','moderator','member') NOT NULL DEFAULT 'member',
  joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_active_at DATETIME NULL,
  UNIQUE KEY uq_sl_clan_user (clan_id, user_id),
  KEY idx_sl_clan_members_user (user_id),
  KEY idx_sl_clan_members_clan (clan_id),
  KEY idx_sl_clan_members_role (clan_id, role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending','accepted','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_app_clan_status (clan_id, status),
  KEY idx_sl_app_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_invites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  inviter_id INT UNSIGNED NOT NULL,
  invitee_id INT UNSIGNED NOT NULL,
  status ENUM('pending','accepted','declined','revoked','expired') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at DATETIME NULL,
  KEY idx_sl_inv_invitee (invitee_id, status),
  KEY idx_sl_inv_clan (clan_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_auto_accept_used (
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (clan_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  actor_id INT UNSIGNED NULL,
  event_type VARCHAR(48) NOT NULL,
  payload_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_ev_clan (clan_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_xp_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  amount INT NOT NULL,
  reason VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_xp_clan (clan_id, id),
  KEY idx_sl_xp_dedupe (clan_id, user_id, reason, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_discussions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_sl_disc_clan (clan_id, is_pinned, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_discussion_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  discussion_id INT UNSIGNED NOT NULL,
  clan_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  body MEDIUMTEXT NOT NULL,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_dpost (discussion_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(2000) NOT NULL,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_chat (clan_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sl_clan_user_cache (
  user_id INT UNSIGNED PRIMARY KEY,
  clan_id INT UNSIGNED NULL,
  tag VARCHAR(12) NULL,
  icon_key VARCHAR(64) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
