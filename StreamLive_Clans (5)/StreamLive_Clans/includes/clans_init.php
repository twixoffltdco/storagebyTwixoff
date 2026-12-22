<?php
/**
 * StreamLive Clans — site-wide display init.
 * ONE LINE in StreamLive bootstrap (includes/functions.php at the END, or index.php after session):
 *
 *   require_once __DIR__ . '/clans_init.php';
 *
 * This starts output buffering and injects clan badges into HTML pages automatically.
 */
declare(strict_types=1);

if (defined('SL_CLANS_INIT')) return;
define('SL_CLANS_INIT', true);

$__sl_clans_root = dirname(__DIR__);
$lib = $__sl_clans_root . '/api/clans_lib.php';
$badge = $__sl_clans_root . '/includes/clans_badge.php';
if (is_file($lib)) require_once $lib;
if (is_file($badge)) require_once $badge;

if (function_exists('clans_boot')) {
  try { clans_boot(); } catch (Throwable $e) {}
}

function sl_clans_should_buffer(): bool {
  if (PHP_SAPI === 'cli') return false;
  $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
  if (preg_match('#(/api/|clans_api|clans_install|\.json|ajax)#i', $uri)) return false;
  $ct = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
  if ($ct !== '' && str_contains($ct, 'application/json') && !str_contains($ct, 'text/html')) return false;
  return true;
}

function sl_clans_load_badge_map(): array {
  static $map = null;
  if ($map !== null) return $map;
  $map = [];
  if (!function_exists('clans_has_db') || !clans_has_db()) return $map;
  try {
    $st = db()->query('SELECT user_id, clan_id, tag, icon_key, level, name FROM sl_clan_user_cache WHERE clan_id IS NOT NULL');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      $map[(int)$r['user_id']] = $r;
    }
  } catch (Throwable $e) {
    try {
      $st = db()->query('SELECT user_id, clan_id, tag, icon_key FROM sl_clan_user_cache WHERE clan_id IS NOT NULL');
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $map[(int)$r['user_id']] = $r;
      }
    } catch (Throwable $e2) {}
  }
  // if cache empty, build from members
  if (!$map) {
    try {
      $st = db()->query('SELECT m.user_id, c.id AS clan_id, c.tag, c.icon_key, c.level, c.name
        FROM sl_clan_members m INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND c.is_blocked=0');
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $map[(int)$r['user_id']] = $r;
        if (function_exists('clans_refresh_user_cache')) {
          try { clans_refresh_user_cache((int)$r['user_id']); } catch (Throwable $e) {}
        }
      }
    } catch (Throwable $e) {}
  }
  return $map;
}

function sl_clans_badge_chip(array $b): string {
  $tag = htmlspecialchars((string)($b['tag'] ?? ''), ENT_QUOTES, 'UTF-8');
  if ($tag === '') return '';
  $cid = (int)($b['clan_id'] ?? 0);
  $icon = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($b['icon_key'] ?? 'shield'))) ?: 'shield';
  $lvl = (int)($b['level'] ?? 1);
  $name = htmlspecialchars((string)($b['name'] ?? ''), ENT_QUOTES, 'UTF-8');
  $title = trim(($name !== '' ? $name . ' · ' : '') . '[' . $tag . '] Lv.' . $lvl);
  return '<a class="sl-clan-badge" href="/clans/?clan_id=' . $cid . '" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
    . ' style="display:inline-flex;align-items:center;gap:4px;margin-left:6px;text-decoration:none;vertical-align:middle;'
    . 'padding:1px 7px;border-radius:999px;border:1px solid rgba(125,211,252,.4);background:rgba(125,211,252,.12)">'
    . '<img src="/assets/icons/' . $icon . '.svg" width="14" height="14" alt="" style="width:14px;height:14px"/>'
    . '<span style="font-size:11px;font-weight:700;color:#7dd3fc">[' . $tag . ']</span>'
    . '</a>';
}

