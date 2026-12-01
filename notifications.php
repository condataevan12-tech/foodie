<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

$db_host = "localhost";
$db_port = 3306; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    if (isset($_GET['ajax_poll'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => true, 'message' => 'Database offline']);
        exit();
    }
    die("Connection failed: " . $conn->connect_error);
}

if (!isset($_SESSION['user_id'])) {
    if (isset($_GET['ajax_poll'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => true, 'message' => 'Unauthenticated']);
        exit();
    }
    header("Location: login.php");
    exit();
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$user_handle = "@" . htmlspecialchars($_SESSION['username'] ?? 'User'); 
$current_page = basename($_SERVER['PHP_SELF']);

// --- SYSTEM NOTIFICATION BADGE COUNTER CHECKING ---
$has_notified_col = false;
$test_notified = $conn->query("SHOW COLUMNS FROM orders LIKE 'is_notified'");
if ($test_notified && $test_notified->num_rows > 0) { $has_notified_col = true; }

// --- PERSISTENT CART BADGE QUANTITY CALCULATION ---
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

// --- POST ACTION HANDLERS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'read_all' && $has_notified_col) {
        $stmt_ra = $conn->prepare("UPDATE orders SET is_notified = 1 WHERE user_id = ? AND is_notified = 0");
        $stmt_ra->bind_param("i", $user_id);
        $stmt_ra->execute();
        $stmt_ra->close();
    } elseif ($_POST['action'] === 'delete_item' && isset($_POST['order_id'])) {
        $delete_order_id = intval($_POST['order_id']);
        $stmt_di = $conn->prepare("DELETE FROM orders WHERE id = ? AND user_id = ?");
        $stmt_di->bind_param("ii", $delete_order_id, $user_id);
        $stmt_di->execute();
        $stmt_di->close();
    }
    header("Location: notifications.php");
    exit();
}

$unread_count = 0;
if ($has_notified_col) {
    $badge_query = "SELECT COUNT(*) AS unread FROM orders WHERE user_id = ? AND is_notified = 0";
    $stmt_b = $conn->prepare($badge_query);
    $stmt_b->bind_param("i", $user_id);
    $stmt_b->execute();
    $badge_res = $stmt_b->get_result()->fetch_assoc();
    $unread_count = intval($badge_res['unread'] ?? 0);
    $stmt_b->close();
}

// Intercept real-time AJAX requests
if (isset($_GET['ajax_poll'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'error' => false,
        'has_unreads' => ($unread_count > 0),
        'unread_count' => $unread_count
    ]);
    exit();
}

// FIXED: Database target field cleanly mapped to structural schema element 'total_price'
$query = "SELECT 
            id AS reference_order_id, 
            total_price AS grand_total_bill,
            status,
            order_date AS timestamp_date
          FROM orders  
          WHERE user_id = ? 
          ORDER BY order_date DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

