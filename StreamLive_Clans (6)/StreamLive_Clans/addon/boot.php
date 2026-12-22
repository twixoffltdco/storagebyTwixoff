<?php
/**
 * StreamLive Clans — addon bootstrap (auto badge injection, no template edits).
 * Include once from site root bootstrap OR place as:
 *   require_once __DIR__.'/clans_addon/boot.php';
 * at the end of includes/functions.php / index footer bootstrap if you allow one line.
 *
 * Preferred zero-core mode: upload this folder and open /addon/inject.js via
 * the auto-snippet printed into every clans page + optional .htaccess rewrite.
 */
declare(strict_types=1);

if (defined('SL_CLANS_ADDON_BOOTED')) return;
define('SL_CLANS_ADDON_BOOTED', true);

$GLOBALS['__sl_clans_addon_root'] = dirname(__DIR__);

require_once dirname(__DIR__) . '/api/clans_lib.php';
require_once dirname(__DIR__) . '/includes/clans_badge.php';

/**
 * Start output buffer that injects badge assets before </body>
 * and rewrites simple profile links to include badges where possible.
 */
function sl_clans_addon_start(): void {
  static $started = false;
  if ($started) return;
  $started = true;
  if (PHP_SAPI === 'cli') return;
  // Don't break JSON/API responses
  $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
  if (preg_match('#/api/|/clans_api|/clans_install#i', $uri)) return;
  $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
  if (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html')) return;

  ob_start('sl_clans_addon_ob');
}

function sl_clans_addon_ob(string $html): string {
  if ($html === '' || !str_contains($html, '</body>') && !str_contains($html, '</BODY>')) {
    // still try inject at end
  }
  // Skip non-HTML
  $trim = ltrim($html);
  if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) return $html;

  $snippet = sl_clans_addon_snippet();
  if (stripos($html, 'sl-clans-auto-inject') !== false) return $html;

  if (stripos($html, '</body>') !== false) {
    return preg_replace('/<\/body>/i', $snippet . '</body>', $html, 1) ?? ($html . $snippet);
  }
  return $html . $snippet;
}

