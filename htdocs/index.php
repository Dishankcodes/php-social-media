<?php
// index.php — public home page. Logged-in users go straight to their feed, admins to the dashboard.
require_once __DIR__ . '/includes/app.php';

if (current_user_id()) {
    redirect('feed.php');
}
if (!empty($_SESSION['admin_id']) || !empty($_SESSION['adminname'])) {
    redirect('admin_dashboard.php');
}

require_once __DIR__ . '/includes/public_layout.php';

public_header(
    'A small, open-source social network',
    'home',
    'SocialFlow is an open-source social network built with PHP and MySQL as a student portfolio project. Share posts, follow people and send direct messages.'
);

$features = [
    ['bi-images', 'Posts with photos and video', 'Write a post and attach an image or a short video. Delete it later whenever you like.'],
    ['bi-heart', 'Likes and comments', 'React to posts and reply in the comments. The author is notified when you do.'],
    ['bi-person-plus', 'Follow people', 'Follow the accounts you care about. Your feed shows public posts, posts from private accounts you follow, and your own, newest first.'],
    ['bi-chat-dots', 'Direct messages', 'Have one-to-one conversations with other members, separate from public posts.'],
    ['bi-bell', 'Notifications', 'See new followers, likes, comments and messages in one place.'],
    ['bi-shield-lock', 'Privacy controls', 'Make your account private so only your followers see your posts.'],
    ['bi-flag', 'Admin moderation', 'Site admins, with separate roles and permissions, can review and remove posts and accounts that break the rules.'],
];
?>

<section class="pub-hero" aria-labelledby="hero-title">
    <div class="container pub-container">
        <div class="pub-hero-grid">
            <div>
                <h1 id="hero-title">Share posts, follow people and chat in one calm place.</h1>
                <p class="pub-lead">
                    SocialFlow is a small social network you can join for free. It is an open-source
                    portfolio project built with PHP and MySQL<?php if (SITE_OWNER !== ''): ?> by <?= e(SITE_OWNER) ?><?php endif; ?>, and every line of its code is public.
                </p>
                <div class="pub-hero-actions">
                    <a class="btn pub-btn pub-btn-primary pub-btn-lg" href="register.php">Create a free account</a>
                    <a class="btn pub-btn pub-btn-ghost pub-btn-lg" href="#features">See features</a>
                </div>
                <?php if (SITE_REPO_URL !== ''): ?>
                    <p class="pub-hero-note">
                        <i class="bi bi-github" aria-hidden="true"></i>
                        <span>Curious how it works? <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">View the source code on GitHub</a>.</span>
                    </p>
                <?php endif; ?>
            </div>

            <div class="pub-mock" aria-hidden="true">
                <div class="pub-mock-post">
                    <div class="pub-mock-head">
                        <span class="pub-avatar pub-avatar-a">AM</span>
                        <div>
                            <div class="pub-mock-name">Example member</div>
                            <div class="pub-mock-time">Sample post</div>
                        </div>
                    </div>
                    <p class="pub-mock-text">Weekend walk by the hills. The light was perfect today.</p>
                    <div class="pub-mock-photo"></div>
                    <div class="pub-mock-actions">
                        <span class="liked"><i class="bi bi-heart-fill"></i> Like</span>
                        <span><i class="bi bi-chat"></i> Comment</span>
                    </div>
                </div>
                <div class="pub-mock-post">
                    <div class="pub-mock-head">
                        <span class="pub-avatar pub-avatar-b">RK</span>
                        <div>
                            <div class="pub-mock-name">Another member</div>
                            <div class="pub-mock-time">Commented on the post</div>
                        </div>
                    </div>
                    <p class="pub-mock-text mb-0">Lovely view. Where was this taken?</p>
                </div>
                <div class="pub-mock-post">
                    <div class="pub-mock-head">
                        <span class="pub-avatar pub-avatar-c">JS</span>
                        <div>
                            <div class="pub-mock-name">Direct message</div>
                            <div class="pub-mock-time">Private conversation</div>
                        </div>
                    </div>
                    <div class="pub-mock-msg">
                        <span class="pub-bubble pub-bubble-in">Are you joining the study group tomorrow?</span>
                        <span class="pub-bubble pub-bubble-out">Yes, see you at 10.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="pub-section pub-section-alt" id="features" aria-labelledby="features-title">
    <div class="container pub-container">
        <div class="pub-section-head">
            <h2 id="features-title">What you can do on SocialFlow</h2>
            <p>The everyday parts of a social network, kept simple and without ads.</p>
        </div>
        <div class="pub-grid">
            <?php foreach ($features as $i => [$icon, $title, $text]): ?>
                <div class="pub-card<?= $i === count($features) - 1 ? ' pub-card-wide' : '' ?>">
                    <div class="pub-feature-icon"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i></div>
                    <div>
                        <h3><?= e($title) ?></h3>
                        <p><?= e($text) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="pub-section" aria-labelledby="how-title">
    <div class="container pub-container">
        <div class="pub-section-head">
            <h2 id="how-title">How it works</h2>
            <p>Getting started takes a couple of minutes.</p>
        </div>
        <ol class="pub-steps">
            <li>
                <h3>Create your account</h3>
                <p>Sign up with your name, an email address, a phone number and a password of your choice.</p>
            </li>
            <li>
                <h3>Set up your profile</h3>
                <p>Add a photo and a short bio, and choose whether your account is public or private.</p>
            </li>
            <li>
                <h3>Post and connect</h3>
                <p>Share your first post, follow a few people and start a conversation.</p>
            </li>
        </ol>
    </div>
