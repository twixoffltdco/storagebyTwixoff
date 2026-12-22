<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/clans_lib.php';
clans_boot();
clans_ensure_schema();
$user = clans_user();
$logged = is_array($user) && !empty($user['id']);
if ($logged && function_exists('clans_refresh_user_cache')) {
  try { clans_refresh_user_cache((int)$user['id']); } catch (Throwable $e) {}
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>StreamLive Clans</title>
<style>
:root{--bg:#0b1020;--card:rgba(20,28,48,.72);--line:rgba(125,211,252,.22);--text:#e8eefc;--muted:#9aa8c7;--acc:#7dd3fc;--ok:#4ade80;--bad:#f87171}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:radial-gradient(1200px 600px at 10% -10%,#1a2a4a,transparent),var(--bg);color:var(--text);min-height:100vh}
header{position:sticky;top:0;z-index:5;backdrop-filter:blur(14px);background:rgba(11,16,32,.75);border-bottom:1px solid var(--line);padding:12px 16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
header h1{font-size:18px;margin:0;font-weight:700}
header .sp{flex:1}
button,.btn{background:linear-gradient(135deg,#38bdf8,#6366f1);border:0;color:#041018;font-weight:700;border-radius:12px;padding:10px 14px;cursor:pointer}
button.ghost{background:transparent;color:var(--text);border:1px solid var(--line)}
button:disabled{opacity:.45;cursor:not-allowed}
main{max-width:980px;margin:0 auto;padding:16px}
.card{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:14px;margin-bottom:12px;backdrop-filter:blur(12px)}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px}
.clan{cursor:pointer;transition:.15s transform}.clan:hover{transform:translateY(-2px)}
.tag{display:inline-flex;align-items:center;gap:6px;color:var(--acc);font-weight:700}
.muted{color:var(--muted);font-size:13px}
input,select,textarea{width:100%;background:rgba(0,0,0,.25);border:1px solid var(--line);border-radius:12px;color:var(--text);padding:10px 12px;margin:6px 0 10px}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0}
.tabs button{border-radius:999px;padding:8px 12px;font-size:13px}
.tabs button.on{outline:2px solid var(--acc)}
.row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.msg{min-height:20px;font-size:13px;color:var(--bad);margin:8px 0}
.msg.ok{color:var(--ok)}
.lvl{font-size:12px;padding:2px 8px;border-radius:999px;border:1px solid var(--line)}
.chat{max-height:320px;overflow:auto;background:rgba(0,0,0,.2);border-radius:12px;padding:10px;margin:8px 0}
.chat div{margin:6px 0;font-size:14px}
.icon-pick{display:flex;flex-wrap:wrap;gap:8px;max-height:140px;overflow:auto}
.icon-pick label{border:1px solid var(--line);border-radius:10px;padding:6px;cursor:pointer}
.icon-pick input{display:none}
.icon-pick label.on{border-color:var(--acc)}
.icon-pick img{width:32px;height:32px;display:block}
</style>
</head>
<body>
<header>
  <h1>⚔ StreamLive Clans</h1>
  <span class="muted" id="authLbl"><?php echo $logged ? 'Вы: '.htmlspecialchars((string)($user['username']??'')) : 'Гость — войдите в StreamLive'; ?></span>
  <span class="sp"></span>
  <button class="ghost" id="btnHome">Список</button>
  <button class="ghost" id="btnInv">Приглашения</button>
  <?php if ($logged): ?><button id="btnCreate">Создать клан</button><?php endif; ?>
  <?php if (!$logged): ?><a class="btn" href="/auth/login.php" style="text-decoration:none">Войти</a><?php endif; ?>
</header>
<main>
  <div class="msg" id="msg"></div>
  <div id="app"></div>
</main>
<script>
const API = '../api/clans_api.php';
const LOGGED = <?php echo $logged ? 'true' : 'false'; ?>;
const ME = <?php echo json_encode($logged ? ['id'=>(int)$user['id'],'username'=>(string)($user['username']??'')] : null, JSON_UNESCAPED_UNICODE); ?>;
const ICON_BASE = '../assets/icons/';
const $ = id => document.getElementById(id);
const esc = s => String(s??'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function msg(t, ok){ const m=$('msg'); m.textContent=t||''; m.className='msg'+(ok?' ok':''); }
async function api(action, body={}) {
  const r = await fetch(API, { method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'}, credentials:'same-origin', body: JSON.stringify({action,...body}) });
  const text = await r.text();
  let j; try { j = JSON.parse(text.trim().replace(/^[^{[]+/, m => m.includes('{')||m.includes('[')?'':m)); } catch(e) {
    const i = text.indexOf('{'); j = i>=0 ? JSON.parse(text.slice(i)) : null;
  }
  if (!j) throw new Error('Сервер вернул не JSON');
  if (!j.ok) throw new Error(j.message || j.error || 'Ошибка');
  return j;
}
let view = 'list';
let state = { clans:[], clan:null, tab:'overview', icons:[] };

function iconUrl(key){ return ICON_BASE + encodeURIComponent(key||'shield') + '.svg'; }

function renderList(){
  const a = $('app');
  a.innerHTML = `
    <div class="card">
      <div class="row">
        <input id="q" placeholder="Поиск по имени или тегу" style="flex:1;margin:0"/>
        <select id="sort"><option value="active">Активные</option><option value="new">Новые</option><option value="level">Уровень</option><option value="members">Участники</option></select>
        <select id="filter"><option value="all">Все</option><option value="open">Открытые</option><option value="apply">По заявкам</option></select>
        <button id="btnSearch">Найти</button>
      </div>
    </div>
    <div class="grid" id="grid"></div>`;
  const load = async () => {
    try {
      const j = await api('list',{q:$('q').value, sort:$('sort').value, filter:$('filter').value});
      state.clans = j.clans||[];
      $('grid').innerHTML = state.clans.map(c => `
        <div class="card clan" data-id="${c.id}">
          <div class="tag"><img src="${iconUrl(c.icon_key)}" width="22" height="22" alt=""/> [${esc(c.tag)}] ${esc(c.name)}</div>
          <div class="muted">${esc(c.description_short||'Без описания')}</div>
          <div class="row" style="margin-top:8px">
            <span class="lvl">Lvl ${c.level}</span>
            <span class="muted">${c.members_count}/${c.max_members}</span>
            <span class="muted">${c.access_type}</span>
          </div>
        </div>`).join('') || '<div class="card muted">Кланов пока нет — создайте первый.</div>';
      document.querySelectorAll('.clan').forEach(el => el.onclick = () => openClan(+el.dataset.id));
      msg('',true);
    } catch(e){ msg(e.message); }
  };
  $('btnSearch').onclick = load;
  load();
}

async function openClan(id){
  view='clan';
  try {
    const j = await api('get',{id});
    state.clan = j.clan;
    state.tab = 'overview';
    renderClan();
  } catch(e){ msg(e.message); view='list'; renderList(); }
}

function renderClan(){
  const c = state.clan; if(!c) return renderList();
  const tabs = ['overview','members','discuss','chat','history','settings'];
  const labels = {overview:'Обзор',members:'Участники',discuss:'Обсуждения',chat:'Чат',history:'История',settings:'Настройки'};
  $('app').innerHTML = `
    <div class="card">
      ${c.banner_url?`<img src="${esc(c.banner_url)}" style="width:100%;max-height:160px;object-fit:cover;border-radius:12px;margin-bottom:10px"/>`:''}
      <div class="row">
        <img src="${iconUrl(c.icon_key)}" width="40" height="40" alt=""/>
        <div>
          <div class="tag">[${esc(c.tag)}] ${esc(c.name)}</div>
          <div class="muted">Уровень ${c.level} · XP ${c.xp}/${c.xp_next} · ${c.members_count}/${c.max_members}</div>
        </div>
      </div>
      <p>${esc(c.description_short)}</p>
      <div class="row" id="actions"></div>
      <div class="tabs" id="tabs">${tabs.map(t=>`<button data-t="${t}" class="${state.tab===t?'on':''}">${labels[t]}</button>`).join('')}</div>
      <div id="panel"></div>
    </div>`;
  const act = $('actions');
  if (LOGGED && !c.is_member) {
    act.innerHTML = `<button id="btnJoin">${c.access_type==='open'?'Вступить':c.access_type==='invite'?'Только по приглашению':'Подать заявку'}</button>`;
    if (c.access_type !== 'invite') $('btnJoin').onclick = async () => {
      try { await api('join',{clan_id:c.id,message:prompt('Сообщение к заявке (необязательно)')||''}); msg('Готово',true); openClan(c.id);} catch(e){msg(e.message);}
    };
  }
  if (LOGGED && c.is_member && c.my_role!=='leader') {
    act.innerHTML += `<button class="ghost" id="btnLeave">Выйти</button>`;
    $('btnLeave').onclick = async () => { if(!confirm('Выйти?'))return; try{await api('leave',{clan_id:c.id});msg('Вы вышли',true);renderList();}catch(e){msg(e.message);} };
  }
  document.querySelectorAll('#tabs button').forEach(b => b.onclick = () => { state.tab=b.dataset.t; renderClan(); });
  const panel = $('panel');
  if (state.tab==='overview') {
    panel.innerHTML = `<div class="muted">Правила</div><pre style="white-space:pre-wrap;font:inherit">${esc(c.rules||'—')}</pre>
      <div class="muted">Описание</div><pre style="white-space:pre-wrap;font:inherit">${esc(c.description_full||'—')}</pre>
      <div class="muted">Заявок в ожидании: ${c.pending_apps}</div>`;
  }
  if (state.tab==='members') loadMembers(panel,c);
  if (state.tab==='discuss') loadDiscuss(panel,c);
  if (state.tab==='chat') loadChat(panel,c);
  if (state.tab==='history') loadHistory(panel,c);
  if (state.tab==='settings') loadSettings(panel,c);
}

async function loadMembers(panel,c){
  panel.innerHTML = '<div class="muted">Загрузка…</div>';
  try {
    const j = await api('members',{clan_id:c.id});
    let apps = '';
    if (['leader','deputy','moderator'].includes(c.my_role)) {
      try {
        const a = await api('apps_list',{clan_id:c.id});
        apps = (a.applications||[]).map(x=>`<div class="card row"><span>${esc(x.username||x.user_id)}: ${esc(x.message)}</span>
          <button data-a="${x.id}" data-d="accepted">Принять</button>
          <button class="ghost" data-a="${x.id}" data-d="rejected">Отклонить</button></div>`).join('');
      } catch(e){}
    }
    panel.innerHTML = apps + (j.members||[]).map(m => `
      <div class="row card" style="justify-content:space-between">
        <span><b>${esc(m.username)}</b> <span class="muted">${esc(m.role)}</span></span>
        <span class="row">
          ${c.my_role==='leader'&&m.role!=='leader'?`<button class="ghost" data-role="deputy" data-u="${m.user_id}">Зам</button>
          <button class="ghost" data-role="moderator" data-u="${m.user_id}">Модер</button>
          <button class="ghost" data-role="member" data-u="${m.user_id}">Участник</button>
          <button class="ghost" data-kick="${m.user_id}">Кик</button>
          <button class="ghost" data-transfer="${m.user_id}">Лидер</button>`:''}
        </span>
      </div>`).join('');
    panel.querySelectorAll('[data-a]').forEach(b => b.onclick = async () => {
      try { await api('apps_decide',{clan_id:c.id,app_id:+b.dataset.a,decision:b.dataset.d}); msg('Ок',true); openClan(c.id);} catch(e){msg(e.message);}
    });
    panel.querySelectorAll('[data-role]').forEach(b => b.onclick = async () => {
      try { await api('set_role',{clan_id:c.id,user_id:+b.dataset.u,role:b.dataset.role}); msg('Роль обновлена',true); openClan(c.id);} catch(e){msg(e.message);}
    });
    panel.querySelectorAll('[data-kick]').forEach(b => b.onclick = async () => {
      if(!confirm('Исключить?'))return;
      try { await api('kick',{clan_id:c.id,user_id:+b.dataset.kick}); msg('Исключён',true); openClan(c.id);} catch(e){msg(e.message);}
    });
    panel.querySelectorAll('[data-transfer]').forEach(b => b.onclick = async () => {
      if(!confirm('Передать лидерство?'))return;
      try { await api('transfer_leader',{clan_id:c.id,user_id:+b.dataset.transfer}); msg('Лидерство передано',true); openClan(c.id);} catch(e){msg(e.message);}
    });
    if (['leader','deputy','moderator'].includes(c.my_role)) {
      const inv = document.createElement('div');
      inv.className='card';
      inv.innerHTML = `<div class="row"><input id="invUser" placeholder="username"/><button id="btnInvSend">Пригласить</button></div>`;
      panel.prepend(inv);
      $('btnInvSend').onclick = async () => {
        try { await api('invite',{clan_id:c.id,username:$('invUser').value.trim()}); msg('Приглашение отправлено',true);} catch(e){msg(e.message);}
      };
    }
  } catch(e){ panel.innerHTML = esc(e.message); }
}

async function loadDiscuss(panel,c){
  panel.innerHTML = '<div class="muted">Загрузка…</div>';
  try {
    const j = await api('discuss_list',{clan_id:c.id});
    panel.innerHTML = (c.is_member?`<div class="card"><input id="dt" placeholder="Заголовок"/><textarea id="db" rows="3" placeholder="Текст"></textarea><button id="btnD">Опубликовать</button></div>`:'')
      + (j.discussions||[]).map(d=>`<div class="card"><b>${esc(d.title)}</b><div class="muted">${esc(d.username||'')}</div><div>${esc(d.body)}</div></div>`).join('')
      || '<div class="muted">Пока нет обсуждений</div>';
    if ($('btnD')) $('btnD').onclick = async () => {
      try { await api('discuss_create',{clan_id:c.id,title:$('dt').value,body:$('db').value}); msg('Создано',true); loadDiscuss(panel,c);} catch(e){msg(e.message);}
    };
  } catch(e){ panel.innerHTML = esc(e.message); }
}

async function loadChat(panel,c){
  if (!c.is_member) { panel.innerHTML = '<div class="muted">Чат только для участников</div>'; return; }
  panel.innerHTML = `<div class="chat" id="chatBox"></div><div class="row"><input id="chatIn" style="flex:1;margin:0" placeholder="Сообщение"/><button id="chatSend">Отправить</button></div>`;
  const load = async () => {
    try {
      const j = await api('chat_list',{clan_id:c.id});
      $('chatBox').innerHTML = (j.messages||[]).map(m=>`<div><b>${esc(m.username||m.user_id)}</b>: ${esc(m.body)}</div>`).join('');
      $('chatBox').scrollTop = $('chatBox').scrollHeight;
    } catch(e){ msg(e.message); }
  };
  $('chatSend').onclick = async () => {
    try { await api('chat_send',{clan_id:c.id,body:$('chatIn').value}); $('chatIn').value=''; load(); } catch(e){msg(e.message);}
  };
  load();
}

async function loadHistory(panel,c){
  try {
    const j = await api('events',{clan_id:c.id});
    panel.innerHTML = (j.events||[]).map(e=>`<div class="muted">#${e.id} ${esc(e.event_type)} · ${esc(e.created_at)}</div>`).join('')||'—';
  } catch(e){ panel.innerHTML = esc(e.message); }
}

async function loadSettings(panel,c){
  if (!['leader','deputy'].includes(c.my_role)) { panel.innerHTML = '<div class="muted">Недостаточно прав</div>'; return; }
  panel.innerHTML = `
    <label>Короткое описание</label><input id="s_short" value="${esc(c.description_short)}"/>
    <label>Полное описание</label><textarea id="s_full" rows="3">${esc(c.description_full)}</textarea>
    <label>Правила</label><textarea id="s_rules" rows="3">${esc(c.rules)}</textarea>
    <label>Тип доступа</label>
    <select id="s_access"><option value="open">open</option><option value="apply">apply</option><option value="invite">invite</option></select>
    <label>Макс. участников</label><input id="s_max" type="number" value="${c.max_members}"/>
    <label>Одноразовое авто-принятие</label>
    <select id="s_auto"><option value="0">Выкл</option><option value="1">Вкл</option></select>
    <label>Авто-кик (дней, 0=выкл)</label><input id="s_inact" type="number" value="${c.inactivity_days??0}"/>
    <button id="s_save">Сохранить</button>`;
  $('s_access').value = c.access_type;
  $('s_auto').value = String(c.one_time_auto_accept||0);
  $('s_save').onclick = async () => {
    try {
      await api('update',{
        clan_id:c.id,
        description_short:$('s_short').value,
        description_full:$('s_full').value,
        rules:$('s_rules').value,
        access_type:$('s_access').value,
        max_members:+$('s_max').value,
        one_time_auto_accept:+$('s_auto').value,
        inactivity_days:+$('s_inact').value||null,
      });
      msg('Сохранено',true); openClan(c.id);
    } catch(e){ msg(e.message); }
  };
}

async function renderCreate(){
  if (!LOGGED) { msg('Нужен вход'); return; }
  if (!state.icons.length) {
    try { state.icons = (await api('icons')).icons||[]; } catch(e){ state.icons=['shield']; }
  }
  $('app').innerHTML = `
    <div class="card">
      <b>Создание клана</b>
      <label>Название</label><input id="c_name"/>
      <label>Тег (2–8, A-Z0-9)</label><input id="c_tag" maxlength="8"/>
      <label>Короткое описание</label><input id="c_short"/>
      <label>Тип</label><select id="c_access"><option value="apply">По заявкам</option><option value="open">Открытый</option><option value="invite">Только приглашения</option></select>
      <label>Иконка SVG</label>
      <div class="icon-pick" id="c_icons">${state.icons.map((k,i)=>`<label class="${i===0?'on':''}"><input type="radio" name="icon" value="${esc(k)}" ${i===0?'checked':''}/><img src="${iconUrl(k)}" alt="${esc(k)}"/></label>`).join('')}</div>
      <button id="c_go">Создать</button>
    </div>`;
  document.querySelectorAll('#c_icons label').forEach(l => l.onclick = () => {
    document.querySelectorAll('#c_icons label').forEach(x=>x.classList.remove('on'));
    l.classList.add('on');
  });
  $('c_go').onclick = async () => {
    try {
      const icon = (document.querySelector('input[name=icon]:checked')||{}).value || 'shield';
      const j = await api('create',{name:$('c_name').value,tag:$('c_tag').value,description_short:$('c_short').value,access_type:$('c_access').value,icon_key:icon});
      msg('Клан создан',true); openClan(j.clan.id);
    } catch(e){ msg(e.message); }
  };
}

async function renderInvites(){
  if (!LOGGED) { msg('Нужен вход'); return; }
  try {
    const j = await api('my_invites');
    $('app').innerHTML = `<div class="card"><b>Приглашения</b></div>` +
      (j.invites||[]).map(i=>`<div class="card row"><span>[${esc(i.tag)}] ${esc(i.name)}</span>
        <button data-i="${i.id}" data-d="accepted">Принять</button>
        <button class="ghost" data-i="${i.id}" data-d="declined">Отклонить</button></div>`).join('')
      || '<div class="card muted">Нет приглашений</div>';
    document.querySelectorAll('[data-i]').forEach(b => b.onclick = async () => {
      try { await api('invite_respond',{invite_id:+b.dataset.i,decision:b.dataset.d}); msg('Ок',true); renderInvites(); } catch(e){msg(e.message);}
    });
  } catch(e){ msg(e.message); }
}

$('btnHome').onclick = () => { view='list'; renderList(); };
$('btnInv').onclick = () => renderInvites();
if ($('btnCreate')) $('btnCreate').onclick = () => renderCreate();
const params = new URLSearchParams(location.search);
if (params.get('clan_id')) openClan(+params.get('clan_id'));
else if (params.get('clan')) {
  api('get',{slug:params.get('clan')}).then(j=>openClan(j.clan.id)).catch(e=>{msg(e.message);renderList();});
} else renderList();
</script>
<script src="../assets/clans-inject.js" defer></script>
</body>
</html>
