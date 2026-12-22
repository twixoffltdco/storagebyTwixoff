<?php
declare(strict_types=1);
/**
 * StreamLive Clans — core library (does not modify StreamLive core files).
 */

function clans_boot(): bool {
  static $done = false; static $ok = false;
  if ($done) return $ok; $done = true;
  $start = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
  $dir = $start;
  for ($i = 0; $i < 10; $i++) {
    $f = $dir . '/includes/functions.php';
    $a = $dir . '/includes/auth.php';
    if (is_file($f)) {
      try { require_once $f; } catch (Throwable $e) {}
      if (is_file($a)) { try { require_once $a; } catch (Throwable $e) {} }
      break;
    }
    $parent = dirname($dir);
    if ($parent === $dir) break;
    $dir = $parent;
  }
  $doc = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
  if (!function_exists('db') && $doc && is_file(rtrim($doc,'/').'/includes/functions.php')) {
    try { require_once rtrim($doc,'/').'/includes/functions.php'; } catch (Throwable $e) {}
    if (is_file(rtrim($doc,'/').'/includes/auth.php')) {
      try { require_once rtrim($doc,'/').'/includes/auth.php'; } catch (Throwable $e) {}
    }
  }
  if (session_status() === PHP_SESSION_NONE) { try { @session_start(); } catch (Throwable $e) {} }
  $ok = function_exists('db');
  return $ok;
}

function clans_has_db(): bool { return clans_boot() && function_exists('db'); }

function clans_json(array $p, int $code = 200): void {
  if (!headers_sent()) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
  }
  echo json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function clans_user(): ?array {
  clans_boot();
  if (function_exists('current_user')) {
    try { $u = current_user(); if (is_array($u) && !empty($u['id'])) return $u; } catch (Throwable $e) {}
  }
  if (session_status() === PHP_SESSION_NONE) { try { @session_start(); } catch (Throwable $e) {} }
  $uid = 0;
  foreach (['user_id','uid','id'] as $k) {
    if (!empty($_SESSION[$k])) { $uid = (int)$_SESSION[$k]; break; }
  }
  if ($uid <= 0 && !empty($_SESSION['user']['id'])) $uid = (int)$_SESSION['user']['id'];
  if ($uid <= 0) return null;
  if (clans_has_db()) {
    try {
      $st = db()->prepare('SELECT * FROM users WHERE id=? LIMIT 1');
      $st->execute([$uid]);
      $u = $st->fetch(PDO::FETCH_ASSOC);
      if ($u) return $u;
    } catch (Throwable $e) {}
  }
  return ['id'=>$uid,'username'=>(string)($_SESSION['username'] ?? 'user')];
}

function clans_require_user(): array {
  $u = clans_user();
  if (!$u) clans_json(['ok'=>false,'error'=>'auth_required','message'=>'Нужен вход в StreamLive'], 401);
  return $u;
}

function clans_is_admin(?array $u = null): bool {
  $u = $u ?? clans_user();
  if (!$u) return false;
  $role = strtolower((string)($u['role'] ?? ''));
  return in_array($role, ['admin','administrator','owner','root'], true)
    || !empty($u['is_admin']) || !empty($u['is_staff']);
}

function clans_ensure_schema(): void {
  static $done = false;
  if ($done || !clans_has_db()) return;
  $done = true;
  $file = null;
  foreach ([
    dirname(__DIR__) . '/sql/schema-clans.sql',
    dirname(__DIR__) . '/sql/schema.sql',
    dirname(__DIR__) . '/schema-clans.sql',
    dirname(__DIR__) . '/schema.sql',
    __DIR__ . '/schema-clans.sql',
  ] as $cand) {
    if (is_file($cand)) { $file = $cand; break; }
  }
  if ($file === null) return;
  $sql = file_get_contents($file);
  foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '' || str_starts_with($stmt, '--')) continue;
    try { db()->exec($stmt); } catch (Throwable $e) {}
  }
  // default settings
  $defaults = [
    'enabled' => '1',
    'min_level_to_create' => '1',
    'default_max_members' => '50',
    'xp_join' => '25',
    'xp_discussion' => '5',
    'xp_chat' => '1',
    'xp_daily_cap_per_user' => '100',
  ];
  foreach ($defaults as $k=>$v) {
    try {
      db()->prepare('INSERT IGNORE INTO sl_clan_settings (setting_key, setting_value) VALUES (?,?)')->execute([$k,$v]);
    } catch (Throwable $e) {}
  }
}

