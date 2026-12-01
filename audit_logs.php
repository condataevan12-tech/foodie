<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Access Control Guard: Admin Access Only
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: staff_dashboard.php");
    exit(); 
}

// Database Connection Configurations (Updated to port 3306)
$db_config = [
    'host' => 'localhost',
    'user' => 'root',
    'pass' => '',
    'name' => 'foodie_db',
    'port' => 3306
];

$conn = new mysqli($db_config['host'], $db_config['user'], $db_config['pass'], $db_config['name'], $db_config['port']);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Ensure the helper flag is globally available for layout features
$is_admin = ($_SESSION['role'] === 'admin');

// Build safe query string parameters to persist filters across redirects
$queryString = http_build_query($_GET);

// --- ROW DATA MANIPULATION (CRUD ACTIONS) ---

// Action: DELETE an audit log record
if (isset($_POST['delete_log'])) {
    $log_id = intval($_POST['log_id']);
    $stmt = $conn->prepare("DELETE FROM audit_logs WHERE id = ?");
    $stmt->bind_param("i", $log_id);
    $stmt->execute();
    $stmt->close();
    header("Location: audit_logs.php?" . $queryString);
    exit();
}

// Action: UPDATE an audit log record's details
if (isset($_POST['update_log_details'])) {
    $log_id = intval($_POST['log_id']);
    $updated_details = $_POST['additional_details'];
    
    $stmt = $conn->prepare("UPDATE audit_logs SET details = ? WHERE id = ?");
    $stmt->bind_param("si", $updated_details, $log_id);
    $stmt->execute();
    $stmt->close();
    header("Location: audit_logs.php?" . $queryString);
    exit();
}

// --- FILTER HANDLING LAYER ---
$where_clauses = [];
$params = [];
$types = "";

if (!empty($_GET['from_date'])) {
    $where_clauses[] = "al.created_at >= ?";
    $params[] = $_GET['from_date'] . " 00:00:00";
    $types .= "s";
}
if (!empty($_GET['to_date'])) {
    $where_clauses[] = "al.created_at <= ?";
    $params[] = $_GET['to_date'] . " 23:59:59";
    $types .= "s";
}

// Handles exact action code hooks or broader structural strings clean layout
if (!empty($_GET['action_filter'])) {
    $where_clauses[] = "al.action = ?";
    $params[] = $_GET['action_filter'];
    $types .= "s";
}

if (!empty($_GET['search_operator'])) {
    $search = $_GET['search_operator'];
    $where_clauses[] = "(u.name LIKE ? OR u.username LIKE ? OR al.user_id = ? OR al.details LIKE ?)";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
    $params[] = intval($search);
    $params[] = "%" . $search . "%";
    $types .= "ssis";
}

// Build SQL Statement 
$base_query = "SELECT al.*, u.name as operator_name, u.username as operator_username 
               FROM audit_logs al 
               LEFT JOIN users u ON al.user_id = u.user_id";

