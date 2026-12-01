<?php

ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff')) {
    header("Location: login.php");
    exit();
}


define('DB_HOST', getenv('DB_HOST') ?: "localhost");
define('DB_USER', getenv('DB_USER') ?: "root");
define('DB_PASS', getenv('DB_PASS') ?: "");
define('DB_NAME', getenv('DB_NAME') ?: "foodie_db");
define('DB_PORT', getenv('DB_PORT') ?: 3306);


mysqli_report(MYSQLI_REPORT_OFF);

$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$db_error_banner = null;

if ($conn->connect_error) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => "Database link down. Please try again."]);
        exit();
    }
    $db_error_banner = "Kitchen routing database connection is currently offline. Retrying link...";
}

$is_admin = ($_SESSION['role'] === 'admin');
$role_label = strtoupper($_SESSION['role']);
$current_page = basename($_SERVER['PHP_SELF']);

$active_customers = 0;
$pending_items = 0; 
$total_sales = 0.00;
$orders_result = false;

if (!$db_error_banner) {

    $total_column = "total_price"; 
    $test_fields = $conn->query("SHOW COLUMNS FROM orders LIKE 'grand_total'");
    if ($test_fields && $test_fields->num_rows > 0) {
        $total_column = "grand_total";
    }

    $item_column = "item_name";
    $test_items = $conn->query("SHOW COLUMNS FROM orders LIKE 'ordered_items'");
    if ($test_items && $test_items->num_rows > 0) {
        $item_column = "ordered_items";
    } else {
        $test_items2 = $conn->query("SHOW COLUMNS FROM orders LIKE 'items'");
        if ($test_items2 && $test_items2->num_rows > 0) {
            $item_column = "items";
        }
    }

    $safe_tot = ($total_column === 'grand_total') ? 'grand_total' : 'total_price';
    $safe_itm = ($item_column === 'ordered_items') ? 'ordered_items' : (($item_column === 'items') ? 'items' : 'item_name');

 
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  
        ob_clean();
        header('Content-Type: application/json');
        
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            echo json_encode(["success" => false, "message" => "CSRF token validation failed."]);
            exit();
        }


        if ($_POST['action'] === 'get_feedback_logs') {
            $feedback_arr = [];
            
            $id_column = "";
            $test_id = $conn->query("SHOW COLUMNS FROM canteen_feedback WHERE Field IN ('id', 'feedback_id', 'log_id')");
            if ($test_id && $test_id->num_rows > 0) {
                // Fetch the column name context safely
                $id_column = $test_id->fetch_assoc()['Field'];
            }
            
    
            if (!empty($id_column)) {
                $query_str = "SELECT * FROM canteen_feedback ORDER BY $id_column DESC";
            } else {
                $query_str = "SELECT * FROM canteen_feedback";
            }
            
            $feedback_q = $conn->query($query_str);
            
            if ($feedback_q) {
                $counter = 1;
                while ($f_row = $feedback_q->fetch_assoc()) {
                    $display_id = (!empty($id_column)) ? $f_row[$id_column] : $counter++;
                    $actual_db_id = $f_row['id'] ?? $f_row['feedback_id'] ?? $f_row['log_id'] ?? $display_id;
                    
            
                    $uid = $f_row['user_id'] ?? $f_row['name'] ?? $f_row['customer_id'] ?? 'Anonymous';
                    $type = $f_row['feedback_type'] ?? $f_row['type'] ?? 'General';
                    $msg = $f_row['message'] ?? $f_row['comment'] ?? $f_row['suggestions'] ?? '';
                    
                    $feedback_arr[] = [
                        "id" => $display_id,
                        "db_id" => $actual_db_id,
                        "user_id" => htmlspecialchars($uid),
                        "type" => htmlspecialchars($type),
                        "message" => htmlspecialchars($msg)
                    ];
                }
                echo json_encode(["success" => true, "data" => $feedback_arr]);
            } else {
                echo json_encode(["success" => false, "message" => "SQL Error: " . $conn->error]);
            }
            exit();
        }

        // --- NEW POST ACTION: DELETE FEEDBACK (ADMIN-ONLY PROTECTION) ---
        if ($_POST['action'] === 'delete_feedback') {
            if (!$is_admin) {
                echo json_encode(["success" => false, "message" => "Unauthorized access workflow error."]);
                exit();
            }

            $feedback_id = intval($_POST['feedback_id'] ?? 0);
            
            $id_column = "";
            $test_id = $conn->query("SHOW COLUMNS FROM canteen_feedback WHERE Field IN ('id', 'feedback_id', 'log_id')");
            if ($test_id && $test_id->num_rows > 0) {
                $id_column = $test_id->fetch_assoc()['Field'];
            }

            if (empty($id_column)) {
                $id_column = 'id'; // fallback standard guess
            }

            $stmt = $conn->prepare("DELETE FROM canteen_feedback WHERE $id_column = ?");
            $stmt->bind_param("i", $feedback_id);
            
            if ($stmt->execute()) {
                echo json_encode(["success" => true]);
            } else {
                echo json_encode(["success" => false, "message" => "Database feedback deletion failed."]);
            }
            $stmt->close();
            exit();
        }

        if ($_POST['action'] === 'get_live_metrics') {
            $cust_q = $conn->query("SELECT COUNT(DISTINCT user_id) as active_cust FROM orders WHERE TRIM(status) IN ('Pending', 'Preparing')");
            $item_q = $conn->query("SELECT COUNT(id) as pending_cards FROM orders WHERE TRIM(status) IN ('Pending', 'Preparing')");
            
            $act_cust = ($cust_q) ? $cust_q->fetch_assoc()['active_cust'] : 0;
            $pend_items = ($item_q) ? $item_q->fetch_assoc()['pending_cards'] : 0;
            $t_sales = 0.00;

            if ($is_admin) {
                $sales_q = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE TRIM(status) = 'Completed'");
                if ($sales_q) {
                    $t_sales = $sales_q->fetch_assoc()['total'] ?? 0.00;
                }
            }

            echo json_encode([
                "success" => true,
                "active_customers" => intval($act_cust),
                "pending_items" => intval($pend_items),
                "total_sales" => number_format($t_sales, 2)
            ]);
            exit();
        }

        $order_id = intval($_POST['order_id'] ?? 0);

        if ($_POST['action'] === 'update_status') {
            $new_status = trim($_POST['status']);
            $allowed_statuses = ['Pending', 'Preparing', 'Completed'];
            
            if (in_array($new_status, $allowed_statuses)) {
                
                $test_notified = $conn->query("SHOW COLUMNS FROM orders LIKE 'is_notified'");
                if ($test_notified && $test_notified->num_rows > 0) {
                    $stmt = $conn->prepare("UPDATE orders SET status = ?, is_notified = 0 WHERE id = ?");
                    $stmt->bind_param("si", $new_status, $order_id);
                } else {
                    $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
                    $stmt->bind_param("si", $new_status, $order_id);
                }
                
                if ($stmt->execute()) {
                    echo json_encode(["success" => true, "status" => $new_status]);
                } else {
                    echo json_encode(["success" => false, "message" => "Database update failed."]);
                }
                $stmt->close();
            } else {
                echo json_encode(["success" => false, "message" => "Invalid status workflow target."]);
            }
            exit();
        }

        if ($_POST['action'] === 'delete_order' && $is_admin) {
            $stmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
            $stmt->bind_param("i", $order_id);
            if ($stmt->execute()) {
                echo json_encode(["success" => true]);
            } else {
                echo json_encode(["success" => false, "message" => "Database deletion failed."]);
            }
            $stmt->close();
            exit();
        }
    }

    $cust_query = "SELECT COUNT(DISTINCT user_id) as active_cust FROM orders WHERE TRIM(status) IN ('Pending', 'Preparing')";
    $cust_res = $conn->query($cust_query);
    $active_customers = ($cust_res) ? $cust_res->fetch_assoc()['active_cust'] : 0;

    $items_query = "SELECT COUNT(id) as pending_cards FROM orders WHERE TRIM(status) IN ('Pending', 'Preparing')";
    $items_res = $conn->query($items_query);
    $pending_items = ($items_res) ? $items_res->fetch_assoc()['pending_cards'] : 0;

    if ($is_admin) {
        $sales_query = "SELECT SUM($safe_tot) as total FROM orders WHERE TRIM(status) = 'Completed'";
        $sales_res = $conn->query($sales_query);
        if ($sales_res) {
            $sales_row = $sales_res->fetch_assoc();
            $total_sales = $sales_row['total'] ?? 0.00;
        }
    }


    $orders_query = "SELECT *, $safe_tot AS display_total, $safe_itm AS display_items 
                     FROM orders 
                     WHERE TRIM(status) IN ('Pending', 'Preparing') 
                     ORDER BY FIELD(TRIM(status), 'Pending', 'Preparing'), id DESC";
    $orders_result = $conn->query($orders_query);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kitchen Queue - Granby Comfood</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --bg-main: #f8fafc;
            --text-muted: #64748b;
            --text-main: #0f172a;
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --border-color: #e2e8f0;
            
            --danger: #ef4444;
            --success: #10b981;
            --preparing-blue: #3b82f6; 
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body { height: 100vh; overflow: hidden; }

        body { background: var(--bg-main); color: var(--text-main); display: flex; -webkit-font-smoothing: antialiased; }


        .sidebar { 
            width: 260px; 
            background: var(--granby-blue); 
            height: 100vh; 
            padding: 40px 20px; 
            position: fixed; 
            top: 0;
            left: 0;
            color: white;
            box-shadow: 4px 0 15px rgba(0,0,0,0.05);
            z-index: 100;
            display: flex;
            flex-direction: column;
        }
        .sidebar h2 { color: var(--granby-yellow); font-weight: 800; font-size: 1.4rem; margin-bottom: 40px; letter-spacing: 1px; margin-top: 0; line-height: 1.3; }
        
        .nav-menu-wrapper {
            display: flex;
            flex-direction: column;
            gap: 4px;
            flex-grow: 1;
        }
        
        .nav-link { 
            color: rgba(255,255,255,0.7);
            text-decoration: none; 
            display: flex; 
            align-items: center; 
            gap: 12px; 
            padding: 14px; 
            border-radius: 12px; 
            transition: 0.2s ease-in-out; 
            font-weight: 600;
            font-size: 0.9rem;
        }
        .nav-link:hover, .nav-link.active-tab { background: rgba(255,255,255,0.1); color: var(--granby-yellow); }
        
        .logout-wrapper {
            margin-top: auto;
            padding-top: 20px;
        }

    
        .main-content { 
            margin-left: 260px; 
            padding: 40px; 
            width: calc(100% - 260px); 
            height: 100vh; 
            overflow-y: auto; 
            box-sizing: border-box; 
        }
        .main-content::-webkit-scrollbar { display: none; }

        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .top-bar h1 { font-weight: 800; font-size: 2.3rem; color: #000000; }

        /* Dashboard Feedback Launcher Button Style */
        .btn-feedback-viewer {
            background: var(--granby-blue);
            color: #ffffff;
            border: none;
            padding: 0 16px;
            height: 44px;
            border-radius: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.88rem;
            font-weight: 700;
            transition: all 0.2s ease;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        .btn-feedback-viewer:hover {
            background: #091357;
            color: var(--granby-yellow);
            transform: translateY(-1px);
        }

        .role-identity { color: var(--text-muted); font-weight: 600; margin-top: -15px; margin-bottom: 25px; font-size: 0.9rem; }
        .role-identity span { color: var(--granby-blue); font-weight: 800; text-transform: uppercase; }

     
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px;
            margin-bottom: 35px;
        }
        .kpi-card {
            background: white;
            color: var(--text-main);
            border-radius: 12px;
            padding: 24px;
            border: 1px solid var(--border-color);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01), 0 2px 4px -1px rgba(0,0,0,0.01);
            position: relative;
            border-bottom: 4px solid transparent;
        }
        .kpi-card.pending { border-bottom-color: var(--granby-yellow); }
        .kpi-card.active-cust { border-bottom-color: var(--preparing-blue); }
        .kpi-card.sales { border-bottom-color: var(--success); }
        
        .kpi-card h3 { color: var(--text-muted); font-size: 0.85rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px; }
        .kpi-card .value { font-size: 2.3rem; font-weight: 800; color: var(--granby-blue); }
        .kpi-card .value.sales-text { color: var(--success); }

        .queue-container {
            display: flex;
            flex-direction: column;
            gap: 20px;
            margin-bottom: 40px;
        }

        .order-table-card {
            background: white;
            color: var(--text-main);
            border-radius: 12px;
            padding: 24px;
            border: 1px solid var(--border-color);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01), 0 2px 4px -1px rgba(0,0,0,0.01);
            border-left: 6px solid var(--granby-yellow);
            transition: all 0.4s ease, opacity 0.4s ease, transform 0.4s ease;
        }
        .order-table-card.status-preparing { border-left-color: var(--preparing-blue); }
        .order-table-card.status-completed { border-left-color: var(--success); }

        .order-structural-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }
        .order-structural-table th {
            color: var(--text-muted);
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--border-color);
        }
        .order-structural-table td {
            padding: 18px 0 0 0;
            vertical-align: middle;
        }
        
        .col-info { width: 15%; }
        .col-items { width: 38%; }
        .col-total { width: 14%; }
        .col-status { width: 13%; }
        .col-actions { width: 20%; text-align: right; }

        .ref-txt { font-size: 0.8rem; color: var(--text-muted); font-weight: 700; }
        .user-txt { font-size: 1.05rem; font-weight: 800; color: var(--granby-blue); }

        /* --- PILL DESIGN LABELS FOR FOOD ITEMS --- */
        .items-inline-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .items-inline-list li {
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--granby-blue);
            display: inline-block;
            background: #f1f5f9;
            padding: 4px 12px;
            border-radius: 6px;
            margin-right: 6px;
            margin-bottom: 6px;
            border: 1px solid var(--border-color);
            text-transform: uppercase;
        }

        .total-price-text { font-size: 1.25rem; font-weight: 800; color: var(--text-main); }

        /* --- INTERNAL WORKFLOW WORK STATUS STATE BADGES --- */
        .status-badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-block;
        }
        .status-badge.badge-pending { background: #fef3c7; color: #b45309; }
        .status-badge.badge-preparing { background: #e0f2fe; color: #0369a1; }
        .status-badge.badge-completed { background: #d1fae5; color: #065f46; }
        
        /* --- ACTION CONTROL LAYER MODULES --- */
        .action-flex-box {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
            align-items: center;
        }
        
        .status-select {
            padding: 0 14px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-weight: 600;
            color: var(--text-main);
            outline: none;
            background: #ffffff;
            font-size: 0.85rem;
            cursor: pointer;
            transition: 0.2s ease;
            height: 42px;
        }
        .status-select:focus { border-color: var(--granby-blue); }

        /* --- REFACTORED WORKFLOW CONTROLS --- */
        .btn-update {
            background: var(--granby-blue);
            color: white;
            border: none;
            padding: 0 16px;
            height: 42px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15);
        }
        .btn-update:hover { 
            opacity: 0.95;
            transform: translateY(-1px);
        }
        
        .btn-delete-submit {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border: 1px solid rgba(239, 68, 68, 0.2);
            width: 42px;
            height: 42px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            transition: all 0.2s ease;
        }
        .btn-delete-submit:hover { background: var(--danger); color: white; border-color: var(--danger); }

        .db-warning {
            background: #fffbeb;
            border: 1px solid #fef3c7;
            color: #b45309;
            padding: 16px;
            border-radius: 12px;
            font-weight: 600;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* --- CUSTOM BACKDROP & MODAL CSS ARCHITECTURE --- */
        .viewer-modal-backdrop {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(15, 23, 42, 0.4);
            backdrop-filter: blur(4px);
            z-index: 3000;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }
        .viewer-modal-backdrop.open {
            opacity: 1;
            pointer-events: auto;
        }
        .feedback-modal-box {
            background: #ffffff;
            width: 100%;
            max-width: 540px;
            border-radius: 20px;
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04);
            border: 1px solid var(--border-color);
            padding: 30px;
            transform: translateY(20px);
            transition: transform 0.3s ease;
        }
        .feedback-modal-box.viewer-wide {
            max-width: 850px;
        }
        .viewer-modal-backdrop.open .feedback-modal-box {
            transform: translateY(0);
        }
        .modal-header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .modal-header-flex h2 {
            font-size: 1.35rem;
            font-weight: 800;
            color: var(--granby-blue);
        }
        .btn-modal-close {
            background: #f1f5f9;
            color: var(--text-muted);
            border: none;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            transition: 0.2s;
        }
        .btn-modal-close:hover {
            background: #e2e8f0;
            color: var(--text-main);
        }
        .btn-modal-cancel {
            background: transparent;
            border: 1px solid var(--border-color);
            color: var(--text-muted);
            padding: 0 18px;
            height: 42px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }
        .btn-modal-cancel:hover { background: #f8fafc; color: var(--text-main); }

        /* --- MODAL SCROLLABLE TABLE LAYOUT STRUCTURE --- */
        .modal-table-scroll-wrap {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            background: #ffffff;
        }
        .modal-data-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.88rem;
        }
        .modal-data-table th {
            background: #f1f5f9;
            color: var(--granby-blue);
            font-weight: 700;
            padding: 12px 16px;
            position: sticky;
            top: 0;
            z-index: 10;
            border-bottom: 1px solid var(--border-color);
        }
        .modal-data-table td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-color);
            color: var(--text-main);
        }
        .modal-data-table tr:last-child td {
            border-bottom: none;
        }
        .type-badge {
            background: #e2e8f0;
            color: var(--text-main);
            font-weight: 700;
            font-size: 0.75rem;
            padding: 4px 10px;
            border-radius: 6px;
            text-transform: uppercase;
        }

        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .spin-anim { animation: spin 0.8s linear infinite; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>GRANBY<br>COMFOOD</h2>
        
        <div class="nav-menu-wrapper">
            <a href="staff_dashboard.php" class="nav-link active-tab"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="completed_orders.php" class="nav-link"><i class="bi bi-check-circle"></i> Order History</a>
            <a href="add_item.php" class="nav-link"><i class="bi bi-plus-circle"></i> Add Menu Item</a>
            <a href="inventory_staff.php" class="nav-link"><i class="bi bi-boxes"></i> Inventory Staff</a>
            
            <?php if ($is_admin): ?>
                <a href="sales_report.php" class="nav-link"><i class="bi bi-graph-up-arrow"></i> Sales Report</a>
                <a href="audit_logs.php" class="nav-link"><i class="bi bi-journal-text"></i> System Audit Logs</a>
                <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                <a href="Backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup</a>
                <a href="manage_users.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <h1>Kitchen Queue</h1>
            <button class="btn-feedback-viewer" onclick="openFeedbackViewerModal()">
                <i class="bi bi-journal-text"></i> View Feedback Logs
            </button>
        </div>
        <div class="role-identity">Role Identity: <span><?php echo htmlspecialchars($role_label); ?></span></div>

        <?php if ($db_error_banner): ?>
            <div class="db-warning">
                <i class="bi bi-exclamation-triangle-fill"></i> <?php echo htmlspecialchars($db_error_banner); ?>
            </div>
        <?php endif; ?>

        <div class="kpi-grid">
            <div class="kpi-card pending">
                <h3>Active Dashboard Queue</h3>
                <div id="kpi-queue-count" class="value"><?php echo intval($pending_items); ?></div>
            </div>
            
            <div class="kpi-card active-cust">
                <h3>Active Customers</h3>
                <div id="kpi-cust-count" class="value"><?php echo intval($active_customers); ?></div>
            </div>

            <?php if ($is_admin): ?>
                <div class="kpi-card sales">
                    <h3>Canteen Total Sales</h3>
                    <div id="kpi-sales-count" class="value sales-text">₱<?php echo number_format($total_sales, 2); ?></div>
                </div>
            <?php endif; ?>
        </div>

        <div id="queue-container" class="queue-container">
            <?php if ($orders_result && $orders_result->num_rows > 0): ?>
                <?php while($order = $orders_result->fetch_assoc()): 
                    $current_status = trim($order['status']);
                    
                    $card_modifier = '';
                    $badge_modifier = 'badge-pending';
                    if ($current_status === 'Preparing') {
                        $card_modifier = 'status-preparing';
                        $badge_modifier = 'badge-preparing';
                    }
                ?>
                    <div class="order-table-card <?php echo $card_modifier; ?>" id="order-card-<?php echo $order['id']; ?>" data-status="<?php echo htmlspecialchars($current_status); ?>">
                        <table class="order-structural-table">
                            <thead>
                                <tr>
                                    <th class="col-info">Order Target</th>
                                    <th class="col-items">Line Items List</th>
                                    <th class="col-total">Total Price</th>
                                    <th class="col-status">Workflow State</th>
                                    <th class="col-actions">Actions Control</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>
                                        <div class="ref-txt">REF #<?php echo intval($order['id']); ?></div>
                                        <div class="user-txt">ID #<?php echo htmlspecialchars($order['user_id'] ?? '0'); ?></div>
                                    </td>
                                    <td>
                                        <ul class="items-inline-list">
                                            <?php 
                                            $items_raw = $order['display_items'] ?? 'Food Item';
                                            $items_summary = (strpos($items_raw, ',') !== false) ? explode(',', $items_raw) : [$items_raw];
                                            foreach($items_summary as $item) {
                                                if(trim($item) !== '') {
                                                    echo "<li>" . htmlspecialchars(trim($item)) . "</li>";
                                                }
                                            }
                                            ?>
                                        </ul>
                                    </td>
                                    <td>
                                        <div class="total-price-text">₱<?php echo number_format($order['display_total'] ?? 0.00, 2); ?></div>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo $badge_modifier; ?>" id="badge-<?php echo $order['id']; ?>">
                                            <?php echo htmlspecialchars($current_status); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-flex-box">
                                            <select class="status-select" id="select-<?php echo $order['id']; ?>">
                                                <option value="Pending" <?php if($current_status == 'Pending') echo 'selected'; ?>>Pending</option>
                                                <option value="Preparing" <?php if($current_status == 'Preparing') echo 'selected'; ?>>Preparing</option>
                                                <option value="Completed">Completed</option>
                                            </select>
                                            
                                            <button type="button" class="btn-update" title="Update Status" onclick="updateOrderStatus(<?php echo $order['id']; ?>)">
                                                <i class="bi bi-arrow-clockwise" id="icon-<?php echo $order['id']; ?>"></i> Update
                                            </button>
                                            
                                            <?php if ($is_admin): ?>
                                                <button type="button" class="btn-delete-submit" title="Delete Order" onclick="deleteOrderCard(<?php echo $order['id']; ?>)">
                                                    <i class="bi bi-trash3-fill"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div id="empty-state-msg" style="text-align: center; padding: 50px; color: var(--text-muted); background: white; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01);">
                    <i class="bi bi-egg-fried" style="font-size: 3rem; display: block; margin-bottom: 10px; color: #cbd5e1;"></i>
                    No active system records found in orders table.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="viewer-modal-backdrop" id="feedbackViewerWrapper" onclick="handleOutsideViewerClick(event)">
        <div class="feedback-modal-box viewer-wide">
            <div class="modal-header-flex">
                <h2>Customer Feedback Logs</h2>
                <button class="btn-modal-close" onclick="closeFeedbackViewerModal()"><i class="bi bi-x-lg"></i></button>
            </div>
            
            <div class="modal-table-scroll-wrap">
                <table class="modal-data-table">
                    <thead>
                        <tr>
                            <th style="width: 10%;">Log ID</th>
                            <th style="width: 15%;">User Reference</th>
                            <th style="width: 20%;">Feedback Type</th>
                            <th style="width: 43%;">Customer Message Context</th>
                            <th style="width: 12%; text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="feedback-tbody-target">
                        </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        const globalIsAdminContext = <?php echo $is_admin ? 'true' : 'false'; ?>;
        const globalCsrfTokenContext = "<?php echo $_SESSION['csrf_token']; ?>";
    </script>

    <script>
        function openFeedbackViewerModal() {
            const backdrop = document.getElementById('feedbackViewerWrapper');
            const tbody = document.getElementById('feedback-tbody-target');
            
            tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding: 30px; color: var(--text-muted);"><i class="bi bi-arrow-clockwise spin-anim" style="font-size: 1.5rem; display:inline-block;"></i> Loading logs...</td></tr>`;
            backdrop.classList.add('open');

            const fd = new FormData();
            fd.append('action', 'get_feedback_logs');
            fd.append('csrf_token', globalCsrfTokenContext);

            fetch(window.location.href, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    if(res.data.length === 0) {
                        tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:30px; color:var(--text-muted);">No customer entries logged inside system.</td></tr>`;
                        return;
                    }
                    tbody.innerHTML = '';
                    res.data.forEach(item => {
                        let actionButtonHtml = '';
                        // Render delete control context conditionally or explicitly based on security workflow rules
                        if(globalIsAdminContext) {
                            actionButtonHtml = `
                                <button type="button" class="btn-delete-submit" style="width:32px; height:32px; margin: 0 auto;" title="Delete Feedback Entry" onclick="deleteFeedbackLog(${item.db_id}, this)">
                                    <i class="bi bi-trash3-fill" style="font-size:0.85rem;"></i>
                                </button>
                            `;
                        } else {
                            actionButtonHtml = `<span style="font-size:0.75rem; color: var(--text-muted); font-style:italic;">Staff Protected</span>`;
                        }

                        tbody.innerHTML += `
                            <tr id="feedback-row-${item.db_id}">
                                <td><b>#${item.id}</b></td>
                                <td><span class="user-txt" style="font-size:0.85rem;">${item.user_id}</span></td>
                                <td><span class="type-badge">${item.type}</span></td>
                                <td style="white-space: normal; word-break: break-word;">${item.message}</td>
                                <td style="text-align:center;">${actionButtonHtml}</td>
                            </tr>
                        `;
                    });
                } else {
                    tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:30px; color:var(--danger);">Error rendering logs: ${res.message}</td></tr>`;
                }
            })
            .catch(err => {
                tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:30px; color:var(--danger);">Network runtime engine error.</td></tr>`;
            });
        }

        function deleteFeedbackLog(feedbackId, element) {
            if(!confirm("Are you absolutely sure you want to completely erase this feedback record?")) {
                return;
            }

            const fd = new FormData();
            fd.append('action', 'delete_feedback');
            fd.append('feedback_id', feedbackId);
            fd.append('csrf_token', globalCsrfTokenContext);

            // Change icon indicator state into processing spinner
            const origIcon = element.innerHTML;
            element.innerHTML = `<i class="bi bi-arrow-clockwise spin-anim" style="font-size:0.85rem;"></i>`;
            element.disabled = true;

            fetch(window.location.href, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    const row = document.getElementById(`feedback-row-${feedbackId}`);
                    if(row) {
                        row.style.transition = "all 0.3s ease";
                        row.style.opacity = "0";
                        row.style.transform = "translateX(20px)";
                        setTimeout(() => {
                            row.remove();
                            // Check if table is empty now
                            const tbody = document.getElementById('feedback-tbody-target');
                            if (tbody && tbody.children.length === 0) {
                                tbody.innerHTML = `<tr><td colspan="5" style="text-align:center; padding:30px; color:var(--text-muted);">No customer entries logged inside system.</td></tr>`;
                            }
                        }, 300);
                    }
                } else {
                    alert("Error: " + res.message);
                    element.innerHTML = origIcon;
                    element.disabled = false;
                }
            })
            .catch(err => {
                alert("Network communication error occurs deleting feedback entry.");
                element.innerHTML = origIcon;
                element.disabled = false;
            });
        }

        function closeFeedbackViewerModal() {
            document.getElementById('feedbackViewerWrapper').classList.remove('open');
        }

        function handleOutsideViewerClick(e) {
            if(e.target.id === 'feedbackViewerWrapper') {
                closeFeedbackViewerModal();
            }
        }

        function updateOrderStatus(orderId) {
            const selectEl = document.getElementById(`select-${orderId}`);
            const iconEl = document.getElementById(`icon-${orderId}`);
            const badgeEl = document.getElementById(`badge-${orderId}`);
            const cardEl = document.getElementById(`order-card-${orderId}`);
            
            if(!selectEl || !selectEl.value) return;
            const targetStatus = selectEl.value;

            if(iconEl) iconEl.classList.add('spin-anim');

            const fd = new FormData();
            fd.append('action', 'update_status');
            fd.append('order_id', orderId);
            fd.append('status', targetStatus);
            fd.append('csrf_token', globalCsrfTokenContext);

            fetch(window.location.href, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(res => {
                if(iconEl) iconEl.classList.remove('spin-anim');
                if(res.success) {
                    if(targetStatus === 'Completed') {
                        if(cardEl) {
                            cardEl.style.opacity = '0';
                            cardEl.style.transform = 'scale(0.95)';
                            setTimeout(() => {
                                cardEl.remove();
                                refreshLiveMetricsCounter();
                                checkEmptyQueueStateUI();
                            }, 400);
                        }
                    } else {
                        if(badgeEl) {
                            badgeEl.textContent = targetStatus;
                            badgeEl.className = 'status-badge ' + (targetStatus === 'Preparing' ? 'badge-preparing' : 'badge-pending');
                        }
                        if(cardEl) {
                            cardEl.className = 'order-table-card ' + (targetStatus === 'Preparing' ? 'status-preparing' : '');
                        }
                        refreshLiveMetricsCounter();
                    }
                } else {
                    alert("Workflow engine reports update failure: " + res.message);
                }
            })
            .catch(err => {
                if(iconEl) iconEl.classList.remove('spin-anim');
                alert("Runtime exceptions trigger standard alert.");
            });
        }

        function deleteOrderCard(orderId) {
            if(!confirm("Erase this active queue item definitively from current database records?")) return;

            const fd = new FormData();
            fd.append('action', 'delete_order');
            fd.append('order_id', orderId);
            fd.append('csrf_token', globalCsrfTokenContext);

            fetch(window.location.href, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    const card = document.getElementById(`order-card-${orderId}`);
                    if(card) {
                        card.style.opacity = '0';
                        card.style.transform = 'translateY(15px)';
                        setTimeout(() => {
                            card.remove();
                            refreshLiveMetricsCounter();
                            checkEmptyQueueStateUI();
                        }, 400);
                    }
                } else {
                    alert("Failed item removal process: " + res.message);
                }
            })
            .catch(err => alert("Network exceptions triggered during elimination phase."));
        }

        function refreshLiveMetricsCounter() {
            const fd = new FormData();
            fd.append('action', 'get_live_metrics');
            fd.append('csrf_token', globalCsrfTokenContext);

            fetch(window.location.href, { method: 'POST', body: fd })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    const qCounter = document.getElementById('kpi-queue-count');
                    const cCounter = document.getElementById('kpi-cust-count');
                    const sCounter = document.getElementById('kpi-sales-count');

                    if(qCounter) qCounter.textContent = res.pending_items;
                    if(cCounter) cCounter.textContent = res.active_customers;
                    if(sCounter) sCounter.textContent = '₱' + res.total_sales;
                }
            }).catch(e => console.log("Silent metric updates dropped due to connectivity issues."));
        }

        function checkEmptyQueueStateUI() {
            const container = document.getElementById('queue-container');
            if(container && container.querySelectorAll('.order-table-card').length === 0) {
                container.innerHTML = `
                    <div id="empty-state-msg" style="text-align: center; padding: 50px; color: var(--text-muted); background: white; border-radius: 12px; border: 1px solid var(--border-color); box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01);">
                        <i class="bi bi-egg-fried" style="font-size: 3rem; display: block; margin-bottom: 10px; color: #cbd5e1;"></i>
                        No active system records found in orders table.
                    </div>`;
            }
        }

        // Live Poll Engine setup running updates every 10 seconds
        setInterval(refreshLiveMetricsCounter, 10000);
    </script>
</body>
</html>