<?php
/**
 * StreamLive Clans display — self-contained.
 * Copy to: DOCUMENT_ROOT/includes/clans_init.php
 * Enable via EITHER:
 *   require_once __DIR__.'/clans_init.php';  at end of functions.php
 * OR .htaccess auto_prepend_file to this file
 */
declare(strict_types=1);
if (defined('SL_CLANS_DISPLAY')) return;
define('SL_CLANS_DISPLAY', true);

if (!function_exists('db')) {
  $doc = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
  foreach ([$doc, dirname(__DIR__), dirname(__DIR__, 2)] as $root) {
    if (!$root) continue;
    foreach (['/includes/functions.php', '/includes/db.php', '/config.php'] as $rel) {
      $f = rtrim($root, '/') . $rel;
      if (is_file($f) && realpath($f) !== realpath(__FILE__)) {
        try { require_once $f; } catch (Throwable $e) {}
      }
      if (function_exists('db')) break 2;
    }
  }
}

function _slc_map(): array {
  static $m = null;
  if ($m !== null) return $m;
  $m = [];
  if (!function_exists('db')) return $m;
  try {
    $q = db()->query('SELECT m.user_id, c.id clan_id, c.tag, c.icon_key, c.level, c.name
      FROM sl_clan_members m INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND IFNULL(c.is_blocked,0)=0');
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
      $m[(string)(int)$r['user_id']] = [
        'clan_id' => (int)$r['clan_id'],
        'tag' => (string)$r['tag'],
        'icon_key' => (string)($r['icon_key'] ?: 'shield'),
        'level' => (int)($r['level'] ?: 1),
        'name' => (string)($r['name'] ?? ''),
      ];
    }
  } catch (Throwable $e) {}
  return $m;
}

function _slc_filter(string $html): string {
  if ($html === '' || $html[0] === '{' || $html[0] === '[') return $html;
  if (strpos($html, '<') === false) return $html;
  if (stripos($html, 'SL_CLANS_INLINE') !== false) return $html;

  $map = _slc_map();
  $json = json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($json === false) $json = '{}';

  // PHP-side rewrite for common profile links
  if ($map) {
    $html = preg_replace_callback(
      '/(<a\b[^>]+href=["\'][^"\']*["\'][^>]*>)([^<]{1,64})(<\/a>)/i',
      static function ($m) use ($map) {
        if (str_contains($m[0], 'sl-clan-badge')) return $m[0];
        if (!preg_match('/(?:user|profile|member|author|uid|user_id|id)[=\/](\d+)/i', $m[1], $idm)
            && !preg_match('/[?&](?:id|uid|user_id)=(\d+)/i', $m[1], $idm)) {
          return $m[0];
        }
        $id = $idm[1];
        if (empty($map[$id])) return $m[0];
        $b = $map[$id];
        $tag = htmlspecialchars($b['tag'], ENT_QUOTES, 'UTF-8');
        $chip = ' <a class="sl-clan-badge" href="/clans/?clan_id='.(int)$b['clan_id'].'" '
          .'style="display:inline-flex;align-items:center;margin-left:6px;padding:1px 7px;border-radius:999px;'
          .'border:1px solid rgba(125,211,252,.5);background:rgba(125,211,252,.12);color:#7dd3fc;'
          .'text-decoration:none;font-size:11px;font-weight:700">['.$tag.']</a>';
        return $m[1].$m[2].$m[3].$chip;
      },
      $html
    ) ?? $html;
  }

  $js = <<<JS
<script id="SL_CLANS_INLINE">
(function(){
  var MAP = {$json};
  function chip(b){
    if(!b||!b.tag) return null;
    var a=document.createElement('a');
    a.className='sl-clan-badge';
    a.href='/clans/?clan_id='+(b.clan_id||'');
    a.textContent='['+b.tag+']';
    a.style.cssText='display:inline-flex!important;margin-left:6px;padding:1px 7px;border-radius:999px;border:1px solid rgba(125,211,252,.5);background:rgba(125,211,252,.12);color:#7dd3fc;text-decoration:none;font-size:11px;font-weight:700;vertical-align:middle';
    return a;
  }
  function put(el,b){
    if(!el||!b) return;
    if(el.parentNode && el.parentNode.querySelector && el.parentNode.querySelector('.sl-clan-badge[data-for="'+b.clan_id+'"]')) return;
    if(el.querySelector && el.querySelector('.sl-clan-badge')) return;
    var c=chip(b); if(!c) return; c.setAttribute('data-for', b.clan_id);
    if(el.tagName==='A') el.insertAdjacentElement('afterend', c);
    else el.appendChild(c);
  }
  function run(){
    var keys=Object.keys(MAP);
    if(!keys.length) return;
    document.querySelectorAll('a[href]').forEach(function(a){
      var h=a.getAttribute('href')||'';
      var m=h.match(/(?:user|profile|member|author)\\/?=?([0-9]+)/i)||h.match(/[?&](?:id|uid|user_id)=([0-9]+)/i);
      if(m && MAP[m[1]]) put(a, MAP[m[1]]);
    });
    document.querySelectorAll('[data-user-id],[data-uid],[data-author-id]').forEach(function(n){
      var id=n.getAttribute('data-user-id')||n.getAttribute('data-uid')||n.getAttribute('data-author-id');
      if(id && MAP[id]) put(n, MAP[id]);
    });
    // profile page card
    var pm=(location.pathname+location.search).match(/(?:user|profile|member)\\/?=?([0-9]+)/i)||location.search.match(/[?&](?:id|uid|user_id)=([0-9]+)/i);
    if(pm && MAP[pm[1]] && !document.querySelector('.sl-clan-profile-card')){
      var b=MAP[pm[1]], d=document.createElement('div');
      d.className='sl-clan-profile-card';
      d.style.cssText='margin:12px 0;padding:12px;border-radius:12px;border:1px solid rgba(125,211,252,.3);background:rgba(20,28,48,.75);color:#e8eefc';
      d.innerHTML='<b style="color:#7dd3fc">['+b.tag+'] '+(b.name||'')+'</b><div style="font-size:12px">Уровень '+(b.level||1)+' · <a style="color:#7dd3fc" href="/clans/?clan_id='+b.clan_id+'">Клан</a></div>';
      (document.querySelector('main,.content,.profile,article,body')||document.body).insertBefore(d, (document.querySelector('main,.content,.profile,article')||document.body).firstChild);
    }
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded', run); else run();
  setTimeout(run, 800); setTimeout(run, 2000); setTimeout(run, 5000);
})();
</script>
JS;

  if (stripos($html, '</body>') !== false) {
    return preg_replace('/<\/body>/i', $js.'</body>', $html, 1) ?? ($html.$js);
  }
  return $html.$js;
}

if (PHP_SAPI !== 'cli' && !defined('SL_CLANS_OB')) {
  $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
  if (!preg_match('#(/api/|clans_api|clans_install|\.json)#i', $uri)) {
    define('SL_CLANS_OB', true);
    ob_start('_slc_filter');
  }
}
