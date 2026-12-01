<?php
// Database connection
$conn = new mysqli("localhost", "root", "", "foodie_db", 3307);

if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

// 1. Force the column to be long enough (255 chars)
$conn->query("ALTER TABLE users MODIFY COLUMN password VARCHAR(255)");

// 2. Generate a FRESH hash using your server's local PHP
// This avoids copy-paste errors from chat/SQL consoles
$password_plain = "Admin123!";
$secure_hash = password_hash($password_plain, PASSWORD_DEFAULT);

// 3. Update the admin user
$stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
$stmt->bind_param("s", $secure_hash);

if ($stmt->execute() && $stmt->affected_rows > 0) {
    echo "<h2>✅ Admin Password Reset Successful!</h2>";
    echo "The password for <b>admin</b> is now: <code>Admin123!</code><br>";
    echo "The hash saved was: <code>$secure_hash</code> (Length: " . strlen($secure_hash) . ")<br>";
    echo "<br><a href='login.php'>Try Logging In Now</a>";
} else {
    // If admin doesn't exist at all, let's create it
    $stmt = $conn->prepare("INSERT INTO users (name, first_name, last_name, username, password, role, course, year_level, student_id) VALUES ('System Admin', 'System', 'Admin', 'admin', ?, 'admin', 'Management', 1, 'ADM-001')");
    $stmt->bind_param("s", $secure_hash);
    $stmt->execute();
    echo "<h2>✅ Admin Account Created!</h2>";
    echo "Login with <b>admin</b> and <b>Admin123!</b>";
}
?>