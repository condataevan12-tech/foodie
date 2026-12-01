<?php
session_start();

// 1. DB CONNECTION (Port 3306)
$db_host = "localhost";
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 
$db_port = 3306; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 2. CHECK LOGIN
if (!isset($_SESSION['user_id'])) { 
    header("Location: login.php"); 
    exit(); 
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$current_page = basename($_SERVER['PHP_SELF']);
$message = "";
$message_type = "";

// 3. SECURE DATA FETCHING
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    die("User context completely missing.");
}

$username = $user['username'] ?? 'user';
$user_handle = "@" . htmlspecialchars($username);
$user_role = strtolower($user['role'] ?? 'student');
$is_faculty = in_array($user_role, ['teacher', 'staff', 'faculty']);

// 4. UPDATE LOGIC
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name'] ?? '');
    $id_number  = trim($_POST['id_number'] ?? '');
    $course     = trim($_POST['course'] ?? '');
    
    if (!$is_faculty) {
        $year_level = trim($_POST['year_level'] ?? '1st Year');
    } else {
        $year_level = "Faculty";
    }

    if (empty($first_name) || empty($last_name) || empty($id_number) || empty($course)) {
        $message = "All core profile fields are required.";
        $message_type = "error";
    } else {
        $stmt = $conn->prepare("UPDATE users SET first_name=?, last_name=?, student_id=?, course=?, year_level=? WHERE user_id=?");
        $stmt->bind_param("sssssi", $first_name, $last_name, $id_number, $course, $year_level, $user_id);
        
        if ($stmt->execute()) {
            $message = "Profile updated successfully!";
            $message_type = "success";
            
            $user['first_name'] = $first_name;
            $user['last_name'] = $last_name;
            $user['student_id'] = $id_number;
            $user['course'] = $course;
            $user['year_level'] = $year_level;
        } else {
            $message = "Error updating profile: " . $conn->error;
            $message_type = "error";
        }
        $stmt->close();
    }
}

