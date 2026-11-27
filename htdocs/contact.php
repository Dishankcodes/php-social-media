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

$errors = [];
$old = ['name' => '', 'email' => (string) ($_SESSION['email'] ?? ''), 'subject' => '', 'message' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();

    // Honeypot: real people never see this field. If it is filled in, act as if the
    // message was sent so the bot learns nothing, but store and send nothing.
    $trap = $_POST['website'] ?? '';
    if (!is_string($trap) || trim($trap) !== '') {
        flash('contact_success', 'Thank you. Your message has been sent.');
        redirect('contact.php');
    }

    $old = [
        'name'    => contact_field('name'),
        'email'   => contact_field('email'),
        'subject' => contact_field('subject'),
        'message' => contact_field('message', false),
    ];

    $labels = ['name' => 'Your name', 'subject' => 'Subject', 'message' => 'Message'];
    foreach ($labels as $key => $label) {
        [$min, $max] = CONTACT_LIMITS[$key];
        $len = mb_strlen(trim($old[$key]));
        if ($len < $min) {
            $errors[] = "{$label} must be at least {$min} characters.";
        } elseif ($len > $max) {
            $errors[] = "{$label} can be at most {$max} characters.";
        }
    }
    if (mb_strlen($old['email']) > CONTACT_LIMITS['email'][1] || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address so we can reply.';
    }

    if (!$errors && !rate_limit('contact', 3, 3600)) {
        $errors[] = 'You have sent several messages in the last hour. Please wait a while before sending another one.';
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
            flash('contact_success', 'Thank you, ' . $name . '. Your message has been sent. You will get a reply at ' . $email . ' when the owner has read it.');
            redirect('contact.php'); // PRG: a refresh will not send it again
        }
        $errors[] = 'Sorry, your message could not be saved right now. Please try again later'
            . (SITE_REPO_URL !== '' ? ' or open an issue on GitHub.' : '.');
    }
}

$success = flash('contact_success');
$issuesUrl = SITE_REPO_URL !== '' ? rtrim(SITE_REPO_URL, '/') . '/issues' : '';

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
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <div>
                        <p><strong>Never send your password.</strong> Nobody from SocialFlow will ever ask for it, by email, message or this form.
                        If you cannot log in, use <a href="forget.php">Forgot password</a> on the login page.</p>
                    </div>
                </div>

                <div class="pub-callout">
                    <i class="bi bi-person-x" aria-hidden="true"></i>
                    <div>
                        <p>Want to delete your account? You can do it yourself: log in, open Settings and choose Delete account.
                        The <a href="help.php">Help page</a> has the steps, and the <a href="privacy.php">Privacy Policy</a> explains what is removed.</p>
                    </div>
                </div>
            </div>

            <div class="pub-card">
                <h2 class="h4" id="form-title">Send a message</h2>
                <p>All fields are required. Your message is only read by the site owner.</p>

                <?php if ($success): ?>
                    <div class="alert alert-success" role="status"><?= e($success) ?></div>
                <?php endif; ?>
                <?php if ($errors): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form class="pub-form" method="post" action="contact.php" aria-labelledby="form-title">
                    <?= csrf_field() ?>

                    <div class="pub-hp" aria-hidden="true">
                        <label for="c-website">Leave this field empty</label>
                        <input type="text" id="c-website" name="website" value="" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="c-name">Your name</label>
                        <input class="form-control" type="text" id="c-name" name="name" autocomplete="name"
                               minlength="<?= CONTACT_LIMITS['name'][0] ?>" maxlength="<?= CONTACT_LIMITS['name'][1] ?>"
                               value="<?= e($old['name']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="c-email">Your email</label>
                        <input class="form-control" type="email" id="c-email" name="email" autocomplete="email"
                               maxlength="<?= CONTACT_LIMITS['email'][1] ?>" value="<?= e($old['email']) ?>"
                               aria-describedby="c-email-help" required>
                        <div class="form-text" id="c-email-help">Used only to reply to you.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="c-subject">Subject</label>
                        <input class="form-control" type="text" id="c-subject" name="subject"
                               minlength="<?= CONTACT_LIMITS['subject'][0] ?>" maxlength="<?= CONTACT_LIMITS['subject'][1] ?>"
                               value="<?= e($old['subject']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="c-message">Message</label>
                        <textarea class="form-control" id="c-message" name="message" rows="6"
                                  minlength="<?= CONTACT_LIMITS['message'][0] ?>" maxlength="<?= CONTACT_LIMITS['message'][1] ?>"
                                  aria-describedby="c-message-help" required><?= e($old['message']) ?></textarea>
                        <div class="form-text" id="c-message-help">Between <?= CONTACT_LIMITS['message'][0] ?> and <?= number_format(CONTACT_LIMITS['message'][1]) ?> characters.</div>
                    </div>

                    <p class="form-text">
                        By sending this form you agree that your name, email and message are stored so the owner can reply.
                        See the <a href="privacy.php">Privacy Policy</a>.
                    </p>

                    <button class="btn pub-btn pub-btn-primary" type="submit">
                        <i class="bi bi-send" aria-hidden="true"></i> Send message
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php public_footer(); ?>
