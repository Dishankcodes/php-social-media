<?php
// index.php — public landing page. Logged-in users go straight to their feed.
require_once __DIR__ . '/includes/app.php';

if (current_user_id()) {
    redirect('feed.php');
}
if (!empty($_SESSION['admin_id']) || !empty($_SESSION['adminname'])) {
    redirect('admin_dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="SocialFlow - share posts, follow friends and chat with your community.">
    <title>SocialFlow - Connect, Share, Chat</title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/static_site.css">
    <style>
        .landing-box {
            max-width: 460px; width: 100%; margin: auto;
            padding: 32px; border-radius: 8px; position: relative; z-index: 1;
        }
        body.light-mode .landing-box { background: rgba(255, 255, 255, 0.9); }
        body.dark-mode  .landing-box { background: rgba(30, 30, 30, 0.9); }
        .feature { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 12px; }
        .feature i { font-size: 1.3rem; color: #0d6efd; }
    </style>
</head>
<body class="dark-mode d-flex flex-column min-vh-100">
    <a class="skip-link" href="#main">Skip to content</a>

    <nav id="sidebar" aria-label="Site pages">
        <button type="button" class="sf-close" aria-label="Close menu">&times;</button>
        <a href="index.php" class="active" aria-current="page">Home</a>
        <a href="login.php">Login</a>
        <a href="register.php">Create account</a>
        <a href="about.html">About</a>
        <a href="help.html">Help / FAQ</a>
        <a href="privacy.html">Privacy Policy</a>
        <a href="contact.html">Contact Us</a>
    </nav>

    <header class="sf-topbar">
        <button type="button" id="sidebarToggle" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false">&#9776;</button>
        <button type="button" id="themeToggle" class="btn btn-sm btn-outline-primary">&#9728; Light Mode</button>
    </header>

    <main id="main" class="flex-grow-1 d-flex align-items-center px-3 pb-4">
        <div class="landing-box shadow">
            <h1 class="h3 mb-1">SocialFlow</h1>
            <p class="text-muted-sf mb-4">Connecting people, ideas and creativity in one place.</p>

            <div class="feature"><i class="bi bi-images" aria-hidden="true"></i><div>Share posts, photos and videos with your followers.</div></div>
            <div class="feature"><i class="bi bi-people" aria-hidden="true"></i><div>Find people, follow them and see their posts in your feed.</div></div>
            <div class="feature"><i class="bi bi-chat-dots" aria-hidden="true"></i><div>Chat privately with direct messages.</div></div>
            <div class="feature mb-4"><i class="bi bi-bell" aria-hidden="true"></i><div>Get notified about likes, comments and new followers.</div></div>

            <a href="login.php" class="btn btn-primary w-100 mb-2">Login</a>
            <a href="register.php" class="btn btn-outline-primary w-100">Create an account</a>

            <p class="text-center small mt-3 mb-0">
                <a href="about.html">About</a> &middot;
                <a href="help.html">Help</a> &middot;
                <a href="privacy.html">Privacy</a> &middot;
                <a href="contact.html">Contact</a>
            </p>
        </div>
    </main>

    <footer class="sf-footer">
        &copy; <?= e(date('Y')) ?> SocialFlow
        | <a href="privacy.html">Privacy</a>
        | <a href="contact.html">Contact</a>
    </footer>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/static_site.js"></script>
</body>
</html>
