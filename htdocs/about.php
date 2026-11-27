<?php
// about.php — what SocialFlow is, why and how it was built, who built it, and its honest limitations.
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/public_layout.php';

$siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
$owner    = SITE_OWNER !== '' ? SITE_OWNER : 'an independent student developer';

public_header(
    'About',
    'about',
    $siteName . ' is an open-source social network built with PHP and MySQL as a student learning and portfolio project. Read why it was built, how it works and what it cannot do yet.'
);
?>

<section class="pub-page-head">
    <div class="container pub-container">
        <h1>About <?= e($siteName) ?></h1>
        <p class="pub-lead">
            <?= e($siteName) ?> is a small social network for sharing posts, following people and sending
            messages. It is an open-source student project built by <?= e($owner) ?> to learn how a real web
            application works, from the database to security. It is not a company and it has no business model.
        </p>
        <p class="pub-meta">Last updated: 27 November 2026</p>
    </div>
</section>

<div class="container pub-container">
    <div class="pub-doc">
        <aside class="pub-toc" aria-labelledby="toc-title">
            <p class="pub-toc-title" id="toc-title">On this page</p>
            <nav>
                <ol>
                    <li><a href="#what-it-is">What it is</a></li>
                    <li><a href="#why">Why it was built</a></li>
                    <li><a href="#features">What you can do</a></li>
                    <li><a href="#tech">How it is built</a></li>
                    <li><a href="#who">Who built it</a></li>
                    <li><a href="#limitations">Known limitations</a></li>
                    <li><a href="#roadmap">What might come next</a></li>
                </ol>
            </nav>
        </aside>

        <article class="pub-prose">
            <h2 id="what-it-is">What it is</h2>
            <p>
                <?= e($siteName) ?> has the everyday parts of a social network: a profile, a feed of posts,
                likes and comments, following, one-to-one messages and notifications. Anyone can create a
                free account. There are no paid plans, no ads and no analytics scripts.
            </p>
            <dl class="pub-facts">
                <dt>Type of project</dt>
                <dd>Open-source student learning and portfolio project</dd>
                <dt>Built by</dt>
                <dd>
                    <?php if (SITE_OWNER !== '' && SITE_OWNER_URL !== ''): ?>
                        <a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a>
                    <?php else: ?>
                        <?= e($owner) ?>
                    <?php endif; ?>
                </dd>
                <dt>Started</dt>
                <dd>2023, rebuilt with a security overhaul in 2026</dd>
                <dt>Cost to use</dt>
                <dd>Free. No ads, no paid features.</dd>
                <?php if (SITE_REPO_URL !== ''): ?>
                    <dt>Source code</dt>
                    <dd><a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">Public on GitHub</a></dd>
                <?php endif; ?>
            </dl>
            <div class="pub-callout">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <div>
                    <p>
                        <?= e($siteName) ?> is an independent project. It is not affiliated with, endorsed by or
                        connected to any other social network or company, and it will never ask you to log in
                        with the password of another website.
                    </p>
                </div>
            </div>

            <h2 id="why">Why it was built</h2>
            <p>
                The first version was written in 2023 as a student project, to learn PHP and MySQL by building
                something people actually use. Like many first projects, it worked, but it cut corners on security.
            </p>
            <p>
                In 2026 the code was reworked with security as the main goal. The changes include:
            </p>
            <ul>
                <li><strong>Passwords hashed with bcrypt.</strong> Older accounts that were stored the old way are upgraded automatically the next time they log in.</li>
                <li><strong>Prepared statements</strong> for every database query, which prevents SQL injection.</li>
                <li><strong>CSRF tokens</strong> on every form and action, so other websites cannot act on your behalf.</li>
                <li><strong>Escaped output</strong> everywhere user text is shown, which prevents script injection (XSS).</li>
                <li><strong>Checked uploads.</strong> Files are accepted by their real content type, not their name, and are saved under random file names.</li>
                <li><strong>Rate limits</strong> on logins, password resets, posts, comments and messages.</li>
                <li><strong>Safer sessions.</strong> Session cookies are HTTP-only, a new session id is created at login, changing your password signs out your other sessions, and an optional inactivity timer is enforced on the server.</li>
                <li><strong>Admin roles</strong> that are checked against the database on every request.</li>
            </ul>
            <p>
                The goal is not to compete with big platforms. It is to show, in public code, how a social
                network can be built carefully.
            </p>

            <h2 id="features">What you can do</h2>
            <ul>
                <li>Create posts with text and an optional photo, short video or audio clip, or save them as drafts and publish later.</li>
                <li>Like posts and leave comments.</li>
                <li>Follow and unfollow people, and find members with search.</li>
                <li>Send one-to-one direct messages.</li>
                <li>Get notifications for new followers, likes, comments and messages, or turn them off.</li>
                <li>Add a profile photo and bio, and make your account private so only followers see your posts.</li>
                <li>Set an automatic logout after a period of inactivity.</li>
                <li>Delete your account and its content yourself from Settings.</li>
                <li>Switch between a light and a dark theme.</li>
            </ul>
            <p>Step-by-step instructions for all of these are in the <a href="<?= e(route('help')) ?>">help centre</a>.</p>

            <h2 id="tech">How it is built</h2>
            <p>
                <?= e($siteName) ?> uses standard, widely used open-source tools. The styles, icons and scripts
                are served from this site itself, not from third-party CDNs.
            </p>
            <ul class="pub-tech ps-0">
                <li><i class="bi bi-filetype-php" aria-hidden="true"></i>PHP 8</li>
                <li><i class="bi bi-database" aria-hidden="true"></i>MySQL</li>
                <li><i class="bi bi-bootstrap" aria-hidden="true"></i>Bootstrap 5</li>
                <li><i class="bi bi-star" aria-hidden="true"></i>Bootstrap Icons</li>
                <li><i class="bi bi-braces" aria-hidden="true"></i>jQuery</li>
                <li><i class="bi bi-envelope" aria-hidden="true"></i>PHPMailer</li>
            </ul>
            <ul>
                <li><strong>Server:</strong> plain PHP pages with a shared core file for sessions, database access, escaping and CSRF checks. There is no framework.</li>
                <li><strong>Database:</strong> MySQL, accessed through mysqli prepared statements.</li>
                <li><strong>Email:</strong> PHPMailer sends the 6-digit codes used for password resets and email changes.</li>
                <li><strong>Hosting:</strong> the live site runs on free shared hosting (InfinityFree), which is why the address uses a free domain. It can sometimes be slow or briefly unavailable.</li>
            </ul>

            <h2 id="who">Who built it</h2>
            <p>
                <?= e($siteName) ?> is designed, built and maintained by
                <?php if (SITE_OWNER !== '' && SITE_OWNER_URL !== ''): ?>
                    <a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a>
                <?php else: ?>
                    <?= e($owner) ?>
                <?php endif; ?>
                as a personal learning and portfolio project. It is run by one person in their spare time,
                not by a team or a business.
            </p>
            <?php if (SITE_REPO_URL !== ''): ?>
                <p>
                    All of the code is public. You can read it, check how your data is handled, report a bug or
                    suggest a change on GitHub.
                </p>
                <p>
                    <a class="sf-btn sf-btn--secondary" href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">
                        <i class="bi bi-github" aria-hidden="true"></i>View the source code on GitHub
                    </a>
                </p>
            <?php endif; ?>
            <p>Questions or problems? Use the <a href="<?= e(route('contact')) ?>">contact page</a>.</p>

            <h2 id="limitations">Known limitations</h2>
            <p>This is a small project, and some things are missing or simpler than on large platforms:</p>
            <ul>
                <li><strong>English only.</strong> Settings lists Spanish and Hindi as "coming soon", but the interface is in English for now and choosing another language does not change it yet.</li>
                <li><strong>Posts cannot be edited.</strong> You can delete a post and create a new one. Drafts can be published later.</li>
                <li><strong>No follow requests.</strong> Following happens immediately. A private account hides its posts from people who do not follow it, but it cannot approve or refuse followers.</li>
                <li><strong>Messages are not end-to-end encrypted.</strong> They are private between you and the other person in the app, but they are stored on the server like any other data. Do not send passwords or other sensitive information.</li>
                <li><strong>Email is not verified at sign-up.</strong> Email codes are used for password resets and email changes.</li>
                <li><strong>Free hosting.</strong> The site may be slow or briefly offline, and upload sizes are limited.</li>
                <li><strong>No support team.</strong> Help comes from one developer, so replies can take a while.</li>
            </ul>

            <h2 id="roadmap">What might come next</h2>
            <p>These are ideas being considered, not promises or dates:</p>
            <ul>
                <li>Translating the interface, starting with the languages already listed in Settings.</li>
                <li>Editing posts after publishing.</li>
                <li>Follow requests for private accounts.</li>
                <li>Blocking and reporting other members from inside the app.</li>
            </ul>
            <p>
                Suggestions are welcome<?php if (SITE_REPO_URL !== ''): ?> as
                <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">issues on GitHub</a> or<?php endif; ?>
                through the <a href="<?= e(route('contact')) ?>">contact page</a>.
            </p>
        </article>
    </div>
</div>

<section class="pub-section pub-section-alt" aria-labelledby="about-cta">
    <div class="container pub-container">
        <div class="pub-cta">
            <div>
                <h2 id="about-cta">Want to try it?</h2>
                <p>Create a free account, or read the privacy policy first to see how your data is handled.</p>
            </div>
            <div class="sf-btnrow">
                <a class="sf-btn sf-btn--primary sf-btn--lg" href="<?= e(route('register')) ?>">Create a free account</a>
                <a class="sf-btn sf-btn--secondary sf-btn--lg" href="<?= e(route('privacy')) ?>">Read the privacy policy</a>
            </div>
        </div>
    </div>
</section>

<?php public_footer(); ?>
