<?php
session_start();
include "db_connect.php";

$client_id = ""; // your client id
$client_secret = ""; // your client secret 
$redirect_uri = "http://localhost/google_callback.php";

// Step 1: must have Google code
if (!isset($_GET['code'])) {
    die("Google login failed. No code returned.");
}

$code = $_GET['code'];

// Step 2: exchange code for access token
$token_url = "https://oauth2.googleapis.com/token";

$post_fields = http_build_query([
    "code" => $code,
    "client_id" => $client_id,
    "client_secret" => $client_secret,
    "redirect_uri" => $redirect_uri,
    "grant_type" => "authorization_code"
]);

$ch = curl_init($token_url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = curl_exec($ch);
curl_close($ch);

$token_data = json_decode($response, true);

// Access token missing → login failed
if (!isset($token_data["access_token"])) {
    die("Failed to get access token.");
}

$access_token = $token_data["access_token"];

// Step 3: fetch user info
$user_info = file_get_contents("https://www.googleapis.com/oauth2/v1/userinfo?access_token=" . $access_token);
$user = json_decode($user_info, true);

$name = $user["name"];
$email = $user["email"];

// Step 4: check if user exists
$check = mysqli_query($conn, "SELECT * FROM users WHERE email='$email' LIMIT 1");

if (mysqli_num_rows($check) == 0) {

    // New Google user → insert them
    mysqli_query($conn, "
        INSERT INTO users (first_name, last_name, email, phone, password, status,login_type)
        VALUES ('$name', '', '$email', '', '', 'active','google')
    ");

    // Get new user ID  
    $getUser = mysqli_query($conn, "SELECT id FROM users WHERE email='$email' LIMIT 1");
    $userRow = mysqli_fetch_assoc($getUser);

    // Store session
    $_SESSION['user_id'] = $userRow['id'];
    $_SESSION['email'] = $email;

    // Send to complete profile page
    $_SESSION['complete_email'] = $email;
    header("Location: complete_profile.php");
    exit;

} else {

    // Existing Google user  
    $userRow = mysqli_fetch_assoc($check);

    $_SESSION['user_id'] = $userRow['id'];
    $_SESSION['email'] = $email;
    $_SESSION['username'] = $name;

    header("Location: profile.php");
    exit;
}
?>