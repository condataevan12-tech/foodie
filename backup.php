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

// Security Checkpoint: Generate a CSRF Token if it doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Database Connection Configurations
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

$is_admin = ($_SESSION['role'] === 'admin');
$message = "";
$message_type = "";

$base_backup_dir = __DIR__ . '/backups/';

// --- HANDLE POST BACKUP GENERATION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'generate_backup') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "CSRF token validation failed.";
        $message_type = "danger";
    } else {
        $category = $_POST['category'] ?? '';
        
        $table_mapping = [
            'audit_logs'      => ['table' => 'audit_logs', 'title' => 'SYSTEM AUDIT LOGS REPORT', 'sub' => 'audit_logs'],
            'user_logs'       => ['table' => 'user_logs', 'title' => 'USER SESSION LOGS REPORT', 'sub' => 'user_logs'],
            'orders'    => ['table' => 'orders', 'title' => 'SALES TRANSACTIONS REPORT', 'sub' => 'orders'],
            'manage_users'    => ['table' => 'users', 'title' => 'SYSTEM USER ACCOUNTS MANIFEST', 'sub' => 'manage_users'],
            'inventory_staff' => ['table' => 'products', 'title' => 'MASTER INVENTORY & STOCK REPORT', 'sub' => 'inventory_staff']
        ];

        if (array_key_exists($category, $table_mapping)) {
            $target_table = $table_mapping[$category]['table'];
            $report_title = $table_mapping[$category]['title'];
            $sub_dir = $table_mapping[$category]['sub'];
            
            $target_folder = $base_backup_dir . $sub_dir . '/';
            
            $table_check = $conn->query("SHOW TABLES LIKE '$target_table'");
            if ($table_check && $table_check->num_rows > 0) {
                
                $result = $conn->query("SELECT * FROM $target_table");
                
                $backup_content = "<html xmlns:o='urn:schemas-microsoft-com:office:office' xmlns:w='urn:schemas-microsoft-com:office:word' xmlns='http://www.w3.org/TR/REC-html40'>\n";
                $backup_content .= "<head>\n<meta charset='UTF-8'>\n";
                $backup_content .= "<style>\n";
                $backup_content .= "  body { font-family: 'Segoe UI', Arial, sans-serif; padding: 30px; color: #1e293b; }\n";
                $backup_content .= "  .report-header { margin-bottom: 25px; border-bottom: 2px solid #0d1b7a; padding-bottom: 10px; }\n";
                $backup_content .= "  .report-title { font-size: 20pt; font-weight: bold; color: #0d1b7a; margin: 0; }\n";
                $backup_content .= "  .report-meta { font-size: 10pt; color: #64748b; margin-top: 5px; }\n";
                $backup_content .= "  table { width: 100%; border-collapse: collapse; margin-top: 20px; }\n";
                $backup_content .= "  th, td { border: 1px solid #cbd5e1; padding: 10px 14px; text-align: left; font-size: 10pt; }\n";
                $backup_content .= "  th { font-weight: bold; background-color: #0d1b7a; color: #ffffff; text-transform: uppercase; }\n";
                $backup_content .= "  tr:nth-child(even) { background-color: #f8fafc; }\n";
                $backup_content .= "</style>\n</head>\n<body>\n";
                
                $backup_content .= "<div class='report-header'>";
                $backup_content .= "  <div class='report-title'>" . htmlspecialchars($report_title) . "</div>\n";
                $backup_content .= "  <div class='report-meta'>Generated on: " . date('F d, Y h:i A') . " | Scope: Internal Systems Audit</div>\n";
                $backup_content .= "</div>\n";
                
                $backup_content .= "<table>\n<thead>\n<tr>\n";

                $fields = $result->fetch_fields();
                foreach ($fields as $field) {
                    $backup_content .= "<th>" . htmlspecialchars(strtoupper(str_replace('_', ' ', $field->name))) . "</th>\n";
                }
                $backup_content .= "</tr>\n</thead>\n<tbody>\n";

                if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        $backup_content .= "<tr>\n";
                        foreach ($row as $cell) {
                            $backup_content .= "<td>" . htmlspecialchars($cell ?? '') . "</td>\n";
                        }
                        $backup_content .= "</tr>\n";
                    }
                } else {
                    $backup_content .= "<tr><td colspan='" . count($fields) . "' style='text-align:center; font-style:italic; color:#94a3b8;'>No active data records found in dataset module.</td></tr>\n";
                }

                $backup_content .= "</tbody>\n</table>\n</body>\n</html>";

                $filename = date('Ymd_His') . "_" . $category . ".doc";

                if (!is_dir($target_folder)) {
                    mkdir($target_folder, 0777, true);
                }

                if (file_put_contents($target_folder . $filename, $backup_content) !== false) {
                    $message = "Backup pipeline executed successfully. Document generated.";
                    $message_type = "success";
                } else {
                    $message = "Disk write authorization error. Directory structural write loop failed.";
                    $message_type = "danger";
                }
            } else {
                $message = "Database mapping anomaly. Chosen target data table layout does not exist.";
                $message_type = "danger";
            }
        }
    }
}

