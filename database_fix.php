<?php
// Database configuration
$db_host = "localhost";
$db_port = 3307; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>Database Repair Tool</h2>";

// 1. Fix the password column length
$sql1 = "ALTER TABLE users MODIFY COLUMN password VARCHAR(255)";
if ($conn->query($sql1)) {
    echo "✅ Password column expanded to 255 characters.<br>";
}

// 2. Clear old admin/staff records to avoid duplicates/conflicts
$conn->query("DELETE FROM users WHERE username IN ('admin', 'staff')");
echo "✅ Old admin/staff records cleared.<br>";

// 3. Generate fresh hashes using YOUR server's PHP
$admin_password = "Admin123!";
$staff_password = "Staff123!";
$admin_hash = password_hash($admin_password, PASSWORD_DEFAULT);
$staff_hash = password_hash($staff_password, PASSWORD_DEFAULT);

// 4. Insert Fresh Admin
$stmt = $conn->prepare("INSERT INTO users (name, first_name, last_name, username, password, role, course, year_level, student_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

// Admin Data
$name = "System Admin"; $fname = "System"; $lname = "Admin"; $uname = "admin"; $role = "admin"; $dept = "Management"; $year = 1; $id = "ADM-001";
$stmt->bind_param("sssssssis", $name, $fname, $lname, $uname, $admin_hash, $role, $dept, $year, $id);
$stmt->execute();

// Staff Data
$name2 = "Canteen Staff"; $fname2 = "Canteen"; $lname2 = "Staff"; $uname2 = "staff"; $role2 = "staff"; $dept2 = "Canteen"; $year2 = 1; $id2 = "STF-001";
$stmt->bind_param("sssssssis", $name2, $fname2, $lname2, $uname2, $staff_hash, $role2, $dept2, $year2, $id2);
$stmt->execute();

echo "✅ Fresh Admin and Staff accounts created successfully!<br>";
echo "<hr>";
echo "<strong>Login as Admin:</strong> username: admin | password: Admin123!<br>";
echo "<strong>Login as Staff:</strong> username: staff | password: Staff123!<br>";
echo "<br><a href='login.php'>Go to Login Page</a>";

$conn->close();
?>