// 5. BADGE REAL-TIME MANAGEMENT LOGIC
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
    <title>Edit Profile - Granby Campus Canteen</title>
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
            --border-focus: #0d1b7a;
            --danger: #ef4444;
            --light-gray: #f8fafc;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body { 
            background-color: var(--bg-canvas); 
            color: var(--text-main);
            overflow-x: hidden;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar { display: none !important; }

        body { 
            padding-top: 130px; 
            padding-bottom: 60px; 
        }

        header {
            background: var(--granby-blue); height: 75px; display: flex; align-items: center;
            justify-content: space-between; padding: 0 4%; position: fixed; top: 0; left: 0; right: 0;
            z-index: 2000; box-shadow: 0 4px 20px rgba(13, 27, 122, 0.15);
        }

        .header-left { display: flex; align-items: center; gap: 12px; }
        .logo-box { background: var(--granby-yellow); color: var(--granby-blue); width: 38px; height: 38px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
        .brand { color: white; font-size: 1.35rem; font-weight: 800; text-decoration: none; }
        .brand span { color: var(--granby-yellow); }

        .nav-menu { display: flex; list-style: none; gap: 6px; align-items: center; }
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
            background: var(--granby-yellow); color: var(--granby-blue); font-size: 10px;
            padding: 2px 6px; border-radius: 10px; font-weight: 700; line-height: 1; margin-left: 2px;
        }

        .profile-badge-handle { 
            font-size: 0.8rem; font-weight: 600; color: white; background: rgba(255, 255, 255, 0.12); 
            padding: 6px 14px; border-radius: 20px; text-decoration: none; text-transform: none !important; transition: all 0.2s ease;
        }
        .profile-badge-handle:hover, .profile-badge-handle.active { color: var(--granby-blue); background: var(--granby-yellow); }
        .logout-link { color: rgba(255, 255, 255, 0.7); font-size: 0.8rem; text-transform: uppercase; font-weight: 700; text-decoration: none; margin-left: 5px; transition: color 0.2s; }
        .logout-link:hover { color: var(--granby-yellow); }

        /* SYNCED BOX SIZE SPECIFICATION - 1100PX MAX WIDTH */
        .container { max-width: 1100px; margin: 0 auto; padding: 0 2%; width: 100%; }
        
        .back-btn { 
            background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; 
            display: flex; align-items: center; justify-content: center; text-decoration: none; transition: 0.2s ease-in-out; font-size: 1.2rem;
        }
        .back-btn:hover { transform: translateX(-4px); }

        .settings-master-card { 
            background: var(--surface); border-radius: 24px; box-shadow: 0 10px 25px rgba(13,27,122,0.03); 
            overflow: hidden; border: 1px solid var(--border-color); padding: 32px;
        }

        .workspace-tabs { display: flex; gap: 20px; border-bottom: 1px solid var(--border-color); margin-bottom: 30px; }
        .tab-link { padding: 10px 4px; text-decoration: none; color: var(--text-muted); font-size: 0.88rem; font-weight: 600; border-bottom: 2px solid transparent; transition: 0.2s; }
        .tab-link.active { color: var(--granby-blue); border-bottom-color: var(--granby-blue); font-weight: 700; }

        .form-grid-two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
        }
        
        .input-group { margin-bottom: 24px; position: relative; }
        .input-group label { 
            display: block; 
            font-size: 0.75rem; 
            font-weight: 800; 
            color: var(--granby-blue); 
            text-transform: uppercase; 
            margin-bottom: 8px; 
            letter-spacing: 0.6px; 
        }
        
        .input-group input, .input-group select { 
            width: 100%; 
            padding: 13px 16px; 
            border: 1.5px solid #cbd5e1; 
            border-radius: 10px; 
            font-size: 0.92rem; 
            color: #0f172a; 
            background: #ffffff; 
            outline: none; 
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 500;
        }
        
        .input-group input:hover, .input-group select:hover {
            border-color: #94a3b8;
        }
        
        .input-group input:focus, .input-group select:focus { 
            border-color: var(--border-focus); 
            background: #ffffff; 
            box-shadow: 0 0 0 4px rgba(13, 27, 122, 0.12);
        }
        
        .alert-msg { padding: 16px; border-radius: 14px; margin-bottom: 24px; font-weight: 600; font-size: 0.88rem; display: flex; align-items: center; gap: 10px; border: 1px solid transparent; }
        .alert-msg.success { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .alert-msg.error { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        
        .action-button-row { display: flex; flex-direction: column; gap: 12px; margin-top: 35px; }
        .btn-primary { display: block; width: 100%; background: var(--granby-blue); color: #fff; padding: 14px; border: none; border-radius: 12px; font-weight: 700; font-size: 0.9rem; cursor: pointer; transition: all 0.2s ease; text-transform: uppercase; letter-spacing: 0.5px; }
        .btn-primary:hover { background: var(--granby-blue-hover); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(13,27,122,0.2); }
        .btn-discard { display: block; text-align: center; color: var(--text-muted); text-decoration: none; font-weight: 700; font-size: 0.85rem; padding: 8px 0; transition: color 0.2s; }
        .btn-discard:hover { color: var(--danger); }
        
        .footer-branding { text-align: center; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); letter-spacing: 1.2px; padding: 24px 0; border-top: 1px dashed var(--border-color); margin-top: 40px; }

        @media (max-width: 850px) {
            body { padding-top: 100px; }
            header { padding: 0 2%; }
            .nav-menu a { padding: 8px 10px; font-size: 0.75rem; gap: 4px; }
            .profile-badge-handle { padding: 4px 10px; font-size: 0.75rem; }
            .settings-master-card { padding: 32px; }
            .form-grid-two-col { grid-template-columns: 1fr; gap: 0; }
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
                    <a href="profile.php" class="profile-badge-handle active">
                        <i class="bi bi-person-circle" style="font-size:0.9rem;"></i> <?= $user_handle ?>
                    </a>
                    <a href="logout.php" class="logout-link">Logout</a>
                </li>
            </ul>
        </nav>
    </header>

    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <a href="settings.php" class="back-btn" title="Back to Settings"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Edit Profile</h2>
            </div>
            <div style="font-size: 0.82rem; font-weight: 700; color: var(--granby-blue); background: rgba(13, 27, 122, 0.05); padding: 6px 14px; border-radius: 10px; text-transform: uppercase;">
                <i class="bi bi-shield-shaded"></i> <?php echo $is_faculty ? 'Faculty ' : 'Student '; ?>
            </div>
        </div>

        <div class="settings-master-card">
            <div class="workspace-tabs">
                <a href="profile.php" class="tab-link">Overview</a>
                <a href="settings.php" class="tab-link active">Settings</a>
            </div>
            
            <div>
                <?php if (!empty($message)): ?>
                    <div class="alert-msg <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
                        <i class="bi <?php echo $message_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="form-grid-two-col">
                        <div class="input-group">
                            <label>First Name</label>
                            <input type="text" name="first_name" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
                        </div>
                        
                        <div class="input-group">
                            <label>Last Name</label>
                            <input type="text" name="last_name" value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required>
                        </div>
                    </div>

                    <div class="input-group">
                        <label><?php echo $is_faculty ? 'Employee ID Reference' : 'Student ID Reference'; ?></label>
                        <input type="text" name="id_number" value="<?php echo htmlspecialchars($user['student_id'] ?? ''); ?>" required>
                    </div>

                    <div class="input-group">
                        <label><?php echo $is_faculty ? 'Assigned Department' : 'Academic Course Program'; ?></label>
                        <?php if ($is_faculty): ?>
                            <select name="course" required>
                                <option value="IT Dept" <?php echo (($user['course'] ?? '') == 'IT Dept') ? 'selected' : ''; ?>>IT/CS Department</option>
                                <option value="Accountancy" <?php echo (($user['course'] ?? '') == 'Accountancy') ? 'selected' : ''; ?>>Accountancy</option>
                                <option value="Criminology" <?php echo (($user['course'] ?? '') == 'Criminology') ? 'selected' : ''; ?>>Criminology</option>
                                <option value="Education" <?php echo (($user['course'] ?? '') == 'Education') ? 'selected' : ''; ?>>Education</option>
                                <option value="Tourism" <?php echo (($user['course'] ?? '') == 'Tourism') ? 'selected' : ''; ?>>Tourism</option>
                                <option value="Business Admin" <?php echo (($user['course'] ?? '') == 'Business Admin') ? 'selected' : ''; ?>>Business Admin</option>
                            </select>
                        <?php else: ?>
                            <select name="course" required>
                                <option value="BSIT" <?php echo (($user['course'] ?? '') == 'BSIT') ? 'selected' : ''; ?>>BSIT</option>
                                <option value="BSBA" <?php echo (($user['course'] ?? '') == 'BSBA') ? 'selected' : ''; ?>>BSBA</option>
                                <option value="BSCS" <?php echo (($user['course'] ?? '') == 'BSCS') ? 'selected' : ''; ?>>BSCS</option>
                                <option value="BSCRIM" <?php echo (($user['course'] ?? '') == 'BSCRIM') ? 'selected' : ''; ?>>BSCRIM</option>
                                <option value="BSA" <?php echo (($user['course'] ?? '') == 'BSA') ? 'selected' : ''; ?>>BSA</option>
                                <option value="BSTM" <?php echo (($user['course'] ?? '') == 'BSTM') ? 'selected' : ''; ?>>BSTM</option>
                                <option value="BSED" <?php echo (($user['course'] ?? '') == 'BSED') ? 'selected' : ''; ?>>BSED</option>
                            </select>
                        <?php endif; ?>
                    </div>

                    <?php if (!$is_faculty): ?>
                        <div class="input-group">
                            <label>Year Level Stage</label>
                            <select name="year_level">
                                <option value="1st Year" <?php echo ($user['year_level'] ?? '1st Year') == '1st Year' ? 'selected' : ''; ?>>1st Year</option>
                                <option value="2nd Year" <?php echo ($user['year_level'] ?? '') == '2nd Year' ? 'selected' : ''; ?>>2nd Year</option>
                                <option value="3rd Year" <?php echo ($user['year_level'] ?? '') == '3rd Year' ? 'selected' : ''; ?>>3rd Year</option>
                                <option value="4th Year" <?php echo ($user['year_level'] ?? '') == '4th Year' ? 'selected' : ''; ?>>4th Year</option>
                            </select>
                        </div>
                    <?php endif; ?>
                    
                    <div class="action-button-row">
                        <button type="submit" class="btn-primary">Save Profile Configuration</button>
                        <a href="settings.php" class="btn-discard">Cancel Updates</a>
                    </div>
                </form>
            </div>

            <div class="footer-branding">
                GRANBY COLLEGES • NAIC, CAVITE • COMFOOD SYSTEM INTEGRATION
            </div>
        </div>
    </div>

    <script>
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
        });
    </script>
</body>
</html>