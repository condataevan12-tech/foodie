<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Access Control Guard: Staff/Admin Access Only
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff')) {
    header("Location: login.php");
    exit();
}

// Database Connection Setup (Port 3306)
$db_host = "localhost";
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 
$db_port = 3306; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$is_admin = ($_SESSION['role'] === 'admin');

// --- FILTER HANDLING LAYER ---
$where_clauses = [];
$params = [];
$types = "";

if (!empty($_GET['from_date'])) {
    $where_clauses[] = "ul.timestamp >= ?";
    $params[] = $_GET['from_date'] . " 00:00:00";
    $types .= "s";
}
if (!empty($_GET['to_date'])) {
    $where_clauses[] = "ul.timestamp <= ?";
    $params[] = $_GET['to_date'] . " 23:59:59";
    $types .= "s";
}
if (!empty($_GET['action_filter'])) {
    $where_clauses[] = "ul.action = ?";
    $params[] = $_GET['action_filter'];
    $types .= "s";
}
if (!empty($_GET['search_operator'])) {
    $search = trim($_GET['search_operator']);
    // Extended search condition array map checking username, student_id, or name strings
    $where_clauses[] = "(CAST(ul.id AS CHAR) = ? OR u.username LIKE ? OR u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
    $search_param = "%" . $search . "%";
    $params[] = $search;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sssss";
}

// Fixed Query utilizing verified `timestamp`, `u.user_id`, and inclusion of newly introduced identifier strings
$base_query = "SELECT ul.id as log_row_id, ul.action, ul.timestamp, ul.user_id, 
                      u.username as operator_username, u.student_id,
                      u.first_name, u.middle_name, u.last_name, u.suffix
               FROM user_logs ul 
               LEFT JOIN users u ON ul.user_id = u.user_id";

