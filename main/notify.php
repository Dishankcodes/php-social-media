<?php
// notify.php — one simple function to insert new notifications

function addNotification($receiver_id, $sender_id, $type, $post_id = NULL, $message = '') {
    include 'db_connect.php'; 

    // Prevent notifying yourself
    if ($receiver_id == $sender_id) return;

    $receiver_id = (int)$receiver_id;
    $sender_id   = (int)$sender_id;
    $post_id     = $post_id !== null ? (int)$post_id : "NULL";

    $type    = mysqli_real_escape_string($conn, $type);
    $message = mysqli_real_escape_string($conn, $message);

    // Insert notification
    $sql = "
        INSERT INTO notifications (receiver_id, sender_id, type, post_id, message, is_read)
        VALUES ($receiver_id, $sender_id, '$type', $post_id, '$message', 0)
    ";

    mysqli_query($conn, $sql);
}
?>
