<?php
/**
 * StreamLive Clans — ПОКАЗ БЕЙДЖЕЙ НА ВСЁМ САЙТЕ
 * =================================================
 * 1) Скопируй ЭТОТ файл в:  /includes/clans_init.php  (папка includes твоего StreamLive)
 * 2) В самый конец /includes/functions.php добавь РОВНО:
 *
 *    if (is_file(__DIR__.'/clans_init.php')) require_once __DIR__.'/clans_init.php';
 *
 * 3) Обнови страницу форума/профиля (Ctrl+F5)
 *
 * Всё остальное (JS + CSS) встроено сюда — отдельный clans-inject.js не обязателен.
 */
declare(strict_types=1);

if (defined('SL_CLANS_DISPLAY')) return;
define('SL_CLANS_DISPLAY', true);

/* ---- soft boot db() without killing page if missing ---- */
(function () {
  if (function_exists('db')) return;
  $roots = [dirname(__DIR__), (string)($_SERVER['DOCUMENT_ROOT'] ?? '')];
  foreach ($roots as $root) {
    $root = rtrim($root, '/');
    if ($root === '') continue;
    foreach (['/includes/functions.php', '/includes/db.php'] as $rel) {
      $f = $root . $rel;
      if (is_file($f) && realpath($f) !== realpath(__FILE__)) {
        try { require_once $f; } catch (Throwable $e) {}
      }
    }
    if (function_exists('db')) return;
  }
})();

function _slc_map(): array {
  static $map = null;
  if ($map !== null) return $map;
  $map = [];
  if (!function_exists('db')) return $map;
  try {
    // prefer cache
    $st = db()->query('SELECT user_id, clan_id, tag, icon_key, level, name FROM sl_clan_user_cache WHERE clan_id IS NOT NULL AND clan_id > 0');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      $map[(int)$r['user_id']] = $r;
    }
  } catch (Throwable $e) {
    try {
      $st = db()->query('SELECT user_id, clan_id, tag, icon_key FROM sl_clan_user_cache WHERE clan_id IS NOT NULL AND clan_id > 0');
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $map[(int)$r['user_id']] = $r;
      }
    } catch (Throwable $e2) {}
  }
  if ($map) return $map;
  // live from members
  try {
    $st = db()->query('SELECT m.user_id, c.id AS clan_id, c.tag, c.icon_key, c.level, c.name
      FROM sl_clan_members m
      INNER JOIN sl_clans c ON c.id = m.clan_id AND c.is_active = 1 AND c.is_blocked = 0');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      $map[(int)$r['user_id']] = $r;
      // best-effort fill cache
      try {
        db()->prepare('INSERT INTO sl_clan_user_cache (user_id, clan_id, tag, icon_key, level, name) VALUES (?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id), tag=VALUES(tag), icon_key=VALUES(icon_key), level=VALUES(level), name=VALUES(name)')
          ->execute([(int)$r['user_id'], (int)$r['clan_id'], $r['tag'], $r['icon_key'], (int)$r['level'], $r['name']]);
      } catch (Throwable $e) {
        try {
          db()->prepare('INSERT INTO sl_clan_user_cache (user_id, clan_id, tag, icon_key) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE clan_id=VALUES(clan_id), tag=VALUES(tag), icon_key=VALUES(icon_key)')
            ->execute([(int)$r['user_id'], (int)$r['clan_id'], $r['tag'], $r['icon_key']]);
        } catch (Throwable $e3) {}
      }
    }
  } catch (Throwable $e) {}
  return $map;
}

