<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit;
}

$logged_user_id = (int) $_SESSION['user_id'];
$user_email = mysqli_real_escape_string($conn, $_SESSION['email']);
$message = "";

// ===================== FETCH USER INFO =====================
$sql = "SELECT id, first_name, last_name, email, status FROM users WHERE email='$user_email' LIMIT 1";
$res = mysqli_query($conn, $sql);

if (!$res || mysqli_num_rows($res) == 0) {
  die("User not found.");
}

$user = mysqli_fetch_assoc($res);

$user_id = (int) $user['id'];
$status = $user['status'];

if ($status === 'blocked') {
  session_destroy();
  echo "<script>
            alert('Your account has been blocked by the admin.');
            window.location.href='login.php';
          </script>";
  exit;
}

$suspended = ($status === 'suspended');

// ===================== FETCH / CREATE SETTINGS =====================
$sql = "SELECT * FROM settings WHERE user_id=$user_id LIMIT 1";
$settings_res = mysqli_query($conn, $sql);
$settings = mysqli_fetch_assoc($settings_res);

if (!$settings) {
  // Create default settings
  $sql = "INSERT INTO settings (user_id, notifications_enabled, privacy_mode, share_platform, language, auto_logout_timer)
            VALUES ($user_id, 1, 'public', 'none', 'English', 8)";
  mysqli_query($conn, $sql);

  // Re-fetch settings
  $sql = "SELECT * FROM settings WHERE user_id=$user_id LIMIT 1";
  $settings_res = mysqli_query($conn, $sql);
  $settings = mysqli_fetch_assoc($settings_res);
}

// ===================== BACKEND AUTO-LOGOUT LOGIC =====================
if (isset($_SESSION['LAST_ACTIVITY'])) {
  $timeout_duration = (isset($settings['auto_logout_timer']) && $settings['auto_logout_timer'] > 0)
    ? (int) $settings['auto_logout_timer'] * 3600
    : 1800; // default 30 min

  if (time() - $_SESSION['LAST_ACTIVITY'] > $timeout_duration) {
    session_unset();
    session_destroy();
    header("Location: login.php?timeout=1");
    exit;
  }
}
$_SESSION['LAST_ACTIVITY'] = time();

// ===================== CHANGE PASSWORD =====================
if (isset($_POST['update_password'])) {
  if ($suspended) {
    echo "<script>alert('Your account is suspended. You cannot update the password.'); window.location.href='setting.php';</script>";
    exit;
  }

  $new_password = $_POST['new_password'];

  if (strlen($new_password) < 3) {
    $message = "Password must be at least 3 characters long.";
  } else {
    $new_password_esc = mysqli_real_escape_string($conn, $new_password);
    $sql = "UPDATE users SET password='$new_password_esc' WHERE id=$user_id";

    if (mysqli_query($conn, $sql)) {
      $message = "Password updated successfully!";
    } else {
      $message = "Error updating password!";
    }
  }
}

// ===================== DELETE ACCOUNT =====================
if (isset($_POST['delete_account'])) {
  if ($suspended) {
    echo "<script>alert('Your account is suspended. You cannot delete your account.'); window.location.href='setting.php';</script>";
    exit;
  }

  // Delete settings
  $sql = "DELETE FROM settings WHERE user_id=$user_id";
  mysqli_query($conn, $sql);

  // Delete user
  $sql = "DELETE FROM users WHERE id=$user_id";
  if (mysqli_query($conn, $sql)) {
    session_destroy();
    echo "<script>alert('Account deleted successfully!'); window.location='login.php';</script>";
    exit;
  } else {
    $message = "Error deleting account!";
  }
}

// ===================== AUTO-LOGOUT VARS =====================
$auto_logout_hours = (isset($settings['auto_logout_timer']) && $settings['auto_logout_timer'] > 0)
  ? (int) $settings['auto_logout_timer']
  : 8;

$auto_logout_enabled = $auto_logout_hours > 0;

