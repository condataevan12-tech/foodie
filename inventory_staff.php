<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Security Access Control Guard
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && $_SESSION['role'] !== 'admin')) {
    header("Location: login.php");
    exit();
}

// Include connection database configuration
require_once('db_config.php');

$is_admin = ($_SESSION['role'] === 'admin');

// Ensure system settings table exists
$conn->query("CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255) NULL
)");

// AUDIT LOG SYSTEM HELPER FUNCTION
function log_system_action($conn, $action, $item_id, $details) {
    $user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    $table_name = 'products'; 

    $log_query = "INSERT INTO audit_logs (user_id, action, affected_table, affected_id, details, ip_address) 
                  VALUES (?, ?, ?, ?, ?, ?)";
    if ($stmt = $conn->prepare($log_query)) {
        $stmt->bind_param("ississ", $user_id, $action, $table_name, $item_id, $details, $ip_address);
        $stmt->execute();
        $stmt->close();
    }
}

// FETCH CURRENT ACTIVE LOCKOUT TIME FOR ANNOUNCEMENTS
$lockout_time = null;
$settings_res = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'inventory_lockout_time'");
if ($settings_res && $row = $settings_res->fetch_assoc()) {
    $lockout_time = $row['setting_value'];
}

// Evaluate if the announcement time has passed
$announcement_expired = false;
if (!empty($lockout_time)) {
    if (time() > strtotime($lockout_time)) {
        $announcement_expired = true;
    }
}

// 2. Handle AJAX Requests Safely
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $id = intval($_POST['id'] ?? 0);
    
    // Unified Action: Post Broadcast Announcement AND Apply Expiration Time Constraints
    if ($_POST['action'] === 'post_broadcast_and_limit') {
        $title = trim($_POST['announcement_title'] ?? 'System Update');
        $message = trim($_POST['announcement_msg'] ?? '');
        $type = trim($_POST['announcement_type'] ?? 'info');
        $minutes = intval($_POST['minutes'] ?? 0);
        
        $announcement_success = false;
        $timer_success = false;
        $target_timestamp = null;

        // A. Handle Announcement Expiration Timer Modification
        if ($minutes > 0) {
            $target_timestamp = date('Y-m-d H:i:s', strtotime("+$minutes minutes"));
            $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('inventory_lockout_time', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->bind_param("ss", $target_timestamp, $target_timestamp);
            $stmt->execute();
            $stmt->close();
            
            log_system_action($conn, 'SET_ANNOUNCEMENT_LIMIT', 0, "Set announcement display timer to $minutes minutes (Expires: $target_timestamp).");
            $timer_success = true;
        } else {
            // Clear active timers
            $conn->query("UPDATE system_settings SET setting_value = NULL WHERE setting_key = 'inventory_lockout_time'");
            log_system_action($conn, 'CLEAR_ANNOUNCEMENT_LIMIT', 0, "Cleared announcement expiration limits.");
            $timer_success = true;
        }

        // B. Handle Public Notice Broadcast Logging
        if (!empty($message)) {
            $stmt = $conn->prepare("INSERT INTO system_announcements (user_id, title, message, alert_type) VALUES (?, ?, ?, ?)");
            $user_id = intval($_SESSION['user_id']);
            $stmt->bind_param("isss", $user_id, $title, $message, $type);
            
            if ($stmt->execute()) {
                log_system_action($conn, 'POST_ANNOUNCEMENT', $stmt->insert_id, "Posted live update notice: $title");
                $announcement_success = true;
            }
            $stmt->close();
        } else {
            $announcement_success = true; 
        }

        if ($announcement_success && $timer_success) {
            echo json_encode(['success' => true, 'target' => $target_timestamp, 'broadcast_posted' => !empty($message)]);
        } else {
            echo json_encode(['success' => false, 'error' => 'An error occurred while saving system settings data context.']);
        }
        exit();
    }

    // Unified Row Multi-Save Action (Inventory remains fully unrestricted)
    if ($_POST['action'] === 'update_row') {
        $new_qty = max(0, intval($_POST['quantity'] ?? 0));
        $new_price = max(0.00, floatval($_POST['price'] ?? 0.00));
        $new_status = ($new_qty > 0) ? 'Available' : 'Unavailable';

        $fetch_stmt = $conn->prepare("SELECT name, quantity, price FROM products WHERE id = ?");
        $fetch_stmt->bind_param("i", $id);
        $fetch_stmt->execute();
        $res = $fetch_stmt->get_result()->fetch_assoc();
        $fetch_stmt->close();

        if ($res) {
            $old_qty = intval($res['quantity']);
            $old_price = floatval($res['price']);
            $item_name = $res['name'];
            $changed = false;
            $logs = [];

            if ($old_qty !== $new_qty) {
                $logs[] = "stock from $old_qty to $new_qty (Status: $new_status)";
                $changed = true;
            }
            if (abs($old_price - $new_price) > 0.001) {
                $logs[] = "price from ₱" . number_format($old_price, 2) . " to ₱" . number_format($new_price, 2);
                $changed = true;
            }

            if ($changed) {
                $update_stmt = $conn->prepare("UPDATE products SET quantity = ?, price = ?, status = ? WHERE id = ?");
                $update_stmt->bind_param("idsi", $new_qty, $new_price, $new_status, $id);
                if ($update_stmt->execute()) {
                    $log_desc = "Updated '$item_name': " . implode(', ', $logs) . ".";
                    log_system_action($conn, 'INVENTORY_EDIT', $id, $log_desc);
                    echo json_encode(['success' => true, 'status' => $new_status, 'quantity' => $new_qty, 'price' => number_format($new_price, 2)]);
                } else {
                    echo json_encode(['success' => false, 'error' => $conn->error]);
                }
                $update_stmt->close();
            } else {
                echo json_encode(['success' => true, 'status' => $new_status, 'quantity' => $new_qty, 'price' => number_format($new_price, 2)]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Item not found.']);
        }
        exit();
    }
    
    // Action: Purge/Delete Item Completely
    if ($_POST['action'] === 'purge') {
        $item_name = "Unknown Item";
        $fetch_stmt = $conn->prepare("SELECT name FROM products WHERE id = ?");
        $fetch_stmt->bind_param("i", $id);
        $fetch_stmt->execute();
        $res = $fetch_stmt->get_result()->fetch_assoc();
        if ($res) { $item_name = $res['name']; }
        $fetch_stmt->close();

        try {
            $delete_stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
            $delete_stmt->bind_param("i", $id);
            if ($delete_stmt->execute()) {
                log_system_action($conn, 'PURGE_MENU_ITEM', $id, "Permanently dropped menu item '$item_name'.");
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $conn->error]);
            }
            $delete_stmt->close();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'This item is bound to historical orders. Set stock count to 0 instead.']);
        }
        exit();
    }
}

