<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Security Guard: Customer must be logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "message" => "Unauthorized access."]);
    exit();
}

define('DB_HOST', "localhost");
define('DB_USER', "root");
define('DB_PASS', "");
define('DB_NAME', "foodie_db");
define('DB_PORT', 3306);

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database down."]);
    exit();
}

$user_id = intval($_SESSION['user_id']);

// Fetch active orders for this specific customer
$query = "SELECT id, status FROM orders WHERE user_id = ? AND status IN ('Pending', 'Preparing', 'Completed') ORDER BY id DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$orders = [];
while ($row = $result->fetch_assoc()) {
    $orders[] = [
        "order_id" => intval($row['id']),
        "status" => trim($row['status'])
    ];
}

$stmt->close();
$conn->close();

echo json_encode(["success" => true, "orders" => $orders]);
exit();