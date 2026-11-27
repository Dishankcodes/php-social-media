<?php
/**
 * auth_chrome.php — small shared branding pieces for login.php, register.php and forget.php.
 * Pairs with assets/css/auth.css. Presentation only: no form fields or handlers live here.
 */

if (!function_exists('e')) {
    require_once __DIR__ . '/app.php';
}

function auth_site_name(): string
{
    return SITE_NAME !== '' ? SITE_NAME : 'SocialFlow';
}

/** Logo + name (links home) and the "Back to home" link. */
function auth_brand_row(): void
{
    $name = auth_site_name();
    ?>
    <div class="auth-top">
        <a class="auth-brand" href="index.php" aria-label="<?= e($name) ?> home">
            <img src="assets/img/favicon.svg" alt="" width="36" height="36">
            <span><?= e($name) ?></span>
        </a>
        <a class="auth-back" href="index.php">&larr; Back to <?= e($name) ?> home</a>
    </div>
    <?php
}

/** One-line honest note shown under the form. */
function auth_trust_note(): void
{
    $name = auth_site_name();
    ?>
    <div class="auth-note">
        <i class="bi bi-shield-check" aria-hidden="true"></i>
        <p><?= e($name) ?> is an open-source student project. Your password is stored securely (hashed) and never shared.
            <a href="privacy.php">Privacy</a> &middot; <a href="terms.php">Terms</a></p>
    </div>
    <?php
}

/** Small in-flow footer: Home · About · Help · Privacy · Terms · Contact. */
function auth_footer(): void
{
    $name = auth_site_name();
    ?>
    <footer class="auth-footer">
        <nav aria-label="Site">
            <a href="index.php">Home</a><span class="auth-footer-sep" aria-hidden="true">&middot;</span>
            <a href="about.php">About</a><span class="auth-footer-sep" aria-hidden="true">&middot;</span>
            <a href="help.php">Help</a><span class="auth-footer-sep" aria-hidden="true">&middot;</span>
            <a href="privacy.php">Privacy</a><span class="auth-footer-sep" aria-hidden="true">&middot;</span>
            <a href="terms.php">Terms</a><span class="auth-footer-sep" aria-hidden="true">&middot;</span>
            <a href="contact.php">Contact</a>
        </nav>
        <p>&copy; <?= e(date('Y')) ?> <?= e($name) ?> &middot; an open-source student project<?php if (SITE_OWNER !== ''): ?> by
            <?php if (SITE_OWNER_URL !== ''): ?><a href="<?= e(SITE_OWNER_URL) ?>" rel="noopener" target="_blank"><?= e(SITE_OWNER) ?></a><?php else: ?><?= e(SITE_OWNER) ?><?php endif; ?><?php endif; ?><?php if (SITE_REPO_URL !== ''): ?> &middot;
            <a href="<?= e(SITE_REPO_URL) ?>" rel="noopener" target="_blank">Source code</a><?php endif; ?></p>
    </footer>
    <?php
}
