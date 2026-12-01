<?php
session_start();

// 1. DATABASE CONFIGURATION - Synced to Port 3306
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

// 3. SECURE PREFERENCE UPDATE
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $order_updates = isset($_POST['order_updates']) ? 1 : 0;
    $promo_alerts = isset($_POST['promo_alerts']) ? 1 : 0;

    $update = "UPDATE users SET order_notifications = ?, promo_notifications = ? WHERE user_id = ?";
    $stmt = $conn->prepare($update);
    $stmt->bind_param("iii", $order_updates, $promo_alerts, $user_id);

    if ($stmt->execute()) {
        $message = "Preferences updated successfully!";
        $message_type = "success";
    } else {
        $message = "Failed to update settings.";
        $message_type = "error";
    }
    $stmt->close();
}

// 4. SECURE DATA FETCHING
$query = "SELECT username, role, order_notifications, promo_notifications FROM users WHERE user_id = ?";
$stmt = $conn->prepare($query);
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

$order_check = !empty($user['order_notifications']) ? 'checked' : '';
$promo_check = !empty($user['promo_notifications']) ? 'checked' : '';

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
    <title>Portal Settings - Granby Campus Canteen</title>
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
            --light-gray: #f8fafc;
            --danger: #ef4444;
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
        .nav-menu a { 
            color: rgba(255, 255, 255, 0.85); text-decoration: none; font-size: 0.8rem; font-weight: 600; 
            text-transform: uppercase; padding: 10px 14px; border-radius: 12px; transition: all 0.2s ease;
            display: inline-flex; align-items: center; gap: 6px;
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

        .form-max-boundary { max-width: 650px; margin: 0; }
        
        .toggle-group { 
            background: var(--light-gray); border: 1px solid var(--border-color); border-radius: 16px; 
            padding: 20px 24px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;
        }
        .toggle-info h4 { color: var(--text-main); margin-bottom: 4px; font-weight: 700; font-size: 1rem; }
        .toggle-info p { color: var(--text-muted); font-size: 0.85rem; }
        
        .switch { position: relative; width: 54px; height: 28px; display: inline-block; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background: #cbd5e1; transition: .3s; border-radius: 34px; }
        .slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 4px; bottom: 4px; background: white; transition: .3s; border-radius: 50%; }
        
        input:checked + .slider { background: var(--granby-blue); }
        input:checked + .slider:before { transform: translateX(26px); }
        
        .alert-msg { padding: 16px; border-radius: 14px; margin-bottom: 24px; font-weight: 600; font-size: 0.88rem; display: flex; align-items: center; gap: 10px; border: 1px solid transparent; }
        .alert-msg.success { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .alert-msg.error { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        
        .btn-primary { display: inline-block; background: var(--granby-blue); color: #fff; padding: 14px 32px; border: none; border-radius: 12px; font-weight: 700; font-size: 0.9rem; cursor: pointer; transition: all 0.2s ease; text-transform: uppercase; letter-spacing: 0.5px; margin-top: 10px; }
        .btn-primary:hover { background: var(--granby-blue-hover); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(13,27,122,0.2); }
        
        .security-anchor-row { margin-top: 35px; padding-top: 25px; border-top: 1px solid var(--border-color); }
        .security-btn { display: inline-flex; align-items: center; gap: 8px; color: var(--granby-blue); text-decoration: none; font-weight: 700; font-size: 0.88rem; transition: color 0.2s; }
        .security-btn:hover { text-decoration: underline; }

        .footer-branding { text-align: center; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); letter-spacing: 1.2px; padding: 24px 0; border-top: 1px dashed var(--border-color); margin-top: 40px; }

        @media (max-width: 850px) {
            body { padding-top: 100px; }
            header { padding: 0 2%; }
            .nav-menu a { padding: 8px 10px; font-size: 0.75rem; gap: 4px; }
            .profile-badge-handle { padding: 4px 10px; font-size: 0.75rem; }
            .settings-master-card { padding: 24px; }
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
                <a href="profile.php" class="back-btn" title="Back to Profile"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Portal Settings</h2>
            </div>
            <div style="font-size: 0.82rem; font-weight: 700; color: var(--granby-blue); background: rgba(13, 27, 122, 0.05); padding: 6px 14px; border-radius: 10px; text-transform: uppercase;">
                <i class="bi bi-shield-shaded"></i> <?php echo $is_faculty ? 'Faculty Node' : 'Student Node'; ?>
            </div>
        </div>

        <div class="settings-master-card">
            <div class="workspace-tabs">
                <a href="profile.php" class="tab-link">Overview</a>
                <a href="settings.php" class="tab-link active">Settings</a>
            </div>
            
            <div class="form-max-boundary">
                <?php if (!empty($message)): ?>
                    <div class="alert-msg <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
                        <i class="bi <?php echo $message_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill'; ?>"></i>
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="toggle-group">
                        <div class="toggle-info">
                            <h4>Order Status Updates</h4>
                            <p>Receive alerts when your orders are updated.</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" name="order_updates" <?php echo $order_check; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="toggle-group">
                        <div class="toggle-info">
                            <h4>Canteen Promotions</h4>
                            <p>Get notified about promos and special meal offers.</p>
                        </div>
                        <label class="switch">
                            <input type="checkbox" name="promo_alerts" <?php echo $promo_check; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>
                    
                    <button type="submit" class="btn-primary">Update Preferences</button>
                </form>

                <div class="security-anchor-row">
                    <a href="change_password.php" class="security-btn">
                        <i class="bi bi-lock-fill"></i> Need to update login credentials? Change Password &rarr;
                    </a>
                </div>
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