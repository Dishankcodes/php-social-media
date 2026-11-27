<?php
require_once __DIR__ . '/app.php';

// --- Restrict access to logged-in admins (any role can view) ---
$loggedRole = require_admin(['superadmin', 'editor', 'viewer']); // superadmin / editor / viewer
$canManage = in_array($loggedRole, ['superadmin', 'editor'], true); // viewer is read-only

const ADMIN_USER_STATUSES = ['active', 'suspended', 'blocked'];
const ADMIN_USER_PAGE_SIZE = 50;

/** Run an optional cleanup statement; missing tables/columns on older installs are logged, not fatal. */
function admin_user_try(string $sql, array $params): void
{
  try {
    db_query($sql, $params);
  } catch (mysqli_sql_exception $e) {
    error_log('[SocialFlow] admin_user cleanup skipped (' . $sql . '): ' . $e->getMessage());
  }
}

/** Media path from legacy "text||MEDIA||uploads/x" content, or '' */
function admin_user_media(?string $content): string
{
  $parts = explode('||MEDIA||', (string) $content, 2);
  $m = trim($parts[1] ?? '');
  return admin_user_is_media_file($m) ? $m : '';
}

/** Only real uploaded media files may be deleted (never uploads/index.html etc.). */
function admin_user_is_media_file(string $p): bool
{
  return (bool) preg_match('~^uploads/[A-Za-z0-9_-]+\.(jpe?g|png|gif|webp|mp4|webm|ogg|ogv|mp3|wav|m4a|oga)$~i', $p);
}

// --- Handle AJAX actions (POST + CSRF; JSON responses) ---
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  csrf_verify();
  $action = post_str('action', 30);
  $user_id = post_int('user_id');

  if ($user_id <= 0) {
    json_response(['success' => false, 'error' => 'Invalid user.'], 400);
  }

  if ($action === 'get_user') {
    $row = db_one('SELECT id, first_name, last_name, email, status, created_at FROM users WHERE id = ?', [$user_id]);
    if (!$row) {
      json_response(['success' => false, 'error' => 'User not found.'], 404);
    }
    $row['id'] = (int) $row['id'];
    json_response(['success' => true, 'user' => $row]);
  }

  if ($action === 'update_status') {
    if (!$canManage) {
      json_response(['success' => false, 'error' => 'Viewers cannot change user status.'], 403);
    }
    $new_status = post_str('status', 20);
    if (!in_array($new_status, ADMIN_USER_STATUSES, true)) {
      json_response(['success' => false, 'error' => 'Invalid status.'], 400);
    }
    if (!db_one('SELECT id FROM users WHERE id = ?', [$user_id])) {
      json_response(['success' => false, 'error' => 'User not found.'], 404);
    }
    db_query('UPDATE users SET status = ? WHERE id = ?', [$new_status, $user_id]);
    json_response(['success' => true, 'status' => $new_status]);
  }

  if ($action === 'delete_user') {
    if (!$canManage) {
      json_response(['success' => false, 'error' => 'Viewers cannot delete users.'], 403);
    }
    if (!db_one('SELECT id FROM users WHERE id = ?', [$user_id])) {
      json_response(['success' => false, 'error' => 'User not found.'], 404);
    }

    // Collect files to remove after a successful commit.
    $files = [];
    $postIds = [];
    foreach (db_all('SELECT id, content FROM posts WHERE user_id = ?', [$user_id]) as $p) {
      $postIds[] = (int) $p['id'];
      $m = admin_user_media($p['content']);
      if ($m !== '')
        $files[] = $m;
    }
    try {
      $pp = db_one('SELECT profile_pic FROM user_profiles WHERE user_id = ?', [$user_id]);
      if ($pp && admin_user_is_media_file((string) ($pp['profile_pic'] ?? '')))
        $files[] = (string) $pp['profile_pic'];
    } catch (mysqli_sql_exception $e) {
      // user_profiles may not exist
    }

    try {
      $conn->begin_transaction();
      // Data attached to this user's posts
      foreach ($postIds as $pid) {
        admin_user_try('DELETE FROM post_likes WHERE post_id = ?', [$pid]);
        admin_user_try('DELETE FROM post_comments WHERE post_id = ?', [$pid]);
        admin_user_try('DELETE FROM notifications WHERE post_id = ?', [$pid]);
      }
      // The user's own activity elsewhere
      admin_user_try('DELETE FROM post_likes WHERE user_id = ?', [$user_id]);
      admin_user_try('DELETE FROM post_comments WHERE user_id = ?', [$user_id]);
      admin_user_try('DELETE FROM notifications WHERE receiver_id = ? OR sender_id = ?', [$user_id, $user_id]);
      admin_user_try('DELETE FROM messages WHERE sender_id = ? OR receiver_id = ?', [$user_id, $user_id]);
      admin_user_try('DELETE FROM followers WHERE follower_id = ? OR following_id = ?', [$user_id, $user_id]);
      admin_user_try('DELETE FROM settings WHERE user_id = ?', [$user_id]);
      // Keep feedback text but unlink it from the deleted person.
      admin_user_try("UPDATE feedback SET user_id = NULL, email = '' WHERE user_id = ?", [$user_id]);
      admin_user_try('DELETE FROM user_profiles WHERE user_id = ?', [$user_id]);
      db_query('DELETE FROM posts WHERE user_id = ?', [$user_id]);
      $stmt = db_query('DELETE FROM users WHERE id = ?', [$user_id]);
      $deleted = $stmt instanceof mysqli_stmt ? $stmt->affected_rows : 0;
      if ($deleted < 1) {
        $conn->rollback();
        json_response(['success' => false, 'error' => 'User could not be deleted.'], 500);
      }
      $conn->commit();
    } catch (mysqli_sql_exception $e) {
      try {
        $conn->rollback();
      } catch (Throwable $ignored) {
      }
      error_log('[SocialFlow] admin_user delete failed: ' . $e->getMessage());
      json_response(['success' => false, 'error' => 'User could not be deleted.'], 500);
    }

    foreach (array_unique($files) as $f) {
      delete_upload($f); // only touches files inside uploads/
    }
    json_response(['success' => true]);
  }

  json_response(['success' => false, 'error' => 'Unknown action.'], 400);
}

