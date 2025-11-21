<?php
session_start();
include 'db_connect.php';

// --- Restrict access to logged-in admins ---
if (!isset($_SESSION['role']) || !isset($_SESSION['adminname'])) {
  header("Location: login.php");
  exit;
}

$loggedRole = $_SESSION['role']; // superadmin / editor / viewer

// --- Handle AJAX actions ---
if (isset($_POST['action'])) {
  $user_id = intval($_POST['user_id']);

  if ($_POST['action'] === 'update_status' && in_array($loggedRole, ['superadmin', 'editor', 'viewer'])) {
    $new_status = $_POST['status'];
    $conn->query("UPDATE users SET status='$new_status' WHERE id=$user_id");
    echo "success";
    exit;
  }

  if ($_POST['action'] === 'get_user') {
    $result = $conn->query("SELECT * FROM users WHERE id=$user_id");
    if ($row = $result->fetch_assoc()) {
      echo "<p><strong>Name:</strong> {$row['first_name']} {$row['last_name']}</p>";
      echo "<p><strong>Email:</strong> {$row['email']}</p>";
      echo "<p><strong>Status:</strong> {$row['status']}</p>";
    } else
      echo "User not found.";
    exit;
  }

  if ($_POST['action'] === 'delete_user' && in_array($loggedRole, ['superadmin', 'editor'])) {
    $conn->query("DELETE FROM users WHERE id=$user_id");
    echo "success";
    exit;
  }
}

