<?php
// help.php — Help centre / FAQ. Every answer describes how the app really behaves (see user/settings.php,
// user/post.php, includes/feed_lib.php, auth/forgot-password.php, auth/register.php, auth/login.php, user/messages.php, admin/).
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/public_layout.php';

$siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
// Same limit the upload code enforces (save_upload() in includes/app.php).
$maxMb = rtrim(rtrim(number_format(UPLOAD_MAX_BYTES / 1048576, 1, '.', ''), '0'), '.');
$googleOn = defined('GOOGLE_CLIENT_ID') && defined('GOOGLE_CLIENT_SECRET')
    && GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';

$groups = [
    'getting-started' => 'Getting started',
    'account'         => 'Account and login',
    'posts'           => 'Posts and media',
    'following'       => 'Following and your feed',
    'messages'        => 'Messages',
    'notifications'   => 'Notifications',
    'privacy'         => 'Privacy and security',
    'delete'          => 'Deleting your account',
    'admins'          => 'Admin roles',
    'troubleshooting' => 'Troubleshooting',
];

public_header(
    'Help centre',
    'help',
    'Answers to common questions about using ' . $siteName . ': accounts, password resets, posts and uploads, privacy, messages and deleting your account.'
);
?>

<section class="pub-page-head">
    <div class="container pub-container">
        <h1>Help centre</h1>
        <p class="pub-lead">
            How to use <?= e($siteName) ?>, step by step. If your question is not answered here, use the
            <a href="<?= e(route('contact')) ?>">contact page</a>.
        </p>
        <form class="pub-helpsearch" role="search" id="help-search-form" hidden>
            <div class="sf-field">
                <label class="sf-label" for="help-search">Search the help articles</label>
                <div class="sf-inputgroup">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" class="sf-input" id="help-search" autocomplete="off"
                           placeholder="For example: password, upload, private" aria-describedby="help-search-status">
                </div>
                <p class="sf-help" id="help-search-status" aria-live="polite"></p>
            </div>
        </form>
    </div>
</section>