function clans_setting(string $key, string $default = ''): string {
  try {
    $st = db()->prepare('SELECT setting_value FROM sl_clan_settings WHERE setting_key=? LIMIT 1');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
  } catch (Throwable $e) { return $default; }
}

function clans_set_setting(string $key, string $value): void {
  db()->prepare('INSERT INTO sl_clan_settings (setting_key, setting_value) VALUES (?,?)
    ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute([$key,$value]);
}

function clans_slug(string $name, string $tag): string {
  $base = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $tag ?: $name));
  $base = trim($base, '-') ?: 'clan';
  $slug = $base;
  $i = 0;
  while (true) {
    $st = db()->prepare('SELECT id FROM sl_clans WHERE slug=? LIMIT 1');
    $st->execute([$slug]);
    if (!$st->fetch()) return $slug;
    $i++;
    $slug = $base . '-' . $i;
  }
}

function clans_event(int $clanId, ?int $actorId, string $type, array $payload = []): void {
  try {
    db()->prepare('INSERT INTO sl_clan_events (clan_id, actor_id, event_type, payload_json) VALUES (?,?,?,?)')
      ->execute([$clanId, $actorId, $type, $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null]);
  } catch (Throwable $e) {}
}

function clans_refresh_user_cache(int $userId): void {
  try {
    $st = db()->prepare('SELECT c.id, c.tag, c.icon_key, c.level, c.name FROM sl_clan_members m
      INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND c.is_blocked=0
      WHERE m.user_id=? ORDER BY m.joined_at DESC LIMIT 1');
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row) {
      try {
        db()->prepare('INSERT INTO sl_clan_user_cache (user_id, clan_id, tag, icon_key, level, name) VALUES (?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id), tag=VALUES(tag), icon_key=VALUES(icon_key), level=VALUES(level), name=VALUES(name)')
          ->execute([$userId, (int)$row['id'], $row['tag'], $row['icon_key'], (int)$row['level'], $row['name']]);
      } catch (Throwable $e) {
        db()->prepare('INSERT INTO sl_clan_user_cache (user_id, clan_id, tag, icon_key) VALUES (?,?,?,?)
          ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id), tag=VALUES(tag), icon_key=VALUES(icon_key)')
          ->execute([$userId, (int)$row['id'], $row['tag'], $row['icon_key']]);
      }
    } else {
      try { db()->prepare('DELETE FROM sl_clan_user_cache WHERE user_id=?')->execute([$userId]); } catch (Throwable $e) {}
    }
  } catch (Throwable $e) {}
}

function clans_member(int $clanId, int $userId): ?array {
  $st = db()->prepare('SELECT * FROM sl_clan_members WHERE clan_id=? AND user_id=? LIMIT 1');
  $st->execute([$clanId, $userId]);
  $r = $st->fetch(PDO::FETCH_ASSOC);
  return $r ?: null;
}

function clans_can(int $clanId, int $userId, string $perm): bool {
  $m = clans_member($clanId, $userId);
  if (!$m) return false;
  $role = (string)$m['role'];
  $map = [
    'leader' => ['manage','edit','roles','kick','invite','apps','settings','delete','transfer','discuss_mod','chat_mod'],
    'deputy' => ['manage','edit','roles','kick','invite','apps','settings','discuss_mod','chat_mod'],
    'moderator' => ['kick','invite','apps','discuss_mod','chat_mod'],
    'member' => [],
  ];
  if ($perm === 'member') return true;
  return in_array($perm, $map[$role] ?? [], true);
}

function clans_xp_needed(int $level): int {
  return 100 + ($level * 50);
}

