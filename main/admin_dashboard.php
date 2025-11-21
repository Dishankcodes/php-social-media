<?php
session_start();
include 'db_connect.php';

// Total Users
$userQuery = "SELECT COUNT(*) as total_users FROM users";
$userResult = mysqli_query($conn, $userQuery);
$userRow = mysqli_fetch_assoc($userResult);
$totalUsers = $userRow['total_users'];

$postQuery = "SELECT COUNT(*) as total_post from posts";
$postResult = mysqli_query($conn, $postQuery);
$postRow = mysqli_fetch_assoc($postResult);
$totalPosts = $postRow["total_post"];


// Active Users 
$activeQuery = "SELECT COUNT(*) as active_now FROM users WHERE status=1";
$activeResult = mysqli_query($conn, $activeQuery);
$activeRow = mysqli_fetch_assoc($activeResult);
$activeNow = $activeRow['active_now'];

// Total Feedback
$feedbackQuery = "SELECT COUNT(*) as total_feedback FROM feedback";
$feedbackResult = mysqli_query($conn, $feedbackQuery);
$feedbackRow = mysqli_fetch_assoc($feedbackResult);
$totalFeedback = $feedbackRow['total_feedback'];

// Feedback star breakdown
$starsBreakdown = [];
for ($i = 1; $i <= 5; $i++) {
  $starQuery = "SELECT COUNT(*) as count FROM feedback WHERE rating=$i";
  $starResult = mysqli_query($conn, $starQuery);
  $starRow = mysqli_fetch_assoc($starResult);
  $starsBreakdown[$i] = $starRow['count'];
}

// Admin counts
$totalAdmins = $conn->query("SELECT COUNT(*) as total FROM admins")->fetch_assoc()['total'];
$totalSuperadmin = $conn->query("SELECT COUNT(*) as total FROM admins WHERE role='superadmin'")->fetch_assoc()['total'];
$totalEditor = $conn->query("SELECT COUNT(*) as total FROM admins WHERE role='editor'")->fetch_assoc()['total'];
$totalViewer = $conn->query("SELECT COUNT(*) as total FROM admins WHERE role='viewer'")->fetch_assoc()['total'];

// Suspended Users
$suspendedUserQuery = "SELECT COUNT(*) AS suspended_users FROM users WHERE status = 'suspended'";
$suspendedUserResult = mysqli_query($conn, $suspendedUserQuery);
$suspendedRow = mysqli_fetch_assoc($suspendedUserResult);
$suspendedUsers = $suspendedRow['suspended_users'];

$blockedQuery = "SELECT COUNT(*) as blocked_users FROM users WHERE status='blocked'";
$blockedResult = mysqli_query($conn, $blockedQuery);
$blockedRow = mysqli_fetch_assoc($blockedResult);
$blockedUsers = $blockedRow['blocked_users'];
// New Signups Today
$newSignupQuery = "SELECT COUNT(*) AS today_signups FROM users WHERE DATE(created_at) = CURDATE()";
$newSignupResult = mysqli_query($conn, $newSignupQuery);
$newSignupRow = mysqli_fetch_assoc($newSignupResult);
$todaySignups = $newSignupRow['today_signups'];

// Recent user registrations
$userActivity = "
  SELECT CONCAT(first_name, ' ', last_name) AS name, 'Created an account' AS action, created_at AS time
  FROM users";

// Recent posts
$postActivity = "
 SELECT CONCAT(u.first_name, ' ', u.last_name) AS name, 
         'Posted something' AS action, 
         p.created_at AS time FROM posts p JOIN users u ON p.user_id = u.id ";

// Recent feedback 
$feedbackActivity = "
  SELECT f.full_name AS name, 
         'Gave feedback' AS action, 
         f.created_at AS time
  FROM feedback f
";

// Admin actions
$adminAction = "
SELECT 
    COALESCE(p.full_name, a.adminname) AS name, 
    'New Admin Added By Superadmin' AS action, 
    a.created_at AS time
FROM admins a
LEFT JOIN admin_profiles p ON p.admin_id = a.id";


// Combine and order
$combinedQuery = "SELECT * FROM (  $userActivity UNION ALL $postActivity UNION ALL $feedbackActivity UNION ALL $adminAction ) AS combined
     ORDER BY time DESC LIMIT 15 ";

