<?php
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';
require_once dirname(__DIR__) . '/includes/social_lib.php';
require_once dirname(__DIR__) . '/includes/feed_lib.php';

$user_id = require_login();
csrf_protect_post();

// Whose profile? No id (or your own id) = your profile.
$profile_id = get_int('id', $user_id);
if ($profile_id <= 0) {
    $profile_id = $user_id;
}
$is_own = $profile_id === $user_id;

/** May $viewer see $owner's posts and follower lists? (own, public account, or a follower) */
function profile_can_see(int $viewer, int $owner): bool
{
    if ($viewer === $owner) return true;
    $private = db_one("SELECT 1 AS x FROM settings WHERE user_id = ? AND privacy_mode = 'private' LIMIT 1", [$owner]);
    if (!$private) return true;
    return (bool) db_one('SELECT 1 AS x FROM followers WHERE follower_id = ? AND following_id = ? LIMIT 1', [$viewer, $owner]);
}

// ---------------------------------------------------------------- AJAX: followers / following list
// GET profile.php?ajax=followers|following[&id=N] -> {success, users:[{id, first_name, last_name, profile_pic, profile_url, message_url}]}
if (isset($_GET['ajax'])) {
    $type = $_GET['ajax'];
    if (!in_array($type, ['followers', 'following'], true)) {
        json_response(['success' => false, 'error' => 'Unknown list'], 400);
    }
    if (!$is_own) {
        $exists = db_one('SELECT u.id FROM users u WHERE u.id = ? AND ' . SOCIAL_VISIBLE_SQL, [$profile_id]);
        if (!$exists) {
            json_response(['success' => false, 'error' => 'This account is not available.'], 404);
        }
        if (!profile_can_see($user_id, $profile_id)) {
            json_response(['success' => false, 'error' => 'This account is private. Follow them to see who they follow and who follows them.'], 403);
        }
    }
    [$joinCol, $whereCol] = $type === 'followers' ? ['follower_id', 'following_id'] : ['following_id', 'follower_id'];
    $rows = db_all(
        "SELECT u.id, u.first_name, u.last_name, up.profile_pic
           FROM followers f
           JOIN users u ON u.id = f.$joinCol
           LEFT JOIN user_profiles up ON up.user_id = u.id
          WHERE f.$whereCol = ? AND " . SOCIAL_VISIBLE_SQL . "
          ORDER BY u.first_name, u.last_name
          LIMIT 500",
        [$profile_id]
    );
    $users = [];
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        $users[] = [
            'id'          => $id,
            'first_name'  => (string) $r['first_name'],
            'last_name'   => (string) ($r['last_name'] ?? ''),
            'profile_pic' => avatar_url($r['profile_pic'] ?? null),
            'profile_url' => route('profile', ['id' => $id]),
            'message_url' => $id === $user_id ? '' : route('messages', ['user' => $id]),
        ];
    }
    json_response(['success' => true, 'users' => $users]);
}

// ---------------------------------------------------------------- save own profile
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['saveProfile'])) {
    $me = db_one(
        'SELECT u.status, up.profile_pic, up.user_id AS profile_row
           FROM users u LEFT JOIN user_profiles up ON up.user_id = u.id
          WHERE u.id = ? LIMIT 1',
        [$user_id]
    );
    if (!$me) {
        logout_all();
        redirect(route('login'));
    }
    $back = route('profile', ['id' => $user_id, 'edit' => 1]);
    if ((string) $me['status'] === 'suspended') {
        flash('edit_error', 'Your account is suspended, so your profile cannot be changed. Contact the site team to restore it.');
        redirect($back);
    }

    $fullName = post_str('editName', 100);
    $newBio = post_str('editBio', 500);
    $_SESSION['profile_draft'] = ['name' => $fullName, 'bio' => $newBio];

    if ($fullName === '') {
        flash('edit_error', 'Your name is empty. Enter the name people know you by.');
        redirect($back);
    }

    $nameParts = preg_split('/\s+/u', $fullName, 2);
    $newFirstName = mb_substr($nameParts[0], 0, 50);
    $newLastName = isset($nameParts[1]) ? mb_substr($nameParts[1], 0, 50) : '';

    $profile_pic = $me['profile_pic'] ?? null;
    $newPic = $profile_pic;
    if (isset($_FILES['profilePic']) && is_array($_FILES['profilePic'])
        && ($_FILES['profilePic']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = save_upload($_FILES['profilePic'], 'profile', false);
        if (isset($up['error'])) {
            flash('edit_error', 'Nothing was saved because the photo was rejected. ' . $up['error'] . ' Choose another photo and save again.');
            redirect($back);
        }
        $newPic = $up['path'];
    }

    try {
        db_query('UPDATE users SET first_name = ?, last_name = ? WHERE id = ?', [$newFirstName, $newLastName, $user_id]);
        if ($me['profile_row'] !== null) {
            db_query('UPDATE user_profiles SET bio = ?, profile_pic = ? WHERE user_id = ?', [$newBio, $newPic, $user_id]);
        } else {
            db_query('INSERT INTO user_profiles (user_id, bio, profile_pic) VALUES (?, ?, ?)', [$user_id, $newBio, $newPic]);
        }
    } catch (Throwable $ex) {
        // Don't leave an orphaned upload behind if the DB write failed.
        if ($newPic !== $profile_pic) {
            delete_upload($newPic);
        }
        throw $ex;
    }

    // Remove the old picture file once the new one is saved.
    if ($newPic !== $profile_pic && $profile_pic) {
        delete_upload($profile_pic);
    }

    unset($_SESSION['profile_draft']);
    $_SESSION['username'] = trim($newFirstName . ' ' . $newLastName);
    flash('success', 'Profile saved');
    redirect(route('profile', ['id' => $user_id]));
}

// Any other POST is not a known action.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (is_ajax_request()) json_response(['success' => false, 'error' => 'Unknown action.'], 400);
    redirect(route('profile', ['id' => $profile_id]));
}

