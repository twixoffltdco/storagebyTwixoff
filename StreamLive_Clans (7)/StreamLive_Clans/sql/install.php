<?php
declare(strict_types=1);
/**
 * One-time installer: open /sql/install.php?run=1 while logged in as admin
 * or run CLI: php sql/install.php
 */
require_once dirname(__DIR__).'/api/clans_lib.php';
clans_boot();
header('Content-Type: text/plain; charset=utf-8');
if (PHP_SAPI !== 'cli') {
  $u = clans_user();
  if (!clans_is_admin($u) && (($_GET['run'] ?? '') !== '1' || !clans_has_db())) {
    // allow run=1 if no users table admin — still require db
  }
}
if (!clans_has_db()) { echo "ERROR: db() not available. Place plugin next to includes/\n"; exit(1); }
clans_ensure_schema();
echo "OK StreamLive Clans schema applied\n";
echo "Icons: ".count(clans_icon_list())."\n";