</section>

<section class="pub-section pub-section-alt" aria-labelledby="data-title">
    <div class="container pub-container">
        <div class="pub-grid-2 align-items-start">
            <div>
                <h2 id="data-title">Built with care for your data</h2>
                <p class="pub-lead mt-3">
                    This is a personal project, not a company, so there is nothing to sell. Here is
                    plainly what the site does to protect your account.
                </p>
                <p><a href="privacy.php">Read the full Privacy Policy</a></p>
            </div>
            <ul class="pub-checks">
                <li><i class="bi bi-key" aria-hidden="true"></i><div><strong>Passwords are hashed with bcrypt</strong><span>They are never stored in plain text, and nobody can read them, including the site owner.</span></div></li>
                <li><i class="bi bi-lock" aria-hidden="true"></i><div><strong>Encrypted connection</strong><span>Pages are served over HTTPS, so data between your browser and the site is encrypted.</span></div></li>
                <li><i class="bi bi-shield-check" aria-hidden="true"></i><div><strong>Protection against forged requests</strong><span>Every form and action checks a CSRF token, so other websites cannot act on your behalf.</span></div></li>
                <li><i class="bi bi-eye-slash" aria-hidden="true"></i><div><strong>No ads, no tracking, no selling data</strong><span>There are no advertising or analytics scripts, and your information is never sold or shared for marketing.</span></div></li>
                <li><i class="bi bi-trash3" aria-hidden="true"></i><div><strong>Delete your account at any time</strong><span>You can remove your account yourself from Settings.</span></div></li>
            </ul>
        </div>
    </div>
</section>

<section class="pub-section" aria-labelledby="tech-title">
    <div class="container pub-container">
        <div class="pub-grid-2 align-items-center">
            <div>
                <h2 id="tech-title">Built with</h2>
                <p class="pub-muted mt-3">Standard, well-known open-source tools. No external services are needed to run it.</p>
                <ul class="pub-tech">
                    <li><i class="bi bi-filetype-php" aria-hidden="true"></i>PHP 8</li>
                    <li><i class="bi bi-database" aria-hidden="true"></i>MySQL</li>
                    <li><i class="bi bi-bootstrap" aria-hidden="true"></i>Bootstrap 5</li>
                    <li><i class="bi bi-envelope" aria-hidden="true"></i>PHPMailer</li>
                </ul>
            </div>
            <div class="pub-card">
                <div class="pub-feature-icon"><i class="bi bi-code-slash" aria-hidden="true"></i></div>
                <h3>Open source</h3>
                <p>
                    SocialFlow was built as a learning and portfolio project. The full source code is
                    public, so you can see exactly how your data is handled, report a bug or suggest an improvement.
                </p>
                <?php if (SITE_REPO_URL !== ''): ?>
                    <a class="btn pub-btn pub-btn-ghost" href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">
                        <i class="bi bi-github" aria-hidden="true"></i> View source on GitHub
                    </a>
                <?php else: ?>
                    <a class="btn pub-btn pub-btn-ghost" href="about.php">About the project</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="pub-section pub-section-alt" aria-labelledby="faq-title">
    <div class="container pub-container">
        <div class="pub-section-head">
            <h2 id="faq-title">Common questions</h2>
            <p>More answers are in the <a href="help.php">Help centre</a>.</p>
        </div>
        <div class="pub-faq">
            <details>
                <summary>Is SocialFlow free?</summary>
                <div><p>Yes. There are no paid plans and no ads. It is a non-commercial project. <a href="help.php">Read more in Help</a>.</p></div>
            </details>
            <details>
                <summary>Who runs this site?</summary>
                <div><p>
                    It is built and maintained by <?= SITE_OWNER !== '' ? e(SITE_OWNER) : 'an independent developer' ?> as an
                    open-source student project. It is not affiliated with any other social network.
                    <a href="about.php">Learn about the project</a>.
                </p></div>
            </details>
            <details>
                <summary>How do I delete my account?</summary>
                <div><p>Log in, open Settings and choose Delete account. <a href="help.php">See the step-by-step guide</a>.</p></div>
            </details>
        </div>
    </div>
</section>

<section class="pub-section" aria-labelledby="cta-title">
    <div class="container pub-container">
        <div class="pub-cta">
            <div>
                <h2 id="cta-title">Ready to try SocialFlow?</h2>
                <p>Create an account, set up your profile and share your first post.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn pub-btn pub-btn-primary pub-btn-lg" href="register.php">Create a free account</a>
                <a class="btn pub-btn pub-btn-ghost pub-btn-lg" href="login.php">Log in to SocialFlow</a>
            </div>
        </div>
    </div>
</section>

<?php public_footer(); ?>
