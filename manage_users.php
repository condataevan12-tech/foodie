<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. ACCESS CONTROL GUARD
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: staff_dashboard.php");
    exit();
}

$is_admin = true;
$current_page = basename(__FILE__);

// Initialize CSRF Token if missing
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. DATABASE CONFIGURATION (Port 3306)
$db_host = "localhost";
$db_port = 3306; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
    $conn->set_charset("utf8mb4");
} catch (Exception $e) {
    error_log($e->getMessage());
    die("A critical system database error occurred. Please try again later.");
}

$message = ['status' => '', 'text' => ''];

// 3. CONTROLLER LAYER: POST MUTATIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // CSRF Guard Check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = ['status' => 'error', 'text' => 'Security token validation failed. Access denied.'];
    } else {
        $target_user_id = filter_input(INPUT_POST, 'target_user_id', FILTER_VALIDATE_INT);
        $current_admin_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;

        // --- Action: Update Access Role ---
        if (isset($_POST['update_role'])) {
            $new_role = trim($_POST['role'] ?? '');
            
            if ($target_user_id === $current_admin_id) {
                header("Location: " . $current_page . "?error=self_role");
                exit();
            }

            if (in_array($new_role, ['student', 'teacher', 'staff'], true)) {
                $stmt = $conn->prepare("UPDATE users SET role = ? WHERE user_id = ?");
                $stmt->bind_param("si", $new_role, $target_user_id);
                if ($stmt->execute()) {
                    header("Location: " . $current_page . "?success=updated");
                    exit();
                }
                $stmt->close();
            }
        }

        // --- Action: Delete User Account ---
        if (isset($_POST['delete_user'])) {
            if ($target_user_id === $current_admin_id) {
                header("Location: " . $current_page . "?error=self_delete");
                exit();
            }

            $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $target_user_id);
            if ($stmt->execute()) {
                header("Location: " . $current_page . "?success=deleted");
                exit();
            }
            $stmt->close();
        }
    }
}

