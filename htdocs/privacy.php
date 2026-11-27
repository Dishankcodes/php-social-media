<?php
// privacy.php — public Privacy Policy. Written to match what the code actually does.
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/public_layout.php';

public_header(
    'Privacy Policy',
    'privacy',
    'What SocialFlow stores about you, why, who can see it, and how to delete it. Written in plain English.'
);

$siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';

$toc = [
    'summary'     => 'The short version',
    'who'         => 'Who runs SocialFlow',
    'collect'     => 'What we collect and why',
    'cookies'     => 'Cookies and browser storage',
    'passwords'   => 'How passwords are protected',
    'visibility'  => 'Who can see what',
    'admins'      => 'Admins and the site operator',
    'third-party' => 'Hosting and other services',
    'retention'   => 'Keeping and deleting data',
    'children'    => 'Children',
    'security'    => 'Security',
    'rights'      => 'Your rights',
    'changes'     => 'Changes to this policy',
];
?>

<section class="pub-page-head">
    <div class="container pub-container">
        <h1>Privacy Policy</h1>
        <p class="pub-lead">
            <?= e($siteName) ?> is a small, open-source student project. It stores only what it needs to run
            a social network: your account details, what you post and the messages you send. It shows no ads,
            uses no analytics or tracking, and sells nothing to anyone.
        </p>
        <p class="pub-meta">Effective date: 27 November 2026 &middot; Last updated: 27 November 2026</p>
    </div>
</section>

