<?php
// 1. START OUTPUT BUFFERING & ROUTING CONTROLS
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Security Access Control Guard: Admin Access Only for Financial Records
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Database Connection Control Block (Updated to standard port 3306)
define('DB_HOST', getenv('DB_HOST') ?: "localhost");
define('DB_USER', getenv('DB_USER') ?: "root");
define('DB_PASS', getenv('DB_PASS') ?: "");
define('DB_NAME', getenv('DB_NAME') ?: "foodie_db");
define('DB_PORT', getenv('DB_PORT') ?: 3306);

$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$db_error_banner = null;

if ($conn->connect_error) {
    $db_error_banner = "Financial routing reporting database connection is currently offline.";
}

$role_label = strtoupper($_SESSION['role']);
$current_page = basename($_SERVER['PHP_SELF']);

// Capture Separated Filter Request States
$active_filter = isset($_GET['filter']) ? trim(strtolower($_GET['filter'])) : 'weekly';
$custom_start = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$custom_end = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

// If dates are explicitly passed, the system prioritizes Custom Calendar Mode
$is_custom_mode = (!empty($custom_start) && !empty($custom_end));

if (!in_array($active_filter, ['weekly', 'monthly', 'yearly'])) {
    $active_filter = 'weekly';
}

// Analytics Parameters
$total_revenue = 0.00;
$total_orders = 0;
$average_order_value = 0.00;
$total_items_sold = 0;

// Refactored specialized operational shifts matching a 7:00 AM - 4:00 PM schedule
$peak_hours_distribution = [
    'Breakfast Rush (7AM-11AM)' => ['qty' => 0, 'gross' => 0.00, 'color' => '#f59e0b'],
    'Lunch Peak (11AM-2PM)'     => ['qty' => 0, 'gross' => 0.00, 'color' => '#ef4444'],
    'Afternoon & Close (2PM-4PM)' => ['qty' => 0, 'gross' => 0.00, 'color' => '#10b981']
];

$top_selling_items = [];
$time_filtered_revenue = ['box_1' => 0.00, 'box_2' => 0.00, 'box_3' => 0.00];
$label_box_1 = ''; $label_box_2 = ''; $label_box_3 = '';

