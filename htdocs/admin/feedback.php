<?php
/**
 * admin/feedback.php — two inboxes:
 *   ?tab=feedback  (default) member ratings and reviews from the `feedback` table
 *   ?tab=messages  messages sent through the public contact form (`contact_messages`)
 * Any admin may read; only superadmin/editor may delete. Role is re-read from the DB.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_admin.php';

$loggedRole = require_admin();
$canDelete  = in_array($loggedRole, ['superadmin', 'editor'], true);

csrf_protect_post();

const FB_LIMIT = 200;

$tab = (($_GET['tab'] ?? '') === 'messages') ? 'messages' : 'feedback';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $what = post_str('delete', 20);
    $back = $what === 'message' ? route('admin_feedback', ['tab' => 'messages']) : route('admin_feedback');
    if (!$canDelete) {
        flash('error', 'Your role is read-only, so you cannot delete anything here. Ask an editor or superadmin.');
        redirect($back);
    }
    $id = post_int('id');
    if ($what === 'review') {
        $stmt = $id > 0 ? db_query('DELETE FROM feedback WHERE id = ?', [$id]) : null;
        $ok = $stmt && $stmt->affected_rows > 0;
        flash($ok ? 'success' : 'error', $ok ? 'Review deleted' : 'That review was already deleted. The list is up to date.');
    } elseif ($what === 'message') {
        try {
            $stmt = $id > 0 ? db_query('DELETE FROM contact_messages WHERE id = ?', [$id]) : null;
            $ok = $stmt && $stmt->affected_rows > 0;
            flash($ok ? 'success' : 'error', $ok ? 'Message deleted' : 'That message was already deleted. The list is up to date.');
        } catch (mysqli_sql_exception $e) {
            error_log('[SocialFlow] contact_messages delete failed: ' . $e->getMessage());
            flash('error', 'The contact messages table is missing, so nothing was deleted. Create it from database/schema.sql.');
        }
    } else {
        flash('error', 'Nothing was deleted because the request was incomplete. Reload the page and try again.');
    }
    redirect($back);
}

// ---------------------------------------------------------------- data
$fbCount = (int) (db_one('SELECT COUNT(*) AS c FROM feedback')['c'] ?? 0);
$fbAvg   = $fbCount ? (float) (db_one('SELECT AVG(rating) AS a FROM feedback')['a'] ?? 0) : 0.0;

$msgTableMissing = false;
$msgCount = 0;
try {
    $msgCount = (int) (db_one('SELECT COUNT(*) AS c FROM contact_messages')['c'] ?? 0);
} catch (mysqli_sql_exception $e) {
    $msgTableMissing = true;
    error_log('[SocialFlow] contact_messages unavailable: ' . $e->getMessage());
}

$rows = [];
if ($tab === 'feedback') {
    $rows = db_all('SELECT id, full_name, email, rating, review, created_at FROM feedback ORDER BY created_at DESC, id DESC LIMIT ' . FB_LIMIT);
} elseif (!$msgTableMissing) {
    try {
        $rows = db_all('SELECT id, name, email, subject, message, created_at FROM contact_messages ORDER BY created_at DESC, id DESC LIMIT ' . FB_LIMIT);
    } catch (mysqli_sql_exception $e) {
        $msgTableMissing = true;
        error_log('[SocialFlow] contact_messages unavailable: ' . $e->getMessage());
    }
}

function fb_when(?string $dt): string
{
    $ts = $dt ? strtotime($dt) : false;
    return $ts ? date('j M Y, H:i', $ts) : '';
}

function fb_iso(?string $dt): string
{
    $ts = $dt ? strtotime($dt) : false;
    return $ts ? date('c', $ts) : '';
}

/** A mailto: link only for a valid address (no header injection through the DB value). */
function fb_mailto(string $email, string $subject = ''): string
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return '';
    return 'mailto:' . rawurlencode($email) . ($subject !== '' ? '?subject=' . rawurlencode($subject) : '');
}

function fb_stars(int $n): string
{
    $n = max(0, min(5, $n));
    $out = '<span class="adb-stars" role="img" aria-label="' . $n . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<i class="bi ' . ($i <= $n ? 'bi-star-fill' : 'bi-star') . '" aria-hidden="true"></i>';
    }
    return $out . '</span>';
}

admin_header($tab === 'messages' ? 'Contact messages' : 'Feedback', 'feedback', [
    'description' => 'Member feedback and contact form messages.',
]);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Feedback and messages</h1>
        <p>Ratings from members, and messages people sent through the contact page.</p>
    </div>
</header>

<nav class="sf-tabs" aria-label="Inbox">
    <a href="<?= e(route('admin_feedback')) ?>"<?= $tab === 'feedback' ? ' aria-current="page"' : '' ?>>Feedback <span class="sf-badge"><?= $fbCount ?></span></a>
    <a href="<?= e(route('admin_feedback', ['tab' => 'messages'])) ?>"<?= $tab === 'messages' ? ' aria-current="page"' : '' ?>>Contact messages <?php if (!$msgTableMissing): ?><span class="sf-badge"><?= $msgCount ?></span><?php endif; ?></a>
</nav>

<?php if (!$canDelete): ?>
    <div class="sf-alert sf-alert--info"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><div>Your role is viewer, so you can read everything here but not delete it.</div></div>
<?php endif; ?>

