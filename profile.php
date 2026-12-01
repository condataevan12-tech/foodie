<?php
session_start();

// 1. DATABASE CONNECTION (Standard MySQL Port 3306)
$db_host = "localhost";
$db_port = 3306; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die(json_encode(["success" => false, "message" => "Database Connection Failed: " . $conn->connect_error]));
}

// 2. SECURITY ACCESS CONTROL
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$current_page = basename($_SERVER['PHP_SELF']);

// --- 3. AJAX FORM PROCESSING ENDPOINT ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'update_profile') {
    header('Content-Type: application/json');
    
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name'] ?? '');
    $id_number  = trim($_POST['id_number'] ?? '');
    $course     = trim($_POST['course'] ?? '');
    $year_level = trim($_POST['year_level'] ?? '1');

    if (empty($first_name) || empty($last_name) || empty($id_number) || empty($course)) {
        echo json_encode(["success" => false, "message" => "All core fields are required."]);
        exit();
    }

    $update_stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, student_id = ?, course = ?, year_level = ? WHERE user_id = ?");
    $update_stmt->bind_param("sssssi", $first_name, $last_name, $id_number, $course, $year_level, $user_id);

    if ($update_stmt->execute()) {
        // Build updated values for DOM interpolation
        $middle = ''; // Kept stable with base query context
        $suffix = '';
        $full_name = $first_name . $last_name;
        
        $year_map = ['1' => '1st Year', '2' => '2nd Year', '3' => '3rd Year', '4' => '4th Year'];
        $display_year = $year_map[$year_level] ?? $year_level;

        echo json_encode([
            "success" => true, 
            "message" => "Profile successfully synchronized!",
            "data" => [
                "first_name" => htmlspecialchars($first_name),
                "last_name" => htmlspecialchars($last_name),
                "full_name" => htmlspecialchars($first_name . ' ' . $last_name),
                "student_id" => htmlspecialchars($id_number),
                "course" => htmlspecialchars($course),
                "year_level" => htmlspecialchars($display_year)
            ]
        ]);
    } else {
        echo json_encode(["success" => false, "message" => "Database Update Execution Error."]);
    }
    $update_stmt->close();
    exit();
}

// 4. SECURE CONTEXT ACQUISITION
$query = "SELECT * FROM users WHERE user_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();
$stmt->close();

if (!$user_data) {
    die("User context completely missing.");
}

// --- DYNAMIC NAME BUILDER WITH MIDDLE NAME & SUFFIX ---
if (!empty($user_data['first_name']) && !empty($user_data['last_name'])) {
    $first  = $user_data['first_name'];
    $middle = !empty($user_data['middle_name']) ? ' ' . $user_data['middle_name'] : '';
    $last   = ' ' . $user_data['last_name'];
    $suffix = !empty($user_data['suffix']) ? ' ' . $user_data['suffix'] : '';
    
    $full_name = $first . $middle . $last . $suffix;
} else {
    $full_name = !empty($user_data['username']) ? $user_data['username'] : 'User';
}

$username = !empty($user_data['username']) ? $user_data['username'] : 'user';
$user_handle = "@" . htmlspecialchars($username);

// --- INSTITUTIONAL ID ENFORCEMENT ---
$institutional_id = !empty($user_data['student_id']) ? $user_data['student_id'] : 'GC-XXXXXX';

// --- DYNAMIC ROLE INTEGRATION ---
$user_role = !empty($user_data['role']) ? strtolower($user_data['role']) : 'student';
$is_faculty = in_array($user_role, ['teacher', 'staff', 'faculty']);

$profile_title = $is_faculty ? "Staff Profile" : "Student Profile";
$course = !empty($user_data['course']) ? $user_data['course'] : ($is_faculty ? 'Dept. Administration' : 'BSIT');
$year_level = !empty($user_data['year_level']) ? $user_data['year_level'] : '1';

// Format Year Level cleanly
$year_map = ['1' => '1st Year', '2' => '2nd Year', '3' => '3rd Year', '4' => '4th Year'];
$display_year = $year_map[$year_level] ?? $year_level;

// Dynamic Unread Notifications Badge Count Integration
$has_notified_col = false;
$test_notified = $conn->query("SHOW COLUMNS FROM orders LIKE 'is_notified'");
if ($test_notified && $test_notified->num_rows > 0) { 
    $has_notified_col = true; 
}

