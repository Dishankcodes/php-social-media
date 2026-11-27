<?php
require_once __DIR__ . '/includes/app.php';

// Feedback is for logged-in users (the page renders the user sidebar).
$uid = require_login();
csrf_protect_post();

$me = db_one('SELECT first_name, last_name, email FROM users WHERE id = ?', [$uid]) ?? [];
$accountName  = trim(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? ''));
$accountEmail = (string)($me['email'] ?? ($_SESSION['email'] ?? ''));

$errors = [];
$old = ['full_name' => $accountName, 'email' => $accountEmail, 'rating' => 0, 'review' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name   = post_str('full_name', 100);
    // Logged-in users always submit under their account email, so nobody can plant
    // feedback into another user's "previous feedback" list by typing their address.
    $email  = $accountEmail !== '' ? $accountEmail : post_str('email', 191);
    $rating = post_int('rating');
    $review = post_str('review', 2000);
    $old = ['full_name' => $name, 'email' => $email, 'rating' => $rating, 'review' => $review];

    if ($name === '') $errors[] = 'Please enter your name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if ($rating < 1 || $rating > 5) $errors[] = 'Please choose a rating from 1 to 5 stars.';
    if (mb_strlen($review) < 3) $errors[] = 'Please write a short review.';
    if (!$errors && !rate_limit('feedback_submit', 5, 3600)) {
        $errors[] = 'You have sent a lot of feedback recently. Please try again later.';
    }

    if (!$errors) {
        try {
            db_query('INSERT INTO feedback (user_id, full_name, email, rating, review) VALUES (?, ?, ?, ?, ?)', [$uid, $name, $email, $rating, $review]);
            flash('feedback_success', 'Thank you! Your feedback was submitted successfully.');
            redirect('feedback.php'); // PRG: refreshing will not resubmit
        } catch (mysqli_sql_exception $ex) {
            error_log('[SocialFlow] feedback insert failed: ' . $ex->getMessage());
            $errors[] = 'Could not save your feedback. Please try again later.';
        }
    }
}

$success_msg = flash('feedback_success');

// The current user's own previous feedback (linked by account id, never by email, so a
// re-registered address cannot see a deleted account's reviews).
$myFeedback = db_all('SELECT full_name, rating, review, created_at FROM feedback WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 10', [$uid]);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Feedback / Review Page</title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    
    
<?= csrf_meta() ?>
<link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.min.css">
    <script src="assets/js/jquery-3.7.1.min.js"></script>
    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <?= csrf_script() ?>