// 3. Category Filter
$category_filter = isset($_GET['cat']) ? $_GET['cat'] : 'Meals';
$query = "SELECT * FROM products WHERE LOWER(category) = LOWER(?) ORDER BY name ASC";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $category_filter);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// 4. Track Out of Stock Items
$out_of_stock_items = [];
foreach ($products as $p) {
    if (intval($p['quantity']) === 0) {
        $out_of_stock_items[] = $p['name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Granby Staff Dashboard - Inventory</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --bg-light: #f4f7fe;
            --text-dark: #2c3e50;
            --text-muted: #8a99ad;
            --border-color: #edf2f7;
            --danger: #ef4444;
            --warning: #f97316;
            --success-green: #1f9254;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        html, body { height: 100vh; overflow: hidden; }
        body { background: var(--bg-light); color: var(--text-dark); display: flex; }
        .sidebar { width: 260px; background: var(--granby-blue); height: 100vh; padding: 40px 20px; position: fixed; top: 0; left: 0; color: white; box-shadow: 4px 0 15px rgba(0,0,0,0.05); z-index: 100; display: flex; flex-direction: column; }
        .sidebar h2 { color: var(--granby-yellow); font-weight: 800; font-size: 1.4rem; margin-bottom: 40px; letter-spacing: 1px; line-height: 1.3; }
        .nav-menu-wrapper { display: flex; flex-direction: column; gap: 4px; flex-grow: 1; }
        .nav-link { color: rgba(255,255,255,0.7); text-decoration: none; display: flex; align-items: center; gap: 12px; padding: 14px; border-radius: 12px; transition: 0.2s; font-weight: 600; font-size: 0.9rem; }
        .nav-link:hover, .nav-link.active { background: rgba(255,255,255,0.1); color: var(--granby-yellow); }
        .logout-wrapper { margin-top: auto; padding-top: 20px; }
        
        .main { 
            margin-left: 260px; 
            padding: 40px; 
            width: calc(100% - 260px); 
            height: 100vh; 
            overflow-y: auto; 
            scrollbar-width: none;
            -ms-overflow-style: none; 
        }
        .main::-webkit-scrollbar { display: none; }

        .header-section { margin-bottom: 35px; display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        .header-left-side { display: flex; align-items: center; gap: 20px; }
        .header-text h1 { color: #000000; font-weight: 800; margin: 0; font-size: 2.3rem; }
        .header-text p { color: #64748b; margin-top: 5px; }
        .btn-back { background: white; color: var(--granby-blue); border: 1px solid var(--border-color); width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; cursor: pointer; text-decoration: none; transition: 0.2s; }
        .btn-back:hover { background: var(--granby-blue); color: var(--granby-yellow); }
        
        .time-limit-widget { background: white; border: 1px solid var(--border-color); padding: 12px 20px; border-radius: 16px; display: flex; align-items: center; gap: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.02); }
        .timer-display { font-size: 1.1rem; font-weight: 800; color: var(--granby-blue); display: flex; align-items: center; gap: 8px; background: var(--bg-light); padding: 6px 14px; border-radius: 10px; }
        .timer-expired { color: var(--danger) !important; background: #fff5f5 !important; }

        .category-navbar { display: flex; gap: 12px; margin-bottom: 25px; list-style: none; }
        .category-pill { padding: 10px 24px; background: white; color: var(--granby-blue); text-decoration: none; border-radius: 30px; font-weight: 700; font-size: 0.88rem; transition: all 0.2s; border: 1px solid var(--border-color); }
        .category-pill.active { background: var(--granby-yellow); color: var(--granby-blue); border-color: var(--granby-yellow); }
        
        .notification-banner { background: #fff5f5; border-left: 5px solid var(--danger); padding: 16px 20px; border-radius: 16px; margin-bottom: 25px; display: flex; align-items: center; gap: 14px; }
        .notification-text { color: #991b1b; font-size: 0.92rem; font-weight: 600; }
        .notification-text strong { color: #7f1d1d; background: rgba(239, 68, 68, 0.1); padding: 2px 8px; border-radius: 6px; margin-left: 4px; }
        
        .lockout-alert-banner { background: #fef3c7; border-left: 5px solid var(--warning); color: #92400e; font-weight: 700; font-size: 0.95rem; }

        .content-card { background: white; border-radius: 24px; padding: 30px; box-shadow: 0 10px 20px rgba(0,0,0,0.03); border: 1px solid var(--border-color); position: relative; }
        .inventory-action-grid { display: grid; grid-template-columns: 1fr auto; gap: 15px; align-items: center; margin-bottom: 25px; }
        .inventory-action-grid h2 { color: var(--granby-blue); font-weight: 800; font-size: 1.35rem; margin: 0; }
        
        .action-button-group { display: flex; gap: 12px; }
        .btn-update-all { background: var(--granby-blue); color: white; border: none; padding: 0 24px; height: 42px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 10px; transition: 0.2s; }
        .btn-broadcast { background: var(--warning); color: white; border: none; padding: 0 24px; height: 42px; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 10px; transition: 0.2s; }
        .btn-broadcast:hover, .btn-update-all:hover { opacity: 0.9; }

        table { width: 100%; border-collapse: collapse; }
        th { padding: 15px; color: #64748b; font-size: 0.8rem; text-transform: uppercase; border-bottom: 2px solid #f1f5f9; }
        td { padding: 20px 15px; border-bottom: 1px solid #f1f5f9; font-size: 0.95rem; color: var(--text-dark); font-weight: 600; }
        .qty-input, .price-input { padding: 8px 12px; border: 2px solid #e2e8f0; border-radius: 12px; font-weight: 800; color: var(--granby-blue); text-align: center; background: #f4f7fe; outline: none; }
        .qty-input { width: 80px; }
        .price-input { width: 110px; text-align: left; padding-left: 26px; }
        .price-container { position: relative; display: inline-block; }
        .price-symbol { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-weight: 800; color: var(--granby-blue); }
        
        .status-badge { padding: 6px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; text-transform: uppercase; }
        .status-available { background: #e6f7ed; color: #1f9254; }
        .status-unavailable { background: #ffebeb; color: #eb3b3b; }
        .status-badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; display: inline-block; }
        .status-available::before { background: #1f9254; }
        .status-unavailable::before { background: #eb3b3b; }
        
        .btn-purge { background: #fff5f5; color: var(--danger); border: 1px solid #fed7d7; width: 44px; height: 44px; border-radius: 12px; cursor: pointer; transition: 0.2s; display: flex; align-items: center; justify-content: center; }
        .btn-purge:hover { background: var(--danger); color: white; }

        .modal-backdrop { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(13, 27, 122, 0.4); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; }
        .modal-box { background: white; padding: 35px; border-radius: 24px; width: 500px; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 40px rgba(0,0,0,0.1); border: 1px solid var(--border-color); animation: fadeIn 0.25s ease-out; }
        .modal-box h3 { color: var(--granby-blue); font-weight: 800; font-size: 1.4rem; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .modal-label { font-size: 0.8rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 6px; display: block; }
        .modal-input, .modal-select, .modal-textarea { width: 100%; padding: 12px 16px; margin-bottom: 18px; border: 2px solid #edf2f7; border-radius: 12px; font-family: inherit; font-size: 0.9rem; font-weight: 500; outline: none; background: #f8fafc; color: var(--text-dark); transition: border-color 0.2s; }
        .modal-input:focus, .modal-select:focus, .modal-textarea:focus { border-color: var(--granby-blue); background: white; }
        .modal-buttons { display: flex; gap: 12px; justify-content: flex-end; margin-top: 10px; }
        .btn-modal-cancel { background: #f1f5f9; color: #64748b; border: none; padding: 0 20px; height: 42px; border-radius: 8px; font-weight: 600; cursor: pointer; }
        .btn-modal-submit { background: var(--granby-blue); color: white; border: none; padding: 0 24px; height: 42px; border-radius: 8px; font-weight: 600; cursor: pointer; }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.96); } to { opacity: 1; transform: scale(1); } }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>GRANBY<br>COMFOOD</h2>
        <div class="nav-menu-wrapper">
            <a href="staff_dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="completed_orders.php" class="nav-link"><i class="bi bi-check-circle"></i> Order History</a>
            <a href="add_item.php" class="nav-link"><i class="bi bi-plus-circle"></i> Add Menu Item</a>
            <a href="inventory_staff.php" class="nav-link active"><i class="bi bi-boxes"></i> Inventory Staff</a>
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

    <div class="main">
        <div class="header-section">
            <div class="header-left-side">
                <a href="staff_dashboard.php" class="btn-back"><i class="bi bi-arrow-left"></i></a>
                <div class="header-text">
                    <h1>Inventory Staff</h1>
                    <p>Type updates inline, then click Save All Live Edits to synchronize updates cleanly.</p>
                </div>
            </div>
            
            <div class="time-limit-widget">
                <div id="countdownDisplay" class="timer-display">
                    <i class="bi bi-clock-history"></i> <span id="timerText">Checking...</span>
                </div>
            </div>
        </div>

        <div class="category-navbar">
            <a href="inventory_staff.php?cat=Meals" class="category-pill <?= strtolower($category_filter) === 'meals' ? 'active' : '' ?>">Meals</a>
            <a href="inventory_staff.php?cat=Supplies" class="category-pill <?= strtolower($category_filter) === 'supplies' ? 'active' : '' ?>">Supplies</a>
            <a href="inventory_staff.php?cat=Drinks" class="category-pill <?= strtolower($category_filter) === 'drinks' ? 'active' : '' ?>">Drinks</a>
            <a href="inventory_staff.php?cat=Snacks" class="category-pill <?= strtolower($category_filter) === 'snacks' ? 'active' : '' ?>">Snacks</a>
        </div>

        <div class="notification-banner lockout-alert-banner" id="lockoutWarningBanner" style="display: <?= $announcement_expired ? 'flex' : 'none' ?>;">
            <i class="bi bi-info-circle-fill" style="color:#d97706; font-size:1.2rem;"></i>
            <div class="notification-text" style="color:#92400e;">
                <strong>Broadcast Status:</strong> The announcement window has expired. Notices are hidden from the homepage view.
            </div>
        </div>

        <div class="notification-banner" id="outOfStockAlert" style="<?= empty($out_of_stock_items) ? 'display: none;' : '' ?>">
            <i class="bi bi-exclamation-octagon-fill"></i>
            <div class="notification-text" id="outOfStockText">
                <strong>Notice:</strong> Out of stock items: 
                <span id="outOfStockList">
                    <?php foreach ($out_of_stock_items as $missing_item): ?>
                        <strong><?= htmlspecialchars($missing_item) ?></strong>
                    <?php endforeach; ?>
                </span>
            </div>
        </div>

        <div class="content-card">
            <div class="inventory-action-grid">
                <h2>Live Canteen Menu (<?= htmlspecialchars($category_filter) ?>)</h2>
                <div class="action-button-group">
                    <button class="btn-broadcast" onclick="openBroadcastModal()">
                        <i class="bi bi-megaphone-fill"></i> Broadcast Notice / Timer
                    </button>
                    <button class="btn-update-all" id="btnUpdateAll" onclick="triggerManualSyncSave()">
                        <i class="bi bi-cloud-check-fill"></i> Save All Live Edits
                    </button>
                </div>
            </div>
            
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 40%;">Item Details</th>
                            <th style="width: 20%;">Price</th>
                            <th style="width: 20%;">Stock Count</th>
                            <th style="width: 13%;">Status</th>
                            <th style="width: 7%;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($products)): ?>
                            <?php foreach ($products as $item): 
                                $qty = intval($item['quantity'] ?? 0);
                                $price = floatval($item['price'] ?? 0.00);
                                $is_avail = ($qty > 0 && strtolower($item['status'] ?? '') === 'available');
                            ?>
                            <tr id="row_<?= $item['id'] ?>" class="inventory-row" data-id="<?= $item['id'] ?>">
                                <td style="font-weight: 700; color: var(--granby-blue);" id="name_<?= $item['id'] ?>" data-raw-name="<?= htmlspecialchars($item['name'], ENT_QUOTES) ?>">
                                    <?= htmlspecialchars($item['name']) ?>
                                </td>
                                <td>
                                    <div class="price-container">
                                        <span class="price-symbol">₱</span>
                                        <input type="number" step="0.01" class="price-input" id="input_price_<?= $item['id'] ?>" value="<?= number_format($price, 2, '.', '') ?>" min="0">
                                    </div>
                                </td>
                                <td>
                                    <input type="number" class="qty-input" id="input_qty_<?= $item['id'] ?>" value="<?= $qty ?>" min="0">
                                </td>
                                <td>
                                    <span id="badge_<?= $item['id'] ?>" class="status-badge <?= $is_avail ? 'status-available' : 'status-unavailable' ?>">
                                        <?= $is_avail ? 'Available' : 'Unavailable' ?>
                                    </span>
                                </td>
                                <td>
                                    <button class="btn-purge" onclick="purgeItem(<?= $item['id'] ?>)"><i class="bi bi-trash3-fill"></i></button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 40px 0; color: #a0aec0;">No menu items logged under this category context.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="broadcastModal" class="modal-backdrop">
        <div class="modal-box">
            <h3><i class="bi bi-megaphone"></i> Broadcast & Control Station</h3>
            
            <div style="background: #f8fafc; border: 1px dashed var(--border-color); padding: 15px; border-radius: 14px; margin-bottom: 20px;">
                <label class="modal-label" style="color: var(--granby-blue); font-weight:800;"><i class="bi bi-clock-fill"></i> Announcement Display Duration</label>
                <input type="number" id="lockout_minutes" class="modal-input" placeholder="Enter minutes (e.g., 20)" min="0" style="margin-bottom:5px; background: white;">
                <span style="font-size: 0.72rem; color: var(--text-muted); display:block; line-height:1.2;">
                    * The notice will automatically disappear from pages/homepage after this time expires. Leave blank or enter 0 for infinite visibility.
                </span>
            </div>
            
            <hr style="border:0; border-top: 1px solid var(--border-color); margin-bottom: 18px;">

            <label class="modal-label">Notice Title (Public)</label>
            <input type="text" id="ann_title" class="modal-input" placeholder="Price Changes / New Items Menu!">
            
            <label class="modal-label">Notice Tag Style (Public)</label>
            <select id="ann_type" class="modal-select">
                <option value="info">Info Theme (Blue Title Border)</option>
                <option value="warning">Warning Theme (Orange Title Border)</option>
                <option value="danger">Urgent Theme (Red Title Border)</option>
            </select>

            <label class="modal-label">Message Content Description (Public)</label>
            <textarea id="ann_msg" rows="3" class="modal-textarea" placeholder="Optional. Type notice updates here to post them to the homepage alert system..."></textarea>
            
            <div class="modal-buttons">
                <button onclick="closeBroadcastModal()" class="btn-modal-cancel">Cancel</button>
                <button onclick="dispatchBroadcastAndConstraints()" class="btn-modal-submit">Apply Changes</button>
            </div>
        </div>
    </div>

    <script>
    const activeCat = new URLSearchParams(window.location.search).get('cat') || 'Meals';
    let globalLockoutTarget = <?= $lockout_time ? "'".date('c', strtotime($lockout_time))."'" : "null" ?>;
    let countdownIntervalId = null;

    function openBroadcastModal() { document.getElementById('broadcastModal').style.display = 'flex'; }
    
    function closeBroadcastModal() {
        document.getElementById('broadcastModal').style.display = 'none';
        document.getElementById('ann_title').value = '';
        document.getElementById('ann_msg').value = '';
        document.getElementById('lockout_minutes').value = '';
    }

    function dispatchBroadcastAndConstraints() {
        const minutes = parseInt(document.getElementById('lockout_minutes').value) || 0;
        const title = document.getElementById('ann_title').value.trim();
        const type = document.getElementById('ann_type').value;
        const msg = document.getElementById('ann_msg').value.trim();

        const formData = new FormData();
        formData.append('action', 'post_broadcast_and_limit');
        formData.append('minutes', minutes);
        formData.append('announcement_title', title ? title : "System Notification");
        formData.append('announcement_type', type);
        formData.append('announcement_msg', msg);

        fetch(`inventory_staff.php?cat=${encodeURIComponent(activeCat)}`, {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                globalLockoutTarget = data.target ? new Date(data.target).toISOString() : null;
                initiateSystemCountdownTimer();
                
                if (data.broadcast_posted) {
                    alert("Notice successfully published and display window initialized!");
                } else {
                    alert("System timer configuration updated successfully!");
                }
                
                closeBroadcastModal();
                if (minutes === 0) {
                    location.reload(); 
                }
            } else {
                alert("Failed to modify target properties: " + data.error);
            }
        });
    }

    function initiateSystemCountdownTimer() {
        if (countdownIntervalId) clearInterval(countdownIntervalId);
        
        const display = document.getElementById('countdownDisplay');
        const textStr = document.getElementById('timerText');
        const banner = document.getElementById('lockoutWarningBanner');
        
        if (!globalLockoutTarget) {
            textStr.innerText = "No Active Timer";
            display.classList.remove('timer-expired');
            if(banner) banner.style.display = 'none';
            return;
        }

        function recalculateTime() {
            const now = new Date().getTime();
            const distance = new Date(globalLockoutTarget).getTime() - now;

            if (distance <= 0) {
                textStr.innerText = "Notice Expired";
                display.classList.add('timer-expired');
                
                // Automatically display notice confirmation at top banner dynamically
                if (banner) {
                    banner.style.display = 'flex';
                }
                clearInterval(countdownIntervalId);
            } else {
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);
                textStr.innerText = `${minutes}m ${seconds}s visibility`;
                display.classList.remove('timer-expired');
                if (banner) banner.style.display = 'none';
            }
        }

        recalculateTime();
        countdownIntervalId = setInterval(recalculateTime, 1000);
    }

    // Handles inline multi-row updating smoothly
    function triggerManualSyncSave() {
        const rows = document.querySelectorAll('.inventory-row');
        let completed = 0;
        let total = rows.length;

        if(total === 0) return alert("No operational rows available to synchronize.");

        rows.forEach(row => {
            const id = row.getAttribute('data-id');
            const qty = document.getElementById(`input_qty_${id}`).value;
            const price = document.getElementById(`input_price_${id}`).value;

            const formData = new FormData();
            formData.append('action', 'update_row');
            formData.append('id', id);
            formData.append('quantity', qty);
            formData.append('price', price);

            fetch(`inventory_staff.php?cat=${encodeURIComponent(activeCat)}`, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const badge = document.getElementById(`badge_${id}`);
                    badge.innerText = data.status;
                    badge.className = `status-badge ${data.status === 'Available' ? 'status-available' : 'status-unavailable'}`;
                }
                completed++;
                if (completed === total) {
                    alert("All database items successfully updated live!");
                    location.reload();
                }
            });
        });
    }

    function purgeItem(id) {
        const itemName = document.getElementById(`name_${id}`).getAttribute('data-raw-name');
        if (!confirm(`Are you completely sure you want to drop '${itemName}' from your layout options?`)) return;

        const formData = new FormData();
        formData.append('action', 'purge');
        formData.append('id', id);

        fetch(`inventory_staff.php?cat=${encodeURIComponent(activeCat)}`, {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                document.getElementById(`row_${id}`).remove();
                alert("Item purged successfully.");
            } else {
                alert("Action Refused: " + data.error);
            }
        });
    }

    window.addEventListener('DOMContentLoaded', () => {
        initiateSystemCountdownTimer();
    });
    </script>
</body>
</html>