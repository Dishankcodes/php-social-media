<?php
/**
 * social_lib.php — people helpers shared by user/profile.php, user/search.php and user/notifications.php.
 * Library, not a page (load after app.php):  require_once dirname(__DIR__) . '/includes/social_lib.php';
 *
 * The follow / unfollow endpoint lives in user/search.php (POST follow_action=1&user_id=ID),
 * every follow button points there through data-follow-url (see assets/js/social.js).
 */

if (!function_exists('route')) {
    require_once __DIR__ . '/app.php';
}

/** Users whose account is not usable are never listed, followed or shown. Alias must be "u". */
const SOCIAL_VISIBLE_SQL = "(u.status IS NULL OR u.status NOT IN ('blocked','suspended','banned','deleted'))";

function social_full_name(array $row): string
{
    $n = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    return $n !== '' ? $n : 'Unnamed member';
}

/** First ~$len characters of a bio on one line. */
function social_snippet(?string $text, int $len = 90): string
{
    $t = trim(preg_replace('/\s+/u', ' ', (string) $text));
    return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len - 1)) . '…' : $t;
}

/**
 * People search ($q !== '') or suggestions ($q === ''): people the viewer doesn't follow yet,
 * skipping private accounts. Rows: id, first_name, last_name, profile_pic, bio, is_following.
 */
function social_find_people(int $viewer, string $q, int $limit = 20): array
{
    $base = "SELECT u.id, u.first_name, u.last_name, up.profile_pic, up.bio,
                    (f.follower_id IS NOT NULL) AS is_following
               FROM users u
               LEFT JOIN user_profiles up ON up.user_id = u.id
               LEFT JOIN followers f ON f.following_id = u.id AND f.follower_id = ?
              WHERE u.id <> ? AND " . SOCIAL_VISIBLE_SQL;
    $limit = max(1, min(50, $limit));
    if ($q !== '') {
        // Escape LIKE wildcards so "%" or "_" do not match everything.
        $like = '%' . addcslashes($q, '\\%_') . '%';
        return db_all(
            $base . " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR CONCAT_WS(' ', u.first_name, u.last_name) LIKE ?)
                      ORDER BY u.first_name, u.last_name
                      LIMIT $limit",
            [$viewer, $viewer, $like, $like, $like]
        );
    }
    return db_all(
        $base . " AND f.follower_id IS NULL
                  AND NOT EXISTS (SELECT 1 FROM settings s WHERE s.user_id = u.id AND s.privacy_mode = 'private')
                  ORDER BY RAND()
                  LIMIT $limit",
        [$viewer, $viewer]
    );
}

/** JSON-safe shape of a person row (used by search.php?ajax=1). */
function social_person_json(array $r): array
{
    return [
        'id'           => (int) $r['id'],
        'first_name'   => (string) $r['first_name'],
        'last_name'    => (string) ($r['last_name'] ?? ''),
        'profile_pic'  => avatar_url($r['profile_pic'] ?? null),
        'bio'          => social_snippet($r['bio'] ?? ''),
        'is_following' => (bool) ($r['is_following'] ?? false),
        'profile_url'  => route('profile', ['id' => (int) $r['id']]),
        'message_url'  => route('messages', ['user' => (int) $r['id']]),
    ];
}

/** Follow / Following toggle button. assets/js/social.js handles the click. */
function social_follow_button(int $userId, bool $following, string $name, string $size = 'sm'): string
{
    $cls = 'sf-btn sf-btn--' . ($following ? 'secondary' : 'primary') . ($size === 'sm' ? ' sf-btn--sm' : '');
    return '<button type="button" class="' . $cls . '" data-follow="' . $userId . '"'
        . ' data-follow-url="' . e(route('search')) . '" data-follow-name="' . e($name) . '"'
        . ' aria-pressed="' . ($following ? 'true' : 'false') . '">'
        . ($following ? 'Following' : 'Follow') . '</button>';
}

/** One person row (<li>) for a .sf-list: avatar, name, bio snippet, Message + Follow. */
function social_person_li(array $r, bool $withMessage = true): string
{
    $id = (int) $r['id'];
    $name = social_full_name($r);
    $bio = social_snippet($r['bio'] ?? '');
    $profile = route('profile', ['id' => $id]);
    ob_start(); ?>
    <li class="sf-person">
        <a href="<?= e($profile) ?>" tabindex="-1" aria-hidden="true"><img class="sf-avatar sf-avatar--md" src="<?= e(avatar_url($r['profile_pic'] ?? null)) ?>" alt="" width="44" height="44" loading="lazy"></a>
        <div class="sf-list__main">
            <a class="sf-list__title sf-name" href="<?= e($profile) ?>"><?= e($name) ?></a>
            <span class="sf-list__sub"><?= $bio !== '' ? e($bio) : 'No bio yet' ?></span>
        </div>
        <div class="sf-person__actions">
            <?php if ($withMessage): ?>
            <a class="sf-btn sf-btn--quiet sf-btn--sm" href="<?= e(route('messages', ['user' => $id])) ?>" aria-label="Message <?= e($name) ?>"><i class="bi bi-chat" aria-hidden="true"></i><span class="sf-person__label">Message</span></a>
            <?php endif; ?>
            <?= social_follow_button($id, !empty($r['is_following']), $name) ?>
        </div>
    </li>
    <?php
    return (string) ob_get_clean();
}

/** Aside panel: "People you may know" (up to 3 suggestions), or nothing when there are none. */
function social_suggestions_panel(int $viewer): void
{
    $rows = social_find_people($viewer, '', 3);
    if (!$rows) {
        return;
    }
    ?>
    <section class="sf-panel" aria-labelledby="sf-suggest-title">
        <div class="sf-panel__head">
            <h2 class="sf-panel__title" id="sf-suggest-title">People you may know</h2>
            <a class="sf-small" href="<?= e(route('search')) ?>">See more</a>
        </div>
        <ul class="sf-list sf-people sf-people--compact">
            <?php foreach ($rows as $r) echo social_person_li($r, false); ?>
        </ul>
    </section>
    <?php
}

/** <script> tag for assets/js/social.js. Echo it just before app_footer(); it waits for SF itself. */
function social_script(): string
{
    return '<script src="' . e(asset('js/social.js')) . '" defer></script>';
}