// ---------------------------------------------------------------- load the profile
$person = db_one(
    'SELECT u.id, u.first_name, u.last_name, u.status, u.created_at,
            up.bio, up.profile_pic, s.privacy_mode
       FROM users u
       LEFT JOIN user_profiles up ON up.user_id = u.id
       LEFT JOIN settings s ON s.user_id = u.id
      WHERE u.id = ?
      LIMIT 1',
    [$profile_id]
);
$hidden = !$person || (!$is_own && in_array(strtolower((string) $person['status']), ['blocked', 'suspended', 'banned', 'deleted'], true));

if ($hidden) {
    http_response_code(404);
    app_header('Profile not found', 'profile', ['msg_count_url' => route('messages', ['count' => 1]), 'aside' => function () use ($user_id) { social_suggestions_panel($user_id); }]);
    ?>
    <div class="sf-empty sf-empty--page">
        <div class="sf-empty__icon"><i class="bi bi-person-x" aria-hidden="true"></i></div>
        <h1 class="sf-empty__title">This profile isn’t available</h1>
        <p>The account may have been removed or suspended, or the link is wrong. Search for the person by name instead.</p>
        <a class="sf-btn sf-btn--primary" href="<?= e(route('search')) ?>">Search people</a>
    </div>
    <?= social_script() ?>
    <?php
    app_footer();
    exit;
}

$name = social_full_name($person);
$bio = trim((string) ($person['bio'] ?? ''));
$is_private = ($person['privacy_mode'] ?? '') === 'private';
$is_following = !$is_own && (bool) db_one('SELECT 1 AS x FROM followers WHERE follower_id = ? AND following_id = ? LIMIT 1', [$user_id, $profile_id]);
$can_see = $is_own || !$is_private || $is_following;
$suspended = $is_own && (string) $person['status'] === 'suspended';

$followers_count = (int) (db_one('SELECT COUNT(*) AS c FROM followers f JOIN users u ON u.id = f.follower_id WHERE f.following_id = ? AND ' . SOCIAL_VISIBLE_SQL, [$profile_id])['c'] ?? 0);
$following_count = (int) (db_one('SELECT COUNT(*) AS c FROM followers f JOIN users u ON u.id = f.following_id WHERE f.follower_id = ? AND ' . SOCIAL_VISIBLE_SQL, [$profile_id])['c'] ?? 0);
$post_count = (int) (db_one("SELECT COUNT(*) AS c FROM posts WHERE user_id = ? AND status = 'published'", [$profile_id])['c'] ?? 0);

$posts_page = min(10000, max(1, get_int('page', 1)));
$posts = [];
$has_more_posts = false;
if ($can_see) {
    // feed_fetch_posts() applies the same privacy rules again (own, public, or followed).
    $posts = feed_fetch_posts($user_id, ['author_id' => $profile_id, 'page' => $posts_page], $has_more_posts);
}

$joined = !empty($person['created_at']) ? date('F Y', strtotime((string) $person['created_at'])) : '';
$edit_error = $is_own ? flash('edit_error') : null;
$draft = $is_own && $edit_error !== null ? ($_SESSION['profile_draft'] ?? null) : null;
unset($_SESSION['profile_draft']);
$open_edit = $is_own && !$suspended && (isset($_GET['edit']) || $edit_error !== null);
$editName = $draft['name'] ?? $name;
$editBio = $draft['bio'] ?? $bio;