function clans_add_xp(int $clanId, int $amount, ?int $userId, string $reason): void {
  if ($amount <= 0) return;
  // daily cap
  if ($userId) {
    $cap = (int)clans_setting('xp_daily_cap_per_user', '100');
    $st = db()->prepare("SELECT COALESCE(SUM(amount),0) FROM sl_clan_xp_log WHERE clan_id=? AND user_id=? AND created_at > (NOW() - INTERVAL 1 DAY) AND amount>0");
    $st->execute([$clanId, $userId]);
    $used = (int)$st->fetchColumn();
    if ($used >= $cap) return;
    $amount = min($amount, $cap - $used);
  }
  // anti-spam same reason within 10 min
  if ($userId) {
    $st = db()->prepare("SELECT id FROM sl_clan_xp_log WHERE clan_id=? AND user_id=? AND reason=? AND created_at > (NOW() - INTERVAL 10 MINUTE) LIMIT 1");
    $st->execute([$clanId, $userId, $reason]);
    if ($st->fetch()) return;
  }
  db()->prepare('INSERT INTO sl_clan_xp_log (clan_id, user_id, amount, reason) VALUES (?,?,?,?)')
    ->execute([$clanId, $userId, $amount, $reason]);
  $st = db()->prepare('SELECT level, xp FROM sl_clans WHERE id=? FOR UPDATE');
  // without transaction support fallback
  $st = db()->prepare('SELECT level, xp FROM sl_clans WHERE id=?');
  $st->execute([$clanId]);
  $c = $st->fetch(PDO::FETCH_ASSOC);
  if (!$c) return;
  $level = (int)$c['level'];
  $xp = (int)$c['xp'] + $amount;
  $leveled = false;
  while ($level < 100 && $xp >= clans_xp_needed($level)) {
    $xp -= clans_xp_needed($level);
    $level++;
    $leveled = true;
  }
  db()->prepare('UPDATE sl_clans SET level=?, xp=? WHERE id=?')->execute([$level, $xp, $clanId]);
  if ($leveled) clans_event($clanId, $userId, 'level_up', ['level'=>$level]);
}

