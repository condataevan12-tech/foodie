<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure no native PHP errors break our JSON output structural context
error_reporting(0);
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["error" => "Unauthorized Access State", "unread_count" => 0, "html" => ""]);
    exit();
}

$db_host = "localhost";
$db_port = 3307; // Matches your local development port
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
if ($conn->connect_error) {
    echo json_encode(["error" => "Database Connection Failed", "unread_count" => 0, "html" => ""]);
    exit();
}

$user_id = intval($_SESSION['user_id']);

// --- DYNAMIC DATABASE COLUMN DETECTION ---
$total_column = "total_price"; 
$test_fields = $conn->query("SHOW COLUMNS FROM orders LIKE 'grand_total'");
if ($test_fields && $test_fields->num_rows > 0) { $total_column = "grand_total"; }

$item_column = "item_name";
$test_items = $conn->query("SHOW COLUMNS FROM orders LIKE 'ordered_items'");
if ($test_items && $test_items->num_rows > 0) { $item_column = "ordered_items"; }
else {
    $test_items2 = $conn->query("SHOW COLUMNS FROM orders LIKE 'items'");
    if ($test_items2 && $test_items2->num_rows > 0) { $item_column = "items"; }
}

// Detect if 'is_notified' exists to handle clearing notifications gracefully
$has_notified_col = false; 
$test_notified = $conn->query("SHOW COLUMNS FROM orders LIKE 'is_notified'");
if ($test_notified && $test_notified->num_rows > 0) {
    $has_notified_col = true;
}

// --- BUILD STATUS QUERIES ---
// FIXED: Allow 'completed' orders to show up if they haven't been cleared by the user yet
if ($has_notified_col) {
    $count_query = "SELECT COUNT(*) as total FROM orders WHERE user_id = ? AND (LOWER(TRIM(status)) != 'completed' OR is_notified = 0)";
    $query = "SELECT id, status, $total_column AS total, $item_column AS items_list FROM orders WHERE user_id = ? AND (LOWER(TRIM(status)) != 'completed' OR is_notified = 0) ORDER BY id DESC";
} else {
    // Fallback alternative if database doesn't have tracking column yet: pull everything active and recent
    $count_query = "SELECT COUNT(*) as total FROM orders WHERE user_id = ? AND LOWER(TRIM(status)) IN ('pending', 'preparing', 'completed')";
    $query = "SELECT id, status, $total_column AS total, $item_column AS items_list FROM orders WHERE user_id = ? AND LOWER(TRIM(status)) IN ('pending', 'preparing', 'completed') ORDER BY id DESC LIMIT 5";
}

$unread_count = 0;
if ($stmt = $conn->prepare($count_query)) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $count_result = $stmt->get_result()->fetch_assoc();
    $unread_count = intval($count_result['total'] ?? 0);
    $stmt->close();
}

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders_notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// --- COMPILE REAL-TIME HTML INTERFACE ---
$html = '';
if (empty($orders_notifications)) {
    $html = '
    <div style="padding: 80px 20px; width: 100%; text-align: center; color: var(--text-muted);">';
    $html .= '    <i class="bi bi-bell-slash" style="font-size: 3.5rem; display: block; margin-bottom: 15px; color: #cbd5e1;"></i>';
    $html .= '    <h2 style="font-weight: 700; font-size: 1.4rem; color: #64748b; margin-bottom: 5px;">All caught up!</h2>';
    $html .= '    No recent transaction updates found.';
    $html .= '    <br><br>';
    $html .= '    <a href="home.php" class="btn-home" style="display: inline-block; padding: 10px 20px; background: #0d1b7a; color: white; text-decoration: none; border-radius: 8px; font-weight: 600;"><i class="bi bi-arrow-left"></i> Back to Home</a>';
    $html .= '</div>';
} else {
    foreach ($orders_notifications as $row) {
        $status = strtolower(trim($row['status']));
        if ($status === 'preparing') {
            $box_class = "status-preparing"; $icon = "bi-fire";
            $message = "Your order is currently being cooked/prepared in the kitchen!";
        } elseif ($status === 'completed') {
            $box_class = "status-completed"; $icon = "bi-check2-circle";
            $message = "Order is ready for pickup! Please proceed immediately to the collection counter.";
        } else {
            $box_class = "status-pending"; $icon = "bi-clock-history";
            $message = "Order placed successfully. Awaiting approval from kitchen crew.";
        }

        $html .= '<div class="notif-item" style="display: flex; gap: 15px; padding: 15px; border-bottom: 1px solid #e2e8f0; align-items: center;">';
        $html .= '    <div class="icon-box ' . $box_class . '"><i class="bi ' . $icon . '"></i></div>';
        $html .= '    <div class="msg-body" style="flex: 1;">';
        $html .= '        <div class="msg-text" style="font-weight: 600; font-size: 0.95rem; color: #1e293b;">' . $message . '</div>';
        $html .= '        <div class="msg-sub" style="font-size: 0.82rem; color: #64748b; margin-top: 4px;">';
        $html .= '            Ref: <strong>REF #' . $row['id'] . '</strong> | Items: ' . htmlspecialchars($row['items_list'] ?? 'Food Selection') . ' | Paid: ₱' . number_format($row['total'], 2);
        $html .= '        </div>';
        $html .= '    </div>';
        $html .= '</div>';
    }
}

// Return clean response back to system fetch component
echo json_encode([
    "unread_count" => $unread_count,
    "html" => $html
]);
exit();