// 4. DATA FETCHING LAYER (Matched perfectly to your schema)
try {
    $stmt = $conn->prepare("SELECT user_id, username, first_name, last_name, role FROM users ORDER BY user_id DESC");
    $stmt->execute();
    $result = $stmt->get_result();
    $users = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (Exception $e) {
    error_log($e->getMessage());
    $users = [];
}

// Parse Redirect Notice Messages
if (isset($_GET['success'])) {
    $message['status'] = 'success';
    switch($_GET['success']) {
        case 'updated': $message['text'] = "User account role updated successfully."; break;
        case 'deleted': $message['text'] = "User account has been safely dropped from the database."; break;
    }
} elseif (isset($_GET['error'])) {
    $message['status'] = 'error';
    switch($_GET['error']) {
        case 'self_role': $message['text'] = "Action denied: You cannot demote your own Admin account status."; break;
        case 'self_delete': $message['text'] = "Action denied: You cannot delete your own logged-in Admin account."; break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Granby Comfood</title>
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
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        html, body { height: 100vh; overflow: hidden; }
        body { background: var(--bg-main); color: var(--text-main); display: flex; -webkit-font-smoothing: antialiased; }

        .sidebar { 
            width: 260px; background: var(--granby-blue); height: 100vh; padding: 40px 20px; 
            position: fixed; top: 0; left: 0; color: white; box-shadow: 4px 0 15px rgba(0,0,0,0.05); 
            z-index: 100; display: flex; flex-direction: column;
        }
        .sidebar h2 { color: var(--granby-yellow); font-weight: 800; font-size: 1.4rem; margin-bottom: 40px; letter-spacing: 1px; margin-top: 0; line-height: 1.3; }
        
        .nav-menu-wrapper { display: flex; flex-direction: column; gap: 4px; flex-grow: 1; }
        .nav-link { 
            color: rgba(255,255,255,0.7); text-decoration: none; display: flex; align-items: center; 
            gap: 12px; padding: 14px; border-radius: 12px; transition: 0.2s ease-in-out; font-weight: 600; font-size: 0.9rem;
        }
        .nav-link:hover, .nav-link.active-tab { background: rgba(255,255,255,0.1); color: var(--granby-yellow); }
        .logout-wrapper { margin-top: auto; padding-top: 20px; }

        .main-content { margin-left: 260px; padding: 40px; width: calc(100% - 260px); height: 100vh; overflow-y: auto; box-sizing: border-box; }
        .main-content::-webkit-scrollbar { display: none; }

        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 20px; }
        .top-bar h1 { font-weight: 800; font-size: 2.3rem; color: #000000; }
        .role-identity { font-size: 0.85rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 4px; }
        .role-identity span { color: var(--granby-blue); }

        .panel-card { 
            background: white; border-radius: 12px; padding: 24px; border: 1px solid var(--border-color); 
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01), 0 2px 4px -1px rgba(0,0,0,0.01); margin-bottom: 25px;
        }
        
        .alert { padding: 14px 20px; border-radius: 8px; font-size: 0.88rem; font-weight: 600; margin-bottom: 25px; display: flex; align-items: center; gap: 10px; animation: fadeIn 0.3s ease-in-out; }
        .alert.success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        .inventory-action-grid { display: grid; grid-template-columns: 1.5fr 2.5fr; gap: 15px; align-items: end; }
        .filter-wrapper-box { display: flex; flex-direction: column; gap: 6px; }
        .filter-wrapper-box label { font-size: 0.72rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        .input-container-field {
            display: flex; align-items: center; gap: 10px; border: 1px solid #cbd5e1; padding: 10px 14px; 
            border-radius: 8px; background: #ffffff; transition: border-color 0.2s; height: 42px; width: 100%;
        }
        .input-container-field:focus-within { border-color: var(--granby-blue); }
        .search-input { width: 100%; border: none; outline: none; font-size: 0.85rem; background: transparent; color: var(--text-main); font-weight: 600; }

        .filter-tabs { display: flex; gap: 4px; background: #f1f5f9; padding: 4px; border-radius: 8px; border: 1px solid var(--border-color); height: 42px; align-items: center; }
        .tab-btn { background: transparent; border: none; padding: 0 14px; height: 32px; border-radius: 6px; font-size: 0.82rem; font-weight: 600; color: #475569; cursor: pointer; transition: all 0.2s; }
        .tab-btn.active-filter { background: white; color: var(--granby-blue); box-shadow: 0 1px 3px rgba(0,0,0,0.1); }

        .actions-form-group { display: flex; align-items: center; gap: 8px; }
        .select-field { padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 0.82rem; outline: none; background: #f8fafc; font-weight: 600; color: var(--text-main); height: 34px; cursor: pointer; }
        .select-field:focus { border-color: var(--granby-blue); background: #ffffff; }

        .btn-ui { 
            height: 42px; padding: 0 20px; border-radius: 8px; font-size: 0.88rem; 
            font-weight: 600; cursor: pointer; border: none; transition: 0.2s; display: flex; align-items: center; justify-content: center; gap: 10px; 
        }
        .btn-primary { background: var(--granby-blue); color: white; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); }
        .btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .btn-ui:hover { opacity: 0.95; transform: translateY(-1px); }
        
        .btn-action { border: none; width: 34px; height: 34px; border-radius: 6px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s; font-size: 0.9rem; }
        .btn-action:active { transform: scale(0.95); }
        .btn-save { background: var(--granby-blue); color: var(--granby-yellow); }
        .btn-trash { background: #fee2e2; color: var(--danger); }
        .btn-trash:hover { background: var(--danger); color: white; }

        .table-responsive-container { width: 100%; overflow-x: auto; border: 1px solid var(--border-color); border-radius: 8px; }
        .admin-data-table { width: 100%; border-collapse: collapse; text-align: left; background: #ffffff; }
        .admin-data-table th, .admin-data-table td { padding: 14px 18px; font-size: 0.85rem; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
        .admin-data-table th { background: #f8fafc; font-weight: 700; color: #475569; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px; }
        .admin-data-table tr:last-child td { border-bottom: none; }
        .admin-data-table tr.hidden-row { display: none !important; }
        .admin-data-table tr:hover td { background: #f8fafc; }

        .user-profile-stack { display: flex; flex-direction: column; }
        .user-profile-stack .name { font-weight: 600; color: var(--text-main); }
        .user-profile-stack .username { font-size: 0.78rem; color: var(--text-muted); margin-top: 2px; font-weight: 500; }

        .affected-table-tag { font-family: monospace; background: #f1f5f9; padding: 4px 10px; border-radius: 6px; font-size: 0.82rem; color: #475569; font-weight: 600; border: 1px solid var(--border-color); }

        .role-tag { font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; padding: 4px 10px; border-radius: 6px; display: inline-block; }
        .role-tag.admin { background: #fee2e2; color: var(--danger); }
        .role-tag.staff { background: #e0e7ff; color: #4338ca; }
        .role-tag.teacher { background: #fef3c7; color: #d97706; }
        .role-tag.student { background: #ecfdf5; color: #065f46; }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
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
                <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                <a href="backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup</a>
                <a href="manage_users.php" class="nav-link active-tab"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>

        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <div class="header-section">
                <h1>User Accounts Management</h1>
                <div class="role-identity">System Authority: <span>ADMINISTRATIVE_PROFILES</span></div>
            </div>
            <button onclick="window.print()" class="btn-ui btn-secondary"><i class="bi bi-printer"></i> Print Ledger</button>
        </div>

        <?php if (!empty($message['status'])): ?>
            <div class="alert <?= htmlspecialchars($message['status']) ?>">
                <i class="bi <?= $message['status'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                <span><?= htmlspecialchars($message['text']) ?></span>
            </div>
        <?php endif; ?>

        <div class="panel-card">
            <div id="filterForm" class="inventory-action-grid">
                <div class="filter-wrapper-box">
                    <label>Search Identity Parameters</label>
                    <div class="input-container-field">
                        <i class="bi bi-search" style="color: var(--text-muted);"></i>
                        <input type="text" id="userSearchInput" class="search-input" placeholder="Search accounts by name or username...">
                    </div>
                </div>

                <div class="filter-wrapper-box">
                    <label>Sort Profiles by Access Group</label>
                    <div class="filter-tabs">
                        <button class="tab-btn active-filter" data-filter="all">All Profiles</button>
                        <button class="tab-btn" data-filter="student">Students</button>
                        <button class="tab-btn" data-filter="teacher">Teachers</button>
                        <button class="tab-btn" data-filter="staff">Staff</button>
                        <button class="tab-btn" data-filter="admin">Admins</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel-card" style="padding: 0; overflow: hidden;">
            <div class="table-responsive-container">
                <table class="admin-data-table">
                    <thead>
                        <tr>
                            <th style="width: 15%;">User ID</th>
                            <th style="width: 40%;">User Profile Info</th>
                            <th style="width: 20%;">Current Role</th>
                            <th style="width: 25%;">Modify Controls / Actions</th>
                        </tr>
                    </thead>
                    <tbody id="userTableBody">
                        <?php if (!empty($users)): ?>
                            <?php foreach ($users as $user): ?>
                            <?php 
                                $fullName = trim($user['first_name'] . ' ' . $user['last_name']);
                                if (empty($fullName)) { $fullName = $user['username']; }
                            ?>
                            <tr data-search-string="<?= htmlspecialchars(strtolower($user['username'] . ' ' . $fullName)) ?>" data-role="<?= htmlspecialchars($user['role']) ?>">
                                <td>
                                    <span class="affected-table-tag">#<?= htmlspecialchars($user['user_id']) ?></span>
                                </td>
                                <td>
                                    <div class="user-profile-stack">
                                        <span class="name"><?= htmlspecialchars($fullName) ?></span>
                                        <span class="username">@<?= htmlspecialchars($user['username']) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="role-tag <?= htmlspecialchars($user['role']) ?>">
                                        <?= htmlspecialchars($user['role']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="actions-form-group">
                                        <form method="POST" style="display: flex; gap: 6px; margin: 0;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="target_user_id" value="<?= htmlspecialchars($user['user_id']) ?>">
                                            
                                            <select name="role" class="select-field" aria-label="Select User Role">
                                                <option value="student" <?= ($user['role'] === 'student') ? 'selected' : '' ?>>Student</option>
                                                <option value="teacher" <?= ($user['role'] === 'teacher') ? 'selected' : '' ?>>Teacher</option>
                                                <option value="staff" <?= ($user['role'] === 'staff') ? 'selected' : '' ?>>Staff</option>
                                                <?php if ($user['role'] === 'admin'): ?>
                                                    <option value="admin" selected disabled>Admin (Locked)</option>
                                                <?php endif; ?>
                                            </select>
                                            
                                            <?php if ($user['role'] !== 'admin'): ?>
                                                <button type="submit" name="update_role" class="btn-action btn-save" title="Save New Role Settings">
                                                    <i class="bi bi-save"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn-action btn-save" style="opacity: 0.4; cursor: not-allowed;" title="Admin profiles are immutable" disabled>
                                                    <i class="bi bi-lock-fill"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>

                                        <form method="POST" style="margin: 0;" onsubmit="return confirm('Are you completely sure you want to permanently delete account @<?= htmlspecialchars(addslashes($user['username'])) ?>?')">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="target_user_id" value="<?= htmlspecialchars($user['user_id']) ?>">
                                            
                                            <button type="submit" name="delete_user" class="btn-action btn-trash" title="Delete Account Entry" <?= $user['role'] === 'admin' ? 'disabled style="opacity:0.4; cursor:not-allowed;"' : '' ?>>
                                                <i class="bi bi-trash3-fill"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr id="noResultsRow">
                                <td colspan="4" style="text-align: center; padding: 40px; color: var(--text-muted); font-style: italic;">
                                    No user accounts reside within the system databases.
                                </td>
                            </tr>
                        <?php endif; ?>
                        <tr id="jsNoResultsRow" style="display: none;">
                            <td colspan="4" style="text-align: center; padding: 40px; color: var(--text-muted); font-style: italic;">
                                No matching accounts match your search filters.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('userSearchInput');
            const tabButtons = document.querySelectorAll('.tab-btn');
            const tableRows = document.querySelectorAll('#userTableBody tr:not(#noResultsRow):not(#jsNoResultsRow)');
            const jsNoResultsRow = document.getElementById('jsNoResultsRow');

            let currentFilter = 'all';
            let searchQuery = '';

            tabButtons.forEach(button => {
                button.addEventListener('click', function () {
                    tabButtons.forEach(btn => btn.classList.remove('active-filter'));
                    this.classList.add('active-filter');
                    currentFilter = this.getAttribute('data-filter');
                    evaluateFilters();
                });
            });

            searchInput.addEventListener('input', function () {
                searchQuery = this.value.trim().toLowerCase();
                evaluateFilters();
            });

            function evaluateFilters() {
                let visibleCount = 0;

                tableRows.forEach(row => {
                    const searchString = row.getAttribute('data-search-string');
                    const rowRole = row.getAttribute('data-role');

                    const matchesSearch = searchString.includes(searchQuery);
                    const matchesTab = (currentFilter === 'all' || rowRole === currentFilter);

                    if (matchesSearch && matchesTab) {
                        row.classList.remove('hidden-row');
                        visibleCount++;
                    } else {
                        row.classList.add('hidden-row');
                    }
                });

                if (visibleCount === 0 && tableRows.length > 0) {
                    jsNoResultsRow.style.display = 'table-row';
                } else {
                    jsNoResultsRow.style.display = 'none';
                }
            }
        });
    </script>
</body>
</html>