function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

function getCategorizedBackupHistory() {
    $subfolders = [
        'audit_logs'      => 'backups/audit_logs/',
        'user_logs'       => 'backups/user_logs/',
        'sales_report'    => 'backups/sales_report/',
        'manage_users'    => 'backups/manage_users/',
        'inventory_staff' => 'backups/inventory_staff/'
    ];
    
    $history = [];
    
    foreach ($subfolders as $cat => $relative_path) {
        $dir = __DIR__ . '/' . $relative_path;
        if (is_dir($dir)) {
            $files = scandir($dir);
            foreach ($files as $file) {
                if ($file !== '.' && $file !== '..' && strpos($file, '.doc') !== false) {
                    $filePath = $dir . $file;
                    $history[] = [
                        'filename'   => $file,
                        'web_path'   => $relative_path . $file,
                        'category_key' => $cat,
                        'category_label' => str_replace('_', ' ', $cat),
                        'size'       => formatBytes(filesize($filePath)),
                        'raw_date'   => date("Y-m-d", filemtime($filePath)), 
                        'created_at' => date("d M, Y", filemtime($filePath)),
                        'time_at'    => date("h:i:s A", filemtime($filePath)),
                        'timestamp'  => filemtime($filePath)
                    ];
                }
            }
        }
    }
    
    usort($history, function($a, $b) {
        return $b['timestamp'] - $a['timestamp'];
    });
    
    return $history;
}