<style>
  @font-face {
  font-family: "bootstrap-icons";
  src: url("assets/fonts/bootstrap-icons.woff2") format("woff2"),
       url("assets/fonts/bootstrap-icons.woff") format("woff");
}
    body {
        margin: 0;
        font-family: 'Segoe UI', sans-serif;
        background-color: var(--bg-color);
        color: var(--text-color);
        transition: background-color 0.3s, color 0.3s;
    }

   
    :root {
        --bg-color: #f9fafb;
        --text-color: #111827;
        --sidebar-bg: #fff;
        --sidebar-text: #374151;
        --sidebar-border: #e5e7eb;
        --hover-bg: #f3f4f6;
    }

    /* Dark mode variables */
    body.dark-mode {
        --bg-color: #1f2937;
        --text-color: #f9fafb;
        --sidebar-bg: #111827;
        --sidebar-text: #e5e7eb;
        --sidebar-border: #374151;
        --hover-bg: #374151;
    }

    .wrapper {
        display: flex;
    }

    /* Sidebar */
    .sidebar {
        width: 240px;
        background-color: var(--sidebar-bg);
        border-right: 1px solid var(--sidebar-border);
        height: 100vh;
        position: fixed;
        top: 0;
        left: 0;
        padding-top: 10px;
        transition: all 0.3s ease;
        overflow-y: hidden;
        z-index: 1000;
        color: var(--sidebar-text);
    }

    .sidebar.collapsed {
        width: 70px;
    }

    .sidebar .logo {
        padding: 0 20px;
        margin-bottom: 20px;
        font-size: 20px;
        font-weight: bold;
        color: #6d28d9;
        white-space: nowrap;
        overflow: hidden;
    }

    .sidebar .menu {
        display: flex;
        flex-direction: column;
        height: 100%;
    }

    .sidebar .menu a {
        padding: 12px 20px;
        display: flex;
        align-items: center;
        gap: 10px;
        text-decoration: none;
        color: var(--sidebar-text);
        font-weight: 500;
        border-radius: 6px;
        margin: 0;
        transition: background 0.2s, color 0.2s;
        white-space: nowrap;
    }

    .sidebar .menu a.active {
        background-color: #6d28d9;
        color: white;
    }

    .sidebar .menu a:hover {
        background-color: var(--hover-bg);
    }

    .sidebar .menu a.active:hover {
        background-color: #5b21b6;
    }

    .sidebar .menu a.logout {
        color: #dc2626;
    }

    .sidebar .menu a.logout:hover {
        background-color: #fee2e2;
    }

    .sidebar .icon {
        font-size: 18px;
    }

    
    .sidebar.collapsed .menu a span.text {
        display: none;
    }


    .main {
        flex-grow: 1;
        padding: 20px;
        transition: margin-left 0.3s ease;
        margin-left: 240px; 
        width: 100%;
    }

    .sidebar.collapsed + .main {
        margin-left: 70px; 
    }

   
    .topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 20px;
    }

    .toggle-btn {
        background: none;
        border: none;
        font-size: 20px;
        cursor: pointer;
        color: var(--text-color);
    }

    .dark-mode-btn {
        background: none;
        border: none;
        font-size: 18px;
        cursor: pointer;
        color: var(--text-color);
    }
    .container {
        max-width: 700px;
        margin: 50px auto;
        padding: 30px;
        border-radius: 10px;
        box-shadow: 0px 5px 20px rgba(0,0,0,0.1);
    }

    h1 {
        text-align: center;
          color: var(--text-color);
    }

    form {
        display: flex;
        flex-direction: column;
    }

    label {
        margin-top: 15px;
        font-weight: bold;
          color: var(--text-color);
    }

    input[type="text"],
    input[type="email"],
    textarea {
        padding: 10px;
        margin-top: 5px;
        border-radius: 5px;
        border: 1px solid #ccc;
        font-size: 16px;
        width: 100%;
        box-sizing: border-box;
    }

    textarea {
        resize: vertical;
        min-height: 100px;
    }

    /* --- Star Rating --- */
    .stars {
        display: flex;
        flex-direction: row-reverse;
        justify-content: flex-end;
        margin-top: 5px;
    }

    .stars input {
        display: none;
    }

    .stars label {
        font-size: 30px;
        color: #ccc;
        padding: 0 5px;
        cursor: pointer;
        transition: 0.3s;
    }

    .stars input:checked ~ label,
    .stars label:hover,
    .stars label:hover ~ label {
        color: #ffca08;
    }

    /* --- Button --- */
    button {
        margin-top: 20px;
        padding: 12px;
        font-size: 18px;
        border: none;
        background-color: #007BFF;
        color: #fff;
        border-radius: 5px;
        cursor: pointer;
        transition: 0.3s;
    }

    button:hover {
        background-color: #0056b3;
    }

    /* --- Review Display --- */
    .review {
        background: #f9f9f9;
        border-left: 5px solid #007BFF;
        padding: 15px;
        margin-top: 20px;
        border-radius: 5px;
    }

    .review h3 {
        margin: 0;
        color: #007BFF;
    }

    .review p {
        margin: 5px 0;
        color: #333;
    }

    .review .stars-display {
        color: #ffca08;
        font-size: 18px;
    }

</style>
</head>
<body>
    
<div class="wrapper">
    
    <aside class="sidebar" id="sidebar">
        <div class="logo">
            <p>SocialFlow</p>
        </div>
        <nav class="menu">
           
            <a href="logout.php?token=<?= e(csrf_token()) ?>" style="color:red;">
  <i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="text">Logout</span> </a>

<a href="feed.php">
  <i class="bi bi-houses" aria-hidden="true"></i><span class="text">Feed</span></a>

<a href="post.php">
  <i class="bi bi-plus-circle" aria-hidden="true"></i><span class="text">Posts</span></a>

