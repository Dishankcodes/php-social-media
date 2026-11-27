<?php
// contact.php — public contact page with a working contact form.
// Messages are stored in the contact_messages table (see database/schema.sql) and,
// when SMTP and CONTACT_EMAIL are configured, also emailed to the site owner.
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/public_layout.php';

const CONTACT_LIMITS = [
    'name'    => [2, 100],
    'email'   => [3, 191],
    'subject' => [3, 150],
    'message' => [10, 5000],
];

/** Read a POST field, keeping one extra character so over-long input can be reported instead of cut. */
function contact_field(string $key, bool $singleLine = true): string
{
    $v = post_str($key, CONTACT_LIMITS[$key][1] + 1);
    if ($singleLine) {
        $v = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '');
    } else {
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    }
    return $v;
}

/** Field errors keyed by field name; 'form' holds problems that are not about one field. */
$errors = [];
$old = ['name' => '', 'email' => (string) ($_SESSION['email'] ?? ''), 'subject' => '', 'message' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();

    // Honeypot: real people never see this field. If it is filled in, act as if the
    // message was sent so the bot learns nothing, but store and send nothing.
    $trap = $_POST['website'] ?? '';
    if (!is_string($trap) || trim($trap) !== '') {
        flash('success', 'Message sent');
        redirect(route('contact'));
    }

    $old = [
        'name'    => contact_field('name'),
        'email'   => contact_field('email'),
        'subject' => contact_field('subject'),
        'message' => contact_field('message', false),
    ];

    $labels = ['name' => 'your name', 'subject' => 'a subject', 'message' => 'your message'];
    foreach ($labels as $key => $label) {
        [$min, $max] = CONTACT_LIMITS[$key];
        $len = mb_strlen(trim($old[$key]));
        if ($len < $min) {
            $errors[$key] = 'Enter ' . $label . ' (at least ' . $min . ' characters).';
        } elseif ($len > $max) {
            $errors[$key] = 'This is ' . number_format($len) . ' characters long. Shorten it to ' . number_format($max) . ' or fewer.';
        }
    }
    if (mb_strlen($old['email']) > CONTACT_LIMITS['email'][1] || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a full email address, like name@example.com, so the reply can reach you.';
    }

    if (!$errors && !rate_limit('contact', 3, 3600)) {
        $errors['form'] = 'You have already sent 3 messages in the last hour. Try again in an hour; your text is kept in the form below.';
    }

    if (!$errors) {
        $name    = trim($old['name']);
        $email   = $old['email'];
        $subject = trim($old['subject']);
        $message = trim($old['message']);
        $ip      = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

        $saved = false;
        try {
            db_query(
                'INSERT INTO contact_messages (name, email, subject, message, ip) VALUES (?, ?, ?, ?, ?)',
                [$name, $email, $subject, $message, $ip]
            );
            $saved = true;
        } catch (mysqli_sql_exception $ex) {
            error_log('[SocialFlow] contact insert failed: ' . $ex->getMessage());
        }

        $mailed = false;
        if (CONTACT_EMAIL !== '') {
            require_once __DIR__ . '/includes/mail_helper.php';
            if (mail_configured()) {
                $siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
                $html = '<p><strong>New message from the ' . e($siteName) . ' contact form</strong></p>'
                    . '<p><strong>Name:</strong> ' . e($name) . '<br>'
                    . '<strong>Email:</strong> ' . e($email) . '<br>'
                    . '<strong>Subject:</strong> ' . e($subject) . '</p>'
                    . '<p>' . nl2br(e($message)) . '</p>';
                $text = "New message from the {$siteName} contact form\n\n"
                    . "Name: {$name}\nEmail: {$email}\nSubject: {$subject}\n\n{$message}";
                $mailed = send_mail(CONTACT_EMAIL, '[' . $siteName . ' contact] ' . mb_substr($subject, 0, 120), $html, $text);
            }
        }

        if ($saved || $mailed) {
            flash('success', 'Message sent');
            flash('contact_success', 'Thanks, ' . $name . '. The owner will reply to ' . $email . ' after reading it, usually within a few days.');
            redirect(route('contact')); // PRG: a refresh will not send it again
        }
        $errors['form'] = 'Your message was not sent because the server could not save it. Try again in a few minutes'
            . (SITE_REPO_URL !== '' ? ', or open an issue on GitHub.' : '.');
    }
}

$success = flash('contact_success');
$issuesUrl = SITE_REPO_URL !== '' ? rtrim(SITE_REPO_URL, '/') . '/issues' : '';

/** Attributes for an input: aria-invalid and aria-describedby pointing at its help and error text. */
$fieldAttrs = static function (string $key, string $helpId = '') use ($errors): string {
    $ids = array_filter([$helpId, isset($errors[$key]) ? 'c-' . $key . '-err' : '']);
    $out = $ids ? ' aria-describedby="' . e(implode(' ', $ids)) . '"' : '';
    return $out . (isset($errors[$key]) ? ' aria-invalid="true"' : '');
};
$fieldError = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<p class="sf-error" id="c-' . e($key) . '-err">' . e($errors[$key]) . '</p>' : '';
};

public_header(
    'Contact',
    'contact',
    'How to contact the developer of SocialFlow, an open-source student project: report a bug, ask a question or send a message.'
);
?>

<section class="pub-page-head">
    <div class="container pub-container">
        <h1>Contact</h1>
        <p class="pub-lead">
            Questions, bug reports and suggestions are welcome. SocialFlow is run by one
            person<?php if (SITE_OWNER !== ''): ?>, <?= e(SITE_OWNER) ?>,<?php endif; ?> as a student project,
            so replies are usually sent within a few days rather than minutes.
        </p>
    </div>
