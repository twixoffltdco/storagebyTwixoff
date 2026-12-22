<?php
/**
 * StreamLive Clans — badge next to username (forum / profile / posts).
 *
 * PHP:
 *   require_once $_SERVER['DOCUMENT_ROOT'].'/includes/clans_badge.php';
 *   echo clans_format_username((int)$uid, $username);
 *
 * Or auto JS (once in layout footer):
 *   <?php clans_badge_assets(); ?>
 */
declare(strict_types=1);

function clans_badge_boot(): void {
  static $done = false;
  if ($done) return;
  $done = true;
  $lib = dirname(__DIR__) . '/api/clans_lib.php';
  if (is_file($lib)) require_once $lib;
  if (function_exists('clans_boot')) {
    try { clans_boot(); } catch (Throwable $e) {}
  }
}

function clans_badges_map(array $userIds): array {
  clans_badge_boot();
  if (!function_exists('clans_has_db') || !clans_has_db()) return [];
  $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
  if (!$userIds) return [];
  $in = implode(',', array_fill(0, count($userIds), '?'));
  $map = [];
  try {
    $st = db()->prepare("SELECT user_id, clan_id, tag, icon_key, level, name FROM sl_clan_user_cache WHERE user_id IN ($in) AND clan_id IS NOT NULL");
    $st->execute($userIds);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      $map[(int)$r['user_id']] = $r;
    }
  } catch (Throwable $e) {
    try {
      $st = db()->prepare("SELECT user_id, clan_id, tag, icon_key FROM sl_clan_user_cache WHERE user_id IN ($in) AND clan_id IS NOT NULL");
      $st->execute($userIds);
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $map[(int)$r['user_id']] = $r;
      }
    } catch (Throwable $e2) {}
  }
  return $map;
}

function clans_icon_public_url(string $iconKey): string {
  $icon = preg_replace('/[^a-z0-9_]/', '', strtolower($iconKey)) ?: 'shield';
  $candidates = [
    '/assets/icons/' . $icon . '.svg',
    '/clans/../assets/icons/' . $icon . '.svg',
  ];
  $doc = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
  foreach ($candidates as $u) {
    $path = $doc . $u;
    if ($doc && is_file($path)) return $u;
  }
  // relative fallback from includes
  if (is_file(dirname(__DIR__) . '/assets/icons/' . $icon . '.svg')) {
    return '/assets/icons/' . $icon . '.svg';
  }
  return '/assets/icons/' . $icon . '.svg';
}

function clans_badge_html(int $userId, string $basePath = '/clans'): string {
  $map = clans_badges_map([$userId]);
  if (empty($map[$userId])) return '';
  $b = $map[$userId];
  $tag = htmlspecialchars((string)$b['tag'], ENT_QUOTES, 'UTF-8');
  $name = htmlspecialchars((string)($b['name'] ?? ''), ENT_QUOTES, 'UTF-8');
  $lvl = (int)($b['level'] ?? 1);
  $cid = (int)$b['clan_id'];
  $src = htmlspecialchars(clans_icon_public_url((string)$b['icon_key']), ENT_QUOTES, 'UTF-8');
  $href = htmlspecialchars($basePath . '/?clan_id=' . $cid, ENT_QUOTES, 'UTF-8');
  $title = $name !== '' ? ($name . ' · Lv.' . $lvl) : ('[' . $tag . '] Lv.' . $lvl);
  return '<a class="sl-clan-badge" href="' . $href . '" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"'
    . ' data-clan-id="' . $cid . '" data-tag="' . $tag . '"'
    . ' style="display:inline-flex;align-items:center;gap:4px;margin-left:6px;text-decoration:none;vertical-align:middle;'
    . 'padding:1px 6px;border-radius:999px;border:1px solid rgba(125,211,252,.35);background:rgba(125,211,252,.08)">'
    . '<img src="' . $src . '" alt="" width="14" height="14" style="width:14px;height:14px;flex:0 0 auto"/>'
    . '<span style="font-size:11px;font-weight:700;color:#7dd3fc;letter-spacing:.02em">[' . $tag . ']</span>'
    . ($lvl > 1 ? '<span style="font-size:10px;opacity:.75;color:#9aa8c7">L' . $lvl . '</span>' : '')
    . '</a>';
}

function clans_format_username(int $userId, string $username, string $basePath = '/clans'): string {
  $safe = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
  return '<span class="sl-user-with-clan" data-uid="' . $userId . '">' . $safe . clans_badge_html($userId, $basePath) . '</span>';
}

/** CSS + auto-badge script for pages that only output plain usernames with data-uid */
function clans_badge_assets(string $apiUrl = '/api/clans_api.php'): void {
  static $printed = false;
  if ($printed) return;
  $printed = true;
  $api = htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8');
  echo <<<HTML
<style>
.sl-clan-badge{display:inline-flex;align-items:center;gap:4px;margin-left:6px;text-decoration:none;vertical-align:middle;
padding:1px 6px;border-radius:999px;border:1px solid rgba(125,211,252,.35);background:rgba(125,211,252,.08)}
.sl-clan-badge img{width:14px;height:14px}
.sl-clan-badge span{font-size:11px;font-weight:700;color:#7dd3fc}
</style>
<script>
(function(){
  if (window.__slClanBadgesInit) return; window.__slClanBadgesInit = true;
  function collectIds(){
    var ids = {}, nodes = document.querySelectorAll('[data-user-id],[data-uid],[data-author-id]');
    nodes.forEach(function(n){
      var id = n.getAttribute('data-user-id') || n.getAttribute('data-uid') || n.getAttribute('data-author-id');
      if (id) ids[id] = 1;
    });
    return Object.keys(ids).map(Number).filter(Boolean).slice(0, 200);
  }
  function paint(badges){
    document.querySelectorAll('[data-user-id],[data-uid],[data-author-id]').forEach(function(n){
      if (n.querySelector && n.querySelector('.sl-clan-badge')) return;
      var id = n.getAttribute('data-user-id') || n.getAttribute('data-uid') || n.getAttribute('data-author-id');
      var b = badges[String(id)];
      if (!b || !b.tag) return;
      var a = document.createElement('a');
      a.className = 'sl-clan-badge';
      a.href = '/clans/?clan_id=' + b.clan_id;
      a.title = (b.name ? b.name + ' · ' : '') + '[' + b.tag + '] Lv.' + (b.level||1);
      a.innerHTML = '<img src="/assets/icons/' + (b.icon_key||'shield') + '.svg" width="14" height="14" alt=""/>'
        + '<span>[' + b.tag + ']</span>';
      n.appendChild(a);
    });
  }
  var ids = collectIds();
  if (!ids.length) return;
  fetch('$api', {
    method: 'POST',
    credentials: 'same-origin',
    headers: {'Content-Type':'application/json','Accept':'application/json'},
    body: JSON.stringify({action:'badge', user_ids: ids})
  }).then(function(r){ return r.json(); }).then(function(j){
    if (j && j.ok && j.badges) paint(j.badges);
  }).catch(function(){});
})();
</script>
HTML;
}
