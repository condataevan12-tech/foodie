<?php
// 1. START OUTPUT BUFFERING & SESSION MANAGEMENT
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. SECURITY ACCESS CONTROL GUARD: Staff/Admin Access Only
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && $_SESSION['role'] !== 'admin')) {
    header("Location: login.php");
    exit();
}

// 3. ENHANCED ENVIRONMENT CONFIGURATIONS
define('DB_HOST', getenv('DB_HOST') ?: "localhost");
define('DB_USER', getenv('DB_USER') ?: "root");
define('DB_PASS', getenv('DB_PASS') ?: "");
define('DB_NAME', getenv('DB_NAME') ?: "foodie_db");
define('DB_PORT', getenv('DB_PORT') ?: 3306);

// Initialize connection safely
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$db_error_banner = null;

if ($conn->connect_error) {
    $db_error_banner = "The order history database is temporarily offline. Retrying link...";
}

$current_page = basename(__FILE__);
$is_admin = ($_SESSION['role'] === 'admin');
$result = false;

// Capture inbound date filter requests safely
$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

// Tracking variables for Summary Ribbons
$analytics = ['revenue' => 0, 'orders' => 0, 'items' => 0];

if (!$db_error_banner) {
    
    // --- DYNAMIC DATABASE COLUMN DETECTOR ---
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

    // --- CONSTRUCT SAFE PREPARED STATEMENT FOR DATE FILTERS ---
    $date_conditions = "LOWER(TRIM(orders.status)) = 'completed'";
    $types = "";
    $params = [];

    if (!empty($start_date)) {
        $date_conditions .= " AND orders.order_date >= ?";
        $types .= "s";
        $params[] = $start_date . ' 00:00:00';
    }
    if (!empty($end_date)) {
        $date_conditions .= " AND orders.order_date <= ?";
        $types .= "s";
        $params[] = $end_date . ' 23:59:59';
    }

    // --- FETCH COMPLETED ORDERS WITH FILTER ---
    $query = "SELECT 
                MIN(orders.id) AS unique_order_id, 
                users.username, 
                GROUP_CONCAT(orders.$safe_itm SEPARATOR ', ') AS combined_items, 
                SUM(orders.$safe_tot) AS final_grand_total,
                MAX(orders.order_date) AS completion_date,
                COUNT(orders.id) as item_count
              FROM orders   
              JOIN users ON orders.user_id = users.user_id   
              WHERE $date_conditions   
              GROUP BY orders.user_id, DATE_FORMAT(orders.order_date, '%Y-%m-%d %H:%i')
              ORDER BY completion_date DESC";

    if ($stmt = $conn->prepare($query)) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        // --- PRE-PROCESS ANALYTICS BUFFER DATA ---
        if ($result && $result->num_rows > 0) {
            $rows_data = [];
            while ($row = $result->fetch_assoc()) {
                $analytics['revenue'] += $row['final_grand_total'];
                $analytics['orders']++;
                $analytics['items'] += $row['item_count'];
                $rows_data[] = $row;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Completed Orders - Granby Comfood</title>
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
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body { height: 100vh; overflow: hidden; }

        body { background: var(--bg-main); color: var(--text-main); display: flex; -webkit-font-smoothing: antialiased; }

        /* Sidebar Layout Configuration */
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

        /* Main Workspace Content Copy */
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

        /* Analytical Data Ribbons Layout */
        .analytics-ribbon-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        .analytics-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .analytics-icon-box {
            width: 48px; height: 48px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center; font-size: 1.4rem;
        }
        .icon-rev { background: #ecfdf5; color: #10b981; }
        .icon-ord { background: #eff6ff; color: #3b82f6; }
        .icon-itm { background: #fff7ed; color: #f97316; }

        .analytics-info h3 { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        .analytics-info p { font-size: 1.4rem; font-weight: 800; color: var(--text-main); margin-top: 2px; }

        .panel-card { 
            background: white; border-radius: 12px; padding: 24px; border: 1px solid var(--border-color); 
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01), 0 2px 4px -1px rgba(0,0,0,0.01); margin-bottom: 25px;
        }
        
        .inventory-action-grid {
            display: grid;
            grid-template-columns: 1.4fr 1.1fr 1.1fr 0.8fr 0.8fr;
            gap: 15px;
            align-items: end;
            margin-bottom: 20px;
        }

        .filter-wrapper-box { 
            display: flex; flex-direction: column; gap: 6px;
        }
        .filter-wrapper-box label {
            font-size: 0.72rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;
        }
        .input-container-field {
            display: flex; align-items: center; gap: 10px; border: 1px solid #cbd5e1; padding: 10px 14px; 
            border-radius: 8px; background: #ffffff; transition: border-color 0.2s; height: 42px;
        }
        .input-container-field:focus-within { border-color: var(--granby-blue); }
        .date-box, .search-box-field { 
            width: 100%; border: none; outline: none; font-size: 0.85rem; background: transparent; 
            color: var(--text-main); font-weight: 600; 
        }

        .btn-ui { 
            width: 100%; height: 42px; padding: 0 20px; border-radius: 8px; font-size: 0.88rem; 
            font-weight: 600; cursor: pointer; border: none; transition: 0.2s; display: flex; 
            align-items: center; justify-content: center; gap: 10px; text-decoration: none;
        }
        .btn-primary { background: var(--granby-blue); color: white; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); }
        .btn-secondary { background: #e2e8f0; color: #475569; }
        .btn-ui:hover { opacity: 0.95; transform: translateY(-1px); }

        /* Exact Table System Configuration Structs From Backup */
        .table-responsive-container {
            width: 100%; overflow-x: auto; border: 1px solid var(--border-color); border-radius: 8px;
        }
        .admin-data-table {
            width: 100%; border-collapse: collapse; text-align: left; background: #ffffff;
        }
        .admin-data-table th, .admin-data-table td {
            padding: 14px 18px; font-size: 0.85rem; border-bottom: 1px solid var(--border-color);
        }
        .admin-data-table th {
            background: #f8fafc; font-weight: 700; color: #475569; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px;
        }
        .admin-data-table tr:last-child td { border-bottom: none; }
        .admin-data-table tr:hover td { background: #f8fafc; }

        .badge-ui { font-size: 0.65rem; padding: 4px 8px; border-radius: 6px; font-weight: 700; text-transform: uppercase; display: inline-block; }
        .badge-completed { background: #dcfce7; color: #166534; }

        .alert-banner { padding: 14px 20px; border-radius: 10px; font-weight: 600; font-size: 0.9rem; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-banner.danger { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>GRANBY<br>COMFOOD</h2>
        
        <div class="nav-menu-wrapper">
            <!-- Shared Links visible to both Admin and Staff -->
            <a href="staff_dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="completed_orders.php" class="nav-link active-tab"><i class="bi bi-check-circle"></i> Order History</a>
            <a href="add_item.php" class="nav-link"><i class="bi bi-plus-circle"></i> Add Menu Item</a>
            <a href="inventory_staff.php" class="nav-link"><i class="bi bi-boxes"></i> Inventory Staff</a>
            
            <?php if ($is_admin): ?>
                <!-- Locked module items visible exclusively to Admin screen profiles -->
                <a href="sales_report.php" class="nav-link"><i class="bi bi-graph-up-arrow"></i> Sales Report</a>
                <a href="audit_logs.php" class="nav-link"><i class="bi bi-journal-text"></i> System Audit Logs</a>
                <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                <a href="Backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup</a>
                <a href="admin_panel.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <h1>Order History Engine</h1>
        </div>

        <?php if ($db_error_banner): ?>
            <div class="alert-banner danger">
                <i class="bi bi-x-circle-fill"></i> <?= htmlspecialchars($db_error_banner); ?>
            </div>
        <?php endif; ?>

        <div class="analytics-ribbon-grid">
            <div class="analytics-card">
                <div class="analytics-icon-box icon-rev"><i class="bi bi-currency-dollar"></i></div>
                <div class="analytics-info">
                    <h3>Total Yield Turnover</h3>
                    <p>₱<?= number_format($analytics['revenue'], 2); ?></p>
                </div>
            </div>
            <div class="analytics-card">
                <div class="analytics-icon-box icon-ord"><i class="bi bi-cart-check"></i></div>
                <div class="analytics-info">
                    <h3>Orders Checked Out</h3>
                    <p><?= $analytics['orders']; ?> Batches</p>
                </div>
            </div>
            <div class="analytics-card">
                <div class="analytics-icon-box icon-itm"><i class="bi bi-egg-fried"></i></div>
                <div class="analytics-info">
                    <h3>Items Dispatched</h3>
                    <p><?= $analytics['items']; ?> Units</p>
                </div>
            </div>
        </div>

        <div class="panel-card">
            <form method="GET" action="completed_orders.php" class="inventory-action-grid">
                
                <div class="filter-wrapper-box">
                    <label>Live Workspace Search</label>
                    <div class="input-container-field">
                        <i class="bi bi-search" style="color: var(--text-muted);"></i>
                        <input type="text" id="live-search-input" class="search-box-field" placeholder="Search customer or menu items..." onkeyup="executeLiveHistorySearch()">
                    </div>
                </div>

                <div class="filter-wrapper-box">
                    <label>From Datebound</label>
                    <div class="input-container-field">
                        <input type="date" name="start_date" class="date-box" value="<?php echo htmlspecialchars($start_date); ?>">
                    </div>
                </div>

                <div class="filter-wrapper-box">
                    <label>To Datebound</label>
                    <div class="input-container-field">
                        <input type="date" name="end_date" class="date-box" value="<?php echo htmlspecialchars($end_date); ?>">
                    </div>
                </div>

                <button type="submit" class="btn-ui btn-primary">
                    <i class="bi bi-lightning-charge-fill"></i> Filter
                </button>

                <div>
                    <?php if (!empty($start_date) || !empty($end_date)): ?>
                        <a href="completed_orders.php" class="btn-ui btn-secondary">Clear</a>
                    <?php else: ?>
                        <button type="button" class="btn-ui btn-secondary" onclick="window.print()">
                            <i class="bi bi-printer-fill"></i> Print
                        </button>
                    <?php endif; ?>
                </div>
            </form>

            <div class="table-responsive-container">
                <table class="admin-data-table" id="orders-history-table">
                    <thead>
                        <tr>
                            <th>Order ID Ref</th>
                            <th>Customer Name</th>
                            <th>Consolidated Items List</th>
                            <th>Data Classification Module</th>
                            <th>Date Processed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (isset($rows_data) && !empty($rows_data)): ?>
                            <?php foreach($rows_data as $row): ?>
                            <tr class="order-data-row">
                                <td class="target-id-cell" style="font-weight: 700; color: var(--granby-blue);">#<?= intval($row['unique_order_id']); ?></td>
                                <td class="target-user-cell">
                                    <div style="font-weight: 600; color: var(--text-main);">
                                        @<?= htmlspecialchars($row['username']); ?>
                                    </div>
                                    <small style="color: var(--text-muted); font-size: 0.75rem;">Customer</small>
                                </td>
                                <td class="target-items-cell">
                                    <div style="font-weight: 500; color: var(--text-main); line-height: 1.4;">
                                        <?= htmlspecialchars($row['combined_items']); ?>
                                    </div>
                                    <small style="color: var(--granby-blue); font-weight: 700; font-size: 0.8rem; display: block; margin-top: 4px;">
                                        Grand Total: ₱<?= number_format($row['final_grand_total'], 2); ?>
                                    </small>
                                </td>
                                <td>
                                    <span class="badge-ui badge-completed">
                                        Served
                                    </span>
                                </td>
                                <td>
                                    <span style="font-weight: 600; color: #334155;"><?= !empty($row['completion_date']) ? date('d M, Y', strtotime($row['completion_date'])) : date('d M, Y'); ?></span>
                                    <span style="font-size: 0.75rem; color: var(--text-muted); margin-left: 5px;"><?= !empty($row['completion_date']) ? date('h:i:s A', strtotime($row['completion_date'])) : date('h:i:s A'); ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr id="empty-fallback-row">
                                <td colspan="5" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 0.88rem; font-style: italic;">
                                    No completed orders found in workspace local nodes.
                                </td>
                            </tr>
                        <?php endif; ?>
                        
                        <tr id="js-search-empty-alert" style="display: none;">
                            <td colspan="5" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 0.88rem; font-style: italic;">
                                No archived logs match your specified query parameter string context.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function executeLiveHistorySearch() {
            const query = document.getElementById('live-search-input').value.toLowerCase().trim();
            const rows = document.querySelectorAll('.order-data-row');
            const fallbackMsg = document.getElementById('js-search-empty-alert');
            const nativeEmptyRow = document.getElementById('empty-fallback-row');
            
            let visibleCount = 0;

            rows.forEach(row => {
                const username = row.querySelector('.target-user-cell').textContent.toLowerCase();
                const itemsList = row.querySelector('.target-items-cell').textContent.toLowerCase();
                const trackingId = row.querySelector('.target-id-cell').textContent.toLowerCase();

                if (username.includes(query) || itemsList.includes(query) || trackingId.includes(query)) {
                    row.style.display = 'table-row';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            if (nativeEmptyRow && visibleCount > 0) {
                nativeEmptyRow.style.display = 'none';
            }

            if (fallbackMsg) {
                fallbackMsg.style.display = (visibleCount === 0 && !nativeEmptyRow) ? 'table-row' : 'none';
            }
        }
    </script>
</body>
</html>
<?php
ob_end_flush();
?>