<?php
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';
require_once dirname(__DIR__) . '/includes/social_lib.php';

$logged_user_id = require_login();
csrf_protect_post();

$q = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 60) : '';

// ---------------------------------------------------------------- AJAX: search / suggestions
// GET search.php?ajax=1&q=term  ->  [{id, first_name, last_name, profile_pic, bio, is_following, profile_url, message_url}]
if (isset($_GET['ajax'])) {
    if ($q !== '' && !rate_limit('user_search', 60, 60)) {
        json_response(['success' => false, 'error' => 'Too many searches in a minute. Wait a moment, then type again.'], 429);
    }
    json_response(array_map('social_person_json', social_find_people($logged_user_id, $q, $q !== '' ? 20 : 6)));
}

// ---------------------------------------------------------------- AJAX: follow / unfollow toggle
// POST follow_action=1&user_id=ID (+ CSRF) -> {success:true, status:'followed'|'unfollowed', followers:int}
// Used by every Follow button (search, profile, asides) through assets/js/social.js.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['follow_action'])) {
    $target_id = post_int('user_id');
    if ($target_id <= 0 || $target_id === $logged_user_id) {
        json_response(['success' => false, 'error' => 'You can only follow other members.'], 400);
    }
    if (!rate_limit('follow_toggle', 60, 60)) {
        json_response(['success' => false, 'error' => 'Too many follow changes in a minute. Wait a moment and try again.'], 429);
    }
    $target = db_one("SELECT u.id FROM users u WHERE u.id = ? AND " . SOCIAL_VISIBLE_SQL, [$target_id]);
    if (!$target) {
        json_response(['success' => false, 'error' => 'This account is no longer available.'], 404);
    }
    $followersOf = fn() => (int) (db_one('SELECT COUNT(*) AS c FROM followers WHERE following_id = ?', [$target_id])['c'] ?? 0);

    $existing = db_one("SELECT 1 AS x FROM followers WHERE follower_id = ? AND following_id = ? LIMIT 1", [$logged_user_id, $target_id]);
    if ($existing) {
        db_query("DELETE FROM followers WHERE follower_id = ? AND following_id = ?", [$logged_user_id, $target_id]);
        include_once dirname(__DIR__) . '/includes/notify.php';
        if (function_exists('removeNotification')) {
            removeNotification($target_id, $logged_user_id, 'follow', null);
        }
        json_response(['success' => true, 'status' => 'unfollowed', 'followers' => $followersOf()]);
    }

    // Insert only if not already present (guards against double clicks / races).
    $stmt = db_query(
        "INSERT INTO followers (follower_id, following_id)
         SELECT ?, ? FROM DUAL
          WHERE NOT EXISTS (SELECT 1 FROM followers WHERE follower_id = ? AND following_id = ?)",
        [$logged_user_id, $target_id, $logged_user_id, $target_id]
    );
    if ($stmt instanceof mysqli_stmt && $stmt->affected_rows > 0) {
        include_once dirname(__DIR__) . '/includes/notify.php';
        if (function_exists('addNotification')) {
            try {
                addNotification($target_id, $logged_user_id, 'follow', null, 'started following you');
            } catch (Throwable $ex) {
                error_log('[SocialFlow] follow notification failed: ' . $ex->getMessage());
            }
        }
    }
    json_response(['success' => true, 'status' => 'followed', 'followers' => $followersOf()]);
}

// Any other POST is not a known action: answer with JSON instead of the HTML page.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    json_response(['success' => false, 'error' => 'Unknown action.'], 400);
}

// ---------------------------------------------------------------- first render (also works without JS)
$limited = false;
if ($q !== '' && !rate_limit('user_search', 60, 60)) {
    $limited = true;
    $people = [];
} else {
    $people = social_find_people($logged_user_id, $q, $q !== '' ? 20 : 6);
}

app_header($q !== '' ? 'Search: ' . $q : 'Search', 'search', ['description' => 'Find people on ' . sf_site_name() . '.', 'msg_count_url' => route('messages', ['count' => 1])]);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Search</h1>
        <p>Find people by name, then follow them or send a message.</p>
    </div>
</header>

<form class="sf-search" id="sf-search" method="get" action="<?= e(route('search')) ?>" role="search"
      data-search-url="<?= e(route('search', ['ajax' => 1])) ?>" data-follow-url="<?= e(route('search')) ?>">
    <label class="sf-visually-hidden" for="searchUser">Search people</label>
    <div class="sf-inputgroup">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input class="sf-input" type="search" id="searchUser" name="q" value="<?= e($q) ?>" maxlength="60"
               placeholder="Search by name" autocomplete="off" spellcheck="false" autofocus>
        <button class="sf-btn sf-btn--primary sf-search__go" type="submit">Search</button>
    </div>
</form>

<section class="sf-search__results" aria-labelledby="sf-results-title" aria-busy="false">
    <h2 class="sf-section-title" id="sf-results-title"><?= $q !== '' ? 'People matching ‘' . e($q) . '’' : 'People you may know' ?></h2>
    <div id="sf-results" aria-live="polite">
    <?php if ($limited): ?>
        <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <div>Too many searches in a minute. Wait a moment, then search again.</div></div>
    <?php elseif ($people): ?>
        <ul class="sf-list sf-people">
            <?php foreach ($people as $r) echo social_person_li($r); ?>
        </ul>
    <?php elseif ($q !== ''): ?>
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-search" aria-hidden="true"></i></div>
            <div class="sf-empty__title">No one matches ‘<?= e($q) ?>’</div>
            <p>Check the spelling, or try just a first or last name.</p>
            <a class="sf-btn sf-btn--secondary" href="<?= e(route('search')) ?>" data-search-clear>Clear search</a>
        </div>
    <?php else: ?>
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-people" aria-hidden="true"></i></div>
            <div class="sf-empty__title">No suggestions right now</div>
            <p>You already follow everyone we could suggest. Type a name above to find someone specific.</p>
            <a class="sf-btn sf-btn--secondary" href="<?= e(route('feed')) ?>">Go to your feed</a>
        </div>
    <?php endif; ?>
    </div>
</section>

<?= social_script() ?>
<?php app_footer();