// Automatically mark notification badges cleared after current data streams render clean outputs
if ($has_notified_col && $unread_count > 0) {
    $update_notif = $conn->prepare("UPDATE orders SET is_notified = 1 WHERE user_id = ? AND is_notified = 0");
    $update_notif->bind_param("i", $user_id);
    $update_notif->execute();
    $update_notif->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Notifications - Granby Campus Canteen</title>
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
            --danger: #ef4444;
            --border-color: #e2e8f0;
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
        .nav-menu li {
            display: flex;
            align-items: center;
        }
        .nav-menu a { 
            color: rgba(255, 255, 255, 0.85); text-decoration: none; font-size: 0.8rem; font-weight: 600; 
            text-transform: uppercase; padding: 10px 14px; border-radius: 12px; transition: all 0.2s ease;
            display: inline-flex; align-items: center; gap: 6px; position: relative;
        }
        .nav-menu a:hover, .nav-menu a.active { color: var(--granby-yellow); background: rgba(255, 255, 255, 0.1); }

        .notif-link-container { display: flex; align-items: center; gap: 6px; }
        .badge-wrapper { position: relative; display: inline-flex; align-items: center; }
        .notif-badge { 
            background: var(--danger); 
            color: white; 
            font-size: 9px; 
            padding: 2px 6px; 
            border-radius: 10px; 
            font-weight: 700; 
            line-height: 1;
            margin-left: 2px;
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

        .logout-link { color: rgba(255, 255, 255, 0.7); font-size: 0.8rem; text-transform: uppercase; font-weight: 700; text-decoration: none; margin-left: 5px; }
        .logout-link:hover { color: var(--granby-yellow); }

        .container { max-width: 850px; margin: 0 auto; padding: 0 2%; width: 100%; }
        .back-btn { background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; display: flex; align-items: center; justify-content: center; text-decoration: none; font-size: 1.2rem; }

        .orders-card-box { background: var(--surface); border-radius: 24px; box-shadow: 0 10px 25px rgba(13,27,122,0.03); overflow: hidden; border: 1px solid var(--border-color); width: 100%; }
        .order-item { padding: 24px; border-bottom: 1px solid rgba(0, 0, 0, 0.04); display: flex; align-items: center; gap: 20px; position: relative; }
        .order-item:last-child { border-bottom: none; }
        
        .item-visual-frame { width: 52px; height: 52px; border-radius: 14px; overflow: hidden; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
        
        .icon-box { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; border-radius: 14px; }
        .status-pending { background: #fff7ed; color: #ea580c; }
        .status-preparing { background: #e0f2fe; color: #2563eb; }
        .status-ready { background: #f0fdf4; color: #16a34a; }
        .status-completed { background: #f1f5f9; color: var(--text-muted); }

        .status-badge { 
            display: inline-block;
            min-width: 110px;
            text-align: center;
            padding: 6px 14px; 
            border-radius: 20px; 
            font-size: 0.72rem; 
            font-weight: 700; 
            text-transform: uppercase;
        }
        .status-badge.status-pending { background: #fff7ed; color: #ea580c; }
        .status-badge.status-preparing { background: #e0f2fe; color: #2563eb; }
        .status-badge.status-ready { background: #f0fdf4; color: #16a34a; }
        .status-badge.status-completed { background: #f1f5f9; color: var(--text-muted); }

        .msg-body { flex-grow: 1; min-width: 0; } 
        .msg-text { font-weight: 600; font-size: 0.98rem; color: #334155; margin-bottom: 4px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .msg-sub { font-size: 0.82rem; color: var(--text-muted); font-weight: 500; }
        .btn-home { background: var(--granby-blue); color: white; padding: 12px 32px; border-radius: 14px; text-decoration: none; font-weight: 600; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 8px; }

        .action-utilities-bar { display: flex; align-items: center; justify-content: flex-end; margin-bottom: 15px; padding: 0 5px; }
        .utility-btn-link { background: none; border: none; color: var(--granby-blue); font-size: 0.85rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; font-family: 'Poppins', sans-serif; }
        .utility-btn-link:hover { text-decoration: underline; }

        .item-action-block { flex-shrink: 0; display: flex; align-items: center; gap: 15px; justify-content: flex-end; }
        .row-delete-btn { background: none; border: none; color: var(--text-muted); font-size: 1.15rem; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; padding: 5px; transition: color 0.2s ease; }
        .row-delete-btn:hover { color: var(--danger); }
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
                    <a href="profile.php" class="profile-badge-handle <?= $current_page == 'profile.php' ? 'active' : '' ?>">
                        <i class="" style="font-size:0.9rem;"></i> <?= $user_handle ?>
                    </a>
                    <a href="logout.php" class="logout-link">Logout</a>
                </li>
            </ul>
        </nav>
    </header>

    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 35px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <a href="home.php" class="back-btn"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Your Notifications</h2>
            </div>
        </div>

        <?php if ($result && $result->num_rows > 0): ?>
            <div class="action-utilities-bar">
                <form action="notifications.php" method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="read_all">
                    <button type="submit" class="utility-btn-link">
                        <i class="bi bi-check2-all"></i> Mark all as read
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <div class="orders-card-box">
            <?php if ($result && $result->num_rows > 0): ?>
                <?php while($row = $result->fetch_assoc()): 
                    $status = strtolower(trim($row['status']));
                    $formatted_total = number_format($row['grand_total_bill'], 2);
                    
                    if ($status === 'preparing') {
                        $box_class = "status-preparing"; $icon = "bi-fire";
                        $notif_title = "Your order is being prepared!";
                        $notif_desc = "The kitchen staff started preparing your food items. Total amount: ₱" . $formatted_total;
                    } elseif ($status === 'ready for pickup' || $status === 'ready') {
                        $box_class = "status-ready"; $icon = "bi-check2-circle";
                        $notif_title = "Order Ready for Pickup!";
                        $notif_desc = "Head over to the canteen counter to claim your hot fresh food.";
                    } elseif ($status === 'completed') {
                        $box_class = "status-completed"; $icon = "bi-archive";
                        $notif_title = "Order Fulfilled";
                        $notif_desc = "Thank you for dining with us! Order completed successfully.";
                    } else {
                        $box_class = "status-pending"; $icon = "bi-clock-history";
                        $notif_title = "Order Received";
                        $notif_desc = "Waiting for canteen staff confirmation. Total amount: ₱" . $formatted_total;
                    }
                ?>
                    <div class="order-item">
                        <div class="item-visual-frame">
                            <div class="icon-box <?= $box_class ?>"><i class="bi <?= $icon ?>"></i></div>
                        </div>
                        
                        <div class="msg-body">
                            <div class="msg-text" style="color: var(--granby-blue); font-weight: 700;"><?= htmlspecialchars($notif_title); ?></div>
                            <div class="msg-sub" style="margin-bottom: 4px; color: #475569; font-size: 0.88rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                <?= htmlspecialchars($notif_desc); ?>
                            </div>
                            <div class="msg-sub">
                                Ticket: <strong>#<?= htmlspecialchars($row['reference_order_id']); ?></strong> | 
                                Updates: <?= date('M d, h:i A', strtotime($row['timestamp_date'])); ?>
                            </div>
                        </div>
                        
                        <div class="item-action-block">
                            <span class="status-badge <?= $box_class ?>">
                                <?= htmlspecialchars($row['status']) ?>
                            </span>
                            <form action="notifications.php" method="POST" style="display: inline;" onsubmit="return confirm('Delete this notification entry?');">
                                <input type="hidden" name="action" value="delete_item">
                                <input type="hidden" name="order_id" value="<?= htmlspecialchars($row['reference_order_id']); ?>">
                                <button type="submit" class="row-delete-btn" title="Delete Notification">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="padding: 80px 20px; width: 100%; text-align: center; color: var(--text-muted);">
                    <i class="bi bi-bell-slash" style="font-size: 3.5rem; display: block; margin-bottom: 15px; color: #cbd5e1;"></i>
                    <h2 style="font-weight: 700; font-size: 1.4rem; color: #64748b; margin-bottom: 5px;">No Notifications Yet</h2>
                    We'll let you know when your order status changes!
                    <br><br>
                    <a href="home.php" class="btn-home"><i class="bi bi-arrow-left"></i> Back to Home</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    function pollHeaderBadgeAndContent() {
        fetch('notifications.php?ajax_poll=1')
        .then(response => response.json())
        .then(data => {
            if(data.error) return;
            const badgeContainer = document.getElementById('global-badge-container');
            
            if (data.has_unreads && data.unread_count > 0) {
                const currentBadge = document.getElementById('global-badge-num');
                if (!currentBadge || parseInt(currentBadge.innerText) !== data.unread_count) {
                    badgeContainer.innerHTML = `<span class="notif-badge" id="global-badge-num">${data.unread_count}</span>`;
                    location.reload();
                }
            } else {
                if(document.getElementById('global-badge-num')) {
                    badgeContainer.innerHTML = '';
                }
            }
        })
        .catch(error => console.error("Badge sync mismatch:", error));
    }
    setInterval(pollHeaderBadgeAndContent, 5000);
    </script>
</body>
</html>