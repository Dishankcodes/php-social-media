<?php
// index.php — public home page. Logged-in users go straight to their feed, admins to the dashboard.
require_once __DIR__ . '/includes/app.php';

if (current_user_id()) {
    redirect(route('feed'));
}
if (!empty($_SESSION['admin_id']) || !empty($_SESSION['adminname'])) {
    redirect(route('admin'));
}

require_once __DIR__ . '/includes/public_layout.php';

public_header(
    'A small, open-source social network',
    'home',
    'SocialFlow is an open-source social network built with PHP and MySQL as a student portfolio project. Share posts, follow people and send direct messages.'
);

$features = [
    ['bi-images', 'Posts with photos and video', 'Write a post and attach an image or a short video. Save it as a draft, or delete it later whenever you like.'],
    ['bi-heart', 'Likes and comments', 'React to posts and reply in the comments. The author is notified when you do.'],
    ['bi-person-plus', 'Follow people', 'Your feed shows public posts, posts from private accounts you follow, and your own, newest first.'],
    ['bi-chat-dots', 'Direct messages', 'One-to-one conversations with other members, kept apart from public posts.'],
    ['bi-bell', 'Notifications', 'New followers, likes, comments and messages, grouped by day in one place.'],
    ['bi-shield-lock', 'Privacy controls', 'Make your account private so only your followers see your posts.'],
];
?>

<section class="pub-hero" aria-labelledby="hero-title">
    <div class="container pub-container">
        <div class="pub-hero-grid">
            <div class="pub-hero-copy">
                <h1 id="hero-title">Share posts, follow people and talk one-to-one in a calm place.</h1>
                <p class="pub-lead">
                    SocialFlow is a small social network for a circle of friends or classmates. It is free, has no ads,
                    and is an open-source portfolio project built with PHP and MySQL<?php if (SITE_OWNER !== ''): ?> by
                        <?= e(SITE_OWNER) ?><?php endif; ?>.
                </p>
                <div class="sf-btnrow pub-hero-actions">
                    <a class="sf-btn sf-btn--primary sf-btn--lg" href="<?= e(route('register')) ?>">Create a free
                        account</a>
                    <a class="sf-btn sf-btn--secondary sf-btn--lg" href="<?= e(route('login')) ?>">Log in</a>
                </div>
                <?php if (SITE_REPO_URL !== ''): ?>
                    <p class="pub-hero-note">
                        <i class="bi bi-github" aria-hidden="true"></i>
                        <span>Curious how it works? <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">Read
                                the source code on GitHub</a>.</span>
                    </p>
                <?php endif; ?>
            </div>

            <!-- A slice of the real feed, built with the same thread classes the app uses. Decorative only. -->
            <div class="pub-slice" aria-hidden="true" inert>
                <ol class="sf-thread">
                    <li class="sf-post sf-post--new">
                        <span class="sf-post__node"><span class="sf-avatar sf-avatar--initials">MA</span></span>
                        <div class="sf-post__main">
                            <div class="sf-post__head"><span class="sf-name">Maya Arora</span><span
                                    class="sf-post__time">Just now</span></div>
                            <p class="sf-post__body">Sunrise from the ridge trail. Worth the 5am alarm, mostly.</p>
                            <figure class="sf-post__media">
                                <div class="pub-slice__photo"></div>
                            </figure>
                            <div class="sf-post__actions">
                                <span class="sf-action is-liked"><i class="bi bi-heart-fill"></i>14</span>
                                <span class="sf-action"><i class="bi bi-chat"></i>Comment</span>
                                <span class="sf-action"><i class="bi bi-share"></i>Share</span>
                            </div>
                        </div>
                    </li>
                    <li class="sf-post">
                        <span class="sf-post__node"><span
                                class="sf-avatar sf-avatar--initials pub-slice__av2">RK</span></span>
                        <div class="sf-post__main">
                            <div class="sf-post__head"><span class="sf-name">Rohan Kapoor</span><span
                                    class="sf-post__time">2h</span></div>
                            <p class="sf-post__body">Study group moves to the library tomorrow. Second floor, 10am.</p>
                            <div class="sf-post__actions">
                                <span class="sf-action"><i class="bi bi-heart"></i>6</span>
                                <span class="sf-action"><i class="bi bi-chat"></i>2</span>
                                <span class="sf-action"><i class="bi bi-share"></i>Share</span>
                            </div>
                            <ol class="sf-comments">
                                <li class="sf-comment">
                                    <span class="sf-avatar sf-avatar--initials pub-slice__av3">JS</span>
                                    <div class="sf-comment__bubble">
                                        <div class="sf-comment__head"><span class="sf-name">Jia
                                                Sun</span><time>1h</time></div>
                                        <div class="sf-comment__body">I will bring the past papers.</div>
                                    </div>
                                </li>
                                <li class="sf-comment">
                                    <span class="sf-avatar sf-avatar--initials pub-slice__av2">RK</span>
                                    <div class="sf-comment__bubble">
                                        <div class="sf-comment__head"><span class="sf-name">Rohan
                                                Kapoor</span><time>48m</time></div>
                                        <div class="sf-comment__body">Perfect, see you there.</div>
                                    </div>
                                </li>
                            </ol>
                        </div>
                    </li>
                    <li class="sf-post">
                        <span class="sf-post__node"><span
                                class="sf-avatar sf-avatar--initials pub-slice__av3">JS</span></span>
                        <div class="sf-post__main">
                            <div class="sf-post__head"><span class="sf-name">Jia Sun</span><span
                                    class="sf-post__time">5h</span></div>
                            <p class="sf-post__body">Finally finished the bookshelf. Three weekends and one trip back to the shop for the right screws.</p>
                        </div>
                    </li>
                </ol>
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
        <ul class="pub-features">
            <?php foreach ($features as [$icon, $title, $text]): ?>
                <li>
                    <i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
                    <h3><?= e($title) ?></h3>
                    <p><?= e($text) ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="pub-features-note">
            Site admins, with separate roles and permissions, review and remove posts and accounts that break the
            <a href="<?= e(route('terms')) ?>">terms of use</a>.
        </p>
    </div>