// ===================== SAVE SETTINGS =====================
if (isset($_POST['save_settings'])) {
  if ($suspended) {
    echo "<script>alert('Your account is suspended. You cannot update settings.'); window.location.href='setting.php';</script>";
    exit;
  }

  $notifications = isset($_POST['notifications']) ? 1 : 0;
  $privacy = mysqli_real_escape_string($conn, $_POST['privacy_mode']);
  $share_platform = mysqli_real_escape_string($conn, $_POST['share_platform']);
  $language = mysqli_real_escape_string($conn, $_POST['language']);
  $auto_logout_timer = (isset($_POST['auto_logout_timer']) && (int) $_POST['auto_logout_timer'] > 0)
    ? (int) $_POST['auto_logout_timer']
    : 0;

  $sql = "UPDATE settings 
            SET notifications_enabled=$notifications,
                privacy_mode='$privacy',
                share_platform='$share_platform',
                language='$language',
                auto_logout_timer=$auto_logout_timer,
                updated_at=NOW()
            WHERE user_id=$user_id";

  if (mysqli_query($conn, $sql)) {
    $message = "Settings saved successfully!";
    $settings['notifications_enabled'] = $notifications;
    $settings['privacy_mode'] = $privacy;
    $settings['share_platform'] = $share_platform;
    $settings['language'] = $language;
    $settings['auto_logout_timer'] = $auto_logout_timer;
    $auto_logout_hours = $auto_logout_timer;
    $auto_logout_enabled = $auto_logout_timer > 0;
  } else {
    $message = "Error saving settings!";
  }
}

// ===================== CHANGE PHONE NUMBER =====================
if (isset($_POST['update_phone'])) {
  if ($suspended) {
    echo "<script>alert('Your account is suspended. You cannot change phone number.'); window.location.href='setting.php';</script>";
    exit;
  }

  $country_code = mysqli_real_escape_string($conn, $_POST['country_code']);
  $new_phone = mysqli_real_escape_string($conn, $_POST['new_phone']);
  $full_phone = $country_code . $new_phone;
  $password = mysqli_real_escape_string($conn, $_POST['confirm_password']);

  // Get current password
  $sql = "SELECT password FROM users WHERE id=$user_id LIMIT 1";
  $res = mysqli_query($conn, $sql);
  $row = mysqli_fetch_assoc($res);
  $current_password = $row ? $row['password'] : '';

  if ($password !== $current_password) {
    $message = "Incorrect password. Please try again.";
  } elseif (!preg_match('/^[0-9]{7,15}$/', $new_phone)) {
    $message = "Invalid phone number format.";
  } else {
    $sql = "UPDATE users SET phone='$full_phone' WHERE id=$user_id limit 1";
    if (mysqli_query($conn, $sql)) {
      $message = "Phone number updated successfully!";
    } else {
      $message = "Error updating phone number!";
    }
  }
}

if (isset($_POST['update_email'])) {

  if ($suspended) {
    echo "<script>alert('Your account is suspended. You cannot change email.'); window.location.href='setting.php';</script>";
    exit;
  }

  // ⭐ Prevent Google login users from changing email
  $sql = "SELECT login_type FROM users WHERE id=$user_id LIMIT 1";
  $res = mysqli_query($conn, $sql);
  $row = mysqli_fetch_assoc($res);

  if ($row && $row['login_type'] === 'google') {
    $message = "This email is connected with your Google account and cannot be changed.";
  } else {

    $new_email = mysqli_real_escape_string($conn, $_POST['new_email']);
    $password = mysqli_real_escape_string($conn, $_POST['confirm_password_email']);

    // Check if email exists in another account
    $sql = "SELECT id FROM users WHERE email='$new_email' AND id!=$user_id LIMIT 1";
    $res = mysqli_query($conn, $sql);

    if ($res && mysqli_num_rows($res) > 0) {
      $message = "This email is already registered with another account.";
    } else {

      // Get current password
      $sql = "SELECT password FROM users WHERE id=$user_id LIMIT 1";
      $res = mysqli_query($conn, $sql);
      $row = mysqli_fetch_assoc($res);
      $current_password = $row ? $row['password'] : '';

      if ($password !== $current_password) {
        $message = "Incorrect password. Please try again.";
      } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email format.";
      } else {

        // Update email
        $sql = "UPDATE users SET email='$new_email' WHERE id=$user_id";
        if (mysqli_query($conn, $sql)) {
          $message = "Email updated successfully! Please log in again.";
          session_destroy();
          header("Location: login.php");
          exit;
        } else {
          $message = "Error updating email!";
        }

      }
    }
  }
}

?>


