<?php
header('Content-Type: text/html; charset=utf-8');
require_once dirname(__DIR__) . '/api/clans_lib.php';
clans_boot();
echo "<h1>Clans display check</h1><pre>";
echo "db: " . (function_exists('db') ? 'yes' : 'NO') . "\n";
$u = clans_user();
echo "user: " . ($u ? json_encode(['id'=>$u['id']??null,'username'=>$u['username']??null], JSON_UNESCAPED_UNICODE) : 'guest') . "\n";
if (!function_exists('db')) { echo "FAIL no db\n"; exit; }
try {
  $c = (int)db()->query('SELECT COUNT(*) FROM sl_clan_members')->fetchColumn();
  echo "members: $c\n";
} catch (Throwable $e) { echo "members ERR: ".$e->getMessage()."\n"; }
try {
  $c = (int)db()->query('SELECT COUNT(*) FROM sl_clan_user_cache WHERE clan_id IS NOT NULL')->fetchColumn();
  echo "cache: $c\n";
} catch (Throwable $e) { echo "cache ERR: ".$e->getMessage()."\n"; }
if ($u) {
  try {
    clans_refresh_user_cache((int)$u['id']);
    $st = db()->prepare('SELECT * FROM sl_clan_user_cache WHERE user_id=?');
    $st->execute([(int)$u['id']]);
    echo "my_cache: " . json_encode($st->fetch(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE) . "\n";
  } catch (Throwable $e) { echo "my_cache ERR: ".$e->getMessage()."\n"; }
}
$init = (isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'],'/') : '') . '/includes/clans_init.php';
echo "clans_init.php in includes: " . (is_file($init) ? 'YES' : 'NO — copy it!') . "\n";
echo "functions.php should contain: require_once __DIR__.'/clans_init.php';\n";
echo "</pre>";
if ($u) {
  echo '<p>Demo badge next to name: <b>'.htmlspecialchars((string)($u['username']??'user')).'</b>';
  $st = db()->prepare('SELECT * FROM sl_clan_user_cache WHERE user_id=? AND clan_id IS NOT NULL');
  $st->execute([(int)$u['id']]);
  $b = $st->fetch(PDO::FETCH_ASSOC);
  if ($b) {
    echo ' <a class="sl-clan-badge" href="/clans/?clan_id='.(int)$b['clan_id'].'" style="display:inline-flex;margin-left:6px;padding:2px 8px;border-radius:999px;border:1px solid #7dd3fc;color:#7dd3fc;text-decoration:none">['.htmlspecialchars($b['tag']).']</a>';
  } else {
    echo ' <span style="color:red">нет записи в cache — вступи в клан или rebuild_badges</span>';
  }
  echo '</p>';
}
echo '<p><a href="/clans/">/clans/</a></p>';