function sl_clans_addon_snippet(): string {
  $api = json_encode('/api/clans_api.php', JSON_UNESCAPED_SLASHES);
  return <<<HTML
<!-- sl-clans-auto-inject -->
<style id="sl-clans-badge-css">
.sl-clan-badge{display:inline-flex!important;align-items:center;gap:4px;margin-left:6px;text-decoration:none;vertical-align:middle;
padding:1px 7px;border-radius:999px;border:1px solid rgba(125,211,252,.4);background:rgba(125,211,252,.1);white-space:nowrap}
.sl-clan-badge img{width:14px;height:14px;display:inline-block}
.sl-clan-badge span{font-size:11px;font-weight:700;color:#7dd3fc}
.sl-clan-profile-card{margin:12px 0;padding:12px 14px;border-radius:14px;border:1px solid rgba(125,211,252,.25);background:rgba(20,28,48,.65)}
</style>
<script id="sl-clans-auto-inject">
(function(){
  if (window.__SL_CLANS_BADGE__) return; window.__SL_CLANS_BADGE__ = 1;
  var API = {$api};
  function uniq(a){ var o={},r=[]; for(var i=0;i<a.length;i++){ if(a[i] && !o[a[i]]){ o[a[i]]=1; r.push(a[i]); } } return r; }
  function collectUserIds(){
    var ids=[];
    document.querySelectorAll('[data-user-id],[data-uid],[data-author-id],[data-userid],[data-member-id]').forEach(function(n){
      var id = n.getAttribute('data-user-id')||n.getAttribute('data-uid')||n.getAttribute('data-author-id')||n.getAttribute('data-userid')||n.getAttribute('data-member-id');
      if (id) ids.push(parseInt(id,10));
    });
    // profile URLs /user/123 /profile.php?id=123
    document.querySelectorAll('a[href*="profile"],a[href*="user"],a[href*="member"]').forEach(function(a){
      var m = (a.getAttribute('href')||'').match(/(?:user|profile|member)[\\/=](\\d+)/i) || (a.getAttribute('href')||'').match(/[?&](?:id|user_id|uid)=(\\d+)/i);
      if (m) {
        ids.push(parseInt(m[1],10));
        a.setAttribute('data-user-id', m[1]);
      }
    });
    return uniq(ids).slice(0, 250);
  }
  function collectUsernames(){
    var names=[], o={};
    document.querySelectorAll('a[href*="profile"],a[href*="user"],.username,.user-name,.author,.member-name,[itemprop="name"]').forEach(function(n){
      var t = (n.textContent||'').trim().replace(/^@/,'').split(/\\s+/)[0];
      if (t && t.length>=2 && t.length<=32 && !o[t.toLowerCase()]) { o[t.toLowerCase()]=1; names.push(t); }
    });
    return names.slice(0, 100);
  }
  function makeBadge(b){
    var a=document.createElement('a');
    a.className='sl-clan-badge';
    a.href='/clans/?clan_id='+(b.clan_id||'');
    a.title=(b.name?b.name+' · ':'')+'['+b.tag+'] Lv.'+(b.level||1);
    a.innerHTML='<img src="/assets/icons/'+(b.icon_key||'shield')+'.svg" width="14" height="14" alt=""/>'
      +'<span>['+b.tag+']</span>'
      +(b.level>1?'<span style="font-size:10px;opacity:.75;color:#9aa8c7">L'+b.level+'</span>':'');
    return a;
  }
  function attach(node, b){
    if (!node || !b || !b.tag) return;
    if (node.querySelector && node.querySelector('.sl-clan-badge')) return;
    // prefer attaching to the link/span itself
    var target = node;
    if (node.tagName === 'A' || node.classList.contains('username') || node.classList.contains('user-name')) {
      target = node;
    }
    target.appendChild(makeBadge(b));
  }
  function applyById(badges){
    document.querySelectorAll('[data-user-id],[data-uid],[data-author-id],[data-userid],[data-member-id]').forEach(function(n){
      var id = n.getAttribute('data-user-id')||n.getAttribute('data-uid')||n.getAttribute('data-author-id')||n.getAttribute('data-userid')||n.getAttribute('data-member-id');
      var b = badges[String(id)];
      if (b) attach(n, b);
    });
    document.querySelectorAll('a[href*="profile"],a[href*="user"],a[href*="member"]').forEach(function(a){
      var m = (a.getAttribute('href')||'').match(/(?:user|profile|member)[\\/=](\\d+)/i) || (a.getAttribute('href')||'').match(/[?&](?:id|user_id|uid)=(\\d+)/i);
      if (!m) return;
      var b = badges[String(m[1])];
      if (b) attach(a, b);
    });
  }
  function applyByName(byName){
    document.querySelectorAll('a[href*="profile"],a[href*="user"],.username,.user-name,.author,.member-name').forEach(function(n){
      var t = (n.textContent||'').trim().replace(/^@/,'').split(/\\s+/)[0];
      if (!t) return;
      var b = byName[t.toLowerCase()];
      if (b) attach(n, b);
    });
  }
  function injectProfileCard(badges){
    // On profile pages try insert card near header
    var path = location.pathname + location.search;
    if (!/profile|user|member/i.test(path)) return;
    var idMatch = path.match(/(?:user|profile|member)[\\/=](\\d+)/i) || location.search.match(/[?&](?:id|user_id|uid)=(\\d+)/i);
    var uid = idMatch ? idMatch[1] : null;
    var b = uid ? badges[String(uid)] : null;
    if (!b) return;
    if (document.querySelector('.sl-clan-profile-card')) return;
    var box = document.createElement('div');
    box.className = 'sl-clan-profile-card';
    box.innerHTML = '<div style="display:flex;gap:10px;align-items:center">'
      +'<img src="/assets/icons/'+(b.icon_key||'shield')+'.svg" width="36" height="36" alt=""/>'
      +'<div><div style="font-weight:700;color:#7dd3fc">['+b.tag+'] '+(b.name||'')+'</div>'
      +'<div style="font-size:12px;opacity:.85">Уровень клана '+(b.level||1)+' · <a href="/clans/?clan_id='+b.clan_id+'" style="color:#7dd3fc">Открыть клан</a></div></div></div>';
    var host = document.querySelector('.profile,.user-profile,.profile-header,.memberHeader,.p-body-pageContent,main,.content') || document.body;
    host.insertBefore(box, host.firstChild);
  }
  function run(){
    var ids = collectUserIds();
    var names = collectUsernames();
    if (!ids.length && !names.length) return;
    fetch(API, {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json','Accept':'application/json'},
      body: JSON.stringify({action:'badge', user_ids: ids, usernames: names})
    }).then(function(r){ return r.text(); }).then(function(t){
      var j=null; try{ j=JSON.parse(t); }catch(e){ var i=t.indexOf('{'); if(i>=0) j=JSON.parse(t.slice(i)); }
      if (!j || !j.ok) return;
      if (j.badges) { applyById(j.badges); injectProfileCard(j.badges); }
      if (j.by_username) applyByName(j.by_username);
    }).catch(function(){});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
  // SPA / late content
  setTimeout(run, 1500);
  setTimeout(run, 4000);
})();
</script>
HTML;
}

// Build JS string for API path
// (placeholder replaced below in file write carefully)


// Auto-start when this file is included
sl_clans_addon_start();