<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>User Settings</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link rel="stylesheet" href="bootstrap-icons.css" />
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

    h1 {
      color: white;
      text-align: center;
      margin-bottom: 30px;
    }

    h4 {
      color: black;
    }

    .settings-card {
      color: black;
      border-radius: 12px;
      padding: 20px;
      margin-bottom: 20px;
      box-shadow: 0 0 10px rgba(109, 40, 217, 0.5);
    }

    .settings-card h5 {
      color: black;
      margin-bottom: 15px;
    }

    .form-check-input:checked {
      background-color: #6d28d9;
      border-color: #6d28d9;
    }

    .btn-purple {
      background-color: #6d28d9;
      color: white;
    }

    .btn-purple:hover {
      background-color: #5b21b6;
    }

    .btn-danger {
      background-color: #dc2626;
      border: none;
    }

    .btn-danger:hover {
      background-color: #b91c1c;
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

    .sidebar.collapsed+.main {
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

    body.dark-mode div.settings-card {
      background-color: black;
      color: white;
    }

    body.dark-mode div.settings-card h5 {
      color: white;
    }

    body.dark-mode h1 {
      color: white;
    }

    h1 {
      color: black;
    }

    .settings-card {
      box-shadow: 0px 4px 12px solid black;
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
        <a href="login.php" style="color:red;"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span
            class="text">Logout</span> </a>
        <a href="feed.php"><i class="bi bi-houses" aria-hidden="true"></i><span class="text">Feed</span></a>
        <a href="post.php"><i class="bi bi-plus-circle" aria-hidden="true"></i><span class="text">Posts</span></a>
        <a href="messages.php"><i class="bi bi-chat" aria-hidden="true"></i><span class="text">Messages</span></a>
        <a href="search.php"><i class="bi bi-search" aria-hidden="true"></i><span class="text">Search</span> </a>
        <a href="profile.php"> <i class="bi bi-person-circle" aria-hidden="true"></i><span
            class="text">Profile</span></a>
        <a href="setting.php" class="active"> <i class="bi bi-gear" aria-hidden="true"></i><span
            class="text">Settings</span></a>
        <a href="feedback.php" class="feedback-link"><i class="bi bi-chat-square-text" aria-hidden="true"></i>
          <span class="text">Feedback</span> </a>
      </nav>
    </aside>

    <!-- Main Content -->
    <div class="main" id="main">
      <div class="topbar">
        <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
        <h1>Search</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>
      <?php if (!empty($message)): ?>
        <div class="alert alert-info text-center py-2">
          <?= htmlspecialchars($message); ?>
        </div>
      <?php endif; ?>


      <div class="settings-card">
        <h5>Profile Info</h5>
        <p><strong>Name:</strong>
          <?php echo htmlspecialchars($user['first_name'] . " " . $user['last_name']); ?></p>
        <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
      </div>

      <div class="settings-card">
        <h5>Change Password</h5>
        <form method="post">
          <div class="mb-3">
            <label for="new_password" class="form-label">New Password :</label>
            <input type="password" class="form-control" id="new_password" name="new_password" minlength="3" required>
          </div>
          <button type="submit" name="update_password" class="btn btn-purple">Update Password</button>
        </form>
      </div>

      <div class="settings-card">
        <h5>Settings</h5>
        <form method="post" id="settingsForm">
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="notifications" name="notifications" <?php echo ($settings['notifications_enabled'] ? 'checked' : ''); ?>>
            <label class="form-check-label" for="notifications">Enable Notifications</label>
          </div>

          <div class="mb-3">
            <label class="form-label">Privacy Mode:</label>
            <select class="form-select" name="privacy_mode" required>
              <option value="public" <?php echo ($settings['privacy_mode'] == 'public' ? 'selected' : ''); ?>>Public
              </option>
              <option value="private" <?php echo ($settings['privacy_mode'] == 'private' ? 'selected' : ''); ?>>Private
              </option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Share On Platform:</label>
            <select class="form-select" name="share_platform" required>
              <option value="facebook" <?php echo ($settings['share_platform'] == 'facebook' ? 'selected' : ''); ?>>
                Facebook</option>
              <option value="whatsapp" <?php echo ($settings['share_platform'] == 'whatsapp' ? 'selected' : ''); ?>>
                WhatsApp</option>
              <option value="twitter" <?php echo ($settings['share_platform'] == 'twitter' ? 'selected' : ''); ?>>Twitter
              </option>
              <option value="linkedin" <?php echo ($settings['share_platform'] == 'linkedin' ? 'selected' : ''); ?>>
                LinkedIn</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Language:</label>
            <select class="form-select" name="language" required>
              <option value="en" <?php echo ($settings['language'] == 'en' ? 'selected' : ''); ?>>English
              </option>
              <option value="es" <?php echo ($settings['language'] == 'es' ? 'selected' : ''); ?>>Spanish
              </option>
              <option value="hn" <?php echo ($settings['language'] == 'hn' ? 'selected' : ''); ?>>Hindi
              </option>
            </select>
          </div>
          <div class="settings-card">
            <h5>Auto Logout Timer</h5>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="autoLogoutToggle" <?php echo $auto_logout_enabled ? 'checked' : ''; ?>>
              <label class="form-check-label" for="autoLogoutToggle">Enable Auto Logout</label>
            </div>

            <div id="autoLogoutSettings"
              style="display: <?php echo $auto_logout_enabled ? 'block' : 'none'; ?>; margin-top: 15px;">
              <label for="logoutHours" style="display:block; margin-bottom:8px;">Select Timeout Duration
                (Hours):</label>
              <select id="logoutHours" name="auto_logout_timer" class="form-select" style="max-width:200px;">
                <?php
                $hour_options = [1, 2, 4, 6, 8, 12];
                foreach ($hour_options as $hour) {
                  $selected = ($hour == $auto_logout_hours) ? 'selected' : '';
                  echo "<option value='$hour' $selected>$hour hour" . ($hour > 1 ? 's' : '') . "</option>";
                }
                ?>
              </select>
              <p id="logoutInfo" style="margin-top:10px; font-size:14px; opacity:0.8;">
                You will be logged out automatically after <span id="hoursText"><?php echo $auto_logout_hours; ?></span>
                hours of inactivity.
              </p>
            </div>
          </div>
          <button type="submit" name="save_settings" class="btn btn-purple">Save Settings</button>
        </form>
      </div>
      <div class="settings-card">
        <h5><i class="bi bi-music-note-list text-success"></i> &nbsp; Listen Music</h5>
        <iframe style="border-radius:12px" src="https://open.spotify.com/embed/playlist/1Oye8KBUgRPKZGqdqAS3uz"
          width="100%" height="80" frameborder="0" allowfullscreen
          allow="autoplay; clipboard-write; encrypted-media; picture-in-picture">
        </iframe>
      </div>

      <div class="settings-card">
        <h5>Danger Zone</h5>
        <form method="post"
          onsubmit="return confirm('Are you sure you want to delete your account? This action cannot be undone.');">
          <button type="submit" name="delete_account" class="btn btn-danger">Delete Account</button>
        </form>
      </div>

      <div class="settings-card">
        <h5>
          <i class="bi bi-telephone"></i> &nbsp; Change Phone Number
        </h5>

        <button type="button" class="btn btn-purple" id="togglePhoneForm">
          Update Phone Number
        </button>

        <!-- Hidden update form -->
        <form method="post" id="phoneForm" style="display: none; margin-top: 15px;">
          <div class="mb-3">
            <label for="new_phone" class="form-label">New Phone Number</label>
            <div class="mb-3">
              <label for="country_code" class="form-label">Country Code</label>
              <select name="country_code" id="country_code" class="form-select" style="max-width:120px;">
                <option value="+91" selected>🇮🇳 +91</option>
                <option value="+1">🇺🇸 +1</option>
                <option value="+44">🇬🇧 +44</option>
                <option value="+971">🇦🇪 +971</option>
                <option value="+61">🇦🇺 +61</option>
                <option value="+81">🇯🇵 +81</option>
                <option value="+49">🇩🇪 +49</option>
                <option value="+33">🇫🇷 +33</option>
              </select>
            </div>
            <input type="text" name="new_phone" id="new_phone" class="form-control" placeholder="Enter new phone number"
              required pattern="[0-9]{7,15}" maxlength="15">
          </div>

          <div class="mb-3">
            <label for="confirm_password" class="form-label">Confirm Password</label>
            <input type="password" name="confirm_password" id="confirm_password" class="form-control"
              placeholder="Enter your current password" required>
          </div>

          <!-- OTP section placeholder  -->
          <div class="mb-3" id="otpSection" style="display:none;">
            <label for="otp_code" class="form-label">Enter OTP</label>
            <input type="text" id="otp_code" class="form-control" placeholder="Enter 6-digit OTP">
          </div>

          <button type="submit" name="update_phone" class="btn btn-purple w-100">Save New Number</button>
        </form>


      </div>

      <div class="settings-card">
        <h5>
          <i class="bi bi-envelope"></i> &nbsp; Change Email
        </h5>

        <!-- Toggle button -->
        <button type="button" class="btn btn-purple btn-sm" id="toggleEmailForm">
          Update Email
        </button>

        <!-- Hidden update form -->
        <form method="post" id="emailForm" style="display: none; margin-top: 15px;">
          <div class="mb-3">
            <label for="new_email" class="form-label">New Email</label>
            <input type="email" name="new_email" id="new_email" class="form-control"
              placeholder="Enter new email address" required>
          </div>

          <div class="mb-3">
            <label for="confirm_password_email" class="form-label">Confirm Password</label>
            <input type="password" name="confirm_password_email" id="confirm_password_email" class="form-control"
              placeholder="Enter your current password" required>
          </div>

          <!-- OTP section placeholder (for later use) -->
          <div class="mb-3" id="otpSectionEmail" style="display:none;">
            <label for="otp_code_email" class="form-label">Enter OTP</label>
            <input type="text" id="otp_code_email" class="form-control" placeholder="Enter 6-digit OTP">
          </div>

          <button type="submit" name="update_email" class="btn btn-purple w-100">Save New Email</button>
        </form>

      </div>
      <?php if (!empty($message)): ?>
        <div class="alert alert-info text-center mt-3 py-2">
          <?= htmlspecialchars($message); ?>
        </div>
      <?php endif; ?>

      <script>
        function toggleSidebar() {
          const sidebar = document.getElementById('sidebar');
          const main = document.getElementById('main');
          sidebar.classList.toggle('collapsed');
          main.classList.toggle('collapsed');
        }

        // 🌙 Dark Mode Toggle
        function toggleDarkMode() {
          document.body.classList.toggle('dark-mode');
          localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
        }

        // Load saved theme + logout preferences
        window.onload = function () {
          if (localStorage.getItem('theme') === 'dark') {
            document.body.classList.add('dark-mode');
          }

          // 🕒 Load Auto Logout saved state
          const savedToggle = localStorage.getItem('autoLogoutEnabled');
          const savedHours = localStorage.getItem('autoLogoutHours');

          const toggle = document.getElementById('autoLogoutToggle');
          const settings = document.getElementById('autoLogoutSettings');
          const hourSelect = document.getElementById('logoutHours');
          const hoursText = document.getElementById('hoursText');

          if (savedToggle === 'true') {
            toggle.checked = true;
            settings.style.display = 'block';
          } else {
            toggle.checked = false;
            settings.style.display = 'none';
          }

          if (savedHours) {
            hourSelect.value = savedHours;
            hoursText.textContent = savedHours;
          }

          // Start timer if enabled
          if (toggle.checked) {
            startLogoutTimer();
          }
        }

        // 🕒 Auto Logout JS Logic
        const toggle = document.getElementById('autoLogoutToggle');
        const settings = document.getElementById('autoLogoutSettings');
        const hourSelect = document.getElementById('logoutHours');
        const hoursText = document.getElementById('hoursText');
        let logoutTimer;
        let lastActivity = Date.now();

        toggle.addEventListener('change', function () {
          if (this.checked) {
            settings.style.display = 'block';
            console.log('Auto logout enabled');
            localStorage.setItem('autoLogoutEnabled', 'true');
            startLogoutTimer();
          } else {
            settings.style.display = 'none';
            console.log('Auto logout disabled');
            localStorage.setItem('autoLogoutEnabled', 'false');
            clearInterval(logoutTimer);
          }
        });

        hourSelect.addEventListener('change', () => {
          hoursText.textContent = hourSelect.value;
          localStorage.setItem('autoLogoutHours', hourSelect.value);
          if (toggle.checked) {
            clearInterval(logoutTimer);
            startLogoutTimer();
            console.log(`Logout timer updated to ${hourSelect.value} hours`);
          }
        });

        // Detect activity
        document.addEventListener('mousemove', resetTimer);
        document.addEventListener('keypress', resetTimer);

        function resetTimer() {
          lastActivity = Date.now();
        }

        function startLogoutTimer() {
          const hours = parseInt(hourSelect.value);
          const milliseconds = hours * 60 * 60 * 1000;
          clearInterval(logoutTimer);

          logoutTimer = setInterval(() => {
            const now = Date.now();
            if (now - lastActivity > milliseconds) {
              alert('Session expired! Auto logging out.');
              window.location.href = 'login.php';
            }
          }, 60000); // check every 1 minute
        }
      </script>
      <script>
        // Toggle change phone number form visibility
        const toggleBtn = document.getElementById('togglePhoneForm');
        const phoneForm = document.getElementById('phoneForm');

        toggleBtn.addEventListener('click', () => {
          if (phoneForm.style.display === "none") {
            phoneForm.style.display = "block";
            toggleBtn.textContent = "Cancel";
          } else {
            phoneForm.style.display = "none";
            toggleBtn.textContent = "Update Phone Number";
          }
        });
      </script>

      <script>
        // Toggle Email Update Form
        const toggleEmailBtn = document.getElementById('toggleEmailForm');
        const emailForm = document.getElementById('emailForm');

        toggleEmailBtn.addEventListener('click', () => {
          if (emailForm.style.display === "none") {
            emailForm.style.display = "block";
            toggleEmailBtn.textContent = "Cancel";
          } else {
            emailForm.style.display = "none";
            toggleEmailBtn.textContent = "Update Email";
          }
        });
      </script>

</body>

</html>