<a href="messages.php">
  <i class="bi bi-chat" aria-hidden="true"></i><span class="text">Messages</span></a>

<a href="search.php">
  <i class="bi bi-search" aria-hidden="true"></i><span class="text">Search</span> </a>

<a href="profile.php">
  <i class="bi bi-person-circle" aria-hidden="true"></i><span class="text">Profile</span>
</a>

<a href="setting.php">
  <i class="bi bi-gear" aria-hidden="true"></i><span class="text">Settings</span></a>

<a href="feedback.php" class="active">
  <i class="bi bi-chat-square-text" aria-hidden="true"></i>  <span class="text">Feedback</span></a>
        </nav>
    </aside>

    <!-- Main Content -->
    <div class="main" id="main">
        <div class="topbar">
            <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
            <h1></h1>
            <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
        </div>
        <div class="container">
    <h1>Feedback &amp; Reviews</h1>
<?php if ($success_msg): ?>
    <div class="alert alert-success"><?= e($success_msg) ?></div>
<?php endif; ?>
<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>
<form id="feedbackForm" method="POST">
    <?= csrf_field() ?>

    <label for="name">Your Name</label>
    <input type="text" id="name" name="full_name" placeholder="Enter your name" maxlength="100" value="<?= e($old['full_name']) ?>" required>

    <label for="email">Email</label>
    <input type="email" id="email" name="email" placeholder="Enter your email" maxlength="191" value="<?= e($old['email']) ?>"<?= $accountEmail !== '' ? ' readonly' : '' ?> required>

    <label for="rating">Rating</label>
    <div class="stars">
        <input type="radio" name="rating" id="star5" value="5"<?= (int)$old['rating'] === 5 ? ' checked' : '' ?>><label for="star5">&#9733;</label>
        <input type="radio" name="rating" id="star4" value="4"<?= (int)$old['rating'] === 4 ? ' checked' : '' ?>><label for="star4">&#9733;</label>
        <input type="radio" name="rating" id="star3" value="3"<?= (int)$old['rating'] === 3 ? ' checked' : '' ?>><label for="star3">&#9733;</label>
        <input type="radio" name="rating" id="star2" value="2"<?= (int)$old['rating'] === 2 ? ' checked' : '' ?>><label for="star2">&#9733;</label>
        <input type="radio" name="rating" id="star1" value="1"<?= (int)$old['rating'] === 1 ? ' checked' : '' ?>><label for="star1">&#9733;</label>
    </div>

    <label for="review">Your Review</label>
    <textarea id="review" name="review" placeholder="Write your review here..." maxlength="2000" required><?= e($old['review']) ?></textarea>

    <button type="submit">Submit Feedback</button>
</form>

    <div id="reviewsSection">
        <?php if ($myFeedback): ?>
            <h2 class="h5 mt-4">Your previous feedback</h2>
            <?php foreach ($myFeedback as $fb): $st = max(0, min(5, (int)$fb['rating'])); ?>
                <div class="review">
                    <h3><?= e($fb['full_name']) ?></h3>
                    <div class="stars-display"><?= str_repeat('★', $st) . str_repeat('☆', 5 - $st) ?></div>
                    <p><?= nl2br(e($fb['review'])) ?></p>
                    <small><?= e($fb['created_at']) ?></small>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

    </div>
</div>


<script>
      function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const main = document.getElementById('main');
        sidebar.classList.toggle('collapsed');
        main.classList.toggle('collapsed');
    }

    // Dark mode toggle
    function toggleDarkMode() {
        document.body.classList.toggle('dark-mode');
        // Save preference
        if (document.body.classList.contains('dark-mode')) {
            localStorage.setItem('theme', 'dark');
        } else {
            localStorage.setItem('theme', 'light');
        }
    }

    // Load saved theme
    window.onload = function() {
        if (localStorage.getItem('theme') === 'dark') {
            document.body.classList.add('dark-mode');
        }
    }

    // Radios are visually hidden (star widget), so validate the rating here; the server re-checks.
    document.getElementById('feedbackForm').addEventListener('submit', function (ev) {
        if (!document.querySelector('input[name="rating"]:checked')) {
            ev.preventDefault();
            alert('Please select a rating');
        }
    });
</script>
</body>
</html>