if ($has_notified_col) {
    $badge_query = "SELECT COUNT(*) AS unread FROM orders WHERE user_id = ? AND is_notified = 0";
    $stmt_b = $conn->prepare($badge_query);
    $stmt_b->bind_param("i", $user_id);
    $stmt_b->execute();
    $badge_res = $stmt_b->get_result()->fetch_assoc();
    $unread_count = intval($badge_res['unread'] ?? 0);
    $stmt_b->close();
} else {
    $notif_query = "SELECT COUNT(*) as total FROM notifications WHERE user_id = ? AND is_read = 0";
    if ($stmt_n = $conn->prepare($notif_query)) {
        $stmt_n->bind_param("i", $user_id);
        $stmt_n->execute();
        $notif_result = $stmt_n->get_result()->fetch_assoc();
        $unread_count = intval($notif_result['total'] ?? 0);
        $stmt_n->close();
    } else {
        $unread_count = 0;
    }
}

// Persistent Shopping Cart Badge Count Integration
$cart_badge_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
if ($cart_badge_count === 0) {
    $cart_load_query = "SELECT COUNT(id) AS unique_items FROM cart WHERE user_id = ?";
    if ($stmt_load = $conn->prepare($cart_load_query)) {
        $stmt_load->bind_param("i", $user_id);
        $stmt_load->execute();
        $result_load = $stmt_load->get_result()->fetch_assoc();
        $cart_badge_count = intval($result_load['unique_items'] ?? 0);
        $stmt_load->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($profile_title); ?> - Granby Campus Canteen</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    
    <style>
        :root {
            --granby-blue: #0d1b7a;      
            --granby-blue-hover: #081152;
            --granby-yellow: #ffcc00;    
            --bg-canvas: #f4f7fe;        
            --surface: #ffffff;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --danger: #ef4444;
            --success: #10b981;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body {
            background: var(--bg-canvas);
            color: var(--text-main);
            overflow-x: hidden;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }

        html::-webkit-scrollbar,
        body::-webkit-scrollbar,
        .nav-menu::-webkit-scrollbar {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        body { 
            padding-top: 130px; 
            padding-bottom: 60px; 
        }

        /* SYNCED FULL-WIDTH TOP HEADER PANEL */
        header {
            background: var(--granby-blue); height: 75px; display: flex; align-items: center;
            justify-content: space-between; padding: 0 4%; position: fixed; top: 0; left: 0; right: 0;
            z-index: 2000; box-shadow: 0 4px 20px rgba(13, 27, 122, 0.15);
        }

        .header-left { display: flex; align-items: center; gap: 12px; }
        .logo-box { background: var(--granby-yellow); color: var(--granby-blue); width: 38px; height: 38px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
        .brand { color: white; font-size: 1.35rem; font-weight: 800; text-decoration: none; }
        .brand span { color: var(--granby-yellow); }

        .nav-menu { 
            display: flex; 
            list-style: none; 
            gap: 6px; 
            align-items: center; 
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .nav-menu li { display: flex; align-items: center; }
        .nav-menu a { 
            color: rgba(255, 255, 255, 0.85); text-decoration: none; font-size: 0.8rem; font-weight: 600; 
            text-transform: uppercase; padding: 10px 14px; border-radius: 12px; transition: all 0.2s ease;
            display: inline-flex; align-items: center; gap: 6px; position: relative;
        }
        .nav-menu a:hover, .nav-menu a.active { color: var(--granby-yellow); background: rgba(255, 255, 255, 0.1); }

        .notif-link-container { display: flex; align-items: center; gap: 6px; }
        .badge-wrapper { position: relative; display: inline-flex; align-items: center; }
        .notif-badge { 
            background: var(--danger); color: white; font-size: 9px; padding: 2px 6px;
            border-radius: 10px; font-weight: 700; line-height: 1; margin-left: 2px;
            box-shadow: 0 2px 5px rgba(239, 68, 68, 0.3);
        }
        .cart-inline-badge {
            background: var(--granby-yellow);
            color: var(--granby-blue);
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 10px;
            font-weight: 700;
            line-height: 1;
            margin-left: 2px;
        }

        .profile-badge-handle { 
            font-size: 0.8rem; 
            font-weight: 600; 
            color: white; 
            background: rgba(255, 255, 255, 0.12); 
            padding: 6px 14px; 
            border-radius: 20px;
            text-decoration: none;
            text-transform: none !important;
            transition: all 0.2s ease;
        }
        .profile-badge-handle:hover, .profile-badge-handle.active {
            color: var(--granby-blue);
            background: var(--granby-yellow);
        }

        .logout-link { color: rgba(255, 255, 255, 0.7); font-size: 0.8rem; text-transform: uppercase; font-weight: 700; text-decoration: none; margin-left: 5px; transition: color 0.2s; }
        .logout-link:hover { color: var(--granby-yellow); }

        /* RE-STRUCTURED DATA CONTAINERS WITH SHADOW CANVAS BLOCKS */
        .container { max-width: 1100px; margin: 0 auto; padding: 0 2%; width: 100%; }
        
        .back-btn { 
            background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; 
            display: flex; align-items: center; justify-content: center; text-decoration: none; transition: 0.2s ease-in-out; font-size: 1.2rem;
        }
        .back-btn:hover { transform: translateX(-4px); }

        /* GRID SPLIT TO MATCH NOTIFICATIONS LAYOUT PARADIGM */
        .profile-layout-grid { display: grid; grid-template-columns: 1fr; gap: 32px; align-items: start; }
        @media (min-width: 850px) { .profile-layout-grid { grid-template-columns: 1fr 1.85fr; } }

        .profile-master-card { 
            background: var(--surface); 
            border-radius: 24px; 
            box-shadow: 0 10px 25px rgba(13,27,122,0.03); 
            overflow: hidden; 
            border: 1px solid var(--border-color); 
            padding: 32px;
        }

        /* LEFT COLUMN INFO STACK */
        .profile-card-summary { display: flex; gap: 18px; align-items: center; margin-bottom: 30px; }
        .profile-xl-avatar { width: 68px; height: 68px; border-radius: 16px; background: var(--granby-blue); display: flex; align-items: center; justify-content: center; color: var(--granby-yellow); font-size: 1.8rem; border: 1px solid var(--border-color); flex-shrink: 0; }
        .profile-card-summary h3 { font-size: 1.2rem; font-weight: 800; color: var(--granby-blue); line-height: 1.25; }
        .profile-card-summary span { font-size: 0.85rem; color: var(--text-muted); font-weight: 600; }

        .details-section-block { display: flex; flex-direction: column; gap: 16px; margin-bottom: 28px; }
        .details-section-block:last-child { margin-bottom: 0; }
        .details-section-block h4 { font-size: 0.75rem; font-weight: 800; color: var(--granby-blue); text-transform: uppercase; letter-spacing: 0.6px; border-bottom: 1px dashed var(--border-color); padding-bottom: 8px; }
        
        .info-row-item { display: flex; flex-direction: column; gap: 3px; }
        .info-row-item label { font-size: 0.68rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase; }
        .info-row-item span { font-size: 0.9rem; color: var(--text-main); font-weight: 600; }

        /* RIGHT DATA LAYOUT SPLITS */
        .workspace-tabs { display: flex; gap: 20px; border-bottom: 1px solid var(--border-color); margin-bottom: 24px; }
        .tab-link { padding: 10px 4px; text-decoration: none; color: var(--text-muted); font-size: 0.88rem; font-weight: 600; border-bottom: 2px solid transparent; transition: 0.2s; }
        .tab-link.active { color: var(--granby-blue); border-bottom-color: var(--granby-blue); font-weight: 700; }

        .data-section-group { display: flex; flex-direction: column; }
        .data-section-group h4 { font-size: 1rem; font-weight: 800; color: var(--granby-blue); margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        .add-info-link { color: var(--granby-blue); text-decoration: none; font-size: 0.8rem; font-weight: 700; display: flex; align-items: center; gap: 5px; background: rgba(13, 27, 122, 0.05); padding: 6px 12px; border-radius: 8px; transition: 0.2s; cursor: pointer; border: none; outline: none; }
        .add-info-link:hover { color: var(--granby-blue-hover); background: var(--granby-yellow); }

        .data-log-table { width: 100%; border-collapse: collapse; text-align: left; margin-bottom: 30px; }
        .data-log-table th { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); padding: 12px 0; border-bottom: 1px solid var(--border-color); letter-spacing: 0.5px; }
        .data-log-table td { font-size: 0.88rem; font-weight: 500; padding: 16px 0; border-bottom: 1px solid #f1f5f9; color: var(--text-main); }
        .td-highlight { font-weight: 700; color: var(--granby-blue); }

        .metrics-split-row { display: grid; grid-template-columns: 1fr; gap: 24px; }
        .compensation-box { display: flex; flex-direction: column; gap: 16px; }
        .comp-item { border-bottom: 1px solid #f1f5f9; padding-bottom: 14px; }
        .comp-item:last-child { border-bottom: none; padding-bottom: 0; }
        .comp-value { font-size: 0.95rem; font-weight: 700; color: var(--granby-blue); }
        .comp-label { font-size: 0.78rem; color: var(--text-muted); margin-top: 2px; }
        .comp-label strong { color: var(--text-main); }

        .footer-branding { text-align: center; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); letter-spacing: 1.2px; padding: 24px 0; border-top: 1px dashed var(--border-color); margin-top: 40px; }

        /* ==================== ASYNCHRONOUS OVERLAY MODAL SYSTEM ==================== */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(13, 27, 122, 0.4); backdrop-filter: blur(4px);
            z-index: 3000; display: flex; align-items: center; justify-content: center;
            opacity: 0; pointer-events: none; transition: opacity 0.3s ease;
        }
        .modal-overlay.active { opacity: 1; pointer-events: auto; }

        .modal-window {
            background: var(--surface); width: 100%; max-width: 540px;
            border-radius: 24px; box-shadow: 0 20px 50px rgba(13, 27, 122, 0.15);
            border: 1px solid var(--border-color); padding: 30px;
            transform: scale(0.9); transition: transform 0.3s ease;
        }
        .modal-overlay.active .modal-window { transform: scale(1); }

        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; }
        .modal-header h3 { color: var(--granby-blue); font-weight: 800; font-size: 1.3rem; }
        .modal-close-btn { background: none; border: none; font-size: 1.4rem; color: var(--text-muted); cursor: pointer; transition: color 0.2s; }
        .modal-close-btn:hover { color: var(--danger); }

        .modal-input-group { margin-bottom: 18px; }
        .modal-input-group label { display: block; font-size: 0.72rem; font-weight: 800; color: var(--granby-blue); text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px; }
        .modal-input-group input, .modal-input-group select { width: 100%; padding: 12px 14px; border: 1px solid var(--border-color); border-radius: 12px; font-size: 0.9rem; color: var(--text-main); background: #f8fafc; outline: none; transition: all 0.2s; font-weight: 500; }
        .modal-input-group input:focus, .modal-input-group select:focus { border-color: var(--granby-blue); background: #fff; }

        .modal-actions { display: flex; flex-direction: column; gap: 10px; margin-top: 26px; }
        .modal-btn-submit { background: var(--granby-blue); color: white; border: none; padding: 12px; border-radius: 12px; font-weight: 700; font-size: 0.9rem; cursor: pointer; text-transform: uppercase; letter-spacing: 0.5px; transition: background 0.2s; }
        .modal-btn-submit:hover { background: var(--granby-blue-hover); }
        .modal-btn-cancel { background: none; border: none; color: var(--text-muted); font-weight: 700; font-size: 0.85rem; padding: 6px; cursor: pointer; transition: color 0.2s; text-align: center; }
        .modal-btn-cancel:hover { color: var(--danger); }

        .toast-banner { padding: 12px; border-radius: 10px; font-size: 0.82rem; font-weight: 600; margin-bottom: 15px; display: none; align-items: center; gap: 8px; }
        .toast-banner.success { background: #dcfce7; color: #166534; display: flex; }
        .toast-banner.error { background: #fee2e2; color: #991b1b; display: flex; }

        @media (max-width: 768px) {
            header { padding: 0 2%; }
            .nav-menu a { padding: 8px 10px; font-size: 0.75rem; gap: 4px; }
            .profile-badge-handle { padding: 4px 10px; font-size: 0.75rem; }
            .modal-window { margin: 0 15px; padding: 20px; }
        }
    </style>
</head>
<body>

    <header>
        <div class="header-left">
            <div class="logo-box"><i class="bi bi-egg-fried"></i></div>
            <a href="home.php" class="brand">GRANBY <span>COMFOOD</span></a>
        </div>
        <nav aria-label="Main Navigation">
            <ul class="nav-menu">
                <li><a href="home.php" class="<?= $current_page == 'home.php' ? 'active' : '' ?>"><i class="bi bi-house"></i> Home</a></li>
                
                <li>
                    <a href="notifications.php" class="<?= $current_page == 'notifications.php' ? 'active' : '' ?>">
                        <span class="notif-link-container">
                            <i class="bi bi-bell"></i> Notifications
                            <span class="badge-wrapper" id="global-badge-container">
                                <?php if ($unread_count > 0): ?>
                                    <span class="notif-badge" id="global-badge-num"><?= $unread_count ?></span>
                                <?php endif; ?>
                            </span>
                        </span>
                    </a>
                </li>
                
                <li><a href="my_orders.php" class="<?= $current_page == 'my_orders.php' ? 'active' : '' ?>"><i class="bi bi-receipt"></i> My Orders</a></li>
                
                <li>
                    <a href="cart.php" class="<?= $current_page == 'cart.php' ? 'active' : '' ?>">
                        <div class="badge-wrapper" id="header-cart-container" style="display: inline-flex; align-items: center; gap: 5px;">
                            <i class="bi bi-cart"></i> Cart
                            <?php if ($cart_badge_count > 0): ?>
                                <span class="cart-inline-badge" id="header-cart-badge-num"><?= $cart_badge_count ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                </li>
                
                <?php if ($is_admin): ?>
                    <li><a href="manage_users.php"><i class="bi bi-shield-lock"></i> Admin</a></li>
                <?php endif; ?>
                
                <li style="margin-left: 10px; display: flex; align-items: center; gap:10px;">
                    <a href="profile.php" id="nav-profile-handle" class="profile-badge-handle <?= $current_page == 'profile.php' ? 'active' : '' ?>">
                        <i class="" style="font-size:0.9rem;"></i> <?= $user_handle ?>
                    </a>
                    <a href="logout.php" class="logout-link">Logout</a>
                </li>
            </ul>
        </nav>
    </header>

    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <a href="home.php" class="back-btn" title="Back to Home"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">User Profile</h2>
            </div>
        </div>

        <div class="profile-layout-grid">
            
            <div class="profile-master-card">
                <div class="profile-card-summary">
                    <div class="profile-xl-avatar">
                        <i class="bi bi-person-fill"></i>
                    </div>
                    <div>
                        <h3 id="display-full-name"><?php echo htmlspecialchars($full_name); ?></h3>
                        <span>@<?php echo htmlspecialchars($username); ?></span>
                    </div>
                </div>

                <div class="details-section-block">
                    <h4>Identity Definition</h4>
                    <div class="info-row-item">
                        <label>School ID</label>
                        <span id="display-school-id" style="color: var(--granby-blue); font-weight: 700;"><?php echo htmlspecialchars($institutional_id); ?></span>
                    </div>
                    <div class="info-row-item">
                        <label>Account System ID</label>
                        <span>ID-<?php echo htmlspecialchars($user_id); ?></span>
                    </div>
                    <div class="info-row-item">
                        <label>Portal Privilege</label>
                        <span style="text-transform: capitalize;"><?php echo htmlspecialchars($user_role); ?></span>
                    </div>
                </div>

                <div class="details-section-block">
                    <h4>Institutional Context</h4>
                    <div class="info-row-item">
                        <label>SCHOOL LOCATION</label>
                        <span> 265-A Ibayo Silangan, Naic, 4110 Cavite</span>
                    </div>
                </div>
            </div>

            <div class="profile-master-card">
                <div class="workspace-tabs">
                    <a href="profile.php" class="tab-link active">Overview</a>
                    <a href="settings.php" class="tab-link">Settings</a>
                </div>
                
                <div class="data-section-group">
                    <h4>
                        <?php echo $is_faculty ? 'Departmental Information' : 'Academic Track Information'; ?> 
                        <button class="add-info-link" onclick="openProfileModal()"><i class="bi bi-pencil-square"></i> Edit Details</button>
                    </h4>
                    
                    <table class="data-log-table">
                        <thead>
                            <tr>
                                <th><?php echo $is_faculty ? 'Department / Office' : 'Academic Program'; ?></th>
                                <th>Department</th>
                                <th>Campus</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td id="display-course" class="td-highlight"><?php echo htmlspecialchars($course); ?></td>
                                <td><?php echo $is_faculty ? 'Administration' : 'Information Technology'; ?></td>
                                <td>Main Campus Building</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="metrics-split-row">
                    <div class="data-section-group">
                        <h4>Classification</h4>
                        <div class="compensation-box">
                            <div class="comp-item">
                                <div class="comp-value">Enrollment Status</div>
                                <div class="comp-label">Active Registered <?php echo $is_faculty ? 'Faculty/Staff' : 'Student'; ?> Account</div>
                            </div>
                            <?php if (!$is_faculty): ?>
                                <div class="comp-item" id="year-level-display-row">
                                    <div class="comp-value">Year Level</div>
                                    <div class="comp-label">Status: <strong id="display-year-level"><?php echo htmlspecialchars($display_year); ?></strong></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="footer-branding">
                    GRANBY COLLEGES • NAIC, CAVITE 
                </div>
            </div>

        </div>
    </div>

    <!-- ==================== EDIT PROFILE ASYNC MODAL DIALOG ==================== -->
    <div class="modal-overlay" id="profileModalOverlay">
        <div class="modal-window">
            <div class="modal-header">
                <h3>Update Profile Matrix</h3>
                <button class="modal-close-btn" onclick="closeProfileModal()"><i class="bi bi-x-lg"></i></button>
            </div>
            
            <div class="toast-banner" id="modalToast"></div>

            <form id="asyncProfileForm" onsubmit="submitProfileForm(event)">
                <div class="modal-input-group">
                    <label>First Name</label>
                    <input type="text" name="first_name" id="input_first_name" value="<?php echo htmlspecialchars($user_data['first_name'] ?? ''); ?>" required>
                </div>
                
                <div class="modal-input-group">
                    <label>Last Name</label>
                    <input type="text" name="last_name" id="input_last_name" value="<?php echo htmlspecialchars($user_data['last_name'] ?? ''); ?>" required>
                </div>

                <div class="modal-input-group">
                    <label><?php echo $is_faculty ? 'Employee ID Reference' : 'Student ID Reference'; ?></label>
                    <input type="text" name="id_number" id="input_id_number" value="<?php echo htmlspecialchars($user_data['student_id'] ?? ''); ?>" required>
                </div>

                <div class="modal-input-group">
                    <label><?php echo $is_faculty ? 'Assigned Department' : 'Academic Course Program'; ?></label>
                    <select name="course" id="input_course" required>
                        <?php if ($is_faculty): ?>
                            <option value="IT Dept" <?php echo ($course == 'IT Dept') ? 'selected' : ''; ?>>IT/CS Department</option>
                            <option value="Accountancy" <?php echo ($course == 'Accountancy') ? 'selected' : ''; ?>>Accountancy</option>
                            <option value="Criminology" <?php echo ($course == 'Criminology') ? 'selected' : ''; ?>>Criminology</option>
                            <option value="Education" <?php echo ($course == 'Education') ? 'selected' : ''; ?>>Education</option>
                            <option value="Tourism" <?php echo ($course == 'Tourism') ? 'selected' : ''; ?>>Tourism</option>
                            <option value="Business Admin" <?php echo ($course == 'Business Admin') ? 'selected' : ''; ?>>Business Admin</option>
                        <?php else: ?>
                            <option value="BSIT" <?php echo ($course == 'BSIT') ? 'selected' : ''; ?>>BSIT</option>
                            <option value="BSBA" <?php echo ($course == 'BSBA') ? 'selected' : ''; ?>>BSBA</option>
                            <option value="BSCS" <?php echo ($course == 'BSCS') ? 'selected' : ''; ?>>BSCS</option>
                            <option value="BSCRIM" <?php echo ($course == 'BSCRIM') ? 'selected' : ''; ?>>BSCRIM</option>
                            <option value="BSA" <?php echo ($course == 'BSA') ? 'selected' : ''; ?>>BSA</option>
                            <option value="BSTM" <?php echo ($course == 'BSTM') ? 'selected' : ''; ?>>BSTM</option>
                            <option value="BSED" <?php echo ($course == 'BSED') ? 'selected' : ''; ?>>BSED</option>
                        <?php endif; ?>
                    </select>
                </div>

                <?php if (!$is_faculty): ?>
                    <div class="modal-input-group">
                        <label>Year Level Stage</label>
                        <select name="year_level" id="input_year_level">
                            <option value="1" <?php echo ($year_level == '1') ? 'selected' : ''; ?>>1st Year</option>
                            <option value="2" <?php echo ($year_level == '2') ? 'selected' : ''; ?>>2nd Year</option>
                            <option value="3" <?php echo ($year_level == '3') ? 'selected' : ''; ?>>3rd Year</option>
                            <option value="4" <?php echo ($year_level == '4') ? 'selected' : ''; ?>>4th Year</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="modal-actions">
                    <button type="submit" class="modal-btn-submit">Commit Changes</button>
                    <button type="button" class="modal-btn-cancel" onclick="closeProfileModal()">Discard</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Modal Window Visibility Logic
        function openProfileModal() {
            document.getElementById('profileModalOverlay').classList.add('active');
        }

        function closeProfileModal() {
            document.getElementById('profileModalOverlay').classList.remove('active');
            const toast = document.getElementById('modalToast');
            toast.className = 'toast-banner';
            toast.style.display = 'none';
        }

        // Asynchronous Form Processing Architecture
        function submitProfileForm(event) {
            event.preventDefault();
            const form = document.getElementById('asyncProfileForm');
            const formData = new FormData(form);
            const toast = document.getElementById('modalToast');

            fetch('profile.php?action=update_profile', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(res => {
                if(res.success) {
                    toast.className = 'toast-banner success';
                    toast.innerHTML = `<i class="bi bi-check-circle-fill"></i> ${res.message}`;
                    toast.style.display = 'flex';

                    // Dynamically patch DOM structures immediately without page reload
                    document.getElementById('display-full-name').innerText = res.data.full_name;
                    document.getElementById('display-school-id').innerText = res.data.student_id;
                    document.getElementById('display-course').innerText = res.data.course;
                    
                    const yearElement = document.getElementById('display-year-level');
                    if(yearElement) {
                        yearElement.innerText = res.data.year_level;
                    }

                    // Auto-collapse dialogue window after brief validation window
                    setTimeout(closeProfileModal, 1500);
                } else {
                    toast.className = 'toast-banner error';
                    toast.innerHTML = `<i class="bi bi-exclamation-circle-fill"></i> ${res.message}`;
                    toast.style.display = 'flex';
                }
            })
            .catch(err => {
                toast.className = 'toast-banner error';
                toast.innerHTML = `<i class="bi bi-exclamation-circle-fill"></i> Connectivity or tracking payload anomaly encountered.`;
                toast.style.display = 'flex';
            });
        }

        // Real-Time Notification Badge Polling
        function pollHeaderBadge() {
            fetch('notifications.php?ajax_poll=1')
            .then(response => response.json())
            .then(data => {
                if(data.error) return;
                const badgeContainer = document.getElementById('global-badge-container');
                if (data.has_unreads && data.unread_count > 0) {
                    const currentBadge = document.getElementById('global-badge-num');
                    if (!currentBadge) {
                        badgeContainer.innerHTML = `<span class="notif-badge" id="global-badge-num">${data.unread_count}</span>`;
                    } else if (parseInt(currentBadge.innerText) !== data.unread_count) {
                        currentBadge.innerText = data.unread_count;
                    }
                } else {
                    badgeContainer.innerHTML = '';
                }
            })
            .catch(error => console.error("Badge sync mismatch:", error));
        }

        document.addEventListener("DOMContentLoaded", () => {
            setInterval(pollHeaderBadge, 5000);
            
            // Allow closing modal window by clicking outside its wrapper card
            document.getElementById('profileModalOverlay').addEventListener('click', function(e) {
                if(e.target === this) closeProfileModal();
            });
        });
    </script>
</body>
</html>