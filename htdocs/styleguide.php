<?php
/**
 * styleguide.php — living styleguide for sf.css. Development only (404 everywhere else).
 *   ?shell=app (default) | admin | auth | public
 */
require_once __DIR__ . '/includes/app.php';

if (APP_ENV !== 'development') {
    http_response_code(404);
    exit('Not found');
}

$shell = (string) ($_GET['shell'] ?? 'app');
if (!in_array($shell, ['app', 'admin', 'auth', 'public'], true)) {
    $shell = 'app';
}

function sg_shell_links(string $shell): void
{
    $self = url('styleguide.php');
    ?>
    <nav class="sf-tabs" aria-label="Shell">
        <?php foreach (['app' => 'Member app', 'admin' => 'Admin', 'auth' => 'Auth', 'public' => 'Public'] as $k => $label): ?>
            <a href="<?= e($self . '?shell=' . $k) ?>"<?= $k === $shell ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php
}

function sg_style(): string
{
    return <<<HTML
<style>
.sg-swatches { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); }
.sg-swatch { border: 1px solid var(--line); border-radius: 12px; overflow: hidden; background: var(--surface); font-size: var(--fs-xs); }
.sg-swatch span { display: block; height: 52px; }
.sg-swatch b, .sg-swatch small { display: block; padding: 0 10px; }
.sg-swatch b { padding-top: 8px; }
.sg-swatch small { padding-bottom: 8px; color: var(--ink-2); }
.sg-scale > * { margin: 0 0 6px; }
.sg-block { margin-bottom: 44px; }
.sg-media { height: 220px; background: linear-gradient(170deg, #BFE3DF 0%, #7FC2BC 48%, #E9C786 100%); position: relative; }
.sg-media::after { content: ""; position: absolute; inset: auto -10% -45% -10%; height: 90%;
  background: radial-gradient(ellipse at 30% 100%, #2E7C73 0 45%, transparent 46%), radial-gradient(ellipse at 75% 100%, #1F5E57 0 40%, transparent 41%); }
</style>
HTML;
}

/** Links to every real page (route map), grouped by folder, so each redesign is one click away. */
function sg_page_links(): void
{
    $groups = [
        'Public pages' => ['home' => 'Home', 'about' => 'About', 'help' => 'Help centre', 'contact' => 'Contact', 'privacy' => 'Privacy policy', 'terms' => 'Terms of use'],
        'Sign-in pages (auth/)' => ['login' => 'Log in', 'register' => 'Create account', 'forgot' => 'Reset password', 'complete_profile' => 'Complete profile'],
        'Member pages (user/)' => ['feed' => 'Feed', 'search' => 'Search', 'profile' => 'Profile', 'messages' => 'Messages', 'notifications' => 'Notifications', 'settings' => 'Settings', 'feedback' => 'Feedback'],
        'Admin pages (admin/)' => ['admin' => 'Dashboard', 'admin_users' => 'Users', 'admin_posts' => 'Posts', 'admin_team' => 'Team', 'admin_feedback' => 'Feedback and messages', 'admin_settings' => 'Settings', 'admin_profile' => 'Admin profile', 'admin_setup' => 'First admin setup'],
    ];
    ?>
    <section class="sg-block" aria-labelledby="sg-pages">
        <h2 id="sg-pages" class="sf-section-title">Pages</h2>
        <p class="sf-muted">The real pages built from these components. Member and admin pages ask you to log in first.</p>
        <?php foreach ($groups as $title => $links): ?>
            <h3 class="sf-small"><?= e($title) ?></h3>
            <p><?php $first = true; foreach ($links as $name => $label): ?><?= $first ? '' : ', ' ?><a href="<?= e(route($name)) ?>"><?= e($label) ?></a><?php $first = false; endforeach; ?></p>
        <?php endforeach; ?>
    </section>
    <?php
}

/** The catalogue itself. $compact = fewer sections (auth shell). */
function sg_content(string $shell): void
{
    $tokens = [
        ['paper', 'Page background'], ['surface', 'Panels, inputs'], ['pebble', 'Hover, chips'], ['line', 'Borders, the thread'],
        ['ink', 'Main text'], ['ink-2', 'Secondary text'], ['stream', 'Actions, links'], ['marigold', 'Unread only'],
        ['danger', 'Destructive'], ['ok', 'Success'],
    ];
    ?>
    <header class="sf-pagehead">
        <div class="sf-pagehead__titles">
            <h1>Styleguide</h1>
            <p>Every component in sf.css, rendered in the <?= e($shell) ?> shell.</p>
        </div>
        <div class="sf-pagehead__actions">
            <button type="button" class="sf-btn sf-btn--secondary" data-theme-toggle><i class="bi bi-moon-stars" data-theme-icon aria-hidden="true"></i>Switch theme</button>
        </div>
    </header>
    <?php sg_shell_links($shell); ?>
    <?php sg_page_links(); ?>

    <section class="sg-block" aria-labelledby="sg-colour">
        <h2 id="sg-colour" class="sf-section-title">Colour</h2>
        <div class="sg-swatches">
            <?php foreach ($tokens as [$t, $use]): ?>
                <div class="sg-swatch"><span style="background: var(--<?= e($t) ?>)"></span><b>--<?= e($t) ?></b><small><?= e($use) ?></small></div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="sg-block sg-scale" aria-labelledby="sg-type">
        <h2 id="sg-type" class="sf-section-title">Type</h2>
        <p class="sf-display" style="font-size: var(--fs-4xl); letter-spacing: -.02em">Calm conversation</p>
        <p class="sf-display" style="font-size: var(--fs-3xl); letter-spacing: -.015em">People you actually know</p>
        <p class="sf-h1 sf-display">Page title, 31px</p>
        <p class="sf-h2 sf-display">Section title, 25px</p>
        <p class="sf-h3 sf-display">Panel title, 20px</p>
        <p style="font-size: var(--fs-post)">Post text is 17px Atkinson Hyperlegible with a 1.55 line height, set to at most 70 characters per line so long posts stay easy to read.</p>
        <p>Body text is 16px. <a href="#sg-type">Links are stream coloured</a> and underlined.</p>
        <p class="sf-small sf-muted">Secondary text, 14px, for timestamps and help.</p>
        <p class="sf-xs sf-muted">Smallest text, 12.8px.</p>
    </section>

    <section class="sg-block" aria-labelledby="sg-buttons">
        <h2 id="sg-buttons" class="sf-section-title">Buttons</h2>
        <div class="sf-btnrow" style="margin-bottom: 12px">
            <button type="button" class="sf-btn sf-btn--primary">Publish post</button>
            <button type="button" class="sf-btn sf-btn--secondary">Edit profile</button>
            <button type="button" class="sf-btn sf-btn--quiet">Cancel</button>
            <button type="button" class="sf-btn sf-btn--danger">Delete post</button>
            <button type="button" class="sf-btn sf-btn--danger sf-btn--solid">Yes, delete</button>
        </div>
        <div class="sf-btnrow">
            <button type="button" class="sf-btn sf-btn--primary sf-btn--sm">Follow</button>
            <button type="button" class="sf-btn sf-btn--secondary sf-btn--sm">Following</button>
            <button type="button" class="sf-btn sf-btn--primary sf-btn--lg">Create account</button>
            <button type="button" class="sf-btn sf-btn--quiet sf-btn--icon" aria-label="More"><i class="bi bi-three-dots" aria-hidden="true"></i></button>
            <button type="button" class="sf-btn sf-btn--primary" disabled>Disabled</button>
        </div>
    </section>

    <section class="sg-block" aria-labelledby="sg-forms">
        <h2 id="sg-forms" class="sf-section-title">Forms</h2>
        <form class="sf-panel" style="max-width: 520px" onsubmit="return false" novalidate>
            <div class="sf-field">
                <label class="sf-label" for="sg-name">Display name</label>
                <input class="sf-input" id="sg-name" type="text" value="Asha Rao" autocomplete="off">
                <p class="sf-help">Shown on your posts and profile.</p>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="sg-email">Email</label>
                <input class="sf-input" id="sg-email" type="email" value="asha@" aria-invalid="true" aria-describedby="sg-email-err">
                <p class="sf-error" id="sg-email-err">Enter a full email address, like name@example.com.</p>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="sg-who">Who can see your posts <span class="sf-optional">(optional)</span></label>
                <select class="sf-select" id="sg-who"><option>Everyone</option><option>Followers only</option></select>
            </div>
            <div class="sf-field">
                <label class="sf-label" for="sg-bio">Bio</label>
                <textarea class="sf-textarea" id="sg-bio" rows="2" data-autogrow>Second-year design student. Mostly photos of buildings.</textarea>
            </div>
            <label class="sf-check"><input type="checkbox" checked> <span>Email me when someone follows me</span></label>
            <label class="sf-switch"><input type="checkbox" role="switch" checked> <span>Private account</span></label>
            <div class="sf-form-actions">
                <button type="submit" class="sf-btn sf-btn--primary">Save changes</button>
                <button type="button" class="sf-btn sf-btn--quiet">Cancel</button>
            </div>
        </form>
    </section>

    <section class="sg-block" aria-labelledby="sg-feedback">
        <h2 id="sg-feedback" class="sf-section-title">Alerts, toasts and badges</h2>
        <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div><strong>That password is not right.</strong>Check it and try again, or reset it from the login page.</div></div>
        <div class="sf-alert sf-alert--ok"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><div>Profile saved.</div></div>
        <div class="sf-alert sf-alert--info"><i class="bi bi-info-circle-fill" aria-hidden="true"></i><div>Your account is private. Only followers see your posts.</div></div>
        <div class="sf-btnrow" style="margin: 16px 0">
            <button type="button" class="sf-btn sf-btn--secondary" data-sg-toast="Post published">Show toast</button>
            <button type="button" class="sf-btn sf-btn--secondary" data-sg-toast="The photo is larger than 5 MB. Choose a smaller one." data-sg-type="error">Show error toast</button>
            <button type="button" class="sf-btn sf-btn--danger" data-sf-confirm="Delete this post? It cannot be undone." data-sf-confirm-label="Delete post">Delete post</button>
        </div>
        <div class="sf-btnrow">
            <span class="sf-badge">Draft</span>
            <span class="sf-badge sf-badge--stream">Following</span>
            <span class="sf-badge sf-badge--ok">Active</span>
            <span class="sf-badge sf-badge--danger">Suspended</span>
            <span class="sf-badge sf-badge--new">New</span>
            <span class="sf-count">3</span>
            <span class="sf-dot" aria-label="Unread"></span>
        </div>
    </section>

    <section class="sg-block" aria-labelledby="sg-tabs">
        <h2 id="sg-tabs" class="sf-section-title">Tabs, chips and menus</h2>
        <nav class="sf-tabs" aria-label="Profile sections">
            <a href="#sg-tabs" aria-current="page">Posts</a><a href="#sg-tabs">Photos</a><a href="#sg-tabs">Followers</a><a href="#sg-tabs">Following</a>
        </nav>
        <div class="sf-chips" style="margin-bottom: 16px">
            <button type="button" class="sf-chip" aria-pressed="true">People</button>
            <button type="button" class="sf-chip" aria-pressed="false">Posts</button>
            <button type="button" class="sf-chip" aria-pressed="false">Photos</button>
        </div>
        <div class="sf-menuwrap">
            <button type="button" class="sf-btn sf-btn--secondary" data-sf-menu aria-controls="sg-menu">Post options <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
            <div class="sf-menu sf-menu--left" id="sg-menu" hidden>
                <button type="button" class="sf-menu__item"><i class="bi bi-pencil" aria-hidden="true"></i>Edit post</button>
                <button type="button" class="sf-menu__item"><i class="bi bi-share" aria-hidden="true"></i>Copy link</button>
                <hr class="sf-menu__sep">
                <button type="button" class="sf-menu__item sf-menu__item--danger"><i class="bi bi-trash3" aria-hidden="true"></i>Delete post</button>
            </div>
        </div>
    </section>

    <section class="sg-block" aria-labelledby="sg-thread">
        <h2 id="sg-thread" class="sf-section-title">The thread</h2>
        <ol class="sf-thread">
            <li class="sf-post sf-composer">
                <span class="sf-post__node"><span class="sf-avatar sf-avatar--initials">AR</span></span>
                <div class="sf-post__main">
                    <label class="sf-visually-hidden" for="composer">Write a post</label>
                    <textarea class="sf-textarea" id="composer" rows="1" placeholder="What are you up to?" data-autogrow></textarea>
                    <div class="sf-composer__bar">
                        <button type="button" class="sf-action"><i class="bi bi-image" aria-hidden="true"></i>Photo</button>
                        <button type="button" class="sf-btn sf-btn--primary sf-btn--sm">Publish post</button>
                    </div>
                </div>
            </li>
            <li class="sf-post">
                <a class="sf-post__node" href="#sg-thread" aria-label="Ben Okafor"><span class="sf-avatar sf-avatar--initials">BO</span></a>
                <div class="sf-post__main">
                    <header class="sf-post__head"><a class="sf-name" href="#sg-thread">Ben Okafor</a><a class="sf-post__time" href="#sg-thread"><time datetime="2026-11-27T08:00">2h</time></a></header>
                    <p class="sf-post__body">Finished the bookshelf. Took three weekends and one trip to the hardware store for the wrong screws.</p>
                    <figure class="sf-post__media"><div class="sg-media" role="img" aria-label="Placeholder photo"></div></figure>
                    <div class="sf-post__actions">
                        <button type="button" class="sf-action is-liked" aria-pressed="true"><i class="bi bi-heart-fill" aria-hidden="true"></i>12<span class="sf-visually-hidden"> likes</span></button>
                        <a class="sf-action" href="#sg-thread"><i class="bi bi-chat" aria-hidden="true"></i>Comment</a>
                        <button type="button" class="sf-action"><i class="bi bi-share" aria-hidden="true"></i>Share</button>
                    </div>
                </div>
            </li>
            <li class="sf-post">
                <a class="sf-post__node" href="#sg-thread" aria-label="Chen Wei"><span class="sf-avatar sf-avatar--initials">CW</span></a>
                <div class="sf-post__main">
                    <header class="sf-post__head"><a class="sf-name" href="#sg-thread">Chen Wei</a><a class="sf-post__time" href="#sg-thread"><time datetime="2026-11-27T05:00">5h</time></a></header>
                    <p class="sf-post__body">Does anyone have notes from Thursday's statistics lecture? I missed the part on confidence intervals.</p>
                    <div class="sf-post__actions">
                        <button type="button" class="sf-action" aria-pressed="false"><i class="bi bi-heart" aria-hidden="true"></i>3<span class="sf-visually-hidden"> likes</span></button>
                        <a class="sf-action" href="#sg-thread"><i class="bi bi-chat" aria-hidden="true"></i>2</a>
                        <button type="button" class="sf-action"><i class="bi bi-share" aria-hidden="true"></i>Share</button>
                    </div>
                    <ol class="sf-comments">
                        <li class="sf-comment">
                            <span class="sf-avatar sf-avatar--initials">AR</span>
                            <div class="sf-comment__bubble">
                                <div class="sf-comment__head"><a class="sf-name" href="#sg-thread">Asha Rao</a><time>4h</time></div>
                                <div class="sf-comment__body">I have them. Sending you a message now.</div>
                            </div>
                        </li>
                        <li class="sf-comment">
                            <span class="sf-avatar sf-avatar--initials">CW</span>
                            <div class="sf-comment__bubble">
                                <div class="sf-comment__head"><a class="sf-name" href="#sg-thread">Chen Wei</a><time>4h</time></div>
                                <div class="sf-comment__body">Thank you!</div>
                            </div>
                        </li>
                    </ol>
                    <form class="sf-comment-form" onsubmit="return false">
                        <span class="sf-avatar sf-avatar--initials" style="--_s: 32px">AR</span>
                        <label class="sf-visually-hidden" for="sg-comment">Write a comment</label>
                        <input class="sf-input" id="sg-comment" placeholder="Write a comment">
                        <button type="submit" class="sf-btn sf-btn--quiet sf-btn--sm">Reply</button>
                    </form>
                </div>
            </li>
            <li class="sf-post">
                <a class="sf-post__node" href="#sg-thread" aria-label="Dana Lopez"><span class="sf-avatar sf-avatar--initials">DL</span></a>
                <div class="sf-post__main">
                    <header class="sf-post__head"><a class="sf-name" href="#sg-thread">Dana Lopez</a><a class="sf-post__time" href="#sg-thread"><time datetime="2026-11-26T18:00">Yesterday</time></a></header>
                    <p class="sf-post__body">Long words and links must wrap on phones: https://example.com/a/really/long/link/that/keeps/going/and/going/without/any/spaces</p>
                    <div class="sf-post__actions">
                        <button type="button" class="sf-action"><i class="bi bi-heart" aria-hidden="true"></i>Like</button>
                        <a class="sf-action" href="#sg-thread"><i class="bi bi-chat" aria-hidden="true"></i>Comment</a>
                    </div>
                </div>
            </li>
        </ol>
    </section>

    <section class="sg-block" aria-labelledby="sg-msg">
        <h2 id="sg-msg" class="sf-section-title">Messages</h2>
        <div class="sf-panel">
            <div class="sf-bubbles">
                <span class="sf-bubble__day">Today</span>
                <div class="sf-bubble sf-bubble--them">Are you coming to the study group tonight?</div>
                <div class="sf-bubble__meta">18:02</div>
                <div class="sf-bubble sf-bubble--me">Yes, I will bring the notes.</div>
                <div class="sf-bubble__meta">18:05</div>
            </div>
        </div>
    </section>

    <section class="sg-block" aria-labelledby="sg-stream">
        <h2 id="sg-stream" class="sf-section-title">Notification stream</h2>
        <div class="sf-stream">
            <div class="sf-stream__day">
                <h3 class="sf-stream__dayname">Today</h3>
                <ol class="sf-stream__list">
                    <li class="sf-stream__item is-unread">
                        <span class="sf-stream__node"><i class="bi bi-heart-fill" aria-hidden="true"></i></span>
                        <p class="sf-stream__text"><a href="#sg-stream">Ben Okafor</a> liked your post.<span class="sf-stream__time">2h</span></p>
                        <span class="sf-dot" aria-label="Unread"></span>
                    </li>
                    <li class="sf-stream__item">
                        <span class="sf-stream__node"><i class="bi bi-chat" aria-hidden="true"></i></span>
                        <p class="sf-stream__text"><a href="#sg-stream">Asha Rao</a> commented: I have them.<span class="sf-stream__time">4h</span></p>
                    </li>
                </ol>
            </div>
            <div class="sf-stream__day">
                <h3 class="sf-stream__dayname">Yesterday</h3>
                <ol class="sf-stream__list">
                    <li class="sf-stream__item">
                        <span class="sf-stream__node"><i class="bi bi-person" aria-hidden="true"></i></span>
                        <p class="sf-stream__text"><a href="#sg-stream">Dana Lopez</a> started following you.<span class="sf-stream__time">Yesterday, 18:20</span></p>
                    </li>
                </ol>
            </div>
        </div>
    </section>

    <section class="sg-block" aria-labelledby="sg-data">
        <h2 id="sg-data" class="sf-section-title">Panels, stats and tables</h2>
        <div class="sf-stats" style="margin-bottom: 16px">
            <div class="sf-panel sf-stat"><span class="sf-stat__num">1,284</span><span class="sf-stat__label">Members</span></div>
            <div class="sf-panel sf-stat"><span class="sf-stat__num">312</span><span class="sf-stat__label">Posts this week</span></div>
            <div class="sf-panel sf-stat"><span class="sf-stat__num">4</span><span class="sf-stat__label">Unread feedback</span></div>
        </div>
        <div class="sf-table-wrap sf-table-wrap--tall">
            <table class="sf-table">
                <thead><tr><th scope="col">Member</th><th scope="col">Email</th><th scope="col">Status</th><th scope="col" class="sf-num">Posts</th><th scope="col" class="sf-actions"><span class="sf-visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                <?php foreach ([['Asha Rao', 'asha@example.com', 'Active', 42], ['Ben Okafor', 'ben@example.com', 'Active', 17], ['Chen Wei', 'chen.wei.long.address@example.com', 'Suspended', 3]] as [$n, $m, $st, $p]): ?>
                    <tr>
                        <td><span class="sf-table__person"><span class="sf-avatar sf-avatar--sm sf-avatar--initials"><?= e(implode('', array_map(fn($w) => $w[0], explode(' ', $n)))) ?></span><?= e($n) ?></span></td>
                        <td><?= e($m) ?></td>
                        <td><span class="sf-badge <?= $st === 'Active' ? 'sf-badge--ok' : 'sf-badge--danger' ?>"><?= e($st) ?></span></td>
                        <td class="sf-num"><?= (int) $p ?></td>
                        <td class="sf-actions"><button type="button" class="sf-btn sf-btn--quiet sf-btn--sm">View</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="sg-block" aria-labelledby="sg-empty">
        <h2 id="sg-empty" class="sf-section-title">Empty state and loading</h2>
        <div class="sf-panel">
            <div class="sf-empty">
                <div class="sf-empty__icon"><i class="bi bi-people" aria-hidden="true"></i></div>
                <p class="sf-empty__title">Your feed is empty</p>
                <p>Follow a few people and their posts will show up here.</p>
                <a class="sf-btn sf-btn--primary" href="#sg-empty">Find people</a>
            </div>
        </div>
        <div class="sf-panel" aria-hidden="true">
            <div class="sf-row"><span class="sf-skel sf-skel--circle"></span><div class="sf-grow"><span class="sf-skel" style="width: 40%"></span><span class="sf-skel" style="width: 25%"></span></div></div>
            <span class="sf-skel" style="margin-top: 12px"></span><span class="sf-skel" style="width: 80%"></span>
        </div>
    </section>

    <script>
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-sg-toast]');
        if (b && window.SF) SF.toast(b.getAttribute('data-sg-toast'), b.getAttribute('data-sg-type') || 'ok');
    });
    </script>
    <?php
}