<div class="container pub-container">
    <div class="pub-doc">
        <aside class="pub-toc" aria-labelledby="toc-title">
            <p class="pub-toc-title" id="toc-title">Topics</p>
            <nav>
                <ol>
                    <?php foreach ($groups as $id => $label): ?>
                        <li data-help-toc="<?= e($id) ?>"><a href="#<?= e($id) ?>"><?= e($label) ?></a></li>
                    <?php endforeach; ?>
                </ol>
            </nav>
        </aside>

        <article class="pub-prose">
            <div class="pub-callout" id="help-no-results" hidden>
                <i class="bi bi-search" aria-hidden="true"></i>
                <div>
                    <p>No help articles match your search. Try a shorter word, or
                        <a href="<?= e(route('contact')) ?>">ask on the contact page</a>.</p>
                </div>
            </div>

            <!-- ============================================================ Getting started -->
            <section data-help-group aria-labelledby="getting-started">
                <h2 id="getting-started"><?= e($groups['getting-started']) ?></h2>
                <div class="pub-faq">
                    <details id="q-what-is">
                        <summary>What is <?= e($siteName) ?> and who runs it?</summary>
                        <div>
                            <p>
                                <?= e($siteName) ?> is a small social network and an open-source student project
                                <?php if (SITE_OWNER !== ''): ?>built by <?= e(SITE_OWNER) ?><?php endif; ?>.
                                It is not a company and it is not connected to any other social network.
                                <a href="<?= e(route('about')) ?>">Read more about the project</a>.
                            </p>
                        </div>
                    </details>
                    <details id="q-free">
                        <summary>Does it cost anything?</summary>
                        <div><p>No. There are no paid plans, no ads and no paid features.</p></div>
                    </details>
                    <details id="q-signup">
                        <summary>How do I create an account?</summary>
                        <div>
                            <ol>
                                <li>Open <a href="<?= e(route('register')) ?>">Sign up</a>.</li>
                                <li>Enter your first and last name, your phone number with its country code, your email address and a password.</li>
                                <li>Submit the form. You are then sent to the login page, where you log in with your email and password.</li>
                            </ol>
                            <p>
                                Your phone number is not shown to other members. It is used, together with your
                                first name, to confirm it is really you when you reset your password.
                            </p>
                            <?php if ($googleOn): ?>
                                <p>
                                    You can also choose <strong>Sign in with Google</strong>. The first time, you are
                                    asked to add a phone number and choose a password for <?= e($siteName) ?>.
                                </p>
                            <?php endif; ?>
                        </div>
                    </details>
                    <details id="q-who-sees">
                        <summary>Who can see what I post?</summary>
                        <div>
                            <p>
                                Posts are only visible to people who are logged in to <?= e($siteName) ?>; visitors
                                who are not logged in cannot see them. If your account is public, all members can
                                see your posts. If it is private, only you and your followers can.
                                <a href="#q-private">How to make your account private</a>.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Account and login -->
            <section data-help-group aria-labelledby="account">
                <h2 id="account"><?= e($groups['account']) ?></h2>
                <div class="pub-faq">
                    <details id="q-login">
                        <summary>How do I log in?</summary>
                        <div>
                            <p>
                                Open <a href="<?= e(route('login')) ?>">Log in</a> and enter the email address and password you
                                signed up with. The <strong>Admin</strong> tab on that page is only for site
                                administrators; members always use the normal login form.
                            </p>
                        </div>
                    </details>
                    <details id="q-password-rules">
                        <summary>What are the password rules?</summary>
                        <div>
                            <p>Your password must be 8 to 72 characters long and contain at least one letter and one number.</p>
                        </div>
                    </details>
                    <details id="q-forgot">
                        <summary>I forgot my password. How do I reset it?</summary>
                        <div>
                            <ol>
                                <li>On the login page, choose <strong>Forgot password?</strong></li>
                                <li>Enter your first name, your email address and the phone number on your account.</li>
                                <li>If the details match, a 6-digit code is emailed to you. It is valid for 10 minutes. You can ask for a new code after 60 seconds, up to 3 times.</li>
                                <li>Enter the code. After 5 wrong codes the code stops working and you need a new one.</li>
                                <li>Choose a new password within 10 minutes, then log in with it.</li>
                            </ol>
                            <p>
                                For your safety the page shows the same message whether or not the details matched,
                                so it never reveals which emails have accounts. Resetting your password signs out
                                your account everywhere else it was logged in.
                            </p>
                            <p>
                                If the site cannot send email at that moment, the page tells you. In that case,
                                please <a href="<?= e(route('contact')) ?>">contact us</a>.
                            </p>
                        </div>
                    </details>
                    <details id="q-locked">
                        <summary>It says "Too many failed attempts". What now?</summary>
                        <div>
                            <p>
                                After 5 wrong passwords for the same email within 15 minutes, logging in to that
                                account is paused. Wait 15 minutes and try again, or reset your password.
                            </p>
                        </div>
                    </details>
                    <details id="q-change-details">
                        <summary>How do I change my password, email or phone number?</summary>
                        <div>
                            <p>Log in and open <strong>Settings</strong>:</p>
                            <ul>
                                <li><strong>Password:</strong> enter your current password and the new one twice.</li>
                                <li><strong>Email:</strong> enter the new address and your password. A 6-digit code is sent to the new address and is valid for 15 minutes; the change happens once you enter it.<?php if ($googleOn): ?> Accounts created with Google keep their Google email.<?php endif; ?></li>
                                <li><strong>Phone number:</strong> choose the country code, enter the new number and confirm with your password.</li>
                            </ul>
                            <p>Changing your password signs out your other sessions, but not the one you are using.</p>
                        </div>
                    </details>
                    <details id="q-suspended">
                        <summary>My account is suspended or blocked. What does that mean?</summary>
                        <div>
                            <p>
                                Site admins can suspend or block accounts that break the rules. A suspended or
                                blocked account cannot log in, and anyone already logged in is signed out. If you
                                think this is a mistake, please <a href="<?= e(route('contact')) ?>">contact us</a>.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Posts and media -->
            <section data-help-group aria-labelledby="posts">
                <h2 id="posts"><?= e($groups['posts']) ?></h2>
                <div class="pub-faq">
                    <details id="q-create-post">
                        <summary>How do I create a post?</summary>
                        <div>
                            <p>
                                Open <strong>Posts</strong> in the side menu, write your text and, if you like,
                                attach one photo, video or audio file. A post can have up to 5,000 characters.
                                Choose whether to publish it now or save it as a draft.
                            </p>
                        </div>
                    </details>
                    <details id="q-file-types">
                        <summary>Which files can I upload, and how big can they be?</summary>
                        <div>
                            <div class="pub-table-wrap">
                                <table>
                                    <thead>
                                        <tr><th scope="col">Type</th><th scope="col">Formats</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr><td>Images</td><td>JPG, PNG, GIF, WEBP</td></tr>
                                        <tr><td>Videos</td><td>MP4, WEBM (OGV also works)</td></tr>
                                        <tr><td>Audio</td><td>MP3, WAV, M4A, OGG</td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <p>
                                Each file can be up to <strong><?= e($maxMb) ?> MB</strong>. Profile photos must
                                be images. Files are checked by their real content, so renaming a file to a
                                different extension will not get it accepted.
                            </p>
                        </div>
                    </details>
                    <details id="q-drafts">
                        <summary>How do drafts work?</summary>
                        <div>
                            <p>
                                A draft is only visible to you. Your drafts are listed on the <strong>Posts</strong>
                                page, where you can publish one when you are ready. It then appears with the time
                                you published it.
                            </p>
                        </div>
                    </details>
                    <details id="q-edit-post">
                        <summary>Can I edit a post?</summary>
                        <div>
                            <p>Not yet. You can delete the post and create a new one.</p>
                        </div>
                    </details>
                    <details id="q-delete-post">
                        <summary>How do I delete a post?</summary>
                        <div>
                            <p>
                                Open the options menu (<i class="bi bi-three-dots-vertical" aria-hidden="true"></i><span class="visually-hidden">three dots</span>)
                                on your own post and choose delete. Its likes, comments and attached file are
                                removed too. This cannot be undone.
                            </p>
                        </div>
                    </details>
                    <details id="q-likes-comments">
                        <summary>How do likes and comments work?</summary>
                        <div>
                            <p>
                                Click the heart on a post to like it, and click it again to remove your like.
                                Comments can be up to 1,000 characters. The author of the post gets a notification
                                for each like and comment.
                            </p>
                        </div>
                    </details>
                    <details id="q-too-fast">
                        <summary>It says I am posting or commenting "too fast".</summary>
                        <div>
                            <p>
                                To stop spam, you can create up to 10 posts in 5 minutes and up to 20 comments a
                                minute. Wait a little and try again.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Following -->
            <section data-help-group aria-labelledby="following">
                <h2 id="following"><?= e($groups['following']) ?></h2>
                <div class="pub-faq">
                    <details id="q-follow">
                        <summary>How do I find and follow people?</summary>
                        <div>
                            <p>
                                Open <strong>Search</strong> in the side menu and type a name. Click
                                <strong>Follow</strong> next to a person to follow them, and click it again to
                                unfollow. With an empty search box the page suggests people you do not follow yet.
                                Private accounts are not suggested, but they can still be found by name.
                            </p>
                        </div>
                    </details>
                    <details id="q-feed">
                        <summary>What does my feed show?</summary>
                        <div>
                            <p>
                                The newest published posts you are allowed to see: posts from public accounts,
                                posts from private accounts you follow, and your own posts. Newest posts come first.
                            </p>
                        </div>
                    </details>
                    <details id="q-follow-requests">
                        <summary>Do I have to accept followers?</summary>
                        <div>
                            <p>
                                No. There are no follow requests yet, so following happens immediately, even for
                                private accounts. Anyone who follows a private account can see its posts.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Messages -->
            <section data-help-group aria-labelledby="messages">
                <h2 id="messages"><?= e($groups['messages']) ?></h2>
                <div class="pub-faq">
                    <details id="q-send-message">
                        <summary>How do I send a message?</summary>
                        <div>
                            <p>
                                Open <strong>Messages</strong> in the side menu. The list shows people you follow
                                and people you have already chatted with. Pick a person and type your message.
                                Messages are text only and can be up to 2,000 characters.
                            </p>
                        </div>
                    </details>
                    <details id="q-message-privacy">
                        <summary>Who can read my messages?</summary>
                        <div>
                            <p>
                                Only you and the person you are talking to can see a conversation in the app.
                                Messages are not end-to-end encrypted, though: they are stored on the server like
                                the rest of the site's data. Do not send passwords, bank details or other
                                sensitive information.
                            </p>
                        </div>
                    </details>
                    <details id="q-cannot-message">
                        <summary>It says "This user cannot receive messages right now".</summary>
                        <div>
                            <p>That account has been suspended or blocked by an admin, so it cannot receive new messages.</p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Notifications -->
            <section data-help-group aria-labelledby="notifications">
                <h2 id="notifications"><?= e($groups['notifications']) ?></h2>
                <div class="pub-faq">
                    <details id="q-notification-types">
                        <summary>What will I be notified about?</summary>
                        <div>
                            <p>
                                New followers, likes and comments on your posts, and new messages. You see
                                them on the Notifications page (the bell icon on the Search page), and they are
                                marked as read when you open it.
                            </p>
                        </div>
                    </details>
                    <details id="q-notifications-off">
                        <summary>Can I turn notifications off?</summary>
                        <div>
                            <p>
                                Yes. In <strong>Settings</strong>, untick <strong>Enable Notifications</strong> and
                                save. No new notifications are created for you while it is off. <?= e($siteName) ?>
                                does not send notification emails.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Privacy and security -->
            <section data-help-group aria-labelledby="privacy">
                <h2 id="privacy"><?= e($groups['privacy']) ?></h2>
                <div class="pub-faq">
                    <details id="q-private">
                        <summary>How do I make my account private?</summary>
                        <div>
                            <p>In <strong>Settings</strong>, set <strong>Privacy Mode</strong> to <strong>Private</strong> and save. Then:</p>
                            <ul>
                                <li>Only you and your followers can see your posts.</li>
                                <li>You are not shown in other members' suggestions.</li>
                                <li>Your name and profile photo can still be found with search.</li>
                                <li>People can still follow you without approval (see <a href="#q-follow-requests">follow requests</a>).</li>
                            </ul>
                        </div>
                    </details>
                    <details id="q-auto-logout">
                        <summary>What is auto-logout?</summary>
                        <div>
                            <p>
                                In <strong>Settings</strong>, turn on <strong>Enable Auto Logout</strong> and choose
                                1, 2, 4, 6, 8 or 12 hours. If you do nothing on the site for that long, you are
                                logged out the next time you open a page and see the message "Your session expired
                                due to inactivity". This is checked on the server, so it works even if you leave a
                                tab open. When your settings are first created the timer is set to 8 hours; you
                                can change the length or turn it off at any time.
                            </p>
                        </div>
                    </details>
                    <details id="q-other-devices">
                        <summary>Can I sign out my other devices?</summary>
                        <div>
                            <p>
                                Yes: change your password in Settings. Every other session of your account is
                                signed out and sees "Your password was changed. Please log in again." The device
                                you used to change it stays logged in.
                            </p>
                        </div>
                    </details>
                    <details id="q-phishing">
                        <summary>Will <?= e($siteName) ?> ever ask for my password by email or message?</summary>
                        <div>
                            <p>
                                No. You only ever type your password on this site's own login and settings pages.
                                Emails from <?= e($siteName) ?> only contain a 6-digit code that you requested
                                yourself. <?= e($siteName) ?> will never ask for the password of another website,
                                such as your email account. If you get a message like that, ignore it and
                                <a href="<?= e(route('contact')) ?>">let us know</a>.
                            </p>
                        </div>
                    </details>
                    <details id="q-data">
                        <summary>How is my data handled?</summary>
                        <div>
                            <p>
                                Passwords are stored as bcrypt hashes, pages are served over HTTPS and your
                                data is never sold. The <a href="<?= e(route('privacy')) ?>">privacy policy</a> explains exactly
                                what is stored and why.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Deleting your account -->
            <section data-help-group aria-labelledby="delete">
                <h2 id="delete"><?= e($groups['delete']) ?></h2>
                <div class="pub-faq">
                    <details id="delete-account">
                        <summary>How do I delete my account?</summary>
                        <div>
                            <ol>
                                <li>Log in and open <strong>Settings</strong>.</li>
                                <li>Scroll to <strong>Danger Zone</strong>.</li>
                                <li>Enter your password to confirm<?php if ($googleOn): ?> (if you signed up with Google and never set a password, type <code>DELETE</code> instead)<?php endif; ?>.</li>
                                <li>Choose <strong>Delete account</strong> and confirm.</li>
                            </ol>
                            <p>
                                This permanently removes your profile and photo, your posts and their files,
                                your comments and likes, your followers and the people you follow, your messages
                                and your notifications. It cannot be undone.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Admin roles -->
            <section data-help-group aria-labelledby="admins">
                <h2 id="admins"><?= e($groups['admins']) ?></h2>
                <div class="pub-faq">
                    <details id="q-admin-roles">
                        <summary>Who are the admins and what can they do?</summary>
                        <div>
                            <p>
                                Admins look after the site. They have separate admin accounts, which are not
                                member accounts and log in through the Admin tab on the login page. There are
                                three roles:
                            </p>
                            <div class="pub-table-wrap">
                                <table>
                                    <thead>
                                        <tr><th scope="col">Role</th><th scope="col">What it can do</th></tr>
                                    </thead>
                                    <tbody>
                                        <tr><td>Viewer</td><td>Can view the admin dashboard, posts and member accounts. Cannot change anything.</td></tr>
                                        <tr><td>Editor</td><td>Can also delete posts or move them back to draft, suspend, block or reactivate member accounts, and manage editor and viewer admins.</td></tr>
                                        <tr><td>Superadmin</td><td>Can do everything, including managing other superadmins.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </details>
                    <details id="q-admin-become">
                        <summary>Can I become an admin?</summary>
                        <div>
                            <p>
                                Admin accounts are created by existing admins only. There is no way to request
                                admin access from inside the app.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <!-- ============================================================ Troubleshooting -->
            <section data-help-group aria-labelledby="troubleshooting">
                <h2 id="troubleshooting"><?= e($groups['troubleshooting']) ?></h2>
                <div class="pub-faq">
                    <details id="q-token">
                        <summary>"Invalid or expired security token"</summary>
                        <div>
                            <p>
                                Every form carries a security token that protects you from forged requests. It
                                stops matching when the page has been open for a long time, or when you logged in
                                or out in another tab. Go back, <strong>refresh the page</strong> and try again.
                                If it keeps happening, make sure your browser allows cookies for this site.
                            </p>
                        </div>
                    </details>
                    <details id="q-session-expired">
                        <summary>"Your session expired" or "Your password was changed"</summary>
                        <div>
                            <p>
                                You were logged out because of your auto-logout setting, or because your password
                                was changed on another device. Log in again. If you did not change your password
                                yourself, <a href="#q-forgot">reset it</a> straight away.
                            </p>
                        </div>
                    </details>
                    <details id="q-upload-fails">
                        <summary>My upload fails or says the file is too large</summary>
                        <div>
                            <p>
                                Files must be under <?= e($maxMb) ?> MB and in one of the
                                <a href="#q-file-types">supported formats</a>. Try a smaller or shorter file, or
                                export the image or video in a different format.
                            </p>
                        </div>
                    </details>
                    <details id="q-broken-layout">
                        <summary>The page looks broken or icons are missing</summary>
                        <div>
                            <p>
                                Your browser may be using old cached files. Reload the page with
                                <code>Ctrl</code> + <code>F5</code> (or <code>Cmd</code> + <code>Shift</code> + <code>R</code> on a Mac).
                            </p>
                        </div>
                    </details>
                    <details id="q-slow">
                        <summary>The site is slow or not loading</summary>
                        <div>
                            <p>
                                <?= e($siteName) ?> runs on free hosting, which is sometimes slow or briefly
                                unavailable. Please try again a few minutes later.
                            </p>
                        </div>
                    </details>
                </div>
            </section>

            <hr>
            <h2 id="still-stuck">Still need help?</h2>
            <p>
                Use the <a href="<?= e(route('contact')) ?>">contact page</a> to report a problem or ask a question. If you are
                logged in, you can also send feedback from the <strong>Feedback</strong> page in the side menu.
                <?php if (SITE_REPO_URL !== ''): ?>
                    Bugs can also be reported on <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">GitHub</a>.
                <?php endif; ?>
            </p>
        </article>
    </div>
</div>

<script src="<?= e(asset('js/help.js')) ?>" defer></script>

<?php public_footer(); ?>
