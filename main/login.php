<?php
session_start();
include 'db_connect.php';
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['admin_login'])) {
    $adminname = mysqli_real_escape_string($conn, $_POST['adminname']);
    $password = $_POST['password'];

    $sql = "SELECT * FROM admins WHERE adminname='$adminname'";
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        die("Query failed: " . mysqli_error($conn));
    }

    if (mysqli_num_rows($result) == 1) {
        $admin = mysqli_fetch_assoc($result);

        if ($password === $admin['password']) {

            $_SESSION['adminname'] = $admin['adminname'];
            $_SESSION['role'] = $admin['role'];

            header("Location: admin_dashboard.php"); // Redirect to admin page
            exit;
        } else {
            echo "<script>alert('Invalid admin credentials'); window.location='login.php';</script>";
        }
    } else {
        echo "<script>alert('Admin not found'); window.location='login.php';</script>";
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['user_login'])) {
    $email = mysqli_real_escape_string($conn, $_POST['username']);
    $password = $_POST['password'];

    $sql = "SELECT * FROM users WHERE email='$email'";
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        die("Query failed: " . mysqli_error($conn));
    }

    if (mysqli_num_rows($result) == 1) {
        $user = mysqli_fetch_assoc($result);

        if ($password === $user['password']) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['username'] = $user['username'];
            header("Location: profile.php");
            exit;
        } else {
            $_SESSION['error'] = "Incorrect password.";
            header("Location: login.php");
            exit;
        }
    } else {
        $_SESSION['error'] = "User Not Found / Register The Email First.";
        header("Location: login.php");
        exit;
    }
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Page</title>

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

        body.light-mode {
            background-color: rgb(248, 249, 250);
            color: #000;
        }

        body.dark-mode {
            background-color: rgb(18, 18, 18);
            color: #fff;
        }

        .login-box {
            max-width: 400px;
            margin: auto;
            background: rgba(255, 255, 255, 0.9);
            padding: 20px;
            border-radius: 8px;
            position: relative;
            z-index: 1;
        }

        body.dark-mode .login-box {
            background: rgba(30, 30, 30, 0.9);
        }

        .tab-btn {
            cursor: pointer;
            padding: 10px;
            border-bottom: 2px solid transparent;
        }

        .tab-btn.active {
            border-bottom: 2px solid #0d6efd;
            font-weight: bold;
            color: #0d6efd;
        }

        /* Sidebar Styles */
        #sidebar {
            position: fixed;
            left: -250px;
            top: 0;
            width: 250px;
            height: 100%;
            background: #343a40;
            color: white;
            padding-top: 60px;
            transition: left 0.3s;
            z-index: 2;
        }

        #sidebar a {
            display: block;
            padding: 10px 20px;
            color: white;
            text-decoration: none;
        }

        #sidebar a:hover {
            background: #495057;
        }

        #sidebarToggle {
            position: absolute;
            top: 15px;
            left: 15px;
            font-size: 24px;
            cursor: pointer;
            z-index: 3;
        }

        footer {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            background-color: #343a40;
            color: white;
            text-align: center;
            padding: 10px 0;
            font-size: 14px;
        }

        .text-primary {
            --bs-text-opacity: 1;
            color: white;
        }

        footer {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            text-align: center;
            padding: 10px 0;
            font-size: 14px;
            transition: background-color 0.3s, color 0.3s;
        }

        body.light-mode footer {
            background-color: #ffffff;
            color: #000000;
            border-top: 1px solid #ccc;
        }

        body.dark-mode footer {
            background-color: #121212;
            color: #ffffff;
            border-top: 1px solid #333;
        }

        footer a {
            color: #0d6efd;
            text-decoration: none;
        }

        footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body class="dark-mode d-flex flex-column vh-100">
    <div id="sidebar">
        <a href="about.html">About</a>
        <a href="help.html">Help / FAQ</a>
        <a href="privacy.html">Privacy Policy</a>
        <a href="contact.html">Contact Us</a>
    </div>
    <div id="sidebarToggle">☰</div>

    <div class="flex-grow-1 d-flex align-items-center">
        <div class="login-box shadow" style="padding:30px; width:200%;">
            <marquee behavior="scroll" direction="left" class="mb-2">Hello Welcome To Our Website.</marquee>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4>SocialFlow</h4>
            </div>

            <div class="d-flex mb-3 justify-content-around border-bottom">
                <div id="userTab" class="tab-btn active" onclick="switchTab('user')">👤 User</div>
                <div id="adminTab" class="tab-btn" onclick="switchTab('admin')">🛡 Admin</div>
            </div>

            <!-- Error message -->
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger text-center py-2">
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success text-center py-2">
                    <?= htmlspecialchars($_SESSION['success']); ?>
                    <?php if (isset($_SESSION['reset_link'])): ?>
                        <br><a href="<?= $_SESSION['reset_link']; ?>">Click here to reset password</a>
                        <?php unset($_SESSION['reset_link']); endif; ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <!-- User Form -->
            <form id="userForm" method="POST" action="login.php">

                <div class="mb-3">
                    <input type="email" class="form-control" placeholder="user@example.com" name="username" required>
                </div>
                <div class="mb-1">
                    <input type="password" class="form-control" placeholder="Enter your password" name="password"
                        required>
                </div>

                <!-- Forgot password -->
                <div class="text-end mb-3">
                    <a href="forget.php" id="forgotPasswordLink" style="text-decoration:none;">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary w-100" name="user_login">Login as User</button>
                <p class="signup-link" style="text-align:center">
                    Don’t have account?
                    <a href="register.php">Create one</a>
                </p>
            </form>

            <!-- Admin Form -->
            <form id="adminForm" method="POST" style="display:none;">
                <div class="mb-3">
                    <input type="email" class="form-control" placeholder="admin@example.com" name="adminname" required>
                </div>
                <div class="mb-1">
                    <input type="password" class="form-control" placeholder="Enter admin password" name="password"
                        required>
                </div>
                <button type="submit" class="btn btn-primary w-100" name="admin_login">Login as Admin</button>
            </form>

            <div class="mt-3 text-center">
                <button id="themeToggle" class="btn btn-sm btn-outline-primary"> ☀ Light Mode</button>
            </div>
        </div>
    </div>

    <footer>
        &copy; 2025 SocialFlow.@DishankPrajapati |
        <a href="privacy.html" style="color: #0d6efd; text-decoration: none;">Privacy</a>
    </footer>
    <!-- Forgot Password Modal -->
    <div class="modal fade" id="forgotModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Forgot Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="forgot_password.php">
                    <div class="modal-body">
                        <p>Enter your registered email address. We'll send you reset instructions.</p>
                        <input type="email" class="form-control" name="reset_email" placeholder="you@example.com"
                            required>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-primary">Send Reset Link</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Theme Toggle
        const toggleBtn = document.getElementById('themeToggle');
        toggleBtn.addEventListener('click', () => {
            document.body.classList.toggle('dark-mode');
            document.body.classList.toggle('light-mode');
            toggleBtn.textContent = document.body.classList.contains('dark-mode') ? '☀ Light Mode' : '🌙 Dark Mode';
        });

        // Tab Switching
        function switchTab(type) {
            document.getElementById('userTab').classList.remove('active');
            document.getElementById('adminTab').classList.remove('active');
            document.getElementById(type + 'Tab').classList.add('active');

            document.getElementById('userForm').style.display = type === 'user' ? 'block' : 'none';
            document.getElementById('adminForm').style.display = type === 'admin' ? 'block' : 'none';
        }

        // Sidebar Toggle
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        sidebarToggle.addEventListener('click', () => {
            sidebar.style.left = sidebar.style.left === '0px' ? '-250px' : '0px';
        });
    </script>
</body>

</html>