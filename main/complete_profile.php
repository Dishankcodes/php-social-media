<?php
session_start();
include "db_connect.php";

// If user was not redirected from Google login, block direct access
if (!isset($_SESSION['complete_email'])) {
    header("Location: login.php");
    exit;
}

$email = $_SESSION['complete_email'];

// ------------------ FORM SUBMISSION HANDLER ------------------
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $password = $_POST['password']; // raw password

    // Check if phone already exists
    $checkPhone = mysqli_query($conn, 
        "SELECT * FROM users WHERE phone='$phone' AND email!='$email' LIMIT 1"
    );

    if (mysqli_num_rows($checkPhone) > 0) {
        $error = "This phone number is already registered!";
    } else {

        // Update user data
        $update = "
            UPDATE users 
            SET phone='$phone', password='$password'
            WHERE email='$email'
        ";

        if (mysqli_query($conn, $update)) {

            $_SESSION["user_email"] = $email;
            unset($_SESSION['complete_email']);

            header("Location: feed.php");
            exit;

        } else {
            $error = "Database Error: " . mysqli_error($conn);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Complete Your Profile</title>
    <style>
        body {
            background: #f0f0f0;
            font-family: Arial, sans-serif;
        }
        .box {
            width: 350px;
            margin: 80px auto;
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0px 0px 10px #ccc;
        }
        input {
            width: 100%;
            padding: 12px;
            margin-top: 10px;
            border-radius: 8px;
            border: 1px solid #aaa;
            font-size: 15px;
        }
        button {
            width: 100%;
            padding: 12px;
            margin-top: 15px;
            border-radius: 8px;
            border: none;
            background: #4CAF50;
            color: white;
            font-size: 17px;
            cursor: pointer;
        }
        button:hover {
            background: #45a049;
        }
        h2 {
            text-align: center;
            margin-bottom: 10px;
        }
        .error {
            background: #ffdddd;
            padding: 10px;
            margin-bottom: 10px;
            border-left: 4px solid red;
        }
    </style>
</head>
<body>

<div class="box">

    <h2>Complete Profile</h2>

    <?php if (isset($error)) { echo "<div class='error'>$error</div>"; } ?>

    <form action="" method="POST">
        <label>Phone Number</label>
        <input type="text" name="phone" required placeholder="+91XXXXXXXXXX">

        <label>Create Password</label>
        <input type="password" name="password" required placeholder="Enter password">

        <button type="submit">Continue</button>
    </form>
</div>

</body>
</html>