function _slc_chip(array $b): string {
  $tag = htmlspecialchars((string)($b['tag'] ?? ''), ENT_QUOTES, 'UTF-8');
  if ($tag === '') return '';
  $cid = (int)($b['clan_id'] ?? 0);
  $icon = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($b['icon_key'] ?? 'shield'))) ?: 'shield';
  $lvl = (int)($b['level'] ?? 1);
  $name = htmlspecialchars((string)($b['name'] ?? ''), ENT_QUOTES, 'UTF-8');
  $title = htmlspecialchars(trim(($name ? $name . ' · ' : '') . '[' . $tag . '] Lv.' . $lvl), ENT_QUOTES, 'UTF-8');
  // SVG inline fallback if /assets/icons missing
  $img = '<img src="/assets/icons/' . $icon . '.svg" width="14" height="14" alt="" style="width:14px;height:14px;flex:0 0 auto" onerror="this.style.display=\'none\'"/>';
  return '<a class="sl-clan-badge" href="/clans/?clan_id=' . $cid . '" title="' . $title . '" '
    . 'style="display:inline-flex!important;align-items:center;gap:4px;margin-left:6px;text-decoration:none;'
    . 'vertical-align:middle;padding:1px 7px;border-radius:999px;border:1px solid rgba(125,211,252,.45);'
    . 'background:rgba(125,211,252,.12);white-space:nowrap">'
    . $img
    . '<span style="font-size:11px;font-weight:700;color:#7dd3fc">[' . $tag . ']</span></a>';
}