</section>

<section class="pub-section">
    <div class="container pub-container">
        <div class="pub-grid-2 align-items-start">
            <div>
                <h2 class="h4">Ways to get in touch</h2>
                <dl class="pub-facts mt-3">
                    <?php if ($issuesUrl !== ''): ?>
                        <dt>Bugs and ideas</dt>
                        <dd><a href="<?= e($issuesUrl) ?>" rel="noopener" target="_blank">Open an issue on GitHub</a>. This is the best place for bug reports and feature ideas, because anyone can follow the progress.</dd>
                    <?php endif; ?>
                    <?php if (CONTACT_EMAIL !== ''): ?>
                        <dt>Email</dt>
                        <dd><a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a></dd>
                    <?php endif; ?>
                    <dt>Contact form</dt>
                    <dd>Use the form on this page for anything else, including privacy and account questions.</dd>
                    <?php if (SITE_OWNER !== ''): ?>
                        <dt>Built by</dt>
                        <dd>
                            <?php if (SITE_OWNER_URL !== ''): ?>
                                <a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a>
                            <?php else: ?>
                                <?= e(SITE_OWNER) ?>
                            <?php endif; ?>
                        </dd>
                    <?php endif; ?>
                </dl>

                <div class="pub-callout">
                    <i class="bi bi-shield-lock" aria-hidden="true"></i>
                    <div>
                        <p><strong>Never send your password.</strong> Nobody from SocialFlow will ever ask for it, by email, message or this form.
                        If you cannot log in, use <a href="<?= e(route('forgot')) ?>">Forgot password</a> on the login page.</p>
                    </div>
                </div>

                <div class="pub-callout">
                    <i class="bi bi-person-x" aria-hidden="true"></i>
                    <div>
                        <p>Want to delete your account? You can do it yourself: log in, open Settings and choose Delete account.
                        The <a href="<?= e(route('help')) ?>#delete">help centre</a> has the steps, and the <a href="<?= e(route('privacy')) ?>">privacy policy</a> explains what is removed.</p>
                    </div>
                </div>
            </div>

            <div class="pub-formpanel">
                <h2 class="h4" id="form-title">Send a message</h2>
                <p>All fields are required. Only the site owner reads your message.</p>

                <?php if ($success): ?>
                    <div class="sf-alert sf-alert--ok" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div><strong>Message sent.</strong><?= e($success) ?></div></div>
                <?php endif; ?>
                <?php if (isset($errors['form'])): ?>
                    <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div><?= e($errors['form']) ?></div></div>
                <?php elseif ($errors): ?>
                    <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div>Your message was not sent. Fix the <?= count($errors) === 1 ? 'field' : count($errors) . ' fields' ?> marked below, then send it again.</div></div>
                <?php endif; ?>

                <form method="post" action="<?= e(route('contact')) ?>" aria-labelledby="form-title" novalidate>
                    <?= csrf_field() ?>

                    <div class="sf-hp" aria-hidden="true">
                        <label for="c-website">Leave this field empty</label>
                        <input type="text" id="c-website" name="website" value="" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="sf-field">
                        <label class="sf-label" for="c-name">Your name</label>
                        <input class="sf-input" type="text" id="c-name" name="name" autocomplete="name"
                               minlength="<?= CONTACT_LIMITS['name'][0] ?>" maxlength="<?= CONTACT_LIMITS['name'][1] ?>"
                               value="<?= e($old['name']) ?>" required<?= $fieldAttrs('name') ?>>
                        <?= $fieldError('name') ?>
                    </div>

                    <div class="sf-field">
                        <label class="sf-label" for="c-email">Your email</label>
                        <input class="sf-input" type="email" id="c-email" name="email" autocomplete="email"
                               maxlength="<?= CONTACT_LIMITS['email'][1] ?>" value="<?= e($old['email']) ?>"
                               required<?= $fieldAttrs('email', 'c-email-help') ?>>
                        <p class="sf-help" id="c-email-help">Used only to reply to you.</p>
                        <?= $fieldError('email') ?>
                    </div>

                    <div class="sf-field">
                        <label class="sf-label" for="c-subject">Subject</label>
                        <input class="sf-input" type="text" id="c-subject" name="subject"
                               minlength="<?= CONTACT_LIMITS['subject'][0] ?>" maxlength="<?= CONTACT_LIMITS['subject'][1] ?>"
                               value="<?= e($old['subject']) ?>" required<?= $fieldAttrs('subject') ?>>
                        <?= $fieldError('subject') ?>
                    </div>

                    <div class="sf-field">
                        <label class="sf-label" for="c-message">Message</label>
                        <textarea class="sf-textarea" id="c-message" name="message" rows="6" data-autogrow
                                  minlength="<?= CONTACT_LIMITS['message'][0] ?>" maxlength="<?= CONTACT_LIMITS['message'][1] ?>"
                                  required<?= $fieldAttrs('message', 'c-message-help') ?>><?= e($old['message']) ?></textarea>
                        <p class="sf-help" id="c-message-help">Between <?= CONTACT_LIMITS['message'][0] ?> and <?= number_format(CONTACT_LIMITS['message'][1]) ?> characters.</p>
                        <?= $fieldError('message') ?>
                    </div>

                    <p class="sf-help">
                        Sending this form stores your name, email and message so the owner can reply.
                        See the <a href="<?= e(route('privacy')) ?>">privacy policy</a>.
                    </p>

                    <div class="sf-form-actions">
                        <button class="sf-btn sf-btn--primary" type="submit">
                            <i class="bi bi-send" aria-hidden="true"></i>Send message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>

<?php public_footer(); ?>