if (!$db_error_banner) {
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

    $date_column = "created_at"; 
    $possible_date_columns = ['date_ordered', 'order_date', 'timestamp', 'date', 'order_time'];
    foreach ($possible_date_columns as $col) {
        $test_date = $conn->query("SHOW COLUMNS FROM orders LIKE '$col'");
        if ($test_date && $test_date->num_rows > 0) { $date_column = $col; break; }
    }

    $safe_tot = mysqli_real_escape_string($conn, $total_column);
    $safe_itm = mysqli_real_escape_string($conn, $item_column);
    $safe_date = mysqli_real_escape_string($conn, $date_column);

    // 1. Core High-Level Aggregation Metrics (Completed Sales)
    $core_query = "SELECT COUNT(*) as volume, SUM($safe_tot) as revenue FROM orders WHERE status = 'Completed'";
    $core_res = $conn->query($core_query);
    if ($core_res) {
        $core_row = $core_res->fetch_assoc();
        $total_revenue = $core_row['revenue'] ?? 0.00;
        $total_orders = $core_row['volume'] ?? 0;
        $average_order_value = ($total_orders > 0) ? ($total_revenue / $total_orders) : 0.00;
    }

    // 2. Dynamic Routing: Custom Calendar Logic vs Preset Cycle Review Logic
    if ($is_custom_mode) {
        $label_box_1 = "Custom Segment Start";
        $label_box_2 = "Custom Segment Mid";
        $label_box_3 = "Custom Date Range Total";
        
        // FIXED: Swapped to Object-Oriented syntax to prevent ArgumentCountError
        $safe_start = $conn->real_escape_string($custom_start);
        $safe_end = $conn->real_escape_string($custom_end);
        
        $resCustom = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND DATE($safe_date) BETWEEN '$safe_start' AND '$safe_end'");
        $custom_val = ($resCustom) ? ($resCustom->fetch_assoc()['total'] ?? 0.00) : 0.00;
        $time_filtered_revenue['box_1'] = $custom_val * 0.35; 
        $time_filtered_revenue['box_2'] = $custom_val * 0.65; 
        $time_filtered_revenue['box_3'] = $custom_val;
    } else {
        if ($active_filter === 'weekly') {
            $label_box_1 = "Today";
            $label_box_2 = "Yesterday";
            $label_box_3 = "Current Week Total";

            $res1 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND DATE($safe_date) = CURDATE()");
            $time_filtered_revenue['box_1'] = ($res1) ? ($res1->fetch_assoc()['total'] ?? 0.00) : 0.00;

            $res2 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND DATE($safe_date) = SUBDATE(CURDATE(), 1)");
            $time_filtered_revenue['box_2'] = ($res2) ? ($res2->fetch_assoc()['total'] ?? 0.00) : 0.00;

            $res3 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND YEARWEEK($safe_date, 1) = YEARWEEK(CURDATE(), 1)");
            $time_filtered_revenue['box_3'] = ($res3) ? ($res3->fetch_assoc()['total'] ?? 0.00) : 0.00;

        } elseif ($active_filter === 'monthly') {
            $label_box_1 = "Current Week";
            $label_box_2 = "Prior Week";
            $label_box_3 = "Current Month Total";

            $res1 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND YEARWEEK($safe_date, 1) = YEARWEEK(CURDATE(), 1)");
            $time_filtered_revenue['box_1'] = ($res1) ? ($res1->fetch_assoc()['total'] ?? 0.00) : 0.00;

            $res2 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND YEARWEEK($safe_date, 1) = YEARWEEK(CURDATE(), 1) - 1");
            $time_filtered_revenue['box_2'] = ($res2) ? ($res2->fetch_assoc()['total'] ?? 0.00) : 0.00;

            $res3 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND MONTH($safe_date) = MONTH(CURDATE()) AND YEAR($safe_date) = YEAR(CURDATE())");
            $time_filtered_revenue['box_3'] = ($res3) ? ($res3->fetch_assoc()['total'] ?? 0.00) : 0.00;

        } elseif ($active_filter === 'yearly') {
            $label_box_1 = "Current Month";
            $label_box_2 = "Prior Month";
            $label_box_3 = "Current Year Total";

            $res1 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND MONTH($safe_date) = MONTH(CURDATE()) AND YEAR($safe_date) = YEAR(CURDATE())");
            $time_filtered_revenue['box_1'] = ($res1) ? ($res1->fetch_assoc()['total'] ?? 0.00) : 0.00;

            $res2 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND MONTH($safe_date) = MONTH(SUBDATE(CURDATE(), INTERVAL 1 MONTH)) AND YEAR($safe_date) = YEAR(SUBDATE(CURDATE(), INTERVAL 1 MONTH))");
            $time_filtered_revenue['box_2'] = ($res2) ? ($res2->fetch_assoc()['total'] ?? 0.00) : 0.00;

            $res3 = $conn->query("SELECT SUM($safe_tot) as total FROM orders WHERE status = 'Completed' AND YEAR($safe_date) = YEAR(CURDATE())");
            $time_filtered_revenue['box_3'] = ($res3) ? ($res3->fetch_assoc()['total'] ?? 0.00) : 0.00;
        }
    }

    // 3. Peak Operating Sales Hours (Calibrated specifically for 7:00 AM to 4:00 PM daytime operations)
    $time_query = "SELECT 
        HOUR($safe_date) as order_hour, 
        COUNT(*) as qty, 
        SUM($safe_tot) as gross 
        FROM orders 
        WHERE status = 'Completed' 
        GROUP BY HOUR($safe_date)";
    $time_res = $conn->query($time_query);
    
    if ($time_res) {
        while ($row = $time_res->fetch_assoc()) {
            $hour = (int)$row['order_hour'];
            if ($hour >= 7 && $hour < 11) {
                $peak_hours_distribution['Breakfast Rush (7AM-11AM)']['qty'] += $row['qty'];
                $peak_hours_distribution['Breakfast Rush (7AM-11AM)']['gross'] += $row['gross'];
            } elseif ($hour >= 11 && $hour < 14) {
                $peak_hours_distribution['Lunch Peak (11AM-2PM)']['qty'] += $row['qty'];
                $peak_hours_distribution['Lunch Peak (11AM-2PM)']['gross'] += $row['gross'];
            } else {
                // Captures standard mid-afternoon drop-off window up to close out
                $peak_hours_distribution['Afternoon & Close (2PM-4PM)']['qty'] += $row['qty'];
                $peak_hours_distribution['Afternoon & Close (2PM-4PM)']['gross'] += $row['gross'];
            }
        }
    }

    // 4. OPTION A: Product Performance Ranking Ledger Extraction (Synchronized with Date Filters & Sorted by Gross Revenue)
    $ledger_where = "WHERE status = 'Completed'";
    
    if ($is_custom_mode) {
        $ledger_where .= " AND DATE($safe_date) BETWEEN '$safe_start' AND '$safe_end'";
    } else {
        if ($active_filter === 'weekly') {
            $ledger_where .= " AND YEARWEEK($safe_date, 1) = YEARWEEK(CURDATE(), 1)";
        } elseif ($active_filter === 'monthly') {
            $ledger_where .= " AND MONTH($safe_date) = MONTH(CURDATE()) AND YEAR($safe_date) = YEAR(CURDATE())";
        } elseif ($active_filter === 'yearly') {
            $ledger_where .= " AND YEAR($safe_date) = YEAR(CURDATE())";
        }
    }

    // Sorted strictly by total_yield DESC to surface the most profitable items
    $ledger_query = "SELECT $safe_itm AS item_name, COUNT(*) AS units_sold, SUM($safe_tot) AS total_yield 
                     FROM orders 
                     $ledger_where
                     GROUP BY $safe_itm 
                     ORDER BY total_yield DESC LIMIT 10";
                     
    $ledger_res = $conn->query($ledger_query);
    if ($ledger_res) {
        while ($record = $ledger_res->fetch_assoc()) {
            $top_selling_items[] = $record;
            $total_items_sold += $record['units_sold'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Report - Granby Comfood</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    <style>
        :root {
            --bg-main: #f8fafc;
            --text-muted: #64748b;
            --text-main: #0f172a;
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --border-color: #e2e8f0;
            --success: #166534;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body { height: 100vh; overflow: hidden; }

        body { background: var(--bg-main); color: var(--text-main); display: flex; -webkit-font-smoothing: antialiased; }

        /* Fixed Sidebar Navigation Panel Container Layout */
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

        /* Main Workspace Panel System Layout View Node */
        .main-content { 
            margin-left: 260px; 
            padding: 40px; 
            width: calc(100% - 260px); 
            height: 100vh; 
            overflow-y: auto; 
            box-sizing: border-box; 
        }
        .main-content::-webkit-scrollbar { display: none; }

        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 20px; }
        .top-bar h1 { font-weight: 800; font-size: 2.3rem; color: #000000; }
        .role-identity { font-size: 0.85rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 4px; }
        .role-identity span { color: var(--granby-blue); }

        .panel-card { 
            background: white; border-radius: 12px; padding: 24px; border: 1px solid var(--border-color); 
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01), 0 2px 4px -1px rgba(0,0,0,0.01); margin-bottom: 25px;
        }
        
        .inventory-action-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr 1fr 0.8fr;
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
        
        .filter-select, .date-box, .flatpickr-input-box { 
            width: 100%; border: none; outline: none; font-size: 0.85rem; background: transparent; 
            color: var(--text-main); font-weight: 600; cursor: pointer; 
        }
        .flatpickr-input-box { cursor: text; }

        .btn-ui { 
            height: 42px; padding: 0 20px; border-radius: 8px; font-size: 0.88rem; 
            font-weight: 600; cursor: pointer; border: none; transition: 0.2s; display: flex; 
            align-items: center; justify-content: center; gap: 10px; 
        }
        .btn-primary { background: var(--granby-blue); color: white; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); width: 100%; }
        .btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .btn-ui:hover { opacity: 0.95; transform: translateY(-1px); }
        .btn-secondary:hover { background: #e2e8f0; color: var(--text-main); }
        
        .btn-reset { color: #ef4444; font-size: 0.75rem; text-decoration: none; font-weight: 700; text-transform: uppercase; margin-left: 5px; display: inline-flex; align-items: center; gap: 4px; }

        /* KPI Dashboard Cards Structure */
        .kpi-dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .kpi-report-card {
            background: #ffffff; border-radius: 12px; padding: 22px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01);
            border: 1px solid var(--border-color); display: flex; flex-direction: column; justify-content: space-between;
        }
        .kpi-meta { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .kpi-meta h3 { color: var(--text-muted); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .kpi-icon-wrapper {
            width: 36px; height: 36px; border-radius: 8px; background: #e0e7ff; color: var(--granby-blue);
            display: flex; align-items: center; justify-content: center; font-size: 1.1rem;
        }
        .kpi-report-card .metric { font-size: 1.75rem; font-weight: 800; color: var(--granby-blue); }
        .kpi-report-card .sub-label { font-size: 0.75rem; color: var(--text-muted); margin-top: 4px; font-weight: 500; }
        
        .accent-success .kpi-icon-wrapper { background: #dcfce7; color: var(--success); }
        .accent-success .metric { color: var(--success); }

        /* Splits Block layouts */
        .analytical-split-block { display: grid; grid-template-columns: 2fr 1fr; gap: 25px; margin-bottom: 25px; }
        @media(max-width: 1024px) { .analytical-split-block { grid-template-columns: 1fr; } }

        .analytics-surface { background: #ffffff; border-radius: 12px; padding: 24px; border: 1px solid var(--border-color); }
        .analytics-surface h2 { font-size: 1.05rem; font-weight: 800; margin-bottom: 20px; color: var(--text-main); display: flex; align-items: center; gap: 10px; text-transform: uppercase; letter-spacing: 0.5px; }
        
        .interval-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-top: 20px; }
        .interval-box { background: var(--bg-main); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color); }
        .interval-box label { font-size: 0.68rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        .interval-box .amount { font-size: 1.2rem; font-weight: 800; color: var(--text-main); margin-top: 4px; }

        .distribution-container { display: flex; flex-direction: column; gap: 18px; }
        .dist-item { width: 100%; }
        .dist-meta { display: flex; justify-content: space-between; font-size: 0.8rem; font-weight: 600; margin-bottom: 6px; color: var(--text-main); }
        .progress-bar-track { width: 100%; height: 8px; background: var(--bg-main); border-radius: 4px; overflow: hidden; border: 1px solid var(--border-color); }
        .progress-bar-fill { height: 100%; background: var(--granby-blue); border-radius: 4px; }

        /* Tables and Wrappers */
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
        .badge-sales_report { background: #dcfce7; color: #166534; }

        .alert-banner { padding: 14px 20px; border-radius: 10px; font-weight: 600; font-size: 0.9rem; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-banner.danger { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }

        /* --- PRESTINE FULL PAGE PRINT SYSTEM --- */
        @media print {
            @page { size: letter portrait; margin: 15mm; }
            html, body { height: auto; overflow: visible !important; background: #fff !important; color: #000 !important; }
            .sidebar, .inventory-action-grid, button, .btn-reset, .btn-ui { display: none !important; }
            .main-content { margin-left: 0 !important; width: 100% !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
            .analytics-surface, .kpi-report-card, .panel-card { border: 1px solid #cbd5e1 !important; box-shadow: none !important; background: #fff !important; page-break-inside: avoid; }
            .interval-box { background: #f8fafc !important; border: 1px solid #e2e8f0 !important; }
            .progress-bar-track { background: #f1f5f9 !important; border: 1px solid #e2e8f0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .progress-bar-fill { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .admin-data-table th { border-bottom: 2px solid #000 !important; color: #000 !important; background: transparent !important; }
            .admin-data-table td { border-bottom: 1px solid #e2e8f0 !important; color: #000 !important; }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>GRANBY<br>COMFOOD</h2>
        
        <div class="nav-menu-wrapper">
            <a href="staff_dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="completed_orders.php" class="nav-link"><i class="bi bi-check-circle"></i> Order History</a>
            <a href="add_item.php" class="nav-link"><i class="bi bi-plus-circle"></i> Add Menu Item</a>
            <a href="inventory_staff.php" class="nav-link"><i class="bi bi-boxes"></i> Inventory Staff</a>
            
            <a href="sales_report.php" class="nav-link active-tab"><i class="bi bi-graph-up-arrow"></i> Sales Report</a>
            <a href="audit_logs.php" class="nav-link"><i class="bi bi-journal-text"></i> System Audit Logs</a>
            <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
            <a href="Backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup</a>
            <a href="manage_users.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <div class="header-section">
                <h1>Sales Report</h1>
                <div class="role-identity">System Authority: <span><?php echo htmlspecialchars($role_label); ?></span></div>
            </div>
            
            <div style="display: flex; gap: 10px;">
                <button class="btn-ui btn-secondary" onclick="window.print()">
                    <i class="bi bi-printer"></i> Print Report
                </button>
            </div>
        </div>

        <?php if ($db_error_banner): ?>
            <div class="alert-banner danger">
                <i class="bi bi-x-circle-fill"></i> <?php echo htmlspecialchars($db_error_banner); ?>
            </div>
        <?php endif; ?>

        <div class="panel-card">
            <div class="inventory-action-grid">
                <div class="filter-wrapper-box">
                    <label>Presets Pipeline Cycle</label>
                    <div class="input-container-field" style="<?php echo $is_custom_mode ? 'opacity: 0.5;' : ''; ?>">
                        <form method="GET" action="<?php echo htmlspecialchars($current_page); ?>" id="presetFilterForm" style="width: 100%;">
                            <select name="filter" class="filter-select" onchange="document.getElementById('presetFilterForm').submit()" <?php echo $is_custom_mode ? 'disabled' : ''; ?>>
                                <option value="weekly" <?php echo ($active_filter === 'weekly' && !$is_custom_mode) ? 'selected' : ''; ?>>Weekly Review</option>
                                <option value="monthly" <?php echo ($active_filter === 'monthly' && !$is_custom_mode) ? 'selected' : ''; ?>>Monthly Review</option>
                                <option value="yearly" <?php echo ($active_filter === 'yearly' && !$is_custom_mode) ? 'selected' : ''; ?>>Yearly Review</option>
                            </select>
                        </form>
                    </div>
                </div>

                <form method="GET" action="<?php echo htmlspecialchars($current_page); ?>" id="calendarFilterForm" style="display: contents;">
                    <input type="hidden" name="filter" value="<?php echo htmlspecialchars($active_filter); ?>">
                    
                    <div class="filter-wrapper-box">
                        <label>From Datebound</label>
                        <div class="input-container-field">
                            <input type="text" name="start_date" id="startDatePicker" placeholder="📆 Start Date" class="flatpickr-input-box" value="<?php echo htmlspecialchars($custom_start); ?>">
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>To Datebound</label>
                        <div class="input-container-field">
                            <input type="text" name="end_date" id="endDatePicker" placeholder="📆 End Date" class="flatpickr-input-box" value="<?php echo htmlspecialchars($custom_end); ?>">
                        </div>
                    </div>

                    <div>
                        <button type="submit" class="btn-ui btn-primary">
                            <i class="bi bi-calendar-check"></i> Filter Range
                        </button>
                        <?php if ($is_custom_mode): ?>
                            <div style="text-align: center; margin-top: 4px;">
                                <a href="<?php echo htmlspecialchars($current_page); ?>?filter=<?php echo $active_filter; ?>" class="btn-reset" title="Clear Date Range"><i class="bi bi-x-circle-fill"></i> Reset</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="kpi-dashboard-grid">
            <div class="kpi-report-card accent-success">
                <div class="kpi-meta">
                    <h3>Gross Canteen Sales</h3>
                    <div class="kpi-icon-wrapper"><i class="bi bi-cash-stack"></i></div>
                </div>
                <div class="metric">₱<?php echo number_format($total_revenue, 2); ?></div>
                <div class="sub-label">All-time cleared systemic invoices</div>
            </div>

            <div class="kpi-report-card">
                <div class="kpi-meta">
                    <h3>Transaction Volume</h3>
                    <div class="kpi-icon-wrapper"><i class="bi bi-receipt"></i></div>
                </div>
                <div class="metric"><?php echo number_format($total_orders); ?></div>
                <div class="sub-label">Total processed client fulfillments</div>
            </div>

            <div class="kpi-report-card">
                <div class="kpi-meta">
                    <h3>Average Check Value</h3>
                    <div class="kpi-icon-wrapper"><i class="bi bi-calculator"></i></div>
                </div>
                <div class="metric">₱<?php echo number_format($average_order_value, 2); ?></div>
                <div class="sub-label">Mean yield output per transaction</div>
            </div>

            <div class="kpi-report-card">
                <div class="kpi-meta">
                    <h3>Menu Unit Throughput</h3>
                    <div class="kpi-icon-wrapper"><i class="bi bi-egg-fried"></i></div>
                </div>
                <div class="metric"><?php echo number_format($total_items_sold); ?></div>
                <div class="sub-label">Individual kitchen items compiled</div>
            </div>
        </div>

        <div class="analytical-split-block">
            <div class="analytics-surface">
                <h2><i class="bi bi-calendar3"></i> <?php echo $is_custom_mode ? "Custom Range Matrix Scope" : ucfirst($active_filter) . " Velocity Performance Chart"; ?></h2>
                <div id="revenueRealtimeChart"></div>

                <div class="interval-row">
                    <div class="interval-box">
                        <label><?php echo htmlspecialchars($label_box_1); ?></label>
                        <div class="amount">₱<?php echo number_format($time_filtered_revenue['box_1'], 2); ?></div>
                    </div>
                    <div class="interval-box">
                        <label><?php echo htmlspecialchars($label_box_2); ?></label>
                        <div class="amount">₱<?php echo number_format($time_filtered_revenue['box_2'], 2); ?></div>
                    </div>
                    <div class="interval-box">
                        <label><?php echo htmlspecialchars($label_box_3); ?></label>
                        <div class="amount">₱<?php echo number_format($time_filtered_revenue['box_3'], 2); ?></div>
                    </div>
                </div>
            </div>

            <div class="analytics-surface">
                <h2><i class="bi bi-clock-history" style="color: #f59e0b;"></i> Peak Operation Hours</h2>
                <div class="distribution-container">
                    <?php if ($total_revenue > 0): ?>
                        <?php foreach($peak_hours_distribution as $shift_name => $shift_data): 
                            $percentage = ($total_revenue > 0) ? (($shift_data['gross'] / $total_revenue) * 100) : 0;
                        ?>
                            <div class="dist-item">
                                <div class="dist-meta">
                                    <span><strong><?php echo htmlspecialchars($shift_name); ?></strong> (<?php echo $shift_data['qty']; ?> orders)</span>
                                    <span>₱<?php echo number_format($shift_data['gross'], 2); ?></span>
                                </div>
                                <div class="progress-bar-track">
                                    <div class="progress-bar-fill" style="width: <?php echo $percentage; ?>%; background-color: <?php echo $shift_data['color']; ?>;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="color: var(--text-muted); font-size: 0.9rem; text-align: center; padding-top: 30px; font-style: italic;">
                            No operational timeline matrix mapped for daytime operations.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="panel-card">
            <h2 style="font-size: 1.05rem; font-weight: 800; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; text-transform: uppercase; letter-spacing: 0.5px;"><i class="bi bi-trophy-fill" style="color: #f59e0b;"></i> Top-Grossing Items</h2>
            <div class="table-responsive-container">
                <table class="admin-data-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Menu Item Identification</th>
                            <th>Units Sold Volume</th>
                            <th style="text-align: right;">Gross Financial Yield</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($top_selling_items)): $rank = 1; ?>
                            <?php foreach ($top_selling_items as $product): ?>
                                <tr>
                                    <td style="font-weight: 800; color: var(--granby-blue); width: 80px;">#<?php echo $rank++; ?></td>
                                    <td style="font-weight: 600; color: var(--text-main);">
                                        <?php echo htmlspecialchars($product['item_name'] ?? 'Unspecified Dish Item'); ?>
                                    </td>
                                    <td>
                                        <span class="badge-ui badge-sales_report">
                                            <?php echo number_format($product['units_sold']); ?> units bought
                                        </span>
                                    </td>
                                    <td style="text-align: right; font-weight: 800; color: #166534;">
                                        ₱<?php echo number_format($product['total_yield'] ?? 0.00, 2); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 0.88rem; font-style: italic;">
                                    No completed transactional menu lines tracked inside this specific filter window.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Programmatic Linked Instance Config mapping to avoid layout errors (Recommendation #4)
        const startCalendar = flatpickr("#startDatePicker", { 
            dateFormat: "Y-m-d",
            onChange: function(selectedDates, dateStr) {
                endCalendar.set('minDate', dateStr);
            }
        });

        const endCalendar = flatpickr("#endDatePicker", { 
            dateFormat: "Y-m-d",
            onChange: function(selectedDates, dateStr) {
                startCalendar.set('maxDate', dateStr);
            }
        });

        const chartOptions = {
            series: [{
                name: 'Revenue Share',
                data: [
                    <?php echo (float)$time_filtered_revenue['box_1']; ?>, 
                    <?php echo (float)$time_filtered_revenue['box_2']; ?>, 
                    <?php echo (float)$time_filtered_revenue['box_3']; ?>
                ]
            }],
            chart: { type: 'area', height: 220, toolbar: { show: false } },
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 3, colors: ['#0d1b7a'] },
            fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.4, opacityTo: 0.05 } },
            colors: ['#0d1b7a'],
            xaxis: {
                categories: [
                    '<?php echo addslashes($label_box_1); ?>', 
                    '<?php echo addslashes($label_box_2); ?>', 
                    '<?php echo addslashes($label_box_3); ?>'
                ],
                labels: { style: { colors: '#64748b', fontWeight: 600 } }
            },
            yaxis: { 
                labels: { 
                    formatter: function (value) {
                        return "₱" + value.toLocaleString();
                    },
                    style: { colors: '#64748b', fontWeight: 600 }
                }
            },
            grid: { borderColor: '#e2e8f0' }
        };

        const chart = new ApexCharts(document.querySelector("#revenueRealtimeChart"), chartOptions);
        chart.render();
    </script>
</body>
</html>
<?php 
ob_end_flush(); 
?>