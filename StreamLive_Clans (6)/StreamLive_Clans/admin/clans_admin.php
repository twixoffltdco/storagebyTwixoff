<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/api/clans_lib.php';
clans_boot();
clans_ensure_schema();
$u = clans_user();
if (!clans_is_admin($u)) {
  http_response_code(403);
  echo 'Admin only. Войдите как admin StreamLive.';
  exit;
}
?><!DOCTYPE html>
<html lang="ru"><head><meta charset="utf-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>Clans Admin</title>
<style>body{font-family:system-ui;background:#0b1020;color:#e8eefc;padding:20px}input,button{padding:8px;margin:4px;border-radius:8px;border:1px solid #334}button{cursor:pointer}.card{background:#141c30;padding:12px;border-radius:12px;margin:8px 0}</style>
</head><body>
<h1>StreamLive Clans — Admin</h1>
<div class="card">
  <label>enabled <input id="en" value="1"/></label>
  <label>xp_join <input id="xp" value="25"/></label>
  <label>default_max_members <input id="max" value="50"/></label>
  <button id="save">Сохранить настройки</button>
</div>
<div id="list"></div>
<script>
const API='../api/clans_api.php';
async function api(action,body={}){
  const r=await fetch(API,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify({action,...body})});
  return r.json();
}
async function load(){
  const j=await api('admin_list');
  if(!j.ok){document.getElementById('list').textContent=j.error;return;}
  document.getElementById('en').value=j.settings.enabled;
  document.getElementById('xp').value=j.settings.xp_join;
  document.getElementById('max').value=j.settings.default_max_members;
  document.getElementById('list').innerHTML=(j.clans||[]).map(c=>`<div class="card">#${c.id} [${c.tag}] ${c.name} lvl${c.level} blocked=${c.is_blocked}
    <button data-id="${c.id}" data-b="1">Block</button>
    <button data-id="${c.id}" data-b="0">Unblock</button></div>`).join('');
  document.querySelectorAll('[data-id]').forEach(b=>b.onclick=async()=>{
    await api('admin_set',{block_clan_id:+b.dataset.id,blocked:+b.dataset.b});
    load();
  });
}
document.getElementById('save').onclick=async()=>{
  await api('admin_set',{enabled:document.getElementById('en').value,xp_join:document.getElementById('xp').value,default_max_members:document.getElementById('max').value});
  alert('OK');
};
load();
</script>
</body></html>
