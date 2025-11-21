<?php
session_start();
include 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['register'])) {
    $first_name = mysqli_real_escape_string($conn, $_POST['first_name']);
    $last_name = mysqli_real_escape_string($conn, $_POST['last_name']);
    $country_code = mysqli_real_escape_string($conn, $_POST['country_code']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];

    $full_phone = $country_code . $phone;

    // Check if email already exists
    $check = mysqli_query($conn, "SELECT * FROM users WHERE email='$email' OR phone='$full_phone'");
    if (mysqli_num_rows($check) > 0) {
        $_SESSION['error'] = "Email or phone number already registered.";
        header("Location: register.php");
        exit;
    }

    $sql = "INSERT INTO users (first_name, last_name, phone, email, password) 
        VALUES ('$first_name', '$last_name', '$full_phone', '$email', '$password')";
    if (mysqli_query($conn, $sql)) {
        $_SESSION['success'] = "Registration successful! You can now log in.";
        // Redirect to login page
        header("Location: login.php");
        exit;
    } else {
        die("Error: " . mysqli_error($conn));
    }

}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <!-- <-- offline css just for college -->
    <link rel="stylesheet" href="bootstrap.min.css">
    <link rel="stylesheet" href="bootstrap-icons.css">
    <script src="jquery-3.7.1.min.js"></script>
    <script src="bootstrap.bundle.min.js"></script>
    <style>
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
        }

        body.dark-mode .login-box {
            background: rgba(30, 30, 30, 0.9);
        }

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

    <!-- TOP RIGHT GOOGLE SIGN-IN BUTTON -->
    <div style="
        position: fixed;
        top: 15px;
        right: 15px;
        z-index: 5;
    ">
        <a href="google_login.php" 
           class="btn btn-light btn-sm d-flex align-items-center gap-2 px-3 rounded-pill shadow-sm">
            <img src="https://developers.google.com/identity/images/g-logo.png" 
                 style="width: 18px; height:18px;">
            <span style="font-weight: 500;">Sign in with Google</span>
        </a>
    </div>
    <div id="sidebar">
        <a href="about.html">About</a>
        <a href="help.html">Help / FAQ</a>
        <a href="privacy.html">Privacy Policy</a>
        <a href="contact.html">Contact Us</a>
    </div>
    <div id="sidebarToggle">☰</div>

    <div class="flex-grow-1 d-flex align-items-center">
        <div class="login-box shadow" style="padding:30px; width:100%;">
            <marquee behavior="scroll" direction="left" class="mb-2">Hello! Create your account to join SocialFlow.
            </marquee>
            <h4 class="mb-3">Create Account</h4>
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger text-center py-2">
                    <?= htmlspecialchars($_SESSION['error']); ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success text-center py-2">
                    <?= htmlspecialchars($_SESSION['success']); ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <input type="text" class="form-control" placeholder="First Name" name="first_name" required>
                </div>
                <div class="mb-3">
                    <input type="text" class="form-control" placeholder="Last Name" name="last_name" required>
                </div>
                <div class="mb-3">
                    <div class="input-group">
                        <select name="country_code" class="form-select" style="max-width: 120px;" required>
                            <option value="+91" selected>🇮🇳 +91</option>
                            <option value="+1">🇺🇸 +1</option>
                            <option value="+44">🇬🇧 +44</option>
                            <option value="+971">🇦🇪 +971</option>
                            <option value="+61">🇦🇺 +61</option>
                            <option value="+81">🇯🇵 +81</option>
                            <option value="+49">🇩🇪 +49</option>
                            <option value="+33">🇫🇷 +33</option>
                        </select>
                        <input type="text" class="form-control" placeholder="Phone Number" name="phone"
                            pattern="[0-9]{7,15}" maxlength="15" required>
                    </div>
                </div>
                <div class="mb-3">
                    <input type="email" class="form-control" placeholder="Email" name="email" required>
                </div>
                <div class="mb-3">
                    <input type="password" class="form-control" placeholder="Password" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100" name="register">Create Account</button>
            </form>

            <div class="mt-3 text-center">
                Already have an account? <a href="login.php" style="color:#0d6efd;">Login</a>
            </div>
        </div>
    </div>

    <footer>
        &copy; 2025 SocialFlow.@DishankPrajapati |
        <a href="privacy.html" style="color: #0d6efd; text-decoration: none;">Privacy</a>
    </footer>

    <script>
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        sidebarToggle.addEventListener('click', () => {
            sidebar.style.left = sidebar.style.left === '0px' ? '-250px' : '0px';
        });
    </script>
</body>

</html>