<?php if ($tab === 'feedback'): ?>

    <?php if (!$rows): ?>
        <div class="sf-panel">
            <div class="sf-empty">
                <div class="sf-empty__icon"><i class="bi bi-star" aria-hidden="true"></i></div>
                <p class="sf-empty__title">No feedback yet</p>
                <p>Members rate <?= e(sf_site_name()) ?> from the Feedback page in their menu. New reviews show up here, newest first.</p>
                <a class="sf-btn sf-btn--primary" href="<?= e(route('feedback')) ?>">Open the feedback page</a>
            </div>
        </div>
    <?php else: ?>
        <p class="sf-small sf-muted adb-summary">
            Average rating <strong><?= e(number_format($fbAvg, 1)) ?></strong> out of 5 from <?= $fbCount ?> <?= $fbCount === 1 ? 'review' : 'reviews' ?>.
            <?php if ($fbCount > FB_LIMIT): ?>Showing the newest <?= FB_LIMIT ?>.<?php endif; ?>
        </p>
        <div class="sf-table-wrap">
            <table class="sf-table adb-fbtable">
                <thead>
                    <tr>
                        <th scope="col">Member</th>
                        <th scope="col">Rating</th>
                        <th scope="col">Review</th>
                        <th scope="col">Sent</th>
                        <?php if ($canDelete): ?><th scope="col" class="sf-actions"><span class="sf-visually-hidden">Actions</span></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): $mail = fb_mailto((string) $row['email'], 'Your feedback on ' . sf_site_name()); ?>
                    <tr>
                        <td>
                            <span class="adb-who">
                                <span class="adb-who__name"><?= e($row['full_name']) ?></span>
                                <?php if ($mail !== ''): ?>
                                    <a class="adb-who__sub" href="<?= e($mail) ?>"><?= e($row['email']) ?></a>
                                <?php else: ?>
                                    <span class="adb-who__sub">Account deleted</span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td><?= fb_stars((int) $row['rating']) ?></td>
                        <td class="adb-fbtable__text"><span class="sf-usertext"><?= nl2br(e($row['review'])) ?></span></td>
                        <td class="sf-muted adb-nowrap"><time datetime="<?= e(fb_iso($row['created_at'])) ?>"><?= e(fb_when($row['created_at'])) ?></time></td>
                        <?php if ($canDelete): ?>
                        <td class="sf-actions">
                            <form method="post" action="<?= e(route('admin_feedback')) ?>" class="adb-inline"
                                  data-sf-confirm="Delete this review from <?= e($row['full_name']) ?>? It cannot be undone." data-sf-confirm-label="Delete review">
                                <?= csrf_field() ?>
                                <input type="hidden" name="delete" value="review">
                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                <button type="submit" class="sf-btn sf-btn--danger sf-btn--sm">Delete review</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php elseif ($msgTableMissing): ?>

    <div class="sf-panel">
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-database-exclamation" aria-hidden="true"></i></div>
            <p class="sf-empty__title">The contact messages table is missing</p>
            <p>The database has no <code>contact_messages</code> table yet, so contact form messages cannot be saved or shown. Run the contact_messages part of database/schema.sql in phpMyAdmin, then reload this page.</p>
            <a class="sf-btn sf-btn--primary" href="<?= e(route('admin_feedback', ['tab' => 'messages'])) ?>">Reload page</a>
        </div>
    </div>

<?php elseif (!$rows): ?>

    <div class="sf-panel">
        <div class="sf-empty">
            <div class="sf-empty__icon"><i class="bi bi-envelope" aria-hidden="true"></i></div>
            <p class="sf-empty__title">No messages yet</p>
            <p>When someone writes in through the contact page, their message shows up here, newest first.</p>
            <a class="sf-btn sf-btn--primary" href="<?= e(route('contact')) ?>">Open the contact page</a>
        </div>
    </div>

<?php else: ?>

    <?php if ($msgCount > FB_LIMIT): ?><p class="sf-small sf-muted adb-summary">Showing the newest <?= FB_LIMIT ?> of <?= $msgCount ?> messages.</p><?php endif; ?>
    <ol class="adb-inbox">
        <?php foreach ($rows as $row): $mail = fb_mailto((string) $row['email'], 'Re: ' . $row['subject']); ?>
        <li class="adb-inbox__item">
            <div class="adb-inbox__head">
                <div class="adb-who">
                    <span class="adb-who__name"><?= e($row['name']) ?></span>
                    <?php if ($mail !== ''): ?>
                        <a class="adb-who__sub" href="<?= e(fb_mailto((string) $row['email'])) ?>"><?= e($row['email']) ?></a>
                    <?php else: ?>
                        <span class="adb-who__sub"><?= e($row['email']) ?></span>
                    <?php endif; ?>
                </div>
                <time class="sf-small sf-muted adb-nowrap" datetime="<?= e(fb_iso($row['created_at'])) ?>"><?= e(fb_when($row['created_at'])) ?></time>
            </div>
            <h2 class="adb-inbox__subject"><?= e($row['subject']) ?></h2>
            <p class="adb-inbox__body sf-usertext"><?= nl2br(e($row['message'])) ?></p>
            <div class="sf-btnrow">
                <?php if ($mail !== ''): ?>
                    <a class="sf-btn sf-btn--secondary sf-btn--sm" href="<?= e($mail) ?>"><i class="bi bi-reply" aria-hidden="true"></i>Reply by email</a>
                <?php endif; ?>
                <?php if ($canDelete): ?>
                <form method="post" action="<?= e(route('admin_feedback', ['tab' => 'messages'])) ?>" class="adb-inline"
                      data-sf-confirm="Delete the message from <?= e($row['name']) ?>? It cannot be undone." data-sf-confirm-label="Delete message">
                    <?= csrf_field() ?>
                    <input type="hidden" name="delete" value="message">
                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                    <button type="submit" class="sf-btn sf-btn--danger sf-btn--sm">Delete message</button>
                </form>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>

<?php endif; ?>
<?php admin_footer();
