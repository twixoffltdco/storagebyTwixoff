<?php
/**
 * StreamLive native username hook (XenForo-style).
 * Clan tag is appended wherever StreamLive calls render_user_badge() /
 * user_render_username_html() patterns.
 *
 * INSTALL (обязательно, 2 файла):
 * 1) Copy this file to:  /includes/clans_streamlive_hook.php
 * 2) In /includes/functions.php find render_user_badge() and change ONE line:
 *
 *   БЫЛО:
 *     $inner = $img . $nameHtml . $verified . $native;
 *   СТАЛО:
 *     if (is_file(__DIR__.'/clans_streamlive_hook.php')) require_once __DIR__.'/clans_streamlive_hook.php';
 *     $inner = $img . $nameHtml . $verified . $native . (function_exists('clans_badge_html_for_user') ? clans_badge_html_for_user($user) : '');
 *
 * После этого [TAG] появится везде, где сайт рисует ник через render_user_badge:
 * форум, комментарии, мини-профили, лента и т.д.
 */
declare(strict_types=1);

if (!function_exists('clans_badge_html_for_user')) {
  function clans_badge_html_for_user(array $user): string {
    $uid = (int)($user['id'] ?? $user['user_id'] ?? 0);
    if ($uid <= 0) return '';

    static $cache = [];
    if (array_key_exists($uid, $cache)) {
      return $cache[$uid];
    }
    $cache[$uid] = '';

    if (!function_exists('db')) {
      return '';
    }

    $row = null;
    try {
      $st = db()->prepare('SELECT clan_id, tag, icon_key, level, name FROM sl_clan_user_cache WHERE user_id = ? AND clan_id IS NOT NULL AND clan_id > 0 LIMIT 1');
      $st->execute([$uid]);
      $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
      try {
        $st = db()->prepare('SELECT clan_id, tag, icon_key FROM sl_clan_user_cache WHERE user_id = ? AND clan_id IS NOT NULL AND clan_id > 0 LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
      } catch (Throwable $e2) {}
    }

    if (!$row) {
      try {
        $st = db()->prepare('SELECT c.id AS clan_id, c.tag, c.icon_key, c.level, c.name
          FROM sl_clan_members m
          INNER JOIN sl_clans c ON c.id = m.clan_id AND c.is_active = 1 AND IFNULL(c.is_blocked,0) = 0
          WHERE m.user_id = ? LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        // fill cache best-effort
        if ($row) {
          try {
            db()->prepare('INSERT INTO sl_clan_user_cache (user_id, clan_id, tag, icon_key, level, name) VALUES (?,?,?,?,?,?)
              ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id), tag=VALUES(tag), icon_key=VALUES(icon_key), level=VALUES(level), name=VALUES(name)')
              ->execute([$uid, (int)$row['clan_id'], $row['tag'], $row['icon_key'], (int)($row['level'] ?? 1), $row['name'] ?? '']);
          } catch (Throwable $e) {
            try {
              db()->prepare('INSERT INTO sl_clan_user_cache (user_id, clan_id, tag, icon_key) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id), tag=VALUES(tag), icon_key=VALUES(icon_key)')
                ->execute([$uid, (int)$row['clan_id'], $row['tag'], $row['icon_key']]);
            } catch (Throwable $e3) {}
          }
        }
      } catch (Throwable $e) {
        return '';
      }
    }

    if (!$row || empty($row['tag'])) return '';

    $tag = htmlspecialchars((string)$row['tag'], ENT_QUOTES, 'UTF-8');
    $cid = (int)$row['clan_id'];
    $lvl = (int)($row['level'] ?? 1);
    $name = htmlspecialchars((string)($row['name'] ?? ''), ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars(trim(($name ? $name . ' · ' : '') . '[' . $tag . '] Lv.' . $lvl), ENT_QUOTES, 'UTF-8');

    $html = ' <a class="sl-clan-badge" href="/clans/?clan_id=' . $cid . '" title="' . $title . '"'
      . ' style="display:inline-flex;align-items:center;gap:3px;margin-left:4px;padding:1px 7px;'
      . 'border-radius:999px;border:1px solid rgba(125,211,252,.45);background:rgba(125,211,252,.12);'
      . 'color:#7dd3fc;text-decoration:none;font-size:11px;font-weight:700;vertical-align:middle;'
      . 'white-space:nowrap;line-height:1.2">[' . $tag . ']</a>';

    $cache[$uid] = $html;
    return $html;
  }
}

/**
 * Optional: wrap username HTML if templates call this directly.
 */
if (!function_exists('clans_wrap_username_html')) {
  function clans_wrap_username_html(array $user, string $nameHtml): string {
    return $nameHtml . clans_badge_html_for_user($user);
  }
}