$ajax_url = fn(string $type) => route('profile', ['id' => $profile_id, 'ajax' => $type]);
$plural = fn(int $n, string $one, string $many) => $n === 1 ? $one : $many;

app_header($is_own ? 'Your profile' : $name, $is_own ? 'profile' : '', [
    'description' => $name . ' on ' . sf_site_name() . '.',
    'aside' => function () use ($user_id) { social_suggestions_panel($user_id); },
    'msg_count_url' => route('messages', ['count' => 1]),
]);
?>
<?php if ($suspended): ?>
<div class="sf-alert sf-alert--info" role="status"><i class="bi bi-info-circle" aria-hidden="true"></i>
    <div>Your account is suspended. You can look around, but you cannot change your profile.</div></div>
<?php endif; ?>

<header class="sf-profile" data-profile-id="<?= (int) $profile_id ?>"<?= $is_private && !$is_own ? ' data-reload-on-follow' : '' ?>>
    <img class="sf-avatar sf-avatar--xl sf-profile__photo" src="<?= e(avatar_url($person['profile_pic'] ?? null)) ?>" alt="<?= e($is_own ? 'Your profile photo' : 'Profile photo of ' . $name) ?>" width="112" height="112">
    <h1 class="sf-profile__name"><?= e($name) ?></h1>
    <div class="sf-profile__id">
        <?php if ($bio !== ''): ?>
            <p class="sf-profile__bio sf-usertext"><?= e($bio) ?></p>
        <?php elseif ($is_own): ?>
            <p class="sf-profile__bio sf-muted">You have not written a bio yet. Add a line so people know who you are.</p>
        <?php endif; ?>
        <ul class="sf-profile__meta">
            <?php if ($joined !== ''): ?><li><i class="bi bi-calendar3" aria-hidden="true"></i>Joined <?= e($joined) ?></li><?php endif; ?>
            <?php if ($is_private): ?><li><i class="bi bi-lock" aria-hidden="true"></i>Private account</li><?php endif; ?>
        </ul>
    </div>
    <div class="sf-profile__actions sf-btnrow">
        <?php if ($is_own): ?>
            <button type="button" class="sf-btn sf-btn--secondary" data-bs-toggle="modal" data-bs-target="#editProfileModal"<?= $suspended ? ' disabled' : '' ?>><i class="bi bi-pencil" aria-hidden="true"></i>Edit profile</button>
        <?php else: ?>
            <?= social_follow_button($profile_id, $is_following, $name, 'md') ?>
            <a class="sf-btn sf-btn--secondary" href="<?= e(route('messages', ['user' => $profile_id])) ?>"><i class="bi bi-chat" aria-hidden="true"></i>Message</a>
        <?php endif; ?>
    </div>
    <ul class="sf-profile__counts">
        <li><span class="sf-profile__num"><?= $post_count ?></span> <?= $plural($post_count, 'post', 'posts') ?></li>
        <li>
            <?php if ($can_see): ?>
            <button type="button" class="sf-profile__count" data-people-url="<?= e($ajax_url('followers')) ?>" data-people-title="<?= e($is_own ? 'Your followers' : 'Followers of ' . $name) ?>" data-people-empty="<?= e($is_own ? 'No one follows you yet. Share a post or two and people will find you.' : 'No one follows ' . $name . ' yet.') ?>">
                <span class="sf-profile__num" data-followers-count><?= $followers_count ?></span> <span data-followers-word><?= $plural($followers_count, 'follower', 'followers') ?></span>
            </button>
            <?php else: ?>
            <span class="sf-profile__num" data-followers-count><?= $followers_count ?></span> <span data-followers-word><?= $plural($followers_count, 'follower', 'followers') ?></span>
            <?php endif; ?>
        </li>
        <li>
            <?php if ($can_see): ?>
            <button type="button" class="sf-profile__count" data-people-url="<?= e($ajax_url('following')) ?>" data-people-title="<?= e($is_own ? 'People you follow' : 'People ' . $name . ' follows') ?>" data-people-empty="<?= e($is_own ? 'You do not follow anyone yet. Use Search to find people you know.' : $name . ' does not follow anyone yet.') ?>">
                <span class="sf-profile__num"><?= $following_count ?></span> following
            </button>
            <?php else: ?>
            <span class="sf-profile__num"><?= $following_count ?></span> following
            <?php endif; ?>
        </li>
    </ul>
</header>

<h2 class="sf-section-title"><?= $is_own ? 'Your posts' : 'Posts' ?></h2>
<?php if (!$can_see): ?>
    <div class="sf-empty">
        <div class="sf-empty__icon"><i class="bi bi-lock" aria-hidden="true"></i></div>
        <div class="sf-empty__title">This account is private.</div>
        <p>Follow to see their posts.</p>
        <?= social_follow_button($profile_id, false, $name, 'md') ?>
    </div>
