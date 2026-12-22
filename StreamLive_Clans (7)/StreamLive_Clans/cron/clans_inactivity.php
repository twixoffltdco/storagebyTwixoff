<?php
/** CLI/web cron: php cron/clans_inactivity.php */
declare(strict_types=1);
require_once dirname(__DIR__).'/api/clans_lib.php';
clans_boot();
clans_ensure_schema();
$_GET['action'] = 'cron_inactivity';
// reuse API
$in = ['action'=>'cron_inactivity','key'=>clans_setting('cron_key','')];
// inline minimal
$st = db()->query('SELECT id, inactivity_days, inactivity_exempt_roles FROM sl_clans WHERE inactivity_days IS NOT NULL AND inactivity_days>0 AND is_active=1');
$kicked = 0;
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
  $days = (int)$c['inactivity_days'];
  $exempt = array_filter(array_map('trim', explode(',', (string)$c['inactivity_exempt_roles'])));
  $ms = db()->prepare('SELECT user_id, role FROM sl_clan_members WHERE clan_id=?');
  $ms->execute([(int)$c['id']]);
  foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $m) {
    if (in_array($m['role'], $exempt, true)) continue;
    $last = null;
    try {
      $us = db()->prepare('SELECT last_login_at, last_seen_at FROM users WHERE id=? LIMIT 1');
      $us->execute([(int)$m['user_id']]);
      $ur = $us->fetch(PDO::FETCH_ASSOC);
      if ($ur) $last = $ur['last_login_at'] ?? $ur['last_seen_at'] ?? null;
    } catch (Throwable $e) {}
    if (!$last) {
      $ls = db()->prepare('SELECT last_active_at FROM sl_clan_members WHERE clan_id=? AND user_id=?');
      $ls->execute([(int)$c['id'],(int)$m['user_id']]);
      $last = $ls->fetchColumn();
    }
    if ($last && strtotime((string)$last) < time() - $days*86400) {
      db()->prepare('DELETE FROM sl_clan_members WHERE clan_id=? AND user_id=?')->execute([(int)$c['id'],(int)$m['user_id']]);
      clans_refresh_user_cache((int)$m['user_id']);
      clans_event((int)$c['id'], null, 'auto_kick_inactive', ['user_id'=>(int)$m['user_id']]);
      $kicked++;
    }
  }
}
if (PHP_SAPI === 'cli') echo "kicked=$kicked\n";
else { header('Content-Type: application/json'); echo json_encode(['ok'=>true,'kicked'=>$kicked]); }
