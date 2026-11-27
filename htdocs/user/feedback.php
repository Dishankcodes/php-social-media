<?php
/**
 * user/feedback.php — send feedback (rating + review) and see what you sent before.
 */
require_once dirname(__DIR__) . '/includes/app.php';
require_once dirname(__DIR__) . '/includes/layout_app.php';

// Feedback is for logged-in users.
$uid = require_login();
csrf_protect_post();

$me = db_one('SELECT first_name, last_name, email FROM users WHERE id = ?', [$uid]) ?? [];
$accountName  = trim(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? ''));
$accountEmail = (string)($me['email'] ?? ($_SESSION['email'] ?? ''));

const FEEDBACK_RATING_WORDS = [1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very good', 5 => 'Excellent'];

$errors = [];   // field => message; '_form' for errors that are not about one field
$old = ['full_name' => $accountName, 'email' => $accountEmail, 'rating' => 0, 'review' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name   = post_str('full_name', 100);
    // Logged-in users always submit under their account email, so nobody can plant
    // feedback into another user's "previous feedback" list by typing their address.
    $email  = $accountEmail !== '' ? $accountEmail : post_str('email', 191);
    $rating = post_int('rating');
    $review = post_str('review', 2000);
    $old = ['full_name' => $name, 'email' => $email, 'rating' => $rating, 'review' => $review];

    if ($name === '') $errors['full_name'] = 'Your name is empty. Enter the name you want the team to see.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'That is not a valid email address. Check it, for example name@example.com.';
    if ($rating < 1 || $rating > 5) $errors['rating'] = 'No rating chosen. Pick from 1 to 5 stars.';
    if (mb_strlen($review) < 3) $errors['review'] = 'The review is too short. Write at least a few words.';
    if (!$errors && !rate_limit('feedback_submit', 5, 3600)) {
        $errors['_form'] = 'You sent feedback 5 times in the last hour. Try again later.';
    }

    if (!$errors) {
        try {
            db_query('INSERT INTO feedback (user_id, full_name, email, rating, review) VALUES (?, ?, ?, ?, ?)', [$uid, $name, $email, $rating, $review]);
            flash('success', 'Feedback sent');
            redirect(route('feedback')); // PRG: refreshing will not resubmit
        } catch (mysqli_sql_exception $ex) {
            error_log('[SocialFlow] feedback insert failed: ' . $ex->getMessage());
            $errors['_form'] = 'The server could not save your feedback. Your text is still below, so try sending it again in a few minutes.';
        }
    }
}

// The current user's own previous feedback (linked by account id, never by email, so a
// re-registered address cannot see a deleted account's reviews).
$myFeedback = db_all('SELECT full_name, rating, review, created_at FROM feedback WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 10', [$uid]);

/** aria-describedby / aria-invalid for a field with an error. */
function fb_invalid(array $errors, string $field, string $help = ''): string
{
    $ids = trim($help . (isset($errors[$field]) ? ' ' . $field . '_error' : ''));
    return ($ids !== '' ? ' aria-describedby="' . e($ids) . '"' : '') . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
}
function fb_error(array $errors, string $field): void
{
    if (isset($errors[$field])) {
        echo '<p class="sf-error" id="' . e($field) . '_error">' . e($errors[$field]) . '</p>';
    }
}

$curRating = (int)$old['rating'];

app_header('Feedback', 'feedback', [
    'msg_count_url' => route('messages', ['count' => 1]),
]);
?>
<header class="sf-pagehead">
    <div class="sf-pagehead__titles">
        <h1>Send feedback</h1>
        <p>Tell the team what works and what doesn't. Only the site team reads it.</p>
    </div>
</header>

<?php if ($errors): ?>
<div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle" aria-hidden="true"></i>
    <div><?= isset($errors['_form']) ? e($errors['_form']) : 'Your feedback was not sent. Fix the highlighted fields, then send it again.' ?></div>
</div>
<?php endif; ?>

<form class="sf-panel sf-feedback" id="feedbackForm" method="post" action="<?= e(route('feedback')) ?>" novalidate>
    <?= csrf_field() ?>

    <fieldset class="sf-fieldset sf-feedback__rating"<?= isset($errors['rating']) ? ' aria-describedby="rating_error"' : '' ?>>
        <legend class="sf-label" id="rating_legend">How would you rate <?= e(sf_site_name()) ?>?</legend>
        <div class="sf-stars">
<?php for ($i = 1; $i <= 5; $i++): ?>
            <label class="sf-stars__opt">
                <input type="radio" name="rating" value="<?= $i ?>"<?= $curRating === $i ? ' checked' : '' ?> required>
                <i class="bi bi-star-fill" aria-hidden="true"></i>
                <span class="sf-visually-hidden"><?= $i ?> star<?= $i > 1 ? 's' : '' ?>, <?= e(FEEDBACK_RATING_WORDS[$i]) ?></span>
            </label>
<?php endfor; ?>
            <span class="sf-stars__word sf-muted" id="ratingWord" aria-hidden="true"><?= $curRating ? e(FEEDBACK_RATING_WORDS[$curRating]) : 'Choose a rating' ?></span>
        </div>
        <?php fb_error($errors, 'rating'); ?>
    </fieldset>

    <div class="sf-field">
        <label class="sf-label" for="review">Your feedback</label>
        <textarea class="sf-textarea" id="review" name="review" rows="5" maxlength="2000" data-autogrow required
                  placeholder="What did you like? What got in your way?"<?= fb_invalid($errors, 'review', 'review_help') ?>><?= e($old['review']) ?></textarea>
        <p class="sf-help" id="review_help">Up to 2,000 characters.</p>
        <?php fb_error($errors, 'review'); ?>
    </div>

    <div class="sf-feedback__who">
        <div class="sf-field">
            <label class="sf-label" for="name">Name</label>
            <input type="text" class="sf-input" id="name" name="full_name" maxlength="100" autocomplete="name" required
                   value="<?= e($old['full_name']) ?>"<?= fb_invalid($errors, 'full_name') ?>>
            <?php fb_error($errors, 'full_name'); ?>
        </div>
        <div class="sf-field">
            <label class="sf-label" for="email">Email</label>
            <input type="email" class="sf-input" id="email" name="email" maxlength="191" required
                   value="<?= e($old['email']) ?>"<?= $accountEmail !== '' ? ' readonly' : '' ?><?= fb_invalid($errors, 'email', $accountEmail !== '' ? 'email_help' : '') ?>>
<?php if ($accountEmail !== ''): ?>
            <p class="sf-help" id="email_help">Your account email. Change it in Settings.</p>
<?php endif; ?>
            <?php fb_error($errors, 'email'); ?>
        </div>
    </div>

    <div class="sf-form-actions">
        <button type="submit" class="sf-btn sf-btn--primary">Send feedback</button>
    </div>
</form>

<h2 class="sf-section-title">Your previous feedback</h2>
<?php if ($myFeedback): ?>
<ol class="sf-feedback__list">
<?php foreach ($myFeedback as $fb):
    $st = max(0, min(5, (int)$fb['rating']));
    $ts = strtotime((string)$fb['created_at']) ?: time(); ?>
    <li class="sf-feedback__item">
        <div class="sf-feedback__head">
            <span class="sf-feedback__stars" role="img" aria-label="<?= $st ?> out of 5 stars">
                <?php for ($i = 1; $i <= 5; $i++): ?><i class="bi <?= $i <= $st ? 'bi-star-fill' : 'bi-star' ?>" aria-hidden="true"></i><?php endfor; ?>
            </span>
            <time class="sf-muted sf-small" datetime="<?= e(date('c', $ts)) ?>"><?= e(date('j M Y', $ts)) ?></time>
        </div>
        <p class="sf-usertext"><?= nl2br(e($fb['review'])) ?></p>
    </li>
<?php endforeach; ?>
</ol>
<?php else: ?>
<p class="sf-muted">Feedback you send will be listed here, newest first.</p>
<?php endif; ?>

<script>
(function () {
    'use strict';
    var words = <?= js(FEEDBACK_RATING_WORDS) ?>;
    var form = document.getElementById('feedbackForm');
    var word = document.getElementById('ratingWord');
    if (!form) return;
    form.addEventListener('change', function (ev) {
        if (ev.target.name === 'rating' && word) word.textContent = words[ev.target.value] || '';
    });
    // The server checks everything again; this only saves a round trip for a missing rating.
    form.addEventListener('submit', function (ev) {
        if (!form.querySelector('input[name="rating"]:checked')) {
            ev.preventDefault();
            SF.toast('No rating chosen. Pick from 1 to 5 stars.', 'error');
            var first = form.querySelector('input[name="rating"]');
            if (first) first.focus();
        }
    });
})();
</script>
<?php app_footer();
