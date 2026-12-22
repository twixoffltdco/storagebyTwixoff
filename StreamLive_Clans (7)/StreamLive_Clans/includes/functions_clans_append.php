<?php
/**
 * Optional: require this at the END of functions.php if you prefer not to edit render_user_badge by hand.
 * It re-declares nothing; it only loads the hook helpers.
 * You STILL must add $clanBadge into render_user_badge body once (see PATCH_render_user_badge.txt).
 */
if (is_file(__DIR__ . '/clans_streamlive_hook.php')) {
  require_once __DIR__ . '/clans_streamlive_hook.php';
}