// --- Handle AJAX search ---
if (isset($_GET['ajax'])) {
  $search = isset($_GET['q']) ? trim($_GET['q']) : '';

  if ($search !== '') {
    $stmt = $conn->prepare("SELECT id, first_name, last_name, email, status FROM users 
                                WHERE first_name LIKE ? OR last_name LIKE ? OR email LIKE ? 
                                ORDER BY id DESC");
    $like = "%$search%";
    $stmt->bind_param("sss", $like, $like, $like);
  } else {
    $stmt = $conn->prepare("SELECT id, first_name, last_name, email, status FROM users ORDER BY id DESC");
  }

  $stmt->execute();
  $result = $stmt->get_result();
  $users = [];
  while ($row = $result->fetch_assoc())
    $users[] = $row;

  header('Content-Type: application/json');
  echo json_encode($users);
  exit;
}

// --- Fetch all users for initial page load ---
$users = $conn->query("SELECT * FROM users ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin User Management</title>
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

    .user-card {
      background: var(--card-bg);
      border-radius: 12px;
      padding: 15px;
      margin-bottom: 12px;
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.1);
    }

    .status-dot {
      height: 12px;
      width: 12px;
      border-radius: 50%;
      display: inline-block;
      margin-right: 6px;
    }

    .active-dot {
      background-color: #28a745;
    }

    .suspended-dot {
      background-color: #ffc107;
    }

    .blocked-dot {
      background-color: #dc3545;
    }

    .search-box {
      margin-bottom: 20px;
      max-width: 400px;
    }

    .dropdown-item i {
      margin-right: 8px;
    }

    .dropdown-item.text-danger i {
      color: #dc3545;
    }

    .dropdown-item:hover i {
      transform: scale(1.1);
      transition: 0.2s;
    }

    .badge-role {
      font-size: 0.75rem;
      text-transform: capitalize;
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
        <a href="admin_dashboard.php"><i class="bi bi-house-door"></i> <span class="text">Dashboard</span></a>
        <a href="admin_user.php" class="active"><i class="bi bi-people"></i> <span class="text">Users</span></a>
        <a href="admin_post.php"><i class="bi bi-chat-dots"></i><span class="text">Posts</span></a>
        <a href="admin_profiles.php"><i class="bi bi-person-badge"></i>
          <span class="text">Profile</span></a>
        <a href="control.php"><i class="bi bi-person-lines-fill"></i><span class="text">Control panel</span></a>
        <a href="review.php"><i class="bi bi-chat-square-text"></i> <span class="text">Review</span></a>
        <a href="admin_setting.php"><i class="bi bi-gear"></i><span class="text">Settings</span></a>
      </nav>
    </aside>

    <!-- Main Content -->
    <div class="main" id="main">
      <div class="topbar">
        <button class="toggle-btn" onclick="toggleSidebar()">☰</button>
        <h1>Manage User</h1>
        <button class="dark-mode-btn" onclick="toggleDarkMode()">🌙</button>
      </div>

      <div class="container py-4">


        <div class="search-box">
          <input type="text" id="searchInput" class="form-control" placeholder="🔍 Search by name or email...">
        </div>

        <div id="userContainer">
          <?php while ($row = $users->fetch_assoc()): ?>
            <?php
            $status = $row['status'];
            $dot_class = $status == 'active' ? 'active-dot' : ($status == 'suspended' ? 'suspended-dot' : 'blocked-dot');
            $canDelete = in_array($loggedRole, ['superadmin', 'editor']);
            $canUpdate = in_array($loggedRole, ['superadmin', 'editor', 'viewer']);
            ?>
            <div class="user-card d-flex justify-content-between align-items-center">
              <div>
                <span class="status-dot <?= $dot_class ?>"></span>
                <strong><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></strong><br>
                <small><?= htmlspecialchars($row['email']) ?></small><br>
                <span class="badge bg-secondary text-light badge-role"><?= htmlspecialchars($status) ?></span>
              </div>
              <div class="dropdown">
                <button class="btn btn-light btn-sm dropdown-toggle" data-bs-toggle="dropdown">Options</button>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li><a class="dropdown-item" href="view_user.php?id=<?= $row['id'] ?>">
                      <i class="bi bi-eye"></i> View Profile
                    </a>
                  </li>
                  <li>
                    <hr class="dropdown-divider">
                  </li>
                  <?php if ($canUpdate): ?>
                    <li><a class="dropdown-item update-status" data-id="<?= $row['id'] ?>" data-status="active"><i
                          class="bi bi-check-circle"></i> Activate</a></li>
                    <li><a class="dropdown-item update-status" data-id="<?= $row['id'] ?>" data-status="suspended"><i
                          class="bi bi-pause-circle"></i> Suspend</a></li>
                    <li><a class="dropdown-item update-status" data-id="<?= $row['id'] ?>" data-status="blocked"><i
                          class="bi bi-slash-circle"></i> Block</a></li>
                  <?php endif; ?>
                  <?php if ($canDelete): ?>
                    <li>
                      <hr class="dropdown-divider">
                    </li>
                    <li><a class="dropdown-item text-danger delete-user" data-id="<?= $row['id'] ?>"><i
                          class="bi bi-trash3"></i> Delete</a></li>
                  <?php endif; ?>
                </ul>
              </div>
            </div>
          <?php endwhile; ?>
        </div>
      </div>

      <!-- Modal -->
      <div class="modal fade" id="userModal" tabindex="-1">
        <div class="modal-dialog">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title">User Details</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="userDetails"></div>
          </div>
        </div>
      </div>

    </div>
  </div>
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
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


    // Update status
    $(document).on('click', '.update-status', function () {
      const id = $(this).data('id');
      const status = $(this).data('status');
      if (confirm(`Change user status to ${status}?`)) {
        $.post('admin_user.php', { action: 'update_status', user_id: id, status: status }, res => {
          if (res.trim() === 'success') location.reload();
        });
      }
    });

    // View user
    $(document).on('click', '.view-user', function () {
      const id = $(this).data('id');
      $.post('admin_user.php', { action: 'get_user', user_id: id }, data => {
        $('#userDetails').html(data);
        new bootstrap.Modal(document.getElementById('userModal')).show();
      });
    });

    // Delete user
    $(document).on('click', '.delete-user', function () {
      const id = $(this).data('id');
      if (confirm("🗑️ Delete this user permanently?")) {
        $.post('admin_user.php', { action: 'delete_user', user_id: id }, res => {
          if (res.trim() === 'success') location.reload();
          else alert("Failed to delete user.");
        });
      }
    });

    // AJAX Search
    const searchInput = document.getElementById("searchInput");
    const userList = document.getElementById("userContainer");

    function loadUsers(query = "") {
      fetch(`admin_user.php?ajax=1&q=${encodeURIComponent(query)}`)
        .then(res => res.json())
        .then(users => {
          let html = '';
          if (users.length === 0) html = '<p>No users found.</p>';
          else {
            users.forEach(u => {
              const statusClass = u.status === 'active' ? 'active-dot' : (u.status === 'suspended' ? 'suspended-dot' : 'blocked-dot');
              html += `
                <div class="user-card d-flex justify-content-between align-items-center">
                    <div>
                        <span class="status-dot ${statusClass}"></span>
                        <strong>${u.first_name} ${u.last_name}</strong><br>
                        <small>${u.email}</small><br>
                        <span class="badge bg-secondary text-light badge-role">${u.status}</span>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm dropdown-toggle" data-bs-toggle="dropdown">Options</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item view-user" data-id="${u.id}"><i class="bi bi-eye"></i> View</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <?php if (in_array($loggedRole, ['superadmin', 'editor', 'viewer'])): ?>
                                <li><a class="dropdown-item update-status" data-id="${u.id}" data-status="active"><i class="bi bi-check-circle"></i> Activate</a></li>
                                <li><a class="dropdown-item update-status" data-id="${u.id}" data-status="suspended"><i class="bi bi-pause-circle"></i> Suspend</a></li>
                                <li><a class="dropdown-item update-status" data-id="${u.id}" data-status="blocked"><i class="bi bi-slash-circle"></i> Block</a></li>
                            <?php endif; ?>
                            <?php if (in_array($loggedRole, ['superadmin', 'editor'])): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger delete-user" data-id="${u.id}"><i class="bi bi-trash3"></i> Delete</a></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                `;
            });
          }
          userList.innerHTML = html;

          // Reattach click events
          $(".update-status").off('click').on('click', function () {
            const id = $(this).data('id');
            const status = $(this).data('status');
            if (confirm(`Change user status to ${status}?`)) {
              $.post('admin_user.php', { action: 'update_status', user_id: id, status: status }, res => {
                if (res.trim() === 'success') location.reload();
              });
            }
          });

          $(".view-user").off('click').on('click', function () {
            const id = $(this).data('id');
            $.post('admin_user.php', { action: 'get_user', user_id: id }, data => {
              $('#userDetails').html(data);
              new bootstrap.Modal(document.getElementById('userModal')).show();
            });
          });

          $(".delete-user").off('click').on('click', function () {
            const id = $(this).data('id');
            if (confirm("🗑️ Delete this user permanently?")) {
              $.post('admin_user.php', { action: 'delete_user', user_id: id }, res => {
                if (res.trim() === 'success') location.reload();
                else alert("Failed to delete user.");
              });
            }
          });
        });
    }

    searchInput.addEventListener('keyup', function () { loadUsers(this.value); });
  </script>
</body>

</html>