<?php elseif (!$posts && $posts_page > 1): ?>
    <div class="sf-empty">
        <div class="sf-empty__icon"><i class="bi bi-clock-history" aria-hidden="true"></i></div>
        <div class="sf-empty__title">No older posts</div>
        <p>You have reached the first post on this profile.</p>
        <a class="sf-btn sf-btn--secondary" href="<?= e(route('profile', ['id' => $profile_id])) ?>">Back to the latest posts</a>
    </div>
<?php elseif (!$posts): ?>
    <div class="sf-empty">
        <div class="sf-empty__icon"><i class="bi bi-pencil-square" aria-hidden="true"></i></div>
        <?php if ($is_own): ?>
            <div class="sf-empty__title">You have not posted yet</div>
            <p>Share what you are working on, a photo or a question. It shows up here and in your followers’ feeds.</p>
            <a class="sf-btn sf-btn--primary" href="<?= e(route('post', ['new' => 1])) ?>">Write a post</a>
        <?php else: ?>
            <div class="sf-empty__title"><?= e($name) ?> has not posted yet</div>
            <p>Send them a message to say hello while you wait.</p>
            <a class="sf-btn sf-btn--secondary" href="<?= e(route('messages', ['user' => $profile_id])) ?>">Message <?= e($person['first_name']) ?></a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ol class="sf-thread">
        <?php foreach ($posts as $p) echo feed_render_post($p, $user_id); ?>
    </ol>
    <?php if ($posts_page > 1 || $has_more_posts): ?>
    <nav class="sf-btnrow sf-profile__more" aria-label="More posts">
        <?php if ($posts_page > 1): ?><a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('profile', $posts_page > 2 ? ['id' => $profile_id, 'page' => $posts_page - 1] : ['id' => $profile_id])) ?>">Newer posts</a><?php endif; ?>
        <?php if ($has_more_posts): ?><a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e(route('profile', ['id' => $profile_id, 'page' => $posts_page + 1])) ?>">Older posts</a><?php endif; ?>
    </nav>
    <?php endif; ?>
<?php endif; ?>

<!-- Followers / following -->
<div class="modal fade" id="sf-people-modal" tabindex="-1" aria-labelledby="sf-people-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sf-people-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="sf-people-title">People</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"></div>
        </div>
    </div>
</div>

<?php if ($is_own && !$suspended): ?>
<!-- Edit profile -->
<div class="modal fade" id="editProfileModal" tabindex="-1" aria-labelledby="editProfileTitle" aria-hidden="true"<?= $open_edit ? ' data-sf-open' : '' ?>>
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="<?= e(route('profile')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h2 class="modal-title" id="editProfileTitle">Edit profile</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <?php if ($edit_error): ?>
                <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><div><?= e($edit_error) ?></div></div>
                <?php endif; ?>
                <div class="sf-field sf-photo-field">
                    <img class="sf-avatar sf-avatar--lg" src="<?= e(avatar_url($person['profile_pic'] ?? null)) ?>" alt="" width="64" height="64" data-photo-preview>
                    <div class="sf-grow">
                        <label class="sf-label" for="profilePic">Profile photo</label>
                        <input class="sf-input sf-input--file" type="file" id="profilePic" name="profilePic" accept="image/jpeg,image/png,image/gif,image/webp" data-photo-input aria-describedby="profilePicHelp">
                        <p class="sf-help" id="profilePicHelp">JPG, PNG, GIF or WEBP, up to <?= (int) round(UPLOAD_MAX_BYTES / 1048576) ?> MB. Leave empty to keep your current photo.</p>
                    </div>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="editName">Name</label>
                    <input class="sf-input" type="text" id="editName" name="editName" required maxlength="100" autocomplete="name"
                           value="<?= e($editName) ?>" aria-describedby="editNameHelp"<?= $edit_error && trim((string) $editName) === '' ? ' aria-invalid="true"' : '' ?>>
                    <p class="sf-help" id="editNameHelp">Shown on your posts and profile.</p>
                </div>
                <div class="sf-field">
                    <label class="sf-label" for="editBio">Bio</label>
                    <textarea class="sf-textarea" id="editBio" name="editBio" maxlength="500" rows="3" data-autogrow aria-describedby="editBioHelp"><?= e($editBio) ?></textarea>
                    <p class="sf-help" id="editBioHelp">A line or two about you, up to 500 characters.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="sf-btn sf-btn--quiet" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="saveProfile" value="1" class="sf-btn sf-btn--primary">Save profile</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?= social_script() ?>
<?php if ($posts) echo feed_client_script(); ?>
<?php app_footer();