if (!empty($where_clauses)) {
    $base_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$base_query .= " ORDER BY ul.timestamp DESC";

$logs = [];
if ($stmt = $conn->prepare($base_query)) {
    if (!empty($where_clauses)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $logs = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Session Logs - Granby Comfood</title>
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
        
        html, body { 
            height: 100vh; 
            overflow: hidden; 
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar {
            display: none;
        }
        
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
            box-sizing: border-box;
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
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .main-content::-webkit-scrollbar {
            display: none;
        }
        
        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .top-bar h1 { font-weight: 800; font-size: 2.3rem; color: #000000; }
        
        .btn-ui { padding: 10px 18px; border-radius: 10px; font-size: 0.88rem; font-weight: 600; cursor: pointer; border: 1px solid #cbd5e1; background: #ffffff; transition: 0.2s; display: flex; align-items: center; gap: 8px; }
        .btn-ui:hover { opacity: 0.9; transform: translateY(-1px); }
        .btn-primary { background: var(--granby-blue); color: white; border: none; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); }

        .filter-container { background: white; border-radius: 12px; padding: 16px 20px; margin-bottom: 20px; border: 1px solid var(--border-color); display: flex; flex-wrap: wrap; gap: 15px; align-items: center; }
        .filter-box { display: flex; align-items: center; gap: 8px; border: 1px solid var(--border-color); padding: 8px 14px; border-radius: 10px; background: #ffffff; }
        .filter-select, .filter-input { border: none; outline: none; font-size: 0.85rem; background: transparent; color: var(--text-main); font-weight: 500; }
        
        .search-bar-wrapper { flex: 1; display: flex; align-items: center; gap: 10px; background: #ffffff; border: 1px solid var(--border-color); padding: 8px 16px; border-radius: 10px; }
        .search-input { width: 100%; border: none; outline: none; font-size: 0.85rem; color: var(--text-main); }

        .table-card { background: white; border-radius: 12px; border: 1px solid var(--border-color); overflow: hidden; box-shadow: 0 8px 20px rgba(0,0,0,0.01); }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th { padding: 14px 24px; background: #f8fafc; color: #475569; font-size: 0.82rem; font-weight: 600; border-bottom: 1px solid var(--border-color); text-transform: uppercase; letter-spacing: 0.5px; }
        td { padding: 16px 24px; border-bottom: 1px solid #f1f5f9; font-size: 0.88rem; color: var(--text-main); }

        .id-badge { background: #e2e8f0; color: #334155; padding: 4px 8px; border-radius: 6px; font-family: monospace; font-weight: 600; }
        
        .status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 16px; font-size: 0.78rem; font-weight: 700; }
        .status-badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; display: inline-block; }
        .badge-login { background: #ecfdf5; color: #065f46; }
        .badge-login::before { background: #10b981; }
        .badge-logout { background: #fef2f2; color: #991b1b; }
        .badge-logout::before { background: #ef4444; }

        @media print {
            @page { size: auto; margin: 15mm 10mm 15mm 10mm; }
            html, body { height: auto !important; overflow: visible !important; }
            .sidebar, .filter-container, .top-bar button { display: none !important; }
            .main-content { margin-left: 0 !important; width: 100% !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
            .table-card { border: none !important; box-shadow: none !important; overflow: visible !important; }
            table { width: 100% !important; table-layout: auto !important; page-break-inside: auto; }
            tr { page-break-inside: avoid !important; page-break-after: auto !important; }
            thead { display: table-header-group !important; }
            th, td { padding: 10px 12px !important; }
            body { background: white; }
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
            <a href="sales_report.php" class="nav-link"><i class="bi bi-graph-up-arrow"></i> Sales Report</a>
            
            <?php if ($is_admin): ?>
                <a href="audit_logs.php" class="nav-link"><i class="bi bi-journal-text"></i> System Audit Logs</a>
                <a href="user_logs.php" class="nav-link active-tab"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                 <a href="backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup</a>
                <a href="manage_users.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <h1>User Session Logs</h1>
            <button onclick="window.print()" class="btn-ui"><i class="bi bi-printer"></i> Print Report</button>
        </div>

        <form method="GET" action="user_logs.php">
            <div class="filter-container">
                <div class="filter-box">
                    <span>From:</span>
                    <input type="date" name="from_date" class="filter-input" value="<?= htmlspecialchars($_GET['from_date'] ?? '') ?>" onchange="this.form.submit()">
                </div>
                <div class="filter-box">
                    <span>To:</span>
                    <input type="date" name="to_date" class="filter-input" value="<?= htmlspecialchars($_GET['to_date'] ?? '') ?>" onchange="this.form.submit()">
                </div>
                <div class="filter-box">
                    <span>Event:</span>
                    <select name="action_filter" class="filter-select" onchange="this.form.submit()">
                        <option value="">All Actions</option>
                        <option value="LOGIN" <?= ($_GET['action_filter'] ?? '') === 'LOGIN' ? 'selected' : '' ?>>Login Session</option>
                        <option value="LOGOUT" <?= ($_GET['action_filter'] ?? '') === 'LOGOUT' ? 'selected' : '' ?>>Logout Session</option>
                    </select>
                </div>
                <div class="search-bar-wrapper">
                    <i class="bi bi-search"></i>
                    <input type="text" name="search_operator" class="search-input" placeholder="Search ID, name, username..." value="<?= htmlspecialchars($_GET['search_operator'] ?? '') ?>">
                </div>
                <button type="submit" class="btn-ui btn-primary">Apply</button>
            </div>
        </form>

        <div class="table-card">
            <table>
                <thead>
                    <tr>
                        <th style="width: 15%;">Log ID</th>
                        <th style="width: 45%;">User Account</th>
                        <th style="width: 18%;">Session Event</th>
                        <th style="width: 22%;">Date & Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($logs)): ?>
                        <?php foreach ($logs as $log): 
                            $is_login = ($log['action'] === 'LOGIN');

                            // Compute descriptive full identity display using newly mapped database metrics
                            if (!empty($log['first_name']) && !empty($log['last_name'])) {
                                $first  = htmlspecialchars($log['first_name']);
                                $middle = !empty($log['middle_name']) ? ' ' . htmlspecialchars($log['middle_name']) : '';
                                $last   = ' ' . htmlspecialchars($log['last_name']);
                                $suffix = !empty($log['suffix']) ? ' ' . htmlspecialchars($log['suffix']) : '';
                                $identity_name = $first . $middle . $last . $suffix;
                            } else {
                                $identity_name = !empty($log['operator_username']) ? '@' . htmlspecialchars($log['operator_username']) : 'User Context Missing';
                            }

                            // Dynamic identification key selector fallback
                            $school_id = !empty($log['student_id']) ? htmlspecialchars($log['student_id']) : 'UID-' . htmlspecialchars($log['user_id']);
                        ?>
                        <tr>
                            <td>
                                <span class="id-badge">#<?= htmlspecialchars($log['log_row_id']) ?></span>
                            </td>
                            <td>
                                <div><strong><?= $identity_name ?></strong></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted); font-weight: 500; margin-top: 2px;">
                                    ID: <?= $school_id ?> 
                                    <?php if (!empty($log['operator_username']) && !empty($log['first_name'])): ?>
                                        • @<?= htmlspecialchars($log['operator_username']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge <?= $is_login ? 'badge-login' : 'badge-logout' ?>">
                                    <?= $is_login ? 'Login Session' : 'Logout Session' ?>
                                </span>
                            </td>
                            <td>
                                <div><strong><?= date('d M, Y', strtotime($log['timestamp'])) ?></strong></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= date('h:i:s A', strtotime($log['timestamp'])) ?></div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 45px; color: var(--text-muted);">No log session entries found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>