function sl_clans_ob_filter(string $html): string {
  if ($html === '') return $html;
  $trim = ltrim($html);
  if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) return $html;
  if (stripos($html, '<html') === false && stripos($html, '<body') === false && stripos($html, '<div') === false) {
    return $html;
  }

  $map = sl_clans_load_badge_map();
  if ($map) {
    // Inject after anchors that point to user profiles by id
    $html = preg_replace_callback(
      '/(<a\b[^>]*href=["\'][^"\']*(?:user|profile|member)[\\/=](\d+)[^"\']*["\'][^>]*>)(.*?)(<\/a>)/is',
      function ($m) use ($map) {
        $uid = (int)$m[2];
        if (empty($map[$uid])) return $m[0];
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        return $m[1] . $m[3] . $m[4] . sl_clans_badge_chip($map[$uid]);
      },
      $html
    ) ?? $html;

    $html = preg_replace_callback(
      '/(<a\b[^>]*href=["\'][^"\']*[?&](?:id|user_id|uid)=(\d+)[^"\']*["\'][^>]*>)(.*?)(<\/a>)/is',
      function ($m) use ($map) {
        $uid = (int)$m[2];
        if (empty($map[$uid])) return $m[0];
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        return $m[1] . $m[3] . $m[4] . sl_clans_badge_chip($map[$uid]);
      },
      $html
    ) ?? $html;

    // data-user-id containers
    $html = preg_replace_callback(
      '/(<([a-z0-9]+)\b[^>]*data-(?:user-id|uid|author-id|userid|member-id)=["\'](\d+)["\'][^>]*>)(.*?)(<\/\2>)/is',
      function ($m) use ($map) {
        $uid = (int)$m[3];
        if (empty($map[$uid])) return $m[0];
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        // only short text nodes (usernames), avoid huge blocks
        if (strlen(strip_tags($m[4])) > 64) return $m[0];
        return $m[1] . $m[4] . sl_clans_badge_chip($map[$uid]) . $m[5];
      },
      $html
    ) ?? $html;
  }

  // Always inject JS fallback before </body>
  if (stripos($html, 'clans-inject.js') === false && stripos($html, 'sl-clans-auto-inject') === false) {
    $snip = "\n<script src=\"/assets/clans-inject.js\" defer></script>\n";
    if (stripos($html, '</body>') !== false) {
      $html = preg_replace('/<\/body>/i', $snip . '</body>', $html, 1) ?? ($html . $snip);
    } else {
      $html .= $snip;
    }
  }

  // Profile card for profile pages
  if ($map && preg_match('#(?:user|profile|member)[/=](\d+)#i', (string)($_SERVER['REQUEST_URI'] ?? ''), $pm)) {
    $uid = (int)$pm[1];
    if (!empty($map[$uid]) && stripos($html, 'sl-clan-profile-card') === false) {
      $b = $map[$uid];
      $card = '<div class="sl-clan-profile-card" style="margin:12px 0;padding:12px 14px;border-radius:14px;'
        .'border:1px solid rgba(125,211,252,.25);background:rgba(20,28,48,.65)">'
        .'<div style="display:flex;gap:10px;align-items:center">'
        .'<img src="/assets/icons/' . htmlspecialchars(preg_replace('/[^a-z0-9_]/','', strtolower((string)($b['icon_key']??'shield'))) ?: 'shield', ENT_QUOTES, 'UTF-8') . '.svg" width="36" height="36" alt=""/>'
        .'<div><div style="font-weight:700;color:#7dd3fc">[' . htmlspecialchars((string)$b['tag'], ENT_QUOTES, 'UTF-8') . '] '
        . htmlspecialchars((string)($b['name']??''), ENT_QUOTES, 'UTF-8') . '</div>'
        .'<div style="font-size:12px;opacity:.85">Уровень клана ' . (int)($b['level']??1)
        .' · <a href="/clans/?clan_id=' . (int)$b['clan_id'] . '" style="color:#7dd3fc">Открыть клан</a></div></div></div></div>';
      // insert after first <main or profile header-ish
      if (preg_match('/<(main|article|div)[^>]*(profile|member|user|content)[^>]*>/i', $html, $mm, PREG_OFFSET_CAPTURE)) {
        $pos = $mm[0][1] + strlen($mm[0][0]);
        $html = substr($html, 0, $pos) . $card . substr($html, $pos);
      } elseif (stripos($html, '<body') !== false) {
        $html = preg_replace('/(<body[^>]*>)/i', '$1' . $card, $html, 1) ?? $html;
      }
    }
  }

  return $html;
}

if (sl_clans_should_buffer() && !defined('SL_CLANS_BUFFER')) {
  define('SL_CLANS_BUFFER', true);
  ob_start('sl_clans_ob_filter');
}
