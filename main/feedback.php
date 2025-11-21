<?php
session_start();
include 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $name = mysqli_real_escape_string($conn, $_POST['full_name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $rating = (int)$_POST['rating'];
    $review = mysqli_real_escape_string($conn, $_POST['review']);

    $sql = "INSERT INTO feedback (full_name, email, rating, review) VALUES ('$name', '$email', $rating, '$review')";
    if(mysqli_query($conn, $sql)){
        $success_msg = "Feedback submitted successfully!";
    } else {
        $error_msg = "Error: " . mysqli_error($conn);
    }
}

// Fetch all feedback
$feedbacks = mysqli_query($conn, "SELECT * FROM feedback ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Feedback / Review Page</title>
    
    
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="bootstrap-icons.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
 <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
<style>
  @font-face {
  font-family: "bootstrap-icons";
  src: url("./bootstrap-icons.woff2") format("woff2"),
       url("./bootstrap-icons.woff") format("woff");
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
           
            <a href="login.php" style="color:red;">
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
  <i class="bi bi-gear" aria-hidden="true"></i><span class="text">Settings</span>

  <a href="feedback.php"  class="active">
  <i class="bi bi-chat-square-text" aria-hidden="true"></i>  <span class="text">Feedback</span></a>
</a>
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
    <h1>Feedback & Reviews</h1>
<form id="feedbackForm" method="POST">
    
    <label for="name">Your Name</label>
    <input type="text" id="name" name="full_name" placeholder="Enter your name" required>

    <label for="email">Email</label>
    <input type="email" id="email" name="email" placeholder="Enter your email" required>

    <label for="rating">Rating</label>
    <div class="stars">
        <input type="radio" name="rating" id="star5" value="5"><label for="star5">&#9733;</label>
        <input type="radio" name="rating" id="star4" value="4"><label for="star4">&#9733;</label>
        <input type="radio" name="rating" id="star3" value="3"><label for="star3">&#9733;</label>
        <input type="radio" name="rating" id="star2" value="2"><label for="star2">&#9733;</label>
        <input type="radio" name="rating" id="star1" value="1"><label for="star1">&#9733;</label>
    </div>

    <label for="review">Your Review</label>
    <textarea id="review" name="review" placeholder="Write your review here..." required></textarea>

    <button type="submit">Submit Feedback</button>
</form>

    <div id="reviewsSection">
        <!-- Submitted reviews will appear here -->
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

    const form = document.getElementById('feedbackForm');
    const reviewsSection = document.getElementById('reviewsSection');

    // form.addEventListener('submit', function(e){
    //     e.preventDefault();

    //     const name = document.getElementById('name').value;
    //     const email = document.getElementById('email').value;
    //     const reviewText = document.getElementById('review').value;
    //     const rating = document.querySelector('input[name="rating"]:checked')?.value;

    //     if(!rating){
    //         alert('Please select a rating');
    //         return;
    //     }

    //     // Create review element
    //     const reviewDiv = document.createElement('div');
    //     reviewDiv.classList.add('review');
    //     reviewDiv.innerHTML = `
    //         <h3>${name}</h3>
    //         <div class="stars-display">${'★'.repeat(rating)}${'☆'.repeat(5-rating)}</div>
    //         <p>${reviewText}</p>
    //         <small>${email}</small>
    //     `;

    //     reviewsSection.prepend(reviewDiv);

    //     // Reset form
    //     form.reset();
    // });
</script>
</body>
</html>