if (!empty($where_clauses)) {
    $base_query .= " WHERE " . implode(" AND ", $where_clauses);
}
$base_query .= " ORDER BY al.created_at DESC";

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
    <title>System Audit Logs - Granby Comfood</title>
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
        
        /* Unified Filtering Form Layout grid matrix */
        .inventory-action-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1.5fr 2fr;
            gap: 15px;
            align-items: end;
        }

        .filter-wrapper-box { 
            display: flex; flex-direction: column; gap: 6px;
        }
        .filter-wrapper-box label {
            font-size: 0.72rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px;
        }
        .input-container-field {
            display: flex; align-items: center; gap: 10px; border: 1px solid #cbd5e1; padding: 10px 14px; 
            border-radius: 8px; background: #ffffff; transition: border-color 0.2s; height: 42px; width: 100%;
        }
        .input-container-field:focus-within { border-color: var(--granby-blue); }
        
        .filter-select, .filter-input, .search-input { 
            width: 100%; border: none; outline: none; font-size: 0.85rem; background: transparent; 
            color: var(--text-main); font-weight: 600; cursor: pointer; 
        }
        .search-input { cursor: text; }

        .btn-ui { 
            height: 42px; padding: 0 20px; border-radius: 8px; font-size: 0.88rem; 
            font-weight: 600; cursor: pointer; border: none; transition: 0.2s; display: flex; 
            align-items: center; justify-content: center; gap: 10px; 
        }
        .btn-primary { background: var(--granby-blue); color: white; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); }
        .btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .btn-ui:hover { opacity: 0.95; transform: translateY(-1px); }
        .btn-secondary:hover { background: #e2e8f0; color: var(--text-main); }
        
        /* Specialized Table and Ledger Interfaces */
        .table-responsive-container {
            width: 100%; overflow-x: auto; border: 1px solid var(--border-color); border-radius: 8px;
        }
        .admin-data-table {
            width: 100%; border-collapse: collapse; text-align: left; background: #ffffff;
        }
        .admin-data-table th, .admin-data-table td {
            padding: 14px 18px; font-size: 0.85rem; border-bottom: 1px solid var(--border-color);
            vertical-align: middle;
        }
        .admin-data-table th {
            background: #f8fafc; font-weight: 700; color: #475569; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px;
        }
        .admin-data-table tr:last-child td { border-bottom: none; }
        .admin-data-table tr:hover td { background: #f8fafc; }

        /* High Visibility Custom Badge Profiles */
        .user-profile-stack { display: flex; flex-direction: column; }
        .user-profile-stack .name { font-weight: 600; color: var(--text-main); }
        .user-profile-stack .username { font-size: 0.78rem; color: var(--text-muted); margin-top: 2px; font-weight: 500; }

        .datetime-wrapper { display: flex; flex-direction: column; }
        .datetime-wrapper .date { font-weight: 600; color: var(--text-main); }
        .datetime-wrapper .time { font-size: 0.8rem; color: var(--text-muted); margin-top: 1px; }

        .subject-text { color: #334155; font-weight: 500; font-size: 0.88rem; font-style: italic; }
        .affected-table-tag { font-family: monospace; background: #f1f5f9; padding: 4px 10px; border-radius: 6px; font-size: 0.82rem; color: #475569; font-weight: 600; border: 1px solid var(--border-color); }

        /* Color Coded Status Severity Indicators */
        .status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 12px; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .status-badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; display: inline-block; }
        
        .badge-changing { background: #dcfce7; color: #166534; }
        .badge-changing::before { background: #10b981; }
        
        .badge-updates { background: #eff6ff; color: #1e40af; }
        .badge-updates::before { background: #3b82f6; }
        
        .badge-deleting { background: #fef2f2; color: #991b1b; }
        .badge-deleting::before { background: #ef4444; }

        .badge-generic { background: #f1f5f9; color: #475569; }
        .badge-generic::before { background: #94a3b8; }

        /* Form Controls Elements Inline Matrix */
        .edit-inline-form { display: none; margin-top: 8px; }
        .edit-inline-form.active { display: flex; gap: 6px; align-items: center; }
        .input-inline-edit { padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.82rem; width: 220px; outline: none; font-weight: 500; }
        .input-inline-edit:focus { border-color: var(--granby-blue); }

        .action-row-buttons { display: flex; align-items: center; gap: 14px; }
        .action-btn-trigger { background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 1.1rem; padding: 2px; transition: 0.2s; display: inline-flex; align-items: center; }
        .action-btn-trigger:hover { color: #475569; }
        .action-btn-trigger.delete-btn:hover { color: #ef4444; }
        .action-btn-trigger.save-btn { color: #10b981; font-size: 1.2rem; }

        /* Unified Print System Layout Specs */
        @media print {
            @page { size: landscape; margin: 12mm 15mm; }
            html, body { height: auto !important; overflow: visible !important; background: #ffffff !important; color: #000000 !important; }
            .sidebar, #filterForm, .panel-card:first-of-type, button, .btn-ui, .edit-inline-form, th:last-child, td:last-child { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; width: 100% !important; height: auto !important; overflow-y: visible !important; }
            .table-responsive-container { border: none !important; border-radius: 0 !important; width: 100% !important; }
            table { width: 100% !important; table-layout: fixed !important; page-break-inside: auto; }
            tr { page-break-inside: avoid !important; page-break-after: auto; }
            th { border-bottom: 2px solid #000 !important; color: #000 !important; background: transparent !important; }
            td { border-bottom: 1px solid #cbd5e1 !important; color: #000 !important; word-wrap: break-word !important; white-space: normal !important; }
            .status-badge { border: 1px solid #cbd5e1 !important; background: transparent !important; color: #000 !important; }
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
                <a href="audit_logs.php" class="nav-link active-tab"><i class="bi bi-journal-text"></i> System Audit Logs</a>
                <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                <a href="backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup </a>
                <a href="manage_users.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <div class="header-section">
                <h1>System Audit Logs</h1>
                <div class="role-identity">System Authority: <span>ADMINISTRATOR</span></div>
            </div>
            <button onclick="window.print()" class="btn-ui btn-secondary"><i class="bi bi-printer"></i> Print Report</button>
        </div>

        <div class="panel-card">
            <form method="GET" action="audit_logs.php" id="filterForm">
                <div class="inventory-action-grid">
                    <div class="filter-wrapper-box">
                        <label>From Datebound</label>
                        <div class="input-container-field">
                            <input type="date" name="from_date" class="filter-input" value="<?= htmlspecialchars($_GET['from_date'] ?? '') ?>" onchange="document.getElementById('filterForm').submit()">
                        </div>
                    </div>
                    
                    <div class="filter-wrapper-box">
                        <label>To Datebound</label>
                        <div class="input-container-field">
                            <input type="date" name="to_date" class="filter-input" value="<?= htmlspecialchars($_GET['to_date'] ?? '') ?>" onchange="document.getElementById('filterForm').submit()">
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Action Category</label>
                        <div class="input-container-field">
                            <select name="action_filter" class="filter-select" onchange="document.getElementById('filterForm').submit()">
                                <option value="">All Actions</option>
                                <option value="INVENTORY_EDIT" <?= ($_GET['action_filter'] ?? '') === 'INVENTORY_EDIT' ? 'selected' : '' ?>> Edit</option>
                                <option value="PURGE_MENU_ITEM" <?= ($_GET['action_filter'] ?? '') === 'PURGE_MENU_ITEM' ? 'selected' : '' ?>>Delete</option>
                                <option value="UPDATE_STOCK" <?= ($_GET['action_filter'] ?? '') === 'UPDATE_STOCK' ? 'selected' : '' ?>>Stock Updates </option>
                                <option value="UPDATE_PRICE" <?= ($_GET['action_filter'] ?? '') === 'UPDATE_PRICE' ? 'selected' : '' ?>>Price Updates </option>
                            </select>
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Search Parameters</label>
                        <div style="display: flex; gap: 10px; width: 100%;">
                            <div class="input-container-field" style="flex: 1;">
                                <i class="bi bi-search" style="color: var(--text-muted);"></i>
                                <input type="text" name="search_operator" class="search-input" placeholder="Search logs..." value="<?= htmlspecialchars($_GET['search_operator'] ?? '') ?>">
                            </div>
                            <button type="submit" class="btn-ui btn-primary">Apply</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="panel-card" style="padding: 0; overflow: hidden;">
            <div class="table-responsive-container">
                <table class="admin-data-table">
                    <thead>
                        <tr>
                            <th style="width: 20%;">User Profile</th>
                            <th style="width: 15%;">Action</th>
                            <th style="width: 18%;">Date & Time Stamp</th>
                            <th style="width: 12%;">Table Target</th>
                            <th style="width: 25%;">Subject Line Details</th>
                            <th style="width: 10%; text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($logs)): ?>
                            <?php foreach ($logs as $log): 
                                $badge_class = 'badge-generic';
                                $action_label = str_replace('_', ' ', $log['action']);

                                if ($log['action'] === 'INVENTORY_EDIT' || strpos($log['action'], 'UPDATE') !== false) {
                                    $badge_class = 'badge-updates';
                                    $action_label = 'Updates';
                                } elseif ($log['action'] === 'PURGE_MENU_ITEM' || strpos($log['action'], 'DELETE') !== false) {
                                    $badge_class = 'badge-deleting';
                                    $action_label = 'Deleting';
                                } elseif (strpos($log['action'], 'INSERT') !== false || strpos($log['action'], 'ADD') !== false) {
                                    $badge_class = 'badge-changing';
                                    $action_label = 'Changing';
                                }
                            ?>
                            <tr>
                                <td>
                                    <div class="user-profile-stack">
                                        <span class="name"><?= htmlspecialchars($log['operator_name'] ?? 'System Operator') ?></span>
                                        <span class="username"><?= !empty($log['operator_username']) ? '@' . htmlspecialchars($log['operator_username']) : 'ID: ' . htmlspecialchars($log['user_id']) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge <?= $badge_class ?>"><?= $action_label ?></span>
                                </td>
                                <td>
                                    <div class="datetime-wrapper">
                                        <span class="date"><?= date('d M, Y', strtotime($log['created_at'])) ?></span>
                                        <span class="time"><?= date('h:i:s A', strtotime($log['created_at'])) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="affected-table-tag"><?= htmlspecialchars($log['affected_table'] ?? 'N/A') ?></span>
                                </td>
                                <td>
                                    <div id="text-container-<?= $log['id'] ?>" class="subject-text">
                                        "<?= htmlspecialchars($log['details']) ?>"
                                    </div>
                                    <form id="form-inline-<?= $log['id'] ?>" class="edit-inline-form" method="POST" action="audit_logs.php?<?= $queryString ?>">
                                        <input type="hidden" name="log_id" value="<?= $log['id'] ?>">
                                        <input type="text" name="additional_details" class="input-inline-edit" value="<?= htmlspecialchars($log['details']) ?>">
                                        <button type="submit" name="update_log_details" class="action-btn-trigger save-btn" title="Save update">
                                            <i class="bi bi-check-circle-fill"></i>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <div class="action-row-buttons" style="justify-content: center;">
                                        <button type="button" class="action-btn-trigger" onclick="toggleInlineEdit(<?= $log['id'] ?>)" title="Modify Details Row">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        
                                        <form method="POST" action="audit_logs.php?<?= $queryString ?>" onsubmit="return confirm('Delete this system log history entry forever?');" style="display: inline;">
                                            <input type="hidden" name="log_id" value="<?= $log['id'] ?>">
                                            <button type="submit" name="delete_log" class="action-btn-trigger delete-btn" title="Delete entry log row">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 40px; color: var(--text-muted); font-style: italic;">
                                    No audit log rows match your selected criteria.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
    function toggleInlineEdit(logId) {
        const textContainer = document.getElementById('text-container-' + logId);
        const formInline = document.getElementById('form-inline-' + logId);
        
        if (formInline.classList.contains('active')) {
            formInline.classList.remove('active');
            textContainer.style.display = 'block';
        } else {
            formInline.classList.add('active');
            textContainer.style.display = 'none';
        }
    }
    </script>
</body>
</html>