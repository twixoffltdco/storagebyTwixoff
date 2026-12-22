<?php
declare(strict_types=1);
@ini_set('display_errors','0');
require_once __DIR__ . '/clans_lib.php';
clans_boot();
clans_ensure_schema();

$raw = file_get_contents('php://input') ?: '';
$in = json_decode($raw, true);
if (!is_array($in)) $in = array_merge($_GET, $_POST);
$action = (string)($in['action'] ?? '');

try {
  switch ($action) {
    case 'health':
      clans_json(['ok'=>true,'module'=>'StreamLive Clans','has_db'=>clans_has_db(),'enabled'=>clans_setting('enabled','1')==='1']);

    case 'icons':
      clans_json(['ok'=>true,'icons'=>clans_icon_list()]);

    case 'list': {
      if (!clans_has_db()) clans_json(['ok'=>false,'error'=>'db'],503);
      $q = trim((string)($in['q'] ?? ''));
      $sort = (string)($in['sort'] ?? 'active');
      $filter = (string)($in['filter'] ?? 'all');
      $page = max(1, (int)($in['page'] ?? 1));
      $limit = min(50, max(1, (int)($in['limit'] ?? 20)));
      $offset = ($page - 1) * $limit;
      $where = ['c.is_active=1','c.is_blocked=0'];
      $params = [];
      if ($q !== '') {
        $where[] = '(c.name LIKE ? OR c.tag LIKE ? OR c.description_short LIKE ?)';
        $params[] = '%'.$q.'%'; $params[] = '%'.$q.'%'; $params[] = '%'.$q.'%';
      }
      if ($filter === 'open') $where[] = "c.access_type='open'";
      if ($filter === 'apply') $where[] = "c.access_type='apply'";
      $order = 'c.updated_at DESC';
      if ($sort === 'new') $order = 'c.created_at DESC';
      if ($sort === 'level') $order = 'c.level DESC, c.xp DESC';
      if ($sort === 'members') $order = '(SELECT COUNT(*) FROM sl_clan_members m WHERE m.clan_id=c.id) DESC';
      $sql = 'SELECT c.* FROM sl_clans c WHERE '.implode(' AND ',$where).' ORDER BY '.$order.' LIMIT '.(int)$limit.' OFFSET '.(int)$offset;
      $st = db()->prepare($sql);
      $st->execute($params);
      $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
      $me = clans_user();
      $list = array_map(fn($r)=>clans_public($r,$me), $rows);
      clans_json(['ok'=>true,'clans'=>$list,'page'=>$page,'limit'=>$limit]);
    }

    case 'get': {
      if (!clans_has_db()) clans_json(['ok'=>false,'error'=>'db'],503);
      $id = (int)($in['id'] ?? 0);
      $slug = trim((string)($in['slug'] ?? ''));
      $c = $id ? clans_get($id) : ($slug ? clans_get_by_slug($slug) : null);
      if (!$c) clans_json(['ok'=>false,'error'=>'not_found'],404);
      $me = clans_user();
      clans_json(['ok'=>true,'clan'=>clans_public($c,$me)]);
    }

    case 'create': {
      if (!clans_has_db()) clans_json(['ok'=>false,'error'=>'db'],503);
      if (clans_setting('enabled','1') !== '1') clans_json(['ok'=>false,'error'=>'disabled'],403);
      $u = clans_require_user();
      $uid = (int)$u['id'];
      // already in clan?
      $st = db()->prepare('SELECT clan_id FROM sl_clan_members WHERE user_id=? LIMIT 1');
      $st->execute([$uid]);
      if ($st->fetchColumn()) clans_json(['ok'=>false,'error'=>'already_in_clan','message'=>'Сначала выйдите из текущего клана'],400);
      $name = trim((string)($in['name'] ?? ''));
      $tag = strtoupper(trim((string)($in['tag'] ?? '')));
      $tag = preg_replace('/[^A-Z0-9]/', '', $tag);
      if (mb_strlen($name) < 3 || mb_strlen($name) > 80) clans_json(['ok'=>false,'error'=>'bad_name'],400);
      if (strlen($tag) < 2 || strlen($tag) > 8) clans_json(['ok'=>false,'error'=>'bad_tag','message'=>'Тег 2–8 латиница/цифры'],400);
      $short = mb_substr(trim((string)($in['description_short'] ?? '')), 0, 255);
      $full = (string)($in['description_full'] ?? '');
      $rules = (string)($in['rules'] ?? '');
      $access = (string)($in['access_type'] ?? 'apply');
      if (!in_array($access, ['open','apply','invite'], true)) $access = 'apply';
      $icon = preg_replace('/[^a-z0-9_]/','', strtolower((string)($in['icon_key'] ?? 'shield'))) ?: 'shield';
      $icons = clans_icon_list();
      if (!in_array($icon, $icons, true)) $icon = 'shield';
      $svgUrl = clans_safe_svg_url((string)($in['icon_svg_url'] ?? ''));
      $max = (int)($in['max_members'] ?? clans_setting('default_max_members','50'));
      $max = max(5, min(500, $max));
      $slug = clans_slug($name, $tag);
      try {
        db()->prepare('INSERT INTO sl_clans (name,tag,slug,description_short,description_full,rules,icon_key,icon_svg_url,access_type,max_members,leader_id)
          VALUES (?,?,?,?,?,?,?,?,?,?,?)')
          ->execute([$name,$tag,$slug,$short,$full,$rules,$icon,$svgUrl,$access,$max,$uid]);
      } catch (Throwable $e) {
        clans_json(['ok'=>false,'error'=>'duplicate','message'=>'Имя или тег уже заняты'],409);
      }
      $cid = (int)db()->lastInsertId();
      db()->prepare('INSERT INTO sl_clan_members (clan_id,user_id,role,last_active_at) VALUES (?,?,?,NOW())')
        ->execute([$cid,$uid,'leader']);
      clans_event($cid, $uid, 'clan_created', ['name'=>$name,'tag'=>$tag]);
      clans_refresh_user_cache($uid);
      clans_json(['ok'=>true,'clan'=>clans_public(clans_get($cid), $u)]);
    }

    case 'update': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id'] ?? 0);
      if (!clans_can($cid, (int)$u['id'], 'edit') && !clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $c = clans_get($cid);
      if (!$c) clans_json(['ok'=>false,'error'=>'not_found'],404);
      $fields = []; $vals = [];
      foreach (['description_short','description_full','rules','join_requirements'] as $k) {
        if (array_key_exists($k, $in)) { $fields[] = "$k=?"; $vals[] = (string)$in[$k]; }
      }
      if (isset($in['access_type']) && in_array($in['access_type'], ['open','apply','invite'], true)) {
        $fields[] = 'access_type=?'; $vals[] = $in['access_type'];
      }
      if (isset($in['max_members'])) { $fields[] = 'max_members=?'; $vals[] = max(5,min(500,(int)$in['max_members'])); }
      if (isset($in['icon_key'])) {
        $icon = preg_replace('/[^a-z0-9_]/','', strtolower((string)$in['icon_key']));
        if (in_array($icon, clans_icon_list(), true)) { $fields[]='icon_key=?'; $vals[]=$icon; }
      }
      if (array_key_exists('icon_svg_url',$in)) { $fields[]='icon_svg_url=?'; $vals[]=clans_safe_svg_url((string)$in['icon_svg_url']); }
      if (isset($in['one_time_auto_accept'])) { $fields[]='one_time_auto_accept=?'; $vals[]=((int)$in['one_time_auto_accept'])?1:0; }
      if (array_key_exists('inactivity_days',$in)) {
        $d = $in['inactivity_days'];
        $fields[]='inactivity_days=?';
        $vals[] = ($d === null || $d === '' || (int)$d <= 0) ? null : max(1,min(365,(int)$d));
      }
      if (isset($in['banner_url'])) { $fields[]='banner_url=?'; $vals[]=mb_substr((string)$in['banner_url'],0,500); }
      if (isset($in['avatar_url'])) { $fields[]='avatar_url=?'; $vals[]=mb_substr((string)$in['avatar_url'],0,500); }
      if (!$fields) clans_json(['ok'=>false,'error'=>'nothing_to_update'],400);
      if (!clans_can($cid,(int)$u['id'],'settings') && !clans_is_admin($u) && isset($in['one_time_auto_accept'])) {
        // already checked edit for basic
      }
      $vals[] = $cid;
      db()->prepare('UPDATE sl_clans SET '.implode(',',$fields).' WHERE id=?')->execute($vals);
      clans_event($cid, (int)$u['id'], 'settings_updated', []);
      // refresh cache icons for members
      $st = db()->prepare('SELECT user_id FROM sl_clan_members WHERE clan_id=?');
      $st->execute([$cid]);
      foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $mu) clans_refresh_user_cache((int)$mu);
      clans_json(['ok'=>true,'clan'=>clans_public(clans_get($cid), $u)]);
    }

    case 'members': {
      $cid = (int)($in['clan_id'] ?? 0);
      $c = clans_get($cid);
      if (!$c) clans_json(['ok'=>false,'error'=>'not_found'],404);
      $st = db()->prepare('SELECT m.user_id, m.role, m.joined_at, m.last_active_at, u.username
        FROM sl_clan_members m LEFT JOIN users u ON u.id=m.user_id
        WHERE m.clan_id=? ORDER BY FIELD(m.role,"leader","deputy","moderator","member"), m.joined_at');
      $st->execute([$cid]);
      $rows = [];
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
          'user_id'=>(int)$r['user_id'],
          'username'=>(string)($r['username'] ?? ('user'.$r['user_id'])),
          'role'=>$r['role'],
          'joined_at'=>$r['joined_at'],
          'last_active_at'=>$r['last_active_at'],
        ];
      }
      clans_json(['ok'=>true,'members'=>$rows]);
    }

    case 'join': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id'] ?? 0);
      $c = clans_get($cid);
      if (!$c) clans_json(['ok'=>false,'error'=>'not_found'],404);
      if ($c['access_type'] === 'invite') clans_json(['ok'=>false,'error'=>'invite_only'],403);
      if ($c['access_type'] === 'open') {
        try {
          clans_join_user($cid, (int)$u['id'], 'member', 'open');
          clans_json(['ok'=>true,'joined'=>true]);
        } catch (Throwable $e) {
          clans_json(['ok'=>false,'error'=>$e->getMessage()],400);
        }
      }
      // apply path or one-time auto
      if ((int)$c['one_time_auto_accept'] === 1) {
        $st = db()->prepare('SELECT 1 FROM sl_clan_auto_accept_used WHERE clan_id=? AND user_id=?');
        $st->execute([$cid,(int)$u['id']]);
        if (!$st->fetch()) {
          try {
            db()->prepare('INSERT INTO sl_clan_auto_accept_used (clan_id,user_id) VALUES (?,?)')->execute([$cid,(int)$u['id']]);
            clans_join_user($cid, (int)$u['id'], 'member', 'one_time_auto');
            clans_json(['ok'=>true,'joined'=>true,'auto_accepted'=>true]);
          } catch (Throwable $e) {
            clans_json(['ok'=>false,'error'=>$e->getMessage()],400);
          }
        }
      }
      // application
      $st = db()->prepare("SELECT id FROM sl_clan_applications WHERE clan_id=? AND user_id=? AND status='pending'");
      $st->execute([$cid,(int)$u['id']]);
      if ($st->fetch()) clans_json(['ok'=>false,'error'=>'already_applied'],400);
      $msg = mb_substr(trim((string)($in['message']??'')),0,500);
      db()->prepare('INSERT INTO sl_clan_applications (clan_id,user_id,message) VALUES (?,?,?)')
        ->execute([$cid,(int)$u['id'],$msg]);
      clans_event($cid,(int)$u['id'],'application_sent',[]);
      clans_notify((int)$c['leader_id'], 'Заявка в клан', ($u['username']??'user').' подал заявку в '.$c['tag'], '/clans/?clan='.$c['slug']);
      clans_json(['ok'=>true,'applied'=>true]);
    }

    case 'leave': {
      $u = clans_require_user();
      try { clans_leave_user((int)($in['clan_id']??0), (int)$u['id']); clans_json(['ok'=>true]); }
      catch (Throwable $e) { clans_json(['ok'=>false,'error'=>$e->getMessage()],400); }
    }

    case 'apps_list': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      if (!clans_can($cid,(int)$u['id'],'apps') && !clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $st = db()->prepare("SELECT a.*, u.username FROM sl_clan_applications a LEFT JOIN users u ON u.id=a.user_id
        WHERE a.clan_id=? AND a.status='pending' ORDER BY a.id DESC");
      $st->execute([$cid]);
      clans_json(['ok'=>true,'applications'=>$st->fetchAll(PDO::FETCH_ASSOC)?:[]]);
    }

    case 'apps_decide': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      $appId = (int)($in['app_id']??0);
      $decision = (string)($in['decision']??'');
      if (!clans_can($cid,(int)$u['id'],'apps') && !clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      if (!in_array($decision, ['accepted','rejected'], true)) clans_json(['ok'=>false,'error'=>'bad_decision'],400);
      $st = db()->prepare("SELECT * FROM sl_clan_applications WHERE id=? AND clan_id=? AND status='pending' LIMIT 1");
      $st->execute([$appId,$cid]);
      $app = $st->fetch(PDO::FETCH_ASSOC);
      if (!$app) clans_json(['ok'=>false,'error'=>'not_found'],404);
      db()->prepare('UPDATE sl_clan_applications SET status=?, decided_by=?, decided_at=NOW() WHERE id=?')
        ->execute([$decision,(int)$u['id'],$appId]);
      if ($decision === 'accepted') {
        try { clans_join_user($cid, (int)$app['user_id'], 'member', 'application'); }
        catch (Throwable $e) { clans_json(['ok'=>false,'error'=>$e->getMessage()],400); }
        clans_notify((int)$app['user_id'], 'Заявка принята', 'Вас приняли в клан', '/clans/');
      } else {
        clans_notify((int)$app['user_id'], 'Заявка отклонена', 'Заявка в клан отклонена', '/clans/');
      }
      clans_event($cid,(int)$u['id'],'application_'.$decision,['user_id'=>(int)$app['user_id']]);
      clans_json(['ok'=>true]);
    }

    case 'invite': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      if (!clans_can($cid,(int)$u['id'],'invite') && !clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $target = trim((string)($in['username']??''));
      $st = db()->prepare('SELECT id, username FROM users WHERE username=? LIMIT 1');
      $st->execute([$target]);
      $tu = $st->fetch(PDO::FETCH_ASSOC);
      if (!$tu) clans_json(['ok'=>false,'error'=>'user_not_found'],404);
      db()->prepare('INSERT INTO sl_clan_invites (clan_id,inviter_id,invitee_id) VALUES (?,?,?)')
        ->execute([$cid,(int)$u['id'],(int)$tu['id']]);
      $c = clans_get($cid);
      clans_notify((int)$tu['id'], 'Приглашение в клан', 'Вас пригласили в ['.$c['tag'].'] '.$c['name'], '/clans/?clan='.$c['slug']);
      clans_event($cid,(int)$u['id'],'invite_sent',['invitee'=>(int)$tu['id']]);
      clans_json(['ok'=>true]);
    }

    case 'invite_respond': {
      $u = clans_require_user();
      $invId = (int)($in['invite_id']??0);
      $decision = (string)($in['decision']??'');
      if (!in_array($decision, ['accepted','declined'], true)) clans_json(['ok'=>false,'error'=>'bad'],400);
      $st = db()->prepare("SELECT * FROM sl_clan_invites WHERE id=? AND invitee_id=? AND status='pending' LIMIT 1");
      $st->execute([$invId,(int)$u['id']]);
      $inv = $st->fetch(PDO::FETCH_ASSOC);
      if (!$inv) clans_json(['ok'=>false,'error'=>'not_found'],404);
      db()->prepare('UPDATE sl_clan_invites SET status=?, responded_at=NOW() WHERE id=?')->execute([$decision,$invId]);
      if ($decision === 'accepted') {
        try { clans_join_user((int)$inv['clan_id'], (int)$u['id'], 'member', 'invite'); }
        catch (Throwable $e) { clans_json(['ok'=>false,'error'=>$e->getMessage()],400); }
      }
      clans_json(['ok'=>true]);
    }

    case 'my_invites': {
      $u = clans_require_user();
      $st = db()->prepare("SELECT i.*, c.name, c.tag, c.slug FROM sl_clan_invites i
        INNER JOIN sl_clans c ON c.id=i.clan_id
        WHERE i.invitee_id=? AND i.status='pending' ORDER BY i.id DESC");
      $st->execute([(int)$u['id']]);
      clans_json(['ok'=>true,'invites'=>$st->fetchAll(PDO::FETCH_ASSOC)?:[]]);
    }

    case 'set_role': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      $tid = (int)($in['user_id']??0);
      $role = (string)($in['role']??'member');
      if (!in_array($role, ['deputy','moderator','member'], true)) clans_json(['ok'=>false,'error'=>'bad_role'],400);
      if (!clans_can($cid,(int)$u['id'],'roles') && !clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $tm = clans_member($cid,$tid);
      if (!$tm || $tm['role']==='leader') clans_json(['ok'=>false,'error'=>'cannot_change'],400);
      db()->prepare('UPDATE sl_clan_members SET role=? WHERE clan_id=? AND user_id=?')->execute([$role,$cid,$tid]);
      clans_event($cid,(int)$u['id'],'role_set',['user_id'=>$tid,'role'=>$role]);
      clans_notify($tid, 'Роль в клане', 'Вам назначена роль: '.$role, '/clans/');
      clans_json(['ok'=>true]);
    }

    case 'kick': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      $tid = (int)($in['user_id']??0);
      if (!clans_can($cid,(int)$u['id'],'kick') && !clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $tm = clans_member($cid,$tid);
      if (!$tm || $tm['role']==='leader') clans_json(['ok'=>false,'error'=>'cannot_kick'],400);
      // moderator cannot kick deputy
      $me = clans_member($cid,(int)$u['id']);
      if ($me && $me['role']==='moderator' && in_array($tm['role'],['deputy','moderator'],true)) {
        clans_json(['ok'=>false,'error'=>'forbidden'],403);
      }
      db()->prepare('DELETE FROM sl_clan_members WHERE clan_id=? AND user_id=?')->execute([$cid,$tid]);
      clans_refresh_user_cache($tid);
      clans_event($cid,(int)$u['id'],'kick',['user_id'=>$tid]);
      clans_notify($tid, 'Исключение из клана', 'Вас исключили из клана', '/clans/');
      clans_json(['ok'=>true]);
    }

    case 'transfer_leader': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      $tid = (int)($in['user_id']??0);
      $me = clans_member($cid,(int)$u['id']);
      if (!$me || $me['role']!=='leader') clans_json(['ok'=>false,'error'=>'forbidden'],403);
      if (!clans_member($cid,$tid)) clans_json(['ok'=>false,'error'=>'not_member'],400);
      db()->prepare("UPDATE sl_clan_members SET role='member' WHERE clan_id=? AND user_id=?")->execute([$cid,(int)$u['id']]);
      db()->prepare("UPDATE sl_clan_members SET role='leader' WHERE clan_id=? AND user_id=?")->execute([$cid,$tid]);
      db()->prepare('UPDATE sl_clans SET leader_id=? WHERE id=?')->execute([$tid,$cid]);
      clans_event($cid,(int)$u['id'],'leadership_transfer',['to'=>$tid]);
      clans_notify($tid, 'Лидерство', 'Вы новый лидер клана', '/clans/');
      clans_json(['ok'=>true]);
    }

    case 'events': {
      $cid = (int)($in['clan_id']??0);
      $st = db()->prepare('SELECT * FROM sl_clan_events WHERE clan_id=? ORDER BY id DESC LIMIT 50');
      $st->execute([$cid]);
      clans_json(['ok'=>true,'events'=>$st->fetchAll(PDO::FETCH_ASSOC)?:[]]);
    }

    case 'discuss_list': {
      $cid = (int)($in['clan_id']??0);
      $c = clans_get($cid);
      if (!$c) clans_json(['ok'=>false,'error'=>'not_found'],404);
      $me = clans_user();
      if ($c['access_type']!=='open' && !($me && clans_member($cid,(int)$me['id']))) {
        // members-only discussions for non-open if not member — still allow open view of titles? require member
        if (!$me || !clans_member($cid,(int)$me['id'])) clans_json(['ok'=>false,'error'=>'members_only'],403);
      }
      $st = db()->prepare('SELECT d.*, u.username FROM sl_clan_discussions d LEFT JOIN users u ON u.id=d.author_id
        WHERE d.clan_id=? AND d.is_deleted=0 ORDER BY d.is_pinned DESC, d.id DESC LIMIT 50');
      $st->execute([$cid]);
      clans_json(['ok'=>true,'discussions'=>$st->fetchAll(PDO::FETCH_ASSOC)?:[]]);
    }

    case 'discuss_create': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      if (!clans_member($cid,(int)$u['id'])) clans_json(['ok'=>false,'error'=>'members_only'],403);
      $title = mb_substr(trim((string)($in['title']??'')),0,160);
      $body = trim((string)($in['body']??''));
      if ($title===''||$body==='') clans_json(['ok'=>false,'error'=>'empty'],400);
      db()->prepare('INSERT INTO sl_clan_discussions (clan_id,author_id,title,body) VALUES (?,?,?,?)')
        ->execute([$cid,(int)$u['id'],$title,$body]);
      clans_add_xp($cid,(int)clans_setting('xp_discussion','5'),(int)$u['id'],'discussion');
      clans_json(['ok'=>true,'id'=>(int)db()->lastInsertId()]);
    }

    case 'chat_list': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      if (!clans_member($cid,(int)$u['id'])) clans_json(['ok'=>false,'error'=>'members_only'],403);
      $after = (int)($in['after_id']??0);
      if ($after > 0) {
        $st = db()->prepare('SELECT m.*, u.username FROM sl_clan_chat_messages m LEFT JOIN users u ON u.id=m.user_id
          WHERE m.clan_id=? AND m.id>? AND m.is_deleted=0 ORDER BY m.id ASC LIMIT 100');
        $st->execute([$cid,$after]);
      } else {
        $st = db()->prepare('SELECT m.*, u.username FROM sl_clan_chat_messages m LEFT JOIN users u ON u.id=m.user_id
          WHERE m.clan_id=? AND m.is_deleted=0 ORDER BY m.id DESC LIMIT 50');
        $st->execute([$cid]);
      }
      $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
      if ($after <= 0) $rows = array_reverse($rows);
      clans_json(['ok'=>true,'messages'=>$rows]);
    }

    case 'chat_send': {
      $u = clans_require_user();
      $cid = (int)($in['clan_id']??0);
      if (!clans_member($cid,(int)$u['id'])) clans_json(['ok'=>false,'error'=>'members_only'],403);
      $body = mb_substr(trim((string)($in['body']??'')),0,2000);
      if ($body==='') clans_json(['ok'=>false,'error'=>'empty'],400);
      db()->prepare('INSERT INTO sl_clan_chat_messages (clan_id,user_id,body) VALUES (?,?,?)')
        ->execute([$cid,(int)$u['id'],$body]);
      db()->prepare('UPDATE sl_clan_members SET last_active_at=NOW() WHERE clan_id=? AND user_id=?')
        ->execute([$cid,(int)$u['id']]);
      clans_add_xp($cid,(int)clans_setting('xp_chat','1'),(int)$u['id'],'chat');
      clans_json(['ok'=>true,'id'=>(int)db()->lastInsertId()]);
    }

    case 'badge': {
      if (!clans_has_db()) clans_json(['ok'=>true,'badges'=>new stdClass(),'by_username'=>new stdClass()]);
      $ids = $in['user_ids'] ?? [];
      if (!is_array($ids)) $ids = [];
      $ids = array_values(array_unique(array_filter(array_map('intval',$ids))));
      $names = $in['usernames'] ?? [];
      if (!is_array($names)) $names = [];
      $names = array_values(array_unique(array_filter(array_map(function($n){
        $n = trim((string)$n);
        return $n !== '' ? $n : null;
      }, $names))));
      $names = array_slice($names, 0, 100);
      // resolve usernames -> ids
      $byName = [];
      if ($names) {
        try {
          $inN = implode(',', array_fill(0, count($names), '?'));
          $st = db()->prepare("SELECT id, username FROM users WHERE username IN ($inN)");
          $st->execute($names);
          foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $ids[] = (int)$u['id'];
            $byName[strtolower((string)$u['username'])] = (int)$u['id'];
          }
        } catch (Throwable $e) {}
      }
      $ids = array_values(array_unique(array_filter($ids)));
      $ids = array_slice($ids, 0, 250);
      $map = [];
      if ($ids) {
        $inSql = implode(',', array_fill(0, count($ids), '?'));
        try {
          $st = db()->prepare("SELECT user_id, clan_id, tag, icon_key, level, name FROM sl_clan_user_cache WHERE user_id IN ($inSql)");
          $st->execute($ids);
          foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (empty($r['clan_id'])) continue;
            $map[(string)$r['user_id']] = [
              'clan_id'=>(int)$r['clan_id'],
              'tag'=>(string)$r['tag'],
              'icon_key'=>(string)$r['icon_key'],
              'level'=>(int)($r['level'] ?? 1),
              'name'=>(string)($r['name'] ?? ''),
            ];
          }
        } catch (Throwable $e) {
          try {
            $st = db()->prepare("SELECT user_id, clan_id, tag, icon_key FROM sl_clan_user_cache WHERE user_id IN ($inSql)");
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
              if (empty($r['clan_id'])) continue;
              $map[(string)$r['user_id']] = [
                'clan_id'=>(int)$r['clan_id'],
                'tag'=>(string)$r['tag'],
                'icon_key'=>(string)$r['icon_key'],
                'level'=>1,
                'name'=>'',
              ];
            }
          } catch (Throwable $e2) {}
        }
        // fill missing from live join
        foreach ($ids as $uid) {
          if (isset($map[(string)$uid])) continue;
          try {
            $st = db()->prepare('SELECT c.id, c.tag, c.icon_key, c.level, c.name FROM sl_clan_members m INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND c.is_blocked=0 WHERE m.user_id=? LIMIT 1');
            $st->execute([$uid]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
              $map[(string)$uid] = [
                'clan_id'=>(int)$row['id'],
                'tag'=>(string)$row['tag'],
                'icon_key'=>(string)$row['icon_key'],
                'level'=>(int)$row['level'],
                'name'=>(string)$row['name'],
              ];
              clans_refresh_user_cache($uid);
            }
          } catch (Throwable $e) {}
        }
      }
      $byUsername = [];
      foreach ($byName as $uname => $uid) {
        if (isset($map[(string)$uid])) $byUsername[$uname] = $map[(string)$uid];
      }
      clans_json(['ok'=>true,'badges'=>$map,'by_username'=>$byUsername]);
    }

    case 'admin_list': {
      $u = clans_require_user();
      if (!clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $st = db()->query('SELECT * FROM sl_clans ORDER BY id DESC LIMIT 200');
      $me = $u;
      $list = array_map(fn($r)=>clans_public($r,$me), $st->fetchAll(PDO::FETCH_ASSOC)?:[]);
      clans_json(['ok'=>true,'clans'=>$list,'settings'=>[
        'enabled'=>clans_setting('enabled','1'),
        'xp_join'=>clans_setting('xp_join','25'),
        'default_max_members'=>clans_setting('default_max_members','50'),
      ]]);
    }

    case 'admin_set': {
      $u = clans_require_user();
      if (!clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      foreach (['enabled','xp_join','xp_discussion','xp_chat','xp_daily_cap_per_user','default_max_members'] as $k) {
        if (isset($in[$k])) clans_set_setting($k, (string)$in[$k]);
      }
      if (isset($in['block_clan_id'])) {
        db()->prepare('UPDATE sl_clans SET is_blocked=? WHERE id=?')->execute([(int)!empty($in['blocked']), (int)$in['block_clan_id']]);
      }
      clans_json(['ok'=>true]);
    }

    case 'cron_inactivity': {
      // optional key
      $key = (string)($in['key'] ?? $_GET['key'] ?? '');
      // allow CLI or admin
      $u = clans_user();
      if (!clans_is_admin($u) && $key !== clans_setting('cron_key','')) {
        if (PHP_SAPI !== 'cli') clans_json(['ok'=>false,'error'=>'forbidden'],403);
      }
      $st = db()->query('SELECT id, inactivity_days, inactivity_exempt_roles FROM sl_clans WHERE inactivity_days IS NOT NULL AND inactivity_days>0 AND is_active=1');
      $kicked = 0;
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $days = (int)$c['inactivity_days'];
        $exempt = array_filter(array_map('trim', explode(',', (string)$c['inactivity_exempt_roles'])));
        $ms = db()->prepare('SELECT m.user_id, m.role FROM sl_clan_members m
          LEFT JOIN users u ON u.id=m.user_id
          WHERE m.clan_id=?');
        $ms->execute([(int)$c['id']]);
        foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $m) {
          if (in_array($m['role'], $exempt, true)) continue;
          // last login from users if available
          $last = null;
          try {
            $us = db()->prepare('SELECT last_login_at, last_seen_at, last_active FROM users WHERE id=? LIMIT 1');
            $us->execute([(int)$m['user_id']]);
            $ur = $us->fetch(PDO::FETCH_ASSOC);
            if ($ur) $last = $ur['last_login_at'] ?? $ur['last_seen_at'] ?? $ur['last_active'] ?? null;
          } catch (Throwable $e) {}
          if (!$last) {
            $ls = db()->prepare('SELECT last_active_at FROM sl_clan_members WHERE clan_id=? AND user_id=?');
            $ls->execute([(int)$c['id'],(int)$m['user_id']]);
            $last = $ls->fetchColumn();
          }
          if (!$last) continue;
          if (strtotime((string)$last) < time() - $days * 86400) {
            db()->prepare('DELETE FROM sl_clan_members WHERE clan_id=? AND user_id=?')->execute([(int)$c['id'],(int)$m['user_id']]);
            clans_refresh_user_cache((int)$m['user_id']);
            clans_event((int)$c['id'], null, 'auto_kick_inactive', ['user_id'=>(int)$m['user_id'],'days'=>$days]);
            $kicked++;
          }
        }
      }
      clans_json(['ok'=>true,'kicked'=>$kicked]);
    }


    case 'rebuild_badges': {
      $u = clans_require_user();
      if (!clans_is_admin($u)) clans_json(['ok'=>false,'error'=>'forbidden'],403);
      $st = db()->query('SELECT user_id FROM sl_clan_members');
      $n = 0;
      foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        clans_refresh_user_cache((int)$uid);
        $n++;
      }
      clans_json(['ok'=>true,'rebuilt'=>$n]);
    }


    case 'display_status': {
      $cache = 0; $members = 0;
      try { $cache = (int)db()->query('SELECT COUNT(*) FROM sl_clan_user_cache WHERE clan_id IS NOT NULL')->fetchColumn(); } catch (Throwable $e) {}
      try { $members = (int)db()->query('SELECT COUNT(*) FROM sl_clan_members')->fetchColumn(); } catch (Throwable $e) {}
      $u = clans_user();
      $mine = null;
      if ($u) {
        try {
          $st = db()->prepare('SELECT c.tag, c.name, c.level, c.icon_key, c.id FROM sl_clan_members m INNER JOIN sl_clans c ON c.id=m.clan_id WHERE m.user_id=? LIMIT 1');
          $st->execute([(int)$u['id']]);
          $mine = $st->fetch(PDO::FETCH_ASSOC) ?: null;
          if ($mine) clans_refresh_user_cache((int)$u['id']);
        } catch (Throwable $e) {}
      }
      clans_json(['ok'=>true,'cache_rows'=>$cache,'members'=>$members,'my_clan'=>$mine,'hint'=>'require includes/clans_init.php in StreamLive bootstrap + /assets/clans-inject.js']);
    }


    case 'badge_all': {
      if (!clans_has_db()) clans_json(['ok'=>true,'badges'=>new stdClass()]);
      $map = [];
      try {
        $st = db()->query('SELECT m.user_id, c.id AS clan_id, c.tag, c.icon_key, c.level, c.name
          FROM sl_clan_members m INNER JOIN sl_clans c ON c.id=m.clan_id AND c.is_active=1 AND IFNULL(c.is_blocked,0)=0');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
          $map[(string)(int)$r['user_id']] = [
            'clan_id'=>(int)$r['clan_id'],
            'tag'=>(string)$r['tag'],
            'icon_key'=>(string)($r['icon_key']?:'shield'),
            'level'=>(int)($r['level']?:1),
            'name'=>(string)($r['name']??''),
          ];
        }
      } catch (Throwable $e) {
        clans_json(['ok'=>false,'error'=>$e->getMessage()],500);
      }
      clans_json(['ok'=>true,'badges'=>$map,'count'=>count($map)]);
    }

    default:
      clans_json(['ok'=>false,'error'=>'unknown_action','action'=>$action],400);
  }
} catch (Throwable $e) {
  $m = $e->getMessage();
  if (str_contains($m, 'sl_clans') || str_contains($m, '42S02') || str_contains($m, "doesn't exist")) {
    clans_json([
      'ok'=>false,
      'error'=>'schema_missing',
      'message'=>'Таблицы Clans не установлены. Открой /api/clans_install.php один раз.',
      'install'=>'/api/clans_install.php'
    ], 503);
  }
  clans_json(['ok'=>false,'error'=>'server_error','message'=>$m],500);
}