<div class="container pub-container">
    <div class="pub-doc">
        <aside class="pub-toc" aria-labelledby="toc-title">
            <p class="pub-toc-title" id="toc-title">On this page</p>
            <nav aria-labelledby="toc-title">
                <ol>
                    <?php foreach ($toc as $id => $label): ?>
                        <li><a href="#<?= e($id) ?>"><?= e($label) ?></a></li>
                    <?php endforeach; ?>
                </ol>
            </nav>
        </aside>

        <article class="pub-prose">
            <h2 id="summary">The short version</h2>
            <ul>
                <li>We store the details you give us (name, email, phone number, password hash) and the things you create (posts, photos and videos, comments, likes, follows and messages).</li>
                <li>Passwords are stored as one-way bcrypt hashes, never as readable text.</li>
                <li>The only cookie is a login session cookie. There are no advertising, analytics or tracking cookies.</li>
                <li>Your data is never sold, rented or shared with advertisers.</li>
                <li>You can delete your account yourself from <strong>Settings</strong>. This removes your posts, comments, likes, follows, messages and uploaded files.</li>
            </ul>

            <div class="pub-callout">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <div>
                    <p>
                        This is a portfolio project, not a company. Please don't use it for anything sensitive.
                        Direct messages are not end-to-end encrypted, and the site runs on free hosting.
                    </p>
                </div>
            </div>

            <h2 id="who">Who runs SocialFlow</h2>
            <p>
                <?= e($siteName) ?> is built and run by
                <?php if (SITE_OWNER !== ''): ?>
                    <?php if (SITE_OWNER_URL !== ''): ?><a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a><?php else: ?><?= e(SITE_OWNER) ?><?php endif; ?>,
                    a student developer, as an open-source portfolio project.
                <?php else: ?>
                    a student developer as an open-source portfolio project.
                <?php endif; ?>
                In this policy, "we" and "us" mean that person. "You" means anyone who visits the site or has an account.
            </p>
            <?php if (SITE_REPO_URL !== ''): ?>
                <p>
                    The full source code is public on
                    <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">GitHub</a>,
                    so anyone can check that the site does what this policy says.
                </p>
            <?php endif; ?>
            <p>
                <?= e($siteName) ?> is not affiliated with Google, Meta, X, Spotify or any other company or social network.
            </p>

            <h2 id="collect">What we collect and why</h2>
            <p>We only collect data you type in or create, plus a few technical records needed to keep accounts safe.</p>

            <div class="pub-table-wrap">
                <table>
                    <thead>
                        <tr><th scope="col">Data</th><th scope="col">When</th><th scope="col">Why</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>First and last name, email address, phone number with country code</td>
                            <td>When you create an account</td>
                            <td>To identify your account, let you log in and help you reset your password. The phone number is used only to check your identity during a password reset. We never call you or send texts.</td>
                        </tr>
                        <tr>
                            <td>Password (stored as a bcrypt hash)</td>
                            <td>Sign-up, password change or reset</td>
                            <td>To let you log in. See <a href="#passwords">How passwords are protected</a>.</td>
                        </tr>
                        <tr>
                            <td>Profile photo and bio</td>
                            <td>When you edit your profile</td>
                            <td>Shown to other members on your profile.</td>
                        </tr>
                        <tr>
                            <td>Posts (text, images and videos), drafts, comments, likes and follows</td>
                            <td>When you use the site</td>
                            <td>These are the core features of the site.</td>
                        </tr>
                        <tr>
                            <td>Direct messages and whether they have been read</td>
                            <td>When you send or open a message</td>
                            <td>To deliver your conversations.</td>
                        </tr>
                        <tr>
                            <td>Notifications (for example "X liked your post")</td>
                            <td>When someone interacts with you</td>
                            <td>To show you what happened while you were away.</td>
                        </tr>
                        <tr>
                            <td>Settings: notifications on or off, public or private account, language, preferred share platform, auto-logout timer</td>
                            <td>When you change Settings</td>
                            <td>To remember your choices.</td>
                        </tr>
                        <tr>
                            <td>Account dates: when you joined and when you last logged in, plus account status (active, suspended or blocked)</td>
                            <td>Sign-up and each login</td>
                            <td>To run and moderate the site.</td>
                        </tr>
                        <tr>
                            <td>Sign-in attempts: the type of attempt (login, sign-up, password reset), the email or username entered, your IP address and the time</td>
                            <td>Each login, sign-up or password-reset attempt</td>
                            <td>To slow down password-guessing attacks. These records are deleted automatically, usually within about a day, and successful logins clear them early.</td>
                        </tr>
                        <tr>
                            <td>Feedback: the name and email you enter, a star rating and your review</td>
                            <td>Only if you send feedback</td>
                            <td>To improve the site. Feedback is read by admins.</td>
                        </tr>
                        <tr>
                            <td>Contact messages: your name, email, subject, message and IP address</td>
                            <td>Only if you use the <a href="contact.php">contact form</a></td>
                            <td>To reply to you and to spot spam or abuse of the form.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h3 id="google">Signing in with Google (optional)</h3>
            <p>
                If Google sign-in is offered and you choose it, Google sends us your name, your email address and
                whether that email is verified. We don't receive your Google password, contacts, files or anything else
                from your Google account, and we don't post anything to it. After your first Google sign-in we ask you
                to add a phone number and set a password, so the account works like any other.
            </p>

            <h3 id="codes">Email verification codes</h3>
            <p>
                When you reset your password or change your email address, we email you a 6-digit code. The code is
                stored only in your login session and only in hashed form, never as plain text in the database.
                Codes expire after 10 minutes and stop working after a few wrong guesses.
                When your email address changes, we also send a notice to your old address.
            </p>

            <h3 id="not-collected">What we don't collect</h3>
            <p>
                We don't ask for or collect your location, contacts, camera or microphone (the site tells browsers to
                block those), payment details, government ID or browsing history. We don't build advertising profiles.
            </p>

            <h2 id="cookies">Cookies and browser storage</h2>
            <ul>
                <li>
                    <strong>One session cookie, <code>SFSESSID</code>.</strong> It keeps you logged in and holds a random
                    security token that protects forms against cross-site request forgery (CSRF). It is marked
                    <code>HttpOnly</code> and <code>SameSite=Lax</code>, is sent only over HTTPS on the live site,
                    and is deleted when you close your browser or log out.
                </li>
                <li>
                    <strong>Theme preference.</strong> Your light or dark mode choice is saved in your browser's local
                    storage. It never leaves your device.
                </li>
            </ul>
            <p>
                That is all. There are no analytics, advertising, social-media or tracking cookies, and the public pages
                load all their styles, fonts and scripts from this site, with no third-party requests.
                Because the only cookie is strictly necessary, there is no cookie banner.
            </p>

            <h2 id="passwords">How passwords are protected</h2>
            <p>
                Passwords are hashed with PHP's <code>password_hash()</code> (bcrypt) before they are stored. A hash
                can't be turned back into your password, so nobody, including us, can read it. Older accounts that
                still had a password in an outdated format are upgraded to a hash automatically the next time
                they log in.
            </p>
            <p>
                Changing or resetting your password logs out every other device where your account was signed in.
                Repeated failed logins are slowed down to make password guessing harder.
            </p>

            <h2 id="visibility">Who can see what</h2>
            <p>The feed, profiles and messages are only available to people who are logged in. Visitors who are not logged in only see the public information pages.</p>
            <ul>
                <li>
                    <strong>Public account (the default):</strong> any logged-in member can see your name, profile photo,
                    bio and published posts, and can find you through search.
                </li>
                <li>
                    <strong>Private account:</strong> your posts are only shown to people who follow you, and you are
                    left out of "people you may know" suggestions. Members can still find you by searching for your name.
                    Following doesn't need your approval, so private mode limits who sees your posts but isn't a
                    guarantee. Your name and photo can still appear in search results, next to your comments and in
                    follower lists.
                </li>
                <li><strong>Drafts</strong> are visible only to you until you publish them.</li>
                <li>
                    <strong>Direct messages</strong> are shown only to the two people in the conversation. They are not
                    end-to-end encrypted, so see the next section.
                </li>
                <li>Your email address and phone number are never shown to other members.</li>
            </ul>

            <h2 id="admins">Admins and the site operator</h2>
            <p>
                <?= e($siteName) ?> has a small admin panel with three roles (superadmin, editor and viewer).
                Depending on their role, admins can:
            </p>
            <ul>
                <li>see the list of accounts with each member's name, email address, status and join date;</li>
                <li>see all posts, including posts from private accounts, and delete posts that break the rules;</li>
                <li>suspend, block or delete accounts;</li>
                <li>read the feedback and contact messages people send.</li>
            </ul>
            <p>
                The admin panel has no screen for reading direct messages. But messages are stored as normal text in the
                database, so the site operator could technically read them while maintaining the database. We don't read
                your messages unless we have to, for example to investigate a report of abuse.
            </p>

            <h2 id="third-party">Hosting and other services</h2>
            <p>We never sell your data or share it with advertisers. A few outside services are involved in running the site:</p>
            <ul>
                <li>
                    <strong>InfinityFree (hosting).</strong> The site, its database and all uploaded photos and videos are
                    stored on InfinityFree's servers. As with any web host, their servers may keep standard access logs
                    (such as IP addresses and the pages requested) under their own policies.
                </li>
                <li>
                    <strong>Gmail (email).</strong> Verification codes and account notices are sent through a Gmail account
                    over SMTP, so Google handles those emails in transit. Your email address is used only for this.
                </li>
                <li>
                    <strong>Google sign-in (optional).</strong> Used only if you choose it. See
                    <a href="#google">Signing in with Google</a>.
                </li>
                <li>
                    <strong>Spotify player on the Settings page.</strong> The logged-in Settings page includes an embedded
                    Spotify playlist player. Loading that page connects your browser to Spotify, which receives your IP
                    address and may set its own cookies under Spotify's privacy policy. No <?= e($siteName) ?> account
                    data is sent to Spotify.
                </li>
            </ul>
            <p>
                We will only disclose personal data to anyone else if the law requires it.
            </p>

            <h2 id="retention">Keeping and deleting data</h2>
            <p>
                We keep your account data for as long as your account exists. You can delete your account at any time
                from <strong>Settings &rarr; Delete Account</strong> (you confirm with your password, or by typing
                DELETE if your account has no password yet). Deleting your account permanently removes:
            </p>
            <ul>
                <li>your account, profile, bio and settings;</li>
                <li>all your posts and drafts, and the likes and comments on them;</li>
                <li>all likes and comments you made on other people's posts;</li>
                <li>your followers and the people you follow;</li>
                <li>all direct messages you sent or received (so they also disappear for the other person);</li>
                <li>your notifications and any password-reset records;</li>
                <li>your uploaded profile photo and the photos and videos attached to your posts.</li>
            </ul>
            <div class="pub-callout pub-callout-warn">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <div>
                    <p>
                        Account deletion can't be undone. Any feedback reviews you sent are kept, but they are unlinked from
                        your account and your email address is removed from them. The name you typed on the feedback form
                        stays with the review.
                    </p>
                </div>
            </div>
            <p>Other data is kept as follows:</p>
            <ul>
                <li>Sign-in attempt records are deleted automatically, usually within about a day.</li>
                <li>Verification codes live only in your session and expire after 10 minutes.</li>
                <li>Contact messages and feedback are kept until an admin deletes them. You can ask us to delete yours at any time.</li>
                <li>Any backups kept by the hosting provider are outside our control and are replaced over time.</li>
            </ul>

            <h2 id="children">Children</h2>
            <p>
                <?= e($siteName) ?> is not meant for children under 13, and you must be at least 13 to create an account.
                If you believe a child under 13 has signed up, please <a href="contact.php">contact us</a> and we will
                delete the account.
            </p>

            <h2 id="security">Security</h2>
            <p>The site uses common security practices, including:</p>
            <ul>
                <li>HTTPS on the live site, and a session cookie that can't be read by page scripts;</li>
                <li>bcrypt password hashing and a fresh session ID every time you log in;</li>
                <li>CSRF tokens on forms, prepared database queries and escaped output;</li>
                <li>limits on repeated login, sign-up and password-reset attempts;</li>
                <li>uploads accepted only if they really are images or videos, saved under random file names.</li>
            </ul>
            <p>
                No website is perfectly secure, and this is a student project on free hosting. Please use a password you
                don't use anywhere else, and don't share anything you would not want to become public. If you find a
                security problem, please <a href="contact.php">tell us</a> privately so it can be fixed.
            </p>

            <h2 id="rights">Your rights</h2>
            <p>Wherever you live, you can ask us to:</p>
            <ul>
                <li><strong>access</strong> the personal data we hold about you, or get a copy of it;</li>
                <li><strong>correct</strong> it. You can change your name, bio, photo, email, phone number and password yourself in your profile and Settings;</li>
                <li><strong>delete</strong> it. Use Settings &rarr; Delete Account, or ask us to do it for you;</li>
                <li><strong>object</strong> to how it is used, or ask us to restrict that use.</li>
            </ul>
            <p>
                To make a request, use the <a href="contact.php">contact page</a><?php if (CONTACT_EMAIL !== ''): ?> or
                email <a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a><?php endif; ?>.
                We may ask you to confirm the request from the email address on your account, so we know it is really
                you. We aim to reply within 30 days. You also have the right to complain to the data protection
                authority where you live.
            </p>

            <h2 id="changes">Changes to this policy</h2>
            <p>
                If the site starts handling data differently, we will update this page and change the "Last updated"
                date at the top. For important changes we will also post a notice on the site.
                <?php if (SITE_REPO_URL !== ''): ?>
                    Every earlier version of this page is visible in the project's history on
                    <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">GitHub</a>.
                <?php endif; ?>
            </p>
            <p class="pub-muted">
                Questions about this policy? See <a href="help.php">Help &amp; FAQ</a>, read our
                <a href="terms.php">Terms of Use</a>, or <a href="contact.php">contact us</a>.
            </p>
        </article>
    </div>
</div>

<?php public_footer(); ?>