$activityResult = mysqli_query($conn, $combinedQuery);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard</title>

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
      font-family: Arial, sans-serif;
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
      --card-bg: #fff;
      --card-text: #111827;
      --text-muted: #6b7280;
      --card-hover: #e5e7eb;
    }

    body.dark-mode {
      --bg-color: #1f2937;
      --text-color: #f9fafb;
      --sidebar-bg: #111827;
      --sidebar-text: #e5e7eb;
      --sidebar-border: #374151;
      --hover-bg: #374151;
      --card-bg: #1f2937;
      --card-text: #f9fafb;
      --text-muted: #d1d5db;
      --card-hover: #374151;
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

    .sidebar.collapsed+.main {
      margin-left: 70px;
    }


    .topbar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 20px;
    }

    .toggle-btn,
    .dark-mode-btn {
      background: none;
      border: none;
      font-size: 20px;
      cursor: pointer;
      color: var(--text-color);
      transition: color 0.3s;
    }


    .card {
      background-color: var(--card-bg);
      color: var(--card-text);
      border-radius: 1rem;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
      transition: background-color 0.3s, color 0.3s, transform 0.2s, box-shadow 0.2s;
      cursor: pointer;
    }

    .card:hover {
      background-color: var(--card-hover);
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
    }

    .stat-value {
      font-size: 1.5rem;
      font-weight: bold;
    }

    .stat-change {
      font-size: 0.85rem;
      color: var(--text-muted);
    }

    .text-muted {
      color: var(--text-muted) !important;
      transition: color 0.3s;
    }

    #activity-list .d-flex {
      transition: background-color 0.3s;
    }

    #activity-list .d-flex:hover {
      background-color: var(--hover-bg);
      border-radius: 8px;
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
        <a href="login.php" class="logout"><i class="bi bi-box-arrow-right"></i> <span class="text">Logout</span></a>
        <a href="admin_dashboard.php" class="active"><i class="bi bi-house-door"></i> <span
            class="text">Dashboard</span></a>
        <a href="admin_user.php"><i class="bi bi-people"></i> <span class="text">Users</span></a>
        <a href="admin_post.php"><i class="bi bi-chat-dots"></i><span class="text">Posts</span></a>
        <a href="admin_profiles.php"><i class="bi bi-person-badge"></i>
          <span class="text">Profile</span></a>
        <a href="control.php"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
        <a href="review.php"><i class="bi bi-chat-square-text"></i> <span class="text">Review</span></a>
        <a href="admin_setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>

      </nav>
    </aside>

    <div class="main" id="main">
      <div class="topbar">
        <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
        <h1>Dashboard</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>


      <div class="mb-5">
        <p class="text-muted">Overview of your social media platform</p>


        <!-- Stats Grid -->
        <div class="row g-4 mb-5" style="color:black">

          <!-- Total Users Card -->
          <div class="col-md-3">
            <a href="admin_user.php" style="text-decoration:none">
              <div class="card p-3" style="cursor:pointer;">
                <div class="d-flex justify-content-between align-items-center">
                  <span class="fw-medium">Total Users</span>
                  <i class="bi bi-people-fill text-primary"></i>
                </div>
                <div class="stat-value"><?php echo htmlspecialchars($totalUsers); ?></div>
              </div>
            </a>
          </div>
          <!-- Total Posts Card  -->
          <div class="col-md-3">
            <a href="admin_post.php" style="text-decoration:none">
              <div class="card p-3">
                <div class="d-flex justify-content-between align-items-center">
                  <span class="fw-medium">Total Posts</span>
                  <i class="bi bi-chat-dots-fill text-success"></i>
                </div>
                <div class="stat-value"><?php echo htmlspecialchars($totalPosts); ?></div>
              </div>
            </a>
          </div>

          <!-- Engagement Card -->
          <div class="col-md-3">
            <a href="admin_user.php" style="text-decoration:none">
              <div class="card p-1">
                <div class="d-flex justify-content-between align-items-center">
                  <span>Manage Users</span>
                  <i class="bi bi-slash-circle text-danger"></i>
                </div>
                <small class="text-muted">Activate: <?= $activeNow ?></small>
                <small class="text-muted">Suspended: <?= $suspendedUsers ?></small>
                <small class="text-muted">Blocked: <?= $blockedUsers ?></small>
              </div>
            </a>
          </div>

          <!-- Active Users Card -->
          <div class="col-md-3">
            <a href="admin_user.php" style="text-decoration:none">
              <div class="card p-3">
                <div class="d-flex justify-content-between align-items-center">
                  <span class="fw-medium">New Users (Today)</span>
                  <i class="bi bi-person-plus-fill text-success"></i>

                </div>
                <div class="stat-value"><?php echo $todaySignups; ?></div>
              </div>
            </a>
          </div>
        </div>

        <!-- Feedback Section -->
        <div class="row g-4" style="color:black">
          <div class="col-md-6">
            <a href="review.php" style="text-decoration:none">
              <div class="card p-3" style="cursor:pointer;">
                <h5 class="fw-bold">Feedback Summary</h5>
                <p class="text-muted">Total feedbacks and star ratings</p>
                <div class="mt-3">
                  <p><strong>Total Feedbacks:</strong> <?php echo $totalFeedback; ?></p>
                  <ul>
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                      <li><?php echo $i; ?> Star: <?php echo $starsBreakdown[$i]; ?></li>
                    <?php endfor; ?>
                  </ul>
                </div>
              </div>
            </a>
          </div>


          <!-- Recent Activity (dummy for now) -->
          <div class="col-md-6">
            <div class="card p-3">
              <h5 class="fw-bold">Recent Activity</h5>
              <p class="text-muted">Latest actions on your platform</p>
              <div id="activity-list" class="mt-3">
                <?php
                if (!$activityResult) {
                  echo "<p class='text-danger'>SQL Error: " . mysqli_error($conn) . "</p>";
                } elseif (mysqli_num_rows($activityResult) > 0) {
                  while ($act = mysqli_fetch_assoc($activityResult)) {

                    // assign icons
                    $icon = '';
                    if (stripos($act['action'], 'post') !== false)
                      $icon = '<i class="bi bi-chat-left-text text-primary me-2"></i>';
                    elseif (stripos($act['action'], 'feedback') !== false)
                      $icon = '<i class="bi bi-star text-warning me-2"></i>';
                    elseif (stripos($act['action'], 'account') !== false)
                      $icon = '<i class="bi bi-person-plus text-success me-2"></i>';
                    elseif (stripos($act['action'], 'admin') !== false)
                      $icon = '<i class="bi bi-shield-lock text-purple me-2"></i>';
                    elseif (stripos($act['action'], 'block') !== false)
                      $icon = '<i class="bi bi-slash-circle text-danger me-2"></i>';

                    echo '
      <div class="d-flex justify-content-between align-items-center border-bottom py-2">
        <div>
          <p class="fw-medium mb-0">' . $icon . htmlspecialchars($act['name']) . '</p>
          <p class="text-muted small mb-0">' . htmlspecialchars($act['action']) . '</p>
        </div>
        <span class="text-muted small">' . date('M d, Y h:i A', strtotime($act['time'])) . '</span>
      </div>';
                  }
                } else {
                  echo "<p class='text-muted'>No recent activities found.</p>";
                }
                ?>
              </div>

            </div>
          </div>
        </div>

      </div>
      <!-- Admin Summary Cards -->
      <div class="row g-4 mb-5">
        <div class="col-md-3">
          <a href="control.php" style="text-decoration:none">
            <div class="card p-3 text-center" style="cursor:pointer;">
              <div class="d-flex justify-content-center align-items-center mb-2">
                <i class="bi bi-gear-fill fs-2 text-primary"></i>
              </div>
              <h6>Total Admins</h6>
              <div class="stat-value"><?= $totalAdmins ?></div>
            </div>
          </a>
        </div>
        <div class="col-md-3">
          <div class="card p-3 text-center">
            <div class="d-flex justify-content-center align-items-center mb-2">
              <i class="bi bi-person-badge-fill fs-2"></i>
            </div>
            <h6>Superadmins</h6>
            <div class="stat-value"><?= $totalSuperadmin ?></div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="card p-3 text-center">
            <div class="d-flex justify-content-center align-items-center mb-2">
              <i class="bi bi-person-lines-fill fs-2"></i>
            </div>
            <h6>Editors</h6>
            <div class="stat-value"><?= $totalEditor ?></div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="card p-3 text-center">
            <div class="d-flex justify-content-center align-items-center mb-2">
              <i class="bi bi-person-fill fs-2"></i>
            </div>
            <h6>Viewers</h6>
            <div class="stat-value"><?= $totalViewer ?></div>
          </div>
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
    function toggleDarkMode() {
      document.body.classList.toggle('dark-mode');
      if (document.body.classList.contains('dark-mode')) {
        localStorage.setItem('theme', 'dark');
      } else {
        localStorage.setItem('theme', 'light');
      }
    }
    window.onload = function () {
      if (localStorage.getItem('theme') === 'dark') {
        document.body.classList.add('dark-mode');
      }
    }
    function userr() {
      window.location.href = 'admin_user.php';
    }
  </script>

</body>

</html>