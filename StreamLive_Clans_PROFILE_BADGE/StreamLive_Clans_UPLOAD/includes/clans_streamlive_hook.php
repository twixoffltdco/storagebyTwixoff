<?php
/**
 * StreamLive Clans — XenForo Guilds-style badge next to username.
 * Used by render_user_badge() and profile page.
 */
declare(strict_types=1);

if (!function_exists('clans_user_clan_row')) {
  function clans_user_clan_row(int $uid): ?array {
    static $cache = [];
    if ($uid <= 0) return null;
    if (array_key_exists($uid, $cache)) return $cache[$uid];
    $cache[$uid] = null;
    if (!function_exists('db')) return null;

    $row = null;
    try {
      $st = db()->prepare('SELECT clan_id, tag, icon_key, level, name FROM sl_clan_user_cache WHERE user_id=? AND clan_id IS NOT NULL AND clan_id>0 LIMIT 1');
      $st->execute([$uid]);
      $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
      try {
        $st = db()->prepare('SELECT clan_id, tag, icon_key FROM sl_clan_user_cache WHERE user_id=? AND clan_id IS NOT NULL AND clan_id>0 LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
      } catch (Throwable $e2) {}
    }
    if (!$row) {
      try {
        $st = db()->prepare('SELECT c.id AS clan_id, c.tag, c.icon_key, c.level, c.name, c.color
          FROM sl_clan_members m
          INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND IFNULL(c.is_blocked,0)=0
          WHERE m.user_id=? LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($row) {
          try {
            db()->prepare('INSERT INTO sl_clan_user_cache (user_id,clan_id,tag,icon_key,level,name) VALUES (?,?,?,?,?,?)
              ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id),tag=VALUES(tag),icon_key=VALUES(icon_key),level=VALUES(level),name=VALUES(name)')
              ->execute([$uid,(int)$row['clan_id'],$row['tag'],$row['icon_key'],(int)($row['level']??1),$row['name']??'']);
          } catch (Throwable $e) {
            try {
              db()->prepare('INSERT INTO sl_clan_user_cache (user_id,clan_id,tag,icon_key) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id),tag=VALUES(tag),icon_key=VALUES(icon_key)')
                ->execute([$uid,(int)$row['clan_id'],$row['tag'],$row['icon_key']]);
            } catch (Throwable $e3) {}
          }
        }
      } catch (Throwable $e) {
        // without color column
        try {
          $st = db()->prepare('SELECT c.id AS clan_id, c.tag, c.icon_key, c.level, c.name
            FROM sl_clan_members m INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND IFNULL(c.is_blocked,0)=0
            WHERE m.user_id=? LIMIT 1');
          $st->execute([$uid]);
          $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e4) {}
      }
    }
    $cache[$uid] = $row ?: null;
    return $cache[$uid];
  }
}

if (!function_exists('clans_badge_html_for_user')) {
  /**
   * Compact XenForo-style guild chip next to username (forum posts, lists).
   */
  function clans_badge_html_for_user(array $user): string {
    $uid = (int)($user['id'] ?? $user['user_id'] ?? 0);
    $row = clans_user_clan_row($uid);
    if (!$row || empty($row['tag'])) return '';

    $tag = htmlspecialchars((string)$row['tag'], ENT_QUOTES, 'UTF-8');
    $cid = (int)$row['clan_id'];
    $name = htmlspecialchars((string)($row['name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $lvl = (int)($row['level'] ?? 1);
    $icon = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($row['icon_key'] ?? 'shield'))) ?: 'shield';
    $color = preg_replace('/[^#a-fA-F0-9]/', '', (string)($row['color'] ?? '')) ?: '#3b82f6';
    if ($color[0] !== '#') $color = '#3b82f6';
    $title = htmlspecialchars(trim(($name ? $name . ' · ' : '') . '[' . $tag . '] · Lv.' . $lvl), ENT_QUOTES, 'UTF-8');

    // XenForo-like: small shield + bold tag in colored pill
    return ' <a class="sl-clan-badge" href="/clans/?clan_id=' . $cid . '" title="' . $title . '"'
      . ' style="display:inline-flex;align-items:center;gap:4px;margin-left:6px;padding:2px 8px 2px 6px;'
      . 'border-radius:4px;text-decoration:none;vertical-align:middle;line-height:1.2;'
      . 'background:linear-gradient(180deg,' . $color . 'cc,' . $color . '99);'
      . 'border:1px solid ' . $color . ';box-shadow:0 1px 0 rgba(255,255,255,.15) inset,0 1px 2px rgba(0,0,0,.25);'
      . 'color:#fff;font-size:11px;font-weight:800;letter-spacing:.02em;text-shadow:0 1px 1px rgba(0,0,0,.35)">'
      . '<img src="/assets/icons/' . $icon . '.svg" width="12" height="12" alt="" style="width:12px;height:12px;filter:brightness(0) invert(1);opacity:.95" onerror="this.style.display=\'none\'"/>'
      . '<span>' . $tag . '</span>'
      . '</a>';
  }
}

if (!function_exists('clans_profile_banner_html')) {
  /**
   * Larger XenForo-style guild block for profile page (under username).
   */
  function clans_profile_banner_html(array $user): string {
    $uid = (int)($user['id'] ?? $user['user_id'] ?? 0);
    $row = clans_user_clan_row($uid);
    if (!$row || empty($row['tag'])) return '';

    $tag = htmlspecialchars((string)$row['tag'], ENT_QUOTES, 'UTF-8');
    $cid = (int)$row['clan_id'];
    $name = htmlspecialchars((string)($row['name'] ?? $tag), ENT_QUOTES, 'UTF-8');
    $lvl = (int)($row['level'] ?? 1);
    $icon = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($row['icon_key'] ?? 'shield'))) ?: 'shield';
    $color = preg_replace('/[^#a-fA-F0-9]/', '', (string)($row['color'] ?? '')) ?: '#3b82f6';
    if ($color[0] !== '#') $color = '#3b82f6';

    return '<div class="sl-clan-profile-banner" style="margin:10px 0 6px;display:flex;align-items:center;gap:12px;'
      . 'padding:10px 14px;border-radius:10px;max-width:420px;'
      . 'background:linear-gradient(135deg,' . $color . '33,rgba(15,20,35,.85));'
      . 'border:1px solid ' . $color . '88;box-shadow:0 4px 16px rgba(0,0,0,.25)">'
      . '<div style="width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;'
      . 'background:linear-gradient(180deg,' . $color . 'ee,' . $color . '99);border:1px solid rgba(255,255,255,.2)">'
      . '<img src="/assets/icons/' . $icon . '.svg" width="26" height="26" alt="" style="filter:brightness(0) invert(1)" onerror="this.parentNode.textContent=\'⚔\'"/>'
      . '</div>'
      . '<div style="min-width:0;flex:1">'
      . '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.06em;opacity:.7;color:#c8d4f0">Клан</div>'
      . '<div style="font-weight:800;font-size:15px;color:#fff">' . $name . ' <span style="opacity:.85;font-weight:700;color:' . $color . '">[' . $tag . ']</span></div>'
      . '<div style="font-size:12px;opacity:.8;margin-top:2px">Уровень ' . $lvl
      . ' · <a href="/clans/?clan_id=' . $cid . '" style="color:' . $color . ';text-decoration:none;font-weight:600">Открыть клан →</a></div>'
      . '</div></div>';
  }
}
