(function(){
  if (window.__SL_CLANS_BADGE__) return; window.__SL_CLANS_BADGE__ = 1;
  var API = '/api/clans_api.php';
  function uniq(a){ var o={},r=[]; for(var i=0;i<a.length;i++){ if(a[i] && !o[a[i]]){ o[a[i]]=1; r.push(a[i]); } } return r; }
  function collectUserIds(){
    var ids=[];
    document.querySelectorAll('[data-user-id],[data-uid],[data-author-id],[data-userid],[data-member-id]').forEach(function(n){
      var id = n.getAttribute('data-user-id')||n.getAttribute('data-uid')||n.getAttribute('data-author-id')||n.getAttribute('data-userid')||n.getAttribute('data-member-id');
      if (id) ids.push(parseInt(id,10));
    });
    document.querySelectorAll('a[href*="profile"],a[href*="user"],a[href*="member"]').forEach(function(a){
      var href=a.getAttribute('href')||'';
      var m = href.match(/(?:user|profile|member)[/=](\d+)/i) || href.match(/[?&](?:id|user_id|uid)=(\d+)/i);
      if (m) { ids.push(parseInt(m[1],10)); a.setAttribute('data-user-id', m[1]); }
    });
    return uniq(ids).slice(0,250);
  }
  function collectUsernames(){
    var names=[], o={};
    document.querySelectorAll('a[href*="profile"],a[href*="user"],.username,.user-name,.author,.member-name,[itemprop="name"]').forEach(function(n){
      var t=(n.textContent||'').trim().replace(/^@/,'').split(/\s+/)[0];
      if (t && t.length>=2 && t.length<=32 && !o[t.toLowerCase()]) { o[t.toLowerCase()]=1; names.push(t); }
    });
    return names.slice(0,100);
  }
  function makeBadge(b){
    var a=document.createElement('a');
    a.className='sl-clan-badge';
    a.href='/clans/?clan_id='+(b.clan_id||'');
    a.title=(b.name?b.name+' · ':'')+'['+b.tag+'] Lv.'+(b.level||1);
    a.innerHTML='<img src="/assets/icons/'+(b.icon_key||'shield')+'.svg" width="14" height="14" alt=""/>'
      +'<span>['+b.tag+']</span>';
    return a;
  }
  function attach(node,b){
    if(!node||!b||!b.tag) return;
    if(node.querySelector && node.querySelector('.sl-clan-badge')) return;
    node.appendChild(makeBadge(b));
  }
  function css(){
    if(document.getElementById('sl-clans-badge-css')) return;
    var s=document.createElement('style'); s.id='sl-clans-badge-css';
    s.textContent='.sl-clan-badge{display:inline-flex!important;align-items:center;gap:4px;margin-left:6px;text-decoration:none;vertical-align:middle;padding:1px 7px;border-radius:999px;border:1px solid rgba(125,211,252,.4);background:rgba(125,211,252,.1);white-space:nowrap}.sl-clan-badge img{width:14px;height:14px}.sl-clan-badge span{font-size:11px;font-weight:700;color:#7dd3fc}.sl-clan-profile-card{margin:12px 0;padding:12px 14px;border-radius:14px;border:1px solid rgba(125,211,252,.25);background:rgba(20,28,48,.65)}';
    document.head.appendChild(s);
  }
  function injectProfile(badges){
    var path=location.pathname+location.search;
    if(!/profile|user|member/i.test(path)) return;
    var m=path.match(/(?:user|profile|member)[/=](\d+)/i)||location.search.match(/[?&](?:id|user_id|uid)=(\d+)/i);
    if(!m) return;
    var b=badges[String(m[1])]; if(!b||document.querySelector('.sl-clan-profile-card')) return;
    var box=document.createElement('div'); box.className='sl-clan-profile-card';
    box.innerHTML='<div style="display:flex;gap:10px;align-items:center"><img src="/assets/icons/'+(b.icon_key||'shield')+'.svg" width="36" height="36"/><div><div style="font-weight:700;color:#7dd3fc">['+b.tag+'] '+(b.name||'')+'</div><div style="font-size:12px;opacity:.85">Уровень клана '+(b.level||1)+' · <a href="/clans/?clan_id='+b.clan_id+'" style="color:#7dd3fc">Открыть клан</a></div></div></div>';
    var host=document.querySelector('.profile,.user-profile,.profile-header,.memberHeader,.p-body-pageContent,main,.content')||document.body;
    host.insertBefore(box, host.firstChild);
  }
  function run(){
    css();
    var ids=collectUserIds(), names=collectUsernames();
    if(!ids.length && !names.length) return;
    fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({action:'badge',user_ids:ids,usernames:names})})
      .then(function(r){return r.text()}).then(function(t){
        var j=null; try{j=JSON.parse(t)}catch(e){var i=t.indexOf('{'); if(i>=0) j=JSON.parse(t.slice(i))}
        if(!j||!j.ok) return;
        var badges=j.badges||{};
        document.querySelectorAll('[data-user-id],[data-uid],[data-author-id],[data-userid],[data-member-id]').forEach(function(n){
          var id=n.getAttribute('data-user-id')||n.getAttribute('data-uid')||n.getAttribute('data-author-id')||n.getAttribute('data-userid')||n.getAttribute('data-member-id');
          if(badges[String(id)]) attach(n,badges[String(id)]);
        });
        document.querySelectorAll('a[href*="profile"],a[href*="user"],a[href*="member"]').forEach(function(a){
          var href=a.getAttribute('href')||'';
          var m=href.match(/(?:user|profile|member)[/=](\d+)/i)||href.match(/[?&](?:id|user_id|uid)=(\d+)/i);
          if(m && badges[String(m[1])]) attach(a,badges[String(m[1])]);
        });
        if(j.by_username){
          document.querySelectorAll('a[href*="profile"],a[href*="user"],.username,.user-name,.author').forEach(function(n){
            var t=(n.textContent||'').trim().replace(/^@/,'').split(/\s+/)[0];
            if(t && j.by_username[t.toLowerCase()]) attach(n, j.by_username[t.toLowerCase()]);
          });
        }
        injectProfile(badges);
      }).catch(function(){});
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',run); else run();
  setTimeout(run,1500); setTimeout(run,4000);
})();
