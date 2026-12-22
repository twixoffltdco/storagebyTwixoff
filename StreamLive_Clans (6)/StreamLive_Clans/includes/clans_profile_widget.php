<?php
/** Clan card for profile page */
declare(strict_types=1);
require_once __DIR__ . '/clans_badge.php';
function clans_profile_widget(int $userId): string {
  clans_badge_boot();
  $map = clans_badges_map([$userId]);
  if (empty($map[$userId])) return '';
  $b = $map[$userId];
  $tag = htmlspecialchars((string)$b['tag'], ENT_QUOTES, 'UTF-8');
  $name = htmlspecialchars((string)($b['name'] ?? $tag), ENT_QUOTES, 'UTF-8');
  $lvl = (int)($b['level'] ?? 1);
  $cid = (int)$b['clan_id'];
  $src = htmlspecialchars(clans_icon_public_url((string)$b['icon_key']), ENT_QUOTES, 'UTF-8');
  return '<div class="sl-clan-profile-card" style="margin:12px 0;padding:12px 14px;border-radius:14px;'
    .'border:1px solid rgba(125,211,252,.25);background:rgba(20,28,48,.6)">'
    .'<div style="display:flex;gap:10px;align-items:center">'
    .'<img src="'.$src.'" width="36" height="36" alt=""/>'
    .'<div><div style="font-weight:700;color:#7dd3fc">['.$tag.'] '.$name.'</div>'
    .'<div style="font-size:12px;opacity:.8">Уровень клана '.$lvl.' · <a href="/clans/?clan_id='.$cid.'" style="color:#7dd3fc">Открыть</a></div>'
    .'</div></div></div>';
}