$backup_list = getCategorizedBackupHistory();
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Backup - Granby Comfood</title>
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

        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .top-bar h1 { font-weight: 800; font-size: 2.3rem; color: #000000; }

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
        .filter-select, .date-box { 
            width: 100%; border: none; outline: none; font-size: 0.85rem; background: transparent; 
            color: var(--text-main); font-weight: 600; cursor: pointer; 
        }

        .btn-ui { 
            width: 100%; height: 42px; padding: 0 20px; border-radius: 8px; font-size: 0.88rem; 
            font-weight: 600; cursor: pointer; border: none; transition: 0.2s; display: flex; 
            align-items: center; justify-content: center; gap: 10px; 
        }
        .btn-primary { background: var(--granby-blue); color: white; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); }
        .btn-ui:hover { opacity: 0.95; transform: translateY(-1px); }

        .tab-filter-container { display: flex; gap: 6px; margin-bottom: 20px; border-bottom: 1px solid var(--border-color); padding-bottom: 15px; flex-wrap: wrap; }
        .filter-pill { padding: 6px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; background: #f1f5f9; color: #475569; cursor: pointer; border: 1px solid transparent; transition: 0.2s; }
        .filter-pill:hover { background: #e2e8f0; }
        .filter-pill.active { background: #e0f2fe; color: #0369a1; border-color: #bae6fd; }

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

        .file-link-node {
            display: flex; align-items: center; gap: 10px; font-weight: 600; color: var(--text-main); text-decoration: none; transition: 0.2s;
        }
        .file-link-node i { font-size: 1.25rem; color: #ef4444; }
        .file-link-node:hover { color: var(--granby-blue); }

        .badge-ui { font-size: 0.65rem; padding: 4px 8px; border-radius: 6px; font-weight: 700; text-transform: uppercase; display: inline-block; }
        .badge-audit_logs { background: #fef3c7; color: #92400e; }
        .badge-user_logs { background: #e0e7ff; color: #3730a3; }
        .badge-sales_report { background: #dcfce7; color: #166534; }
        .badge-manage_users { background: #fae8ff; color: #86198f; }
        .badge-inventory_staff { background: #e0f2fe; color: #0369a1; }

        .action-download-btn {
            color: var(--granby-blue); background: #e0e7ff; width: 32px; height: 32px; border-radius: 6px; 
            display: flex; align-items: center; justify-content: center; text-decoration: none; font-size: 1rem; transition: 0.2s;
        }
        .action-download-btn:hover { background: var(--granby-blue); color: white; }

        .alert-banner { padding: 14px 20px; border-radius: 10px; font-weight: 600; font-size: 0.9rem; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-banner.success { background: #ecfdf5; border: 1px solid #bbf7d0; color: #065f46; }
        .alert-banner.danger { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }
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
                <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                <a href="Backup.php" class="nav-link active-tab"><i class="bi bi-cloud-download"></i> Backup</a>
                <a href="manage_users.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <h1>Database Backup Engine</h1>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert-banner <?= $message_type ?>">
                <i class="bi <?= $message_type === 'success' ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?>"></i>
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="panel-card">
            <form method="POST" action="Backup.php" class="inventory-action-grid">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="action" value="generate_backup">
                
                <div class="filter-wrapper-box">
                    <label>Dataset Target Node</label>
                    <div class="input-container-field">
                        <select name="category" class="filter-select" required>
                            <option value="audit_logs">Audit Logs Dataset</option>
                            <option value="user_logs">User Session Logs</option>
                            <option value="sales_report">Sales Report Summary</option>
                            <option value="manage_users">User Accounts Manifest</option>
                            <option value="inventory_staff">Inventory & Stock Master</option>
                        </select>
                    </div>
                </div>

                <div class="filter-wrapper-box">
                    <label>From Datebound</label>
                    <div class="input-container-field">
                        <input type="date" id="filter-date-from" class="date-box" onchange="evaluateLiveFilters()">
                    </div>
                </div>

                <div class="filter-wrapper-box">
                    <label>To Datebound</label>
                    <div class="input-container-field">
                        <input type="date" id="filter-date-to" class="date-box" onchange="evaluateLiveFilters()">
                    </div>
                </div>

                <button type="submit" class="btn-ui btn-primary">
                    <i class="bi bi-lightning-charge-fill"></i> Compile Backup
                </button>
            </form>

            <div class="tab-filter-container">
                <div class="filter-pill active" data-target-cat="all" onclick="changeCategoryFilter('all', this)">All Datasets</div>
                <div class="filter-pill" data-target-cat="audit_logs" onclick="changeCategoryFilter('audit_logs', this)">Audit Logs</div>
                <div class="filter-pill" data-target-cat="user_logs" onclick="changeCategoryFilter('user_logs', this)">User Logs</div>
                <div class="filter-pill" data-target-cat="sales_report" onclick="changeCategoryFilter('sales_report', this)">Sales</div>
                <div class="filter-pill" data-target-cat="manage_users" onclick="changeCategoryFilter('manage_users', this)">Users</div>
                <div class="filter-pill" data-target-cat="inventory_staff" onclick="changeCategoryFilter('inventory_staff', this)">Inventory</div>
            </div>

            <div class="table-responsive-container">
                <table class="admin-data-table">
                    <thead>
                        <tr>
                            <th>Archive Filename</th>
                            <th>Data Classification Module</th>
                            <th>Allocated Size</th>
                            <th>Compilation Timestamp</th>
                            <th style="text-align: center; width: 80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($backup_list)): ?>
                            <?php foreach ($backup_list as $backup): ?>
                                <tr class="timeline-item-row" 
                                    data-category="<?= htmlspecialchars($backup['category_key']) ?>"
                                    data-filedate="<?= htmlspecialchars($backup['raw_date']) ?>">
                                    <td>
                                        <a href="<?= htmlspecialchars($backup['web_path']) ?>" class="file-link-node" download>
                                            <i class="bi bi-file-earmark-word-fill"></i>
                                            <?= htmlspecialchars($backup['filename']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="badge-ui badge-<?= htmlspecialchars($backup['category_key']) ?>">
                                            <?= htmlspecialchars($backup['category_label']) ?>
                                        </span>
                                    </td>
                                    <td style="font-weight: 500; color: var(--text-muted);">
                                        <?= $backup['size'] ?>
                                    </td>
                                    <td>
                                        <span style="font-weight: 600; color: #334155;"><?= htmlspecialchars($backup['created_at']) ?></span>
                                        <span style="font-size: 0.75rem; color: var(--text-muted); margin-left: 5px;"><?= htmlspecialchars($backup['time_at']) ?></span>
                                    </td>
                                    <td>
                                        <div style="display: flex; justify-content: center;">
                                            <a href="<?= htmlspecialchars($backup['web_path']) ?>" class="action-download-btn" download title="Download document archive mapping">
                                                <i class="bi bi-download"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr id="js-initial-empty-row">
                                <td colspan="5" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 0.88rem; font-style: italic;">
                                    No generated backups found in workspace local nodes.
                                </td>
                            </tr>
                        <?php endif; ?>
                        
                        <tr id="js-empty-alert" style="display: none;">
                            <td colspan="5" style="text-align: center; padding: 40px; color: var(--text-muted); font-size: 0.88rem; font-style: italic;">
                                No backup archives match this criteria filter context selection.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        let currentActiveCategory = 'all';

        function changeCategoryFilter(category, element) {
            document.querySelectorAll('.filter-pill').forEach(pill => pill.classList.remove('active'));
            element.classList.add('active');
            
            currentActiveCategory = category;
            evaluateLiveFilters();
        }

        function evaluateLiveFilters() {
            let fromVal = document.getElementById('filter-date-from').value;
            let toVal = document.getElementById('filter-date-to').value;
            
            let fromDate = fromVal ? new Date(fromVal) : null;
            let toDate = toVal ? new Date(toVal) : null;
            
            if(fromDate) fromDate.setHours(0,0,0,0);
            if(toDate) toDate.setHours(23,59,59,999);

            let items = document.querySelectorAll('.timeline-item-row');
            let visibleCount = 0;

            items.forEach(item => {
                let itemCategory = item.getAttribute('data-category');
                let itemDateStr = item.getAttribute('data-filedate'); 
                let itemDate = new Date(itemDateStr);
                itemDate.setHours(0,0,0,0);

                let matchCategory = (currentActiveCategory === 'all' || itemCategory === currentActiveCategory);
                let matchFrom = (!fromDate || itemDate >= fromDate);
                let matchTo = (!toDate || itemDate <= toDate);

                if (matchCategory && matchFrom && matchTo) {
                    item.style.display = 'table-row';
                    visibleCount++;
                } else {
                    item.style.display = 'none';
                }
            });

            const initialEmptyRow = document.getElementById('js-initial-empty-row');
            if (initialEmptyRow && visibleCount > 0) {
                initialEmptyRow.style.display = 'none';
            } else if (initialEmptyRow && visibleCount === 0 && currentActiveCategory === 'all' && !fromVal && !toVal) {
                initialEmptyRow.style.display = 'table-row';
            }

            const fallbackMsg = document.getElementById('js-empty-alert');
            if (fallbackMsg) {
                fallbackMsg.style.display = (visibleCount === 0 && (!initialEmptyRow || initialEmptyRow.style.display === 'none')) ? 'table-row' : 'none';
            }
        }
    </script>
</body>
</html>
<?php 
ob_end_flush(); 
?>