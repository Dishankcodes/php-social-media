<?php
// terms.php — terms of use, in plain language, for a free non-commercial student project.
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/public_layout.php';

$siteName = SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
$owner = SITE_OWNER !== '' ? SITE_OWNER : 'the developer who runs it';

public_header(
    'Terms of use',
    'terms',
    'The rules for using SocialFlow, a free open-source social network run as a student portfolio project, written in plain language.'
);

$sections = [
    'about-these-terms' => 'About these terms',
    'who-can-use'       => 'Who can use SocialFlow',
    'your-account'      => 'Your account',
    'acceptable-use'    => 'Acceptable use',
    'your-content'      => 'Your content',
    'moderation'        => 'Moderation and suspension',
    'no-warranty'       => 'No warranty',
    'liability'         => 'Limitation of liability',
    'leaving'           => 'Leaving SocialFlow',
    'changes'           => 'Changes to these terms',
    'contact'           => 'Contact',
];
?>

<section class="pub-page-head">
    <div class="container pub-container">
        <h1>Terms of use</h1>
        <p class="pub-lead">
            <?= e($siteName) ?> is a free, non-commercial social network built as an open-source student
            portfolio project. These terms explain, in plain language, what you can expect from the site
            and what is expected of you. By creating an account or using the site, you agree to them.
        </p>
        <p class="pub-meta">Last updated: 27 November 2026</p>
    </div>
</section>

<div class="container pub-container">
    <div class="pub-doc">
        <aside class="pub-toc" aria-labelledby="toc-title">
            <p class="pub-toc-title" id="toc-title">On this page</p>
            <nav><ol>
                <?php foreach ($sections as $id => $label): ?>
                    <li><a href="#<?= e($id) ?>"><?= e($label) ?></a></li>
                <?php endforeach; ?>
            </ol></nav>
        </aside>

        <article class="pub-prose">
            <h2 id="about-these-terms">About these terms</h2>
            <p>
                <?= e($siteName) ?> is run by <?= e($owner) ?> as a personal learning and portfolio
                project. It is not a company and it does not make money: there are no paid plans, no ads
                and no selling of data. The source code is public<?php if (SITE_REPO_URL !== ''): ?> on
                <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">GitHub</a><?php endif; ?>.
            </p>
            <p>
                These terms work together with the <a href="<?= e(route('privacy')) ?>">privacy policy</a>, which explains
                what information is stored and why.
            </p>
            <div class="pub-callout">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <div><p><?= e($siteName) ?> is an independent project and is not affiliated with, or endorsed by, any other social network.</p></div>
            </div>

            <h2 id="who-can-use">Who can use SocialFlow</h2>
            <ul>
                <li>You must be at least 13 years old to create an account.</li>
                <li>If you are under the age of adulthood where you live, please make sure a parent or guardian is happy for you to use the site.</li>
                <li>You may not use the site if your account was previously removed for breaking these terms.</li>
            </ul>

            <h2 id="your-account">Your account</h2>
            <ul>
                <li>Give a real email address that you can access. It is used to sign in and to reset your password.</li>
                <li>Keep your password private. Nobody from <?= e($siteName) ?> will ever ask you for it.</li>
                <li>You are responsible for what is posted from your account. If you think someone else has access to it, change your password in Settings straight away.</li>
                <li>One person may not pretend to be another person, organisation or brand.</li>
            </ul>

            <h2 id="acceptable-use">Acceptable use</h2>
            <p>Please treat other members with respect. When using <?= e($siteName) ?>, do not:</p>
            <ul>
                <li>harass, bully, threaten or abuse anyone, or encourage others to;</li>
                <li>post hateful content that attacks people for who they are;</li>
                <li>post sexual content, graphic violence, or anything involving minors in a harmful way;</li>
                <li>share other people's private information, such as addresses or phone numbers, without their permission;</li>
                <li>post spam, scams, phishing links, malware or misleading advertising;</li>
                <li>upload content you do not have the right to share, such as someone else's photos or copyrighted work;</li>
                <li>break the law, or help someone else break it;</li>
                <li>try to break into accounts, overload the site, get around its security, or collect data from it with automated tools.</li>
            </ul>
            <p>
                If you find a security problem, please report it privately through the
                <a href="<?= e(route('contact')) ?>">contact page</a> instead of testing it on other people's accounts.
            </p>

            <h2 id="your-content">Your content</h2>
            <p>
                <strong>You own what you post.</strong> Your posts, photos, videos, comments and messages remain yours.
            </p>
            <p>
                So that the site can work, you give <?= e($siteName) ?> permission to store, copy, resize and display
                your content to the people who are allowed to see it, according to your privacy settings. This
                permission is free, it is only used to run the site, and it ends when you delete the content or your
                account, except for copies kept for a short time in backups.
            </p>
            <p>
                Anything you share publicly can be seen, and possibly saved, by other people. Think before posting
                something you would not want others to keep.
            </p>

            <h2 id="moderation">Moderation and suspension</h2>
            <p>
                Site admins can review reported or rule-breaking content. To keep the site safe, the owner and admins may:
            </p>
            <ul>
                <li>remove posts, comments or media that break these terms;</li>
                <li>temporarily suspend or permanently block an account, especially for serious or repeated problems;</li>
                <li>act without notice where there is a risk of harm, spam or illegal content.</li>
            </ul>
            <p>
                If you think a decision about your account was a mistake, <a href="<?= e(route('contact')) ?>">get in touch</a> and
                explain what happened. Every message is read, although a reply can take a few days.
            </p>

            <h2 id="no-warranty">No warranty</h2>
            <p>
                <?= e($siteName) ?> is a hobby project run on free hosting. It is provided "as is", without any
                promise that it will always be available, fast or free of bugs. Features can change or be removed,
                and the site may be taken offline for maintenance or shut down entirely.
            </p>
            <div class="pub-callout pub-callout-warn">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <div><p>Please keep your own copy of anything important. Do not rely on <?= e($siteName) ?> as the only place you store photos or messages.</p></div>
            </div>

            <h2 id="liability">Limitation of liability</h2>
            <p>
                As far as the law allows, <?= e($owner) ?> is not responsible for losses that come from using, or not
                being able to use, the site. This includes lost content, downtime and anything posted by other members.
                Members are responsible for their own posts and messages.
            </p>
            <p>
                Nothing in these terms takes away rights that you have by law and that cannot be limited.
            </p>

            <h2 id="leaving">Leaving SocialFlow</h2>
            <p>
                You can stop using the site whenever you like. To delete your account, log in, open Settings and
                choose Delete account. The <a href="<?= e(route('privacy')) ?>">privacy policy</a> explains what is removed.
            </p>

            <h2 id="changes">Changes to these terms</h2>
            <p>
                These terms may be updated as the project changes. When that happens, the date at the top of this
                page will change. If you keep using the
                site after a change, the new terms apply.
            </p>

            <h2 id="contact">Contact</h2>
            <p>
                Questions about these terms? Use the <a href="<?= e(route('contact')) ?>">contact page</a><?php if (SITE_REPO_URL !== ''): ?>,
                or open an issue on <a href="<?= e(rtrim(SITE_REPO_URL, '/') . '/issues') ?>" rel="noopener" target="_blank">GitHub</a><?php endif; ?><?php if (CONTACT_EMAIL !== ''): ?>,
                or email <a href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a><?php endif; ?>.
            </p>
        </article>
    </div>
</div>

<?php public_footer(); ?>