function sg_aside(): void
{
    ?>
    <section class="sf-panel">
        <div class="sf-panel__head"><h2 class="sf-panel__title">People you may know</h2></div>
        <ul class="sf-list">
            <?php foreach ([['Asha Rao', 'Design, 2nd year'], ['Ben Okafor', 'Followed by Chen'], ['Dana Lopez', 'New here']] as [$n, $s]): ?>
            <li>
                <span class="sf-avatar sf-avatar--sm sf-avatar--initials"><?= e(implode('', array_map(fn($w) => $w[0], explode(' ', $n)))) ?></span>
                <div class="sf-list__main"><a class="sf-list__title" href="#main"><?= e($n) ?></a><span class="sf-list__sub"><?= e($s) ?></span></div>
                <button type="button" class="sf-btn sf-btn--secondary sf-btn--sm">Follow</button>
            </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section class="sf-panel sf-panel--quiet">
        <p class="sf-small sf-muted">The aside shows on screens 992px and wider.</p>
    </section>
    <?php
}

switch ($shell) {
    case 'admin':
        require_once __DIR__ . '/includes/layout_admin.php';
        admin_header('Styleguide', 'dashboard', ['head' => sg_style()]);
        sg_content($shell);
        admin_footer();
        break;

    case 'auth':
        require_once __DIR__ . '/includes/layout_auth.php';
        auth_header('Log in', ['head' => sg_style()]);
        ?>
        <h1>Log in</h1>
        <p class="sf-auth__lead">Welcome back. Your friends posted while you were away.</p>
        <div class="sf-alert sf-alert--error" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><div>That email and password do not match. Check both and try again.</div></div>
        <form onsubmit="return false" novalidate>
            <div class="sf-field">
                <label class="sf-label" for="sg-login-email">Email</label>
                <input class="sf-input" id="sg-login-email" type="email" autocomplete="off">
            </div>
            <div class="sf-field">
                <label class="sf-label" for="sg-login-pw">Password</label>
                <input class="sf-input" id="sg-login-pw" type="password" autocomplete="off">
                <p class="sf-help"><a href="<?= e(route('forgot')) ?>">Forgot your password?</a></p>
            </div>
            <button type="submit" class="sf-btn sf-btn--primary sf-btn--block sf-btn--lg" style="margin-top: 16px">Log in</button>
        </form>
        <div class="sf-or">or</div>
        <a class="sf-btn sf-btn--google sf-btn--block sf-btn--lg" href="#main"><i class="bi bi-google" aria-hidden="true"></i>Continue with Google</a>
        <p class="sf-auth__alt">New here? <a href="<?= e(route('register')) ?>">Create an account</a></p>
        <p class="sf-auth__alt"><?php foreach (['app' => 'Member app', 'admin' => 'Admin', 'public' => 'Public'] as $k => $l): ?><a href="<?= e(url('styleguide.php?shell=' . $k)) ?>"><?= e($l) ?> shell</a><br><?php endforeach; ?></p>
        <?php
        sg_page_links();
        auth_footer();
        break;

    case 'public':
        require_once __DIR__ . '/includes/public_layout.php';
        public_header('Styleguide', '');
        echo sg_style();
        echo '<div class="container pub-container" style="padding-bottom: 64px">';
        sg_content($shell);
        echo '</div>';
        public_footer();
        break;

    default:
        require_once __DIR__ . '/includes/layout_app.php';
        app_header('Styleguide', 'feed', ['aside' => 'sg_aside', 'head' => sg_style()]);
        sg_content($shell);
        app_footer();
}