// --- Handle AJAX search (GET ?ajax=1&q=...) -> JSON array [{id,first_name,last_name,email,status}] ---
if (isset($_GET['ajax'])) {
  $search = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';

  if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $users = db_all(
      "SELECT id, first_name, last_name, email, status FROM users
        WHERE first_name LIKE ? OR last_name LIKE ? OR email LIKE ?
           OR CONCAT(first_name, ' ', last_name) LIKE ?
        ORDER BY id DESC LIMIT " . ADMIN_USER_PAGE_SIZE,
      [$like, $like, $like, $like]
    );
  } else {
    $users = db_all('SELECT id, first_name, last_name, email, status FROM users ORDER BY id DESC LIMIT ' . ADMIN_USER_PAGE_SIZE);
  }
  foreach ($users as &$u) {
    $u['id'] = (int) $u['id'];
  }
  unset($u);
  json_response($users);
}

// --- Initial page load (most recent users; search to find others) ---
$totalUsers = (int) (db_one('SELECT COUNT(*) AS c FROM users')['c'] ?? 0);
$users = db_all('SELECT id, first_name, last_name, email, status FROM users ORDER BY id DESC LIMIT ' . ADMIN_USER_PAGE_SIZE);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin User Management</title>
  <?= csrf_meta() ?>
  <link rel="stylesheet" href="bootstrap.min.css">
  <link rel="stylesheet" href="bootstrap-icons.css">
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
      --card-bg: #ffffff;
    }

    /* Dark mode variables */
    body.dark-mode {
      --bg-color: #1f2937;
      --text-color: #f9fafb;
      --sidebar-bg: #111827;
      --sidebar-text: #e5e7eb;
      --sidebar-border: #374151;
      --hover-bg: #374151;
      --card-bg: #1e293b;
    }

    .unknown-dot {
      background-color: #9ca3af;
    }

    .dropdown-item {
      cursor: pointer;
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
        <a href="logout.php?token=<?= e(csrf_token()) ?>" class="logout"><i class="bi bi-box-arrow-right"></i> <span
            class="text">Logout</span></a>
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

        <div id="flashArea"></div>

        <?php if (!$canManage): ?>
          <p class="text-muted small">You have read-only (viewer) access.</p>
        <?php endif; ?>

        <div id="userContainer">
          <?php if (!$users): ?>
            <p class="text-muted">No users found.</p>
          <?php endif; ?>
          <?php foreach ($users as $row): ?>
            <?php
            $uid = (int) $row['id'];
            $status = strtolower((string) ($row['status'] ?? ''));
            $dot_class = in_array($status, ADMIN_USER_STATUSES, true) ? $status . '-dot' : 'unknown-dot';
            ?>
            <div class="user-card d-flex justify-content-between align-items-center">
              <div>
                <span class="status-dot <?= e($dot_class) ?>"></span>
                <strong><?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?></strong><br>
                <small><?= e($row['email']) ?></small><br>
                <span
                  class="badge bg-secondary text-light badge-role"><?= e($status !== '' ? $status : 'unknown') ?></span>
              </div>
              <div class="dropdown">
                <button class="btn btn-light btn-sm dropdown-toggle" type="button"
                  data-bs-toggle="dropdown">Options</button>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li><a class="dropdown-item view-user" role="button" data-id="<?= $uid ?>">
                      <i class="bi bi-eye"></i> View Profile
                    </a>
                  </li>
                  <?php if ($canManage): ?>
                    <li>
                      <hr class="dropdown-divider">
                    </li>
                    <li><a class="dropdown-item update-status" role="button" data-id="<?= $uid ?>" data-status="active"><i
                          class="bi bi-check-circle"></i> Activate</a></li>
                    <li><a class="dropdown-item update-status" role="button" data-id="<?= $uid ?>"
                        data-status="suspended"><i class="bi bi-pause-circle"></i> Suspend</a></li>
                    <li><a class="dropdown-item update-status" role="button" data-id="<?= $uid ?>" data-status="blocked"><i
                          class="bi bi-slash-circle"></i> Block</a></li>
                    <li>
                      <hr class="dropdown-divider">
                    </li>
                    <li><a class="dropdown-item text-danger delete-user" role="button" data-id="<?= $uid ?>"><i
                          class="bi bi-trash3"></i> Delete</a></li>
                  <?php endif; ?>
                </ul>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <p id="listNote" class="text-muted small mt-2">
          <?php if ($totalUsers > count($users)): ?>
            Showing the <?= count($users) ?> most recent of <?= (int) $totalUsers ?> users. Use search to find others.
          <?php endif; ?>
        </p>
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
  <script src="jquery-3.7.1.min.js"></script>
  <script src="bootstrap.bundle.min.js"></script>
  <?= csrf_script() ?>
  <script>
    const CAN_MANAGE = <?= js($canManage) ?>;
    const KNOWN_STATUSES = ['active', 'suspended', 'blocked'];
    const PAGE_SIZE = <?= (int) ADMIN_USER_PAGE_SIZE ?>;

    function toggleSidebar() {
      const sidebar = document.getElementById('sidebar');
      const main = document.getElementById('main');
      sidebar.classList.toggle('collapsed');
      main.classList.toggle('collapsed');
    }
    function toggleDarkMode() {
      document.body.classList.toggle('dark-mode');
      try {
        localStorage.setItem('theme', document.body.classList.contains('dark-mode') ? 'dark' : 'light');
      } catch (e) { }
    }
    window.onload = function () {
      try {
        if (localStorage.getItem('theme') === 'dark') {
          document.body.classList.add('dark-mode');
        }
      } catch (e) { }
    }

    const HTML_ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
    function escapeHtml(v) {
      return String(v ?? '').replace(/[&<>"']/g, c => HTML_ESCAPES[c]);
    }

    function showFlash(msg, type) {
      const box = document.getElementById('flashArea');
      box.innerHTML = '';
      const div = document.createElement('div');
      div.className = 'alert alert-' + (type || 'danger') + ' alert-dismissible fade show';
      div.setAttribute('role', 'alert');
      div.textContent = msg;
      const btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'btn-close'; btn.setAttribute('data-bs-dismiss', 'alert');
      div.appendChild(btn);
      box.appendChild(div);
    }

    function ajaxError(xhr) {
      const msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Request failed. Please try again.';
      showFlash(msg, 'danger');
    }

    // Update status (delegated handler: works for server-rendered and searched cards)
    $(document).on('click', '.update-status', function (ev) {
      ev.preventDefault();
      const id = parseInt($(this).data('id'), 10);
      const status = String($(this).data('status'));
      if (!id || !KNOWN_STATUSES.includes(status)) return;
      if (confirm('Change user status to ' + status + '?')) {
        $.ajax({ url: 'admin_user.php', method: 'POST', dataType: 'json', data: { action: 'update_status', user_id: id, status: status } })
          .done(res => { if (res && res.success) location.reload(); else showFlash((res && res.error) || 'Could not update status.'); })
          .fail(ajaxError);
      }
    });

    // View user (JSON, rendered with textContent only)
    $(document).on('click', '.view-user', function (ev) {
      ev.preventDefault();
      const id = parseInt($(this).data('id'), 10);
      if (!id) return;
      $.ajax({ url: 'admin_user.php', method: 'POST', dataType: 'json', data: { action: 'get_user', user_id: id } })
        .done(res => {
          const box = document.getElementById('userDetails');
          box.innerHTML = '';
          if (!res || !res.success || !res.user) {
            box.textContent = (res && res.error) || 'User not found.';
          } else {
            const u = res.user;
            [['Name', ((u.first_name || '') + ' ' + (u.last_name || '')).trim()],
            ['Email', u.email || ''],
            ['Status', u.status || 'unknown'],
            ['Joined', u.created_at || '-']].forEach(([label, value]) => {
              const p = document.createElement('p');
              const s = document.createElement('strong');
              s.textContent = label + ': ';
              p.appendChild(s);
              p.appendChild(document.createTextNode(value));
              box.appendChild(p);
            });
          }
          bootstrap.Modal.getOrCreateInstance(document.getElementById('userModal')).show();
        })
        .fail(ajaxError);
    });

    // Delete user
    $(document).on('click', '.delete-user', function (ev) {
      ev.preventDefault();
      const id = parseInt($(this).data('id'), 10);
      if (!id) return;
      if (confirm('Delete this user permanently? Their posts, comments, likes and messages will also be removed. This cannot be undone.')) {
        $.ajax({ url: 'admin_user.php', method: 'POST', dataType: 'json', data: { action: 'delete_user', user_id: id } })
          .done(res => { if (res && res.success) location.reload(); else showFlash((res && res.error) || 'Failed to delete user.'); })
          .fail(ajaxError);
      }
    });

    // AJAX Search (debounced; every value escaped before insertion)
    const searchInput = document.getElementById('searchInput');
    const userList = document.getElementById('userContainer');
    const listNote = document.getElementById('listNote');
    let searchTimer = null;
    let searchSeq = 0;

    function renderUser(u) {
      const id = parseInt(u.id, 10) || 0;
      const status = String(u.status || '').toLowerCase();
      const statusClass = KNOWN_STATUSES.includes(status) ? status + '-dot' : 'unknown-dot';
      const name = ((u.first_name || '') + ' ' + (u.last_name || '')).trim();
      let manage = '';
      if (CAN_MANAGE) {
        manage = `
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item update-status" role="button" data-id="${id}" data-status="active"><i class="bi bi-check-circle"></i> Activate</a></li>
                            <li><a class="dropdown-item update-status" role="button" data-id="${id}" data-status="suspended"><i class="bi bi-pause-circle"></i> Suspend</a></li>
                            <li><a class="dropdown-item update-status" role="button" data-id="${id}" data-status="blocked"><i class="bi bi-slash-circle"></i> Block</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger delete-user" role="button" data-id="${id}"><i class="bi bi-trash3"></i> Delete</a></li>`;
      }
      return `
                <div class="user-card d-flex justify-content-between align-items-center">
                    <div>
                        <span class="status-dot ${statusClass}"></span>
                        <strong>${escapeHtml(name)}</strong><br>
                        <small>${escapeHtml(u.email)}</small><br>
                        <span class="badge bg-secondary text-light badge-role">${escapeHtml(status || 'unknown')}</span>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">Options</button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item view-user" role="button" data-id="${id}"><i class="bi bi-eye"></i> View Profile</a></li>${manage}
                        </ul>
                    </div>
                </div>`;
    }

    function loadUsers(query = '') {
      const seq = ++searchSeq;
      fetch('admin_user.php?ajax=1&q=' + encodeURIComponent(query), { headers: { 'Accept': 'application/json' } })
        .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
        .then(users => {
          if (seq !== searchSeq) return; // a newer search is in flight
          if (!Array.isArray(users) || users.length === 0) {
            userList.innerHTML = '<p class="text-muted">No users found.</p>';
          } else {
            userList.innerHTML = users.map(renderUser).join('');
          }
          listNote.textContent = (Array.isArray(users) && users.length >= PAGE_SIZE)
            ? 'Showing the first ' + PAGE_SIZE + ' matches. Refine your search to narrow results.' : '';
        })
        .catch(() => { if (seq === searchSeq) showFlash('Search failed. Please try again.'); });
    }

    searchInput.addEventListener('input', function () {
      const q = this.value;
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => loadUsers(q), 300);
    });
  </script>
</body>

</html>