</section>

<section class="pub-section" aria-labelledby="how-title">
    <div class="container pub-container">
        <div class="pub-section-head">
            <h2 id="how-title">How to get started</h2>
            <p>It takes a couple of minutes.</p>
        </div>
        <ol class="pub-steps">
            <li>
                <h3>Create your account</h3>
                <p>Sign up with your name, an email address and a password of your choice.</p>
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
                <p><a href="<?= e(route('privacy')) ?>">Read the privacy policy</a></p>
            </div>
            <ul class="pub-checks">
                <li><i class="bi bi-key" aria-hidden="true"></i>
                    <div><strong>Passwords are hashed with bcrypt</strong><span>They are never stored in plain text, and
                            nobody can read them, including the site owner.</span></div>
                </li>
                <li><i class="bi bi-lock" aria-hidden="true"></i>
                    <div><strong>Encrypted connection</strong><span>Pages are served over HTTPS, so data between your
                            browser and the site is encrypted.</span></div>
                </li>
                <li><i class="bi bi-shield-check" aria-hidden="true"></i>
                    <div><strong>Protection against forged requests</strong><span>Every form and action checks a CSRF
                            token, so other websites cannot act on your behalf.</span></div>
                </li>
                <li><i class="bi bi-eye-slash" aria-hidden="true"></i>
                    <div><strong>No ads, no tracking, no selling data</strong><span>There are no advertising or
                            analytics scripts, and your information is never sold or shared for marketing.</span></div>
                </li>
                <li><i class="bi bi-trash3" aria-hidden="true"></i>
                    <div><strong>Delete your account at any time</strong><span>You can remove your account yourself from
                            Settings.</span></div>
                </li>
            </ul>
        </div>
    </div>
</section>

<section class="pub-section" aria-labelledby="tech-title">
    <div class="container pub-container">
        <div class="pub-grid-2 align-items-start">
            <div>
                <h2 id="tech-title">Open source, built with plain tools</h2>
                <p class="pub-muted mt-3">
                    SocialFlow was built as a learning and portfolio project. The full source code is public, so you
                    can see exactly how your data is handled, report a bug or suggest an improvement. Everything is
                    served from this site, with no CDNs and no external fonts.
                </p>
                <?php if (SITE_REPO_URL !== ''): ?>
                    <a class="sf-btn sf-btn--secondary" href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">
                        <i class="bi bi-github" aria-hidden="true"></i>View source on GitHub
                    </a>
                <?php else: ?>
                    <a class="sf-btn sf-btn--secondary" href="<?= e(route('about')) ?>">About the project</a>
                <?php endif; ?>
            </div>
            <ul class="pub-tech">
                <li><i class="bi bi-filetype-php" aria-hidden="true"></i>PHP 8</li>
                <li><i class="bi bi-database" aria-hidden="true"></i>MySQL</li>
                <li><i class="bi bi-bootstrap" aria-hidden="true"></i>Bootstrap 5</li>
                <li><i class="bi bi-envelope" aria-hidden="true"></i>PHPMailer</li>
            </ul>
        </div>
    </div>
</section>

<section class="pub-section pub-section-alt" aria-labelledby="faq-title">
    <div class="container pub-container">
        <div class="pub-section-head">
            <h2 id="faq-title">Common questions</h2>
            <p>More answers are in the <a href="<?= e(route('help')) ?>">help centre</a>.</p>
        </div>
        <div class="pub-faq">
            <details>
                <summary>Is SocialFlow free?</summary>
                <div>
                    <p>Yes. There are no paid plans and no ads. It is a non-commercial project. <a
                            href="<?= e(route('help')) ?>">Read more in Help</a>.</p>
                </div>
            </details>
            <details>
                <summary>Who runs this site?</summary>
                <div>
                    <p>
                        It is built and maintained by
                        <?= SITE_OWNER !== '' ? e(SITE_OWNER) : 'an independent developer' ?> as an
                        open-source student project. It is not affiliated with any other social network.
                        <a href="<?= e(route('about')) ?>">Learn about the project</a>.
                    </p>
                </div>
            </details>
            <details>
                <summary>How do I delete my account?</summary>
                <div>
                    <p>Log in, open Settings and choose Delete account. <a href="<?= e(route('help')) ?>#delete">See the
                            step-by-step guide</a>.</p>
                </div>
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
            <div class="sf-btnrow">
                <a class="sf-btn sf-btn--primary sf-btn--lg" href="<?= e(route('register')) ?>">Create a free
                    account</a>
                <a class="sf-btn sf-btn--secondary sf-btn--lg" href="<?= e(route('login')) ?>">Log in</a>
            </div>
        </div>
    </div>
</section>

<?php public_footer(); ?>