function clans_get(int $id): ?array {
  $st = db()->prepare('SELECT * FROM sl_clans WHERE id=? LIMIT 1');
  $st->execute([$id]);
  return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function clans_get_by_slug(string $slug): ?array {
  $st = db()->prepare('SELECT * FROM sl_clans WHERE slug=? LIMIT 1');
  $st->execute([$slug]);
  return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function clans_public(array $c, ?array $me = null): array {
  $pending = 0;
  try {
    $st = db()->prepare("SELECT COUNT(*) FROM sl_clan_applications WHERE clan_id=? AND status='pending'");
    $st->execute([(int)$c['id']]);
    $pending = (int)$st->fetchColumn();
  } catch (Throwable $e) {}
  $members = 0;
  try {
    $st = db()->prepare('SELECT COUNT(*) FROM sl_clan_members WHERE clan_id=?');
    $st->execute([(int)$c['id']]);
    $members = (int)$st->fetchColumn();
  } catch (Throwable $e) {}
  $my = null;
  if ($me) {
    $my = clans_member((int)$c['id'], (int)$me['id']);
  }
  $need = clans_xp_needed((int)$c['level']);
  return [
    'id' => (int)$c['id'],
    'name' => (string)$c['name'],
    'tag' => (string)$c['tag'],
    'slug' => (string)$c['slug'],
    'description_short' => (string)$c['description_short'],
    'description_full' => (string)($c['description_full'] ?? ''),
    'rules' => (string)($c['rules'] ?? ''),
    'icon_key' => (string)$c['icon_key'],
    'icon_svg_url' => $c['icon_svg_url'],
    'avatar_url' => $c['avatar_url'],
    'banner_url' => $c['banner_url'],
    'access_type' => (string)$c['access_type'],
    'max_members' => (int)$c['max_members'],
    'level' => (int)$c['level'],
    'xp' => (int)$c['xp'],
    'xp_next' => $need,
    'leader_id' => (int)$c['leader_id'],
    'is_active' => (int)$c['is_active'],
    'is_blocked' => (int)$c['is_blocked'],
    'one_time_auto_accept' => (int)$c['one_time_auto_accept'],
    'inactivity_days' => $c['inactivity_days'] !== null ? (int)$c['inactivity_days'] : null,
    'members_count' => $members,
    'pending_apps' => $pending,
    'created_at' => $c['created_at'],
    'my_role' => $my['role'] ?? null,
    'is_member' => $my !== null,
  ];
}

function clans_join_user(int $clanId, int $userId, string $role = 'member', string $via = 'join'): array {
  $c = clans_get($clanId);
  if (!$c || !(int)$c['is_active'] || (int)$c['is_blocked']) throw new RuntimeException('clan_unavailable');
  if (clans_member($clanId, $userId)) throw new RuntimeException('already_member');
  // one clan primary membership: allow multi? Spec suggests membership display one — we allow one active membership
  $st = db()->prepare('SELECT clan_id FROM sl_clan_members WHERE user_id=? LIMIT 1');
  $st->execute([$userId]);
  if ($st->fetchColumn()) throw new RuntimeException('already_in_another_clan');
  $st = db()->prepare('SELECT COUNT(*) FROM sl_clan_members WHERE clan_id=?');
  $st->execute([$clanId]);
  if ((int)$st->fetchColumn() >= (int)$c['max_members']) throw new RuntimeException('clan_full');
  db()->prepare('INSERT INTO sl_clan_members (clan_id, user_id, role, last_active_at) VALUES (?,?,?,NOW())')
    ->execute([$clanId, $userId, $role]);
  clans_event($clanId, $userId, 'member_join', ['via'=>$via,'role'=>$role]);
  clans_refresh_user_cache($userId);
  clans_add_xp($clanId, (int)clans_setting('xp_join','25'), $userId, 'join');
  // milestone XP for growing clan (XenForo-like progression)
  try {
    $st = db()->prepare('SELECT COUNT(*) FROM sl_clan_members WHERE clan_id=?');
    $st->execute([$clanId]);
    $cnt = (int)$st->fetchColumn();
    foreach ([5,10,25,50,100,200] as $m) {
      if ($cnt === $m) {
        clans_add_xp($clanId, (int)clans_setting('xp_member_milestone','50') * max(1, (int)($m/5)), null, 'members_'.$m);
      }
    }
  } catch (Throwable $e) {}
  return clans_member($clanId, $userId) ?: [];
}

function clans_leave_user(int $clanId, int $userId): void {
  $m = clans_member($clanId, $userId);
  if (!$m) throw new RuntimeException('not_member');
  if ($m['role'] === 'leader') throw new RuntimeException('leader_must_transfer');
  db()->prepare('DELETE FROM sl_clan_members WHERE clan_id=? AND user_id=?')->execute([$clanId, $userId]);
  clans_event($clanId, $userId, 'member_leave', []);
  clans_refresh_user_cache($userId);
}

function clans_safe_svg_url(string $url): ?string {
  $url = trim($url);
  if ($url === '') return null;
  if (!preg_match('#^https?://#i', $url)) return null;
  if (strlen($url) > 500) return null;
  // no javascript:
  if (preg_match('#javascript:#i', $url)) return null;
  return $url;
}

function clans_icon_list(): array {
  $dir = dirname(__DIR__) . '/assets/icons';
  $list = [];
  if (is_dir($dir)) {
    foreach (glob($dir . '/*.svg') as $f) {
      $list[] = basename($f, '.svg');
    }
  }
  sort($list);
  return $list ?: ['shield','star','crown'];
}

function clans_notify(int $userId, string $title, string $body, string $link = ''): void {
  // best-effort integration with common StreamLive notification tables
  if (!clans_has_db()) return;
  foreach ([
    "INSERT INTO notifications (user_id, title, body, link, created_at) VALUES (?,?,?,?,NOW())",
    "INSERT INTO notifications (user_id, message, url, created_at) VALUES (?,?,?,NOW())",
    "INSERT INTO user_notifications (user_id, text, created_at) VALUES (?,?,NOW())",
  ] as $sql) {
    try {
      if (str_contains($sql, 'title')) {
        db()->prepare($sql)->execute([$userId, $title, $body, $link]);
      } elseif (str_contains($sql, 'message')) {
        db()->prepare($sql)->execute([$userId, $title . ': ' . $body, $link]);
      } else {
        db()->prepare($sql)->execute([$userId, $title . ': ' . $body]);
      }
      return;
    } catch (Throwable $e) {}
  }
}