function _slc_filter(string $html): string {
  if ($html === '') return $html;
  $t = ltrim($html);
  if ($t !== '' && ($t[0] === '{' || $t[0] === '[')) return $html; // JSON API
  if (stripos($html, '<') === false) return $html;

  $map = _slc_map();

  if ($map) {
    // profile/user/member/ID links
    $html = preg_replace_callback(
      '/(<a\b[^>]*href\s*=\s*["\'][^"\']*(?:[?&\/]|user|profile|member|author)[^"\']*?\b(?:user|profile|member|id|uid|user_id)\b[^"\']*["\'][^>]*>)(.*?)(<\/a>)/is',
      function ($m) use ($map) {
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        if (!preg_match('/(?:user|profile|member|id|uid|user_id)[=\/](\d+)/i', $m[1], $mm)
          && !preg_match('/(?:user|profile|member)[\/](\d+)/i', $m[1], $mm)
          && !preg_match('/[?&](?:id|user_id|uid)=(\d+)/i', $m[1], $mm)) {
          return $m[0];
        }
        $uid = (int)$mm[1];
        if (empty($map[$uid])) return $m[0];
        return $m[1] . $m[2] . $m[3] . _slc_chip($map[$uid]);
      },
      $html
    ) ?? $html;

    // simpler: href contains /user/123 or profile.php?id=123
    $html = preg_replace_callback(
      '/(<a\b[^>]*href\s*=\s*["\'][^"\']*(?:\/user\/|\/profile\/|\/member\/|profile\.php\?[^"\']*|user\.php\?[^"\']*)["\'][^>]*>)(.*?)(<\/a>)/is',
      function ($m) use ($map) {
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        if (!preg_match('/(\d{1,10})/', $m[1], $mm)) return $m[0];
        // take last number in href-ish
        preg_match_all('/(\d{1,10})/', $m[1], $all);
        $uid = (int)end($all[1]);
        if ($uid <= 0 || empty($map[$uid])) return $m[0];
        return $m[1] . $m[2] . $m[3] . _slc_chip($map[$uid]);
      },
      $html
    ) ?? $html;

    // data-user-id="N"
    $html = preg_replace_callback(
      '/(data-(?:user-id|uid|author-id|userid|member-id)\s*=\s*["\'](\d+)["\'])([^>]*>)([^<]{1,80})/i',
      function ($m) use ($map) {
        $uid = (int)$m[2];
        if (empty($map[$uid])) return $m[0];
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        return $m[1] . $m[3] . $m[4] . _slc_chip($map[$uid]);
      },
      $html
    ) ?? $html;
  }

  // Always inject inline JS (works even if PHP rewrite missed)
  if (stripos($html, 'SL_CLANS_INLINE') === false) {
    $payload = json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload === false) $payload = '{}';
    $js = '<script id="SL_CLANS_INLINE">(function(){try{'
      . 'var MAP=' . $payload . ';'
      . 'function chip(b){if(!b||!b.tag)return null;var a=document.createElement("a");a.className="sl-clan-badge";a.href="/clans/?clan_id="+(b.clan_id||"");'
      . 'a.title=(b.name?b.name+" · ":"")+"["+b.tag+"] Lv."+(b.level||1);'
      . 'a.style.cssText="display:inline-flex!important;align-items:center;gap:4px;margin-left:6px;text-decoration:none;vertical-align:middle;padding:1px 7px;border-radius:999px;border:1px solid rgba(125,211,252,.45);background:rgba(125,211,252,.12);white-space:nowrap";'
      . 'a.innerHTML="<span style=\\"font-size:11px;font-weight:700;color:#7dd3fc\\">["+b.tag+"]</span>";return a;}'
      . 'function put(node,b){if(!node||!b)return;if(node.querySelector&&node.querySelector(".sl-clan-badge"))return;var c=chip(b);if(c)node.appendChild(c);}'
      . 'function run(){'
      . 'document.querySelectorAll("[data-user-id],[data-uid],[data-author-id],[data-userid],[data-member-id]").forEach(function(n){'
      . 'var id=n.getAttribute("data-user-id")||n.getAttribute("data-uid")||n.getAttribute("data-author-id")||n.getAttribute("data-userid")||n.getAttribute("data-member-id");'
      . 'if(MAP[id])put(n,MAP[id]);});'
      . 'document.querySelectorAll("a[href*=profile],a[href*=user],a[href*=member]").forEach(function(a){'
      . 'var h=a.getAttribute("href")||"";var m=h.match(/(?:user|profile|member)[\\/=](\\d+)/i)||h.match(/[?&](?:id|user_id|uid)=(\\d+)/i);'
      . 'if(m&&MAP[m[1]])put(a,MAP[m[1]]);});'
      . 'var path=location.pathname+location.search;var pm=path.match(/(?:user|profile|member)[\\/=](\\d+)/i)||location.search.match(/[?&](?:id|user_id|uid)=(\\d+)/i);'
      . 'if(pm&&MAP[pm[1]]&&!document.querySelector(".sl-clan-profile-card")){var b=MAP[pm[1]];var d=document.createElement("div");d.className="sl-clan-profile-card";'
      . 'd.style.cssText="margin:12px 0;padding:12px 14px;border-radius:14px;border:1px solid rgba(125,211,252,.25);background:rgba(20,28,48,.7);color:#e8eefc";'
      . 'd.innerHTML="<b style=\\"color:#7dd3fc\\">["+b.tag+"] "+(b.name||"")+"</b><div style=\\"font-size:12px;opacity:.85\\">Уровень клана "+(b.level||1)+" · <a href=\\"/clans/?clan_id="+b.clan_id+"\\" style=\\"color:#7dd3fc\\">Открыть клан</a></div>";'
      . 'var host=document.querySelector("main,.profile,.user-profile,.content,.p-body-pageContent")||document.body;host.insertBefore(d,host.firstChild);}'
      . '}'
      . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",run);else run();'
      . 'setTimeout(run,1200);setTimeout(run,3000);'
      . '}catch(e){}})();</script>';

    if (stripos($html, '</body>') !== false) {
      $html = preg_replace('/<\/body>/i', $js . '</body>', $html, 1) ?? ($html . $js);
    } else {
      $html .= $js;
    }
  }

  return $html;
}

/* start buffer only for normal pages */
if (PHP_SAPI !== 'cli') {
  $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
  $skip = preg_match('#(/api/|clans_api|clans_install|\.json$|ajax)#i', $uri);
  $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
  $jsonOnly = $accept !== '' && str_contains($accept, 'application/json') && !str_contains($accept, 'text/html');
  if (!$skip && !$jsonOnly && !defined('SL_CLANS_OB')) {
    define('SL_CLANS_OB', true);
    ob_start('_slc_filter');
  }
}
