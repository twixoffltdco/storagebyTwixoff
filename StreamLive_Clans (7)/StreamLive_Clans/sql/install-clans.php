<?php
declare(strict_types=1);
/**
 * StreamLive Clans installer — closes after SUCCESS.
 * Re-open only as admin with ?key=SECRET or setting install_unlock_key.
 */
@ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

function clans_find_db(): bool {
  $roots = [];
  $d = __DIR__;
  for ($i = 0; $i < 12; $i++) {
    $roots[] = $d;
    $p = dirname($d);
    if ($p === $d) break;
    $d = $p;
  }
  if (!empty($_SERVER['DOCUMENT_ROOT'])) $roots[] = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/');
  foreach ($roots as $root) {
    foreach (['/includes/functions.php', '/includes/db.php', '/config.php', '/includes/config.php'] as $rel) {
      $f = $root . $rel;
      if (is_file($f)) { try { require_once $f; } catch (Throwable $e) {} }
    }
    if (function_exists('db')) return true;
  }
  $lib = dirname(__DIR__) . '/api/clans_lib.php';
  if (is_file($lib)) {
    require_once $lib;
    if (function_exists('clans_boot')) clans_boot();
  }
  return function_exists('db');
}

if (!clans_find_db()) {
  echo "ERROR: db() не найден\n";
  exit(1);
}

require_once dirname(__DIR__) . '/api/clans_lib.php';
clans_boot();

$lockFile = dirname(__DIR__) . '/sql/.clans_installed.lock';
$locked = is_file($lockFile);
$installLocked = false;
try {
  if (function_exists('clans_setting')) {
    $installLocked = clans_setting('install_locked', '0') === '1';
  }
} catch (Throwable $e) {}

$unlockKey = '';
try { $unlockKey = function_exists('clans_setting') ? clans_setting('install_unlock_key', '') : ''; } catch (Throwable $e) {}
$provided = (string)($_GET['key'] ?? $_POST['key'] ?? '');
$isAdmin = false;
try {
  $u = function_exists('clans_user') ? clans_user() : null;
  $isAdmin = function_exists('clans_is_admin') && clans_is_admin($u);
} catch (Throwable $e) {}

if (($locked || $installLocked) && !($isAdmin && $unlockKey !== '' && hash_equals($unlockKey, $provided))) {
  http_response_code(403);
  echo "INSTALL LOCKED\n";
  echo "Установщик закрыт после успешной установки.\n";
  echo "Повторный запуск: войди как admin и открой\n";
  echo "  /api/clans_install.php?key=ТВОЙ_СЕКРЕТ\n";
  echo "Секрет задаётся в sl_clan_settings.install_unlock_key\n";
  exit(1);
}

$statements = [
"CREATE TABLE IF NOT EXISTS sl_clans (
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
  inactivity_days INT UNSIGNED NULL,
  inactivity_exempt_roles VARCHAR(64) NOT NULL DEFAULT 'leader,deputy',
  join_requirements VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sl_clans_tag (tag),
  UNIQUE KEY uq_sl_clans_slug (slug),
  UNIQUE KEY uq_sl_clans_name (name),
  KEY idx_sl_clans_leader (leader_id),
  KEY idx_sl_clans_active (is_active, is_blocked)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('leader','deputy','moderator','member') NOT NULL DEFAULT 'member',
  joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_active_at DATETIME NULL,
  UNIQUE KEY uq_sl_clan_user (clan_id, user_id),
  KEY idx_sl_clan_members_user (user_id),
  KEY idx_sl_clan_members_clan (clan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  message VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending','accepted','rejected','cancelled') NOT NULL DEFAULT 'pending',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_app_clan_status (clan_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_invites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  inviter_id INT UNSIGNED NOT NULL,
  invitee_id INT UNSIGNED NOT NULL,
  status ENUM('pending','accepted','declined','revoked','expired') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at DATETIME NULL,
  KEY idx_sl_inv_invitee (invitee_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_auto_accept_used (
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (clan_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  actor_id INT UNSIGNED NULL,
  event_type VARCHAR(48) NOT NULL,
  payload_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_ev_clan (clan_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_xp_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  amount INT NOT NULL,
  reason VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_xp_clan (clan_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_discussions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_discussion_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  discussion_id INT UNSIGNED NOT NULL,
  clan_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NOT NULL,
  body MEDIUMTEXT NOT NULL,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_dpost (discussion_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  clan_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(2000) NOT NULL,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sl_chat (clan_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS sl_clan_user_cache (
  user_id INT UNSIGNED PRIMARY KEY,
  clan_id INT UNSIGNED NULL,
  tag VARCHAR(12) NULL,
  icon_key VARCHAR(64) NULL,
  level INT UNSIGNED NULL,
  name VARCHAR(80) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

foreach ($statements as $sql) {
  try {
    db()->exec($sql);
    if (preg_match('/TABLE IF NOT EXISTS\s+(\w+)/i', $sql, $m)) echo "OK: {$m[1]}\n";
  } catch (Throwable $e) {
    echo "ERR: " . $e->getMessage() . "\n";
  }
}

// migrate cache columns if old table
try { db()->exec('ALTER TABLE sl_clan_user_cache ADD COLUMN level INT UNSIGNED NULL'); } catch (Throwable $e) {}
try { db()->exec('ALTER TABLE sl_clan_user_cache ADD COLUMN name VARCHAR(80) NULL'); } catch (Throwable $e) {}

$secret = bin2hex(random_bytes(16));
$defaults = [
  'enabled' => '1',
  'install_locked' => '1',
  'install_unlock_key' => $secret,
  'xp_join' => '25',
  'xp_member_milestone' => '50',
  'xp_discussion' => '5',
  'xp_chat' => '1',
  'xp_daily_cap_per_user' => '100',
  'default_max_members' => '50',
];
foreach ($defaults as $k => $v) {
  try {
    db()->prepare('INSERT INTO sl_clan_settings (setting_key, setting_value) VALUES (?,?)
      ON DUPLICATE KEY UPDATE setting_value=IF(setting_key=\"install_unlock_key\" AND setting_value!=\"\", setting_value, VALUES(setting_value))')->execute([$k, $v]);
  } catch (Throwable $e) {
    try {
      db()->prepare('INSERT IGNORE INTO sl_clan_settings (setting_key, setting_value) VALUES (?,?)')->execute([$k, $v]);
    } catch (Throwable $e2) {}
  }
}

@file_put_contents($lockFile, date('c') . " locked\n");
echo "\nSUCCESS — tables ready, installer LOCKED.\n";
echo "Unlock key (save it): $secret\n";
echo "Reinstall only: /api/clans_install.php?key=$secret (as admin)\n";
echo "Open /clans/\n";
