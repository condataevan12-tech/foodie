<?php
ini_set('session.cookie_path', '/');
session_start();
require_once('db_config.php');

// Clear DB cart + persistent cart BEFORE destroying session
if (isset($_SESSION['user_id'])) {

    $user_id = intval($_SESSION['user_id']);

    // 1. Clear session cart table (THIS is what causes badge to remain)
    $clear_cart = "DELETE FROM cart WHERE user_id = ?";
    if ($stmt = $conn->prepare($clear_cart)) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
    }

    // 2. Clear persistent cart (if you use it anywhere)
    $clear_persistent = "DELETE FROM persistent_cart WHERE user_id = ?";
    if ($stmt = $conn->prepare($clear_persistent)) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
    }
}

// Unset all session variables cleanly
$_SESSION = [];

// Destroy session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy session completely
session_destroy();

// Redirect
header("Location: homepage.php");
exit();
?>