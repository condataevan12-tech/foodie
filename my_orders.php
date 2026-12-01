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

-
$total_spend = 0.00;
$spend_query = "SELECT SUM(total_price) AS total_spend FROM orders WHERE user_id = ? AND LOWER(status) = 'completed'";
if ($stmt_spend = $conn->prepare($spend_query)) {
    $stmt_spend->bind_param("i", $user_id);
    $stmt_spend->execute();
    $spend_res = $stmt_spend->get_result()->fetch_assoc();
    $total_spend = floatval($spend_res['total_spend'] ?? 0.00);
    $stmt_spend->close();
}

// --- INTERCEPT POLL ---
if (isset($_GET['ajax_poll'])) {
    header('Content-Type: application/json');
    
    $status_query = "SELECT id, status FROM orders WHERE user_id = ? ORDER BY order_date DESC";
    $stmt_s = $conn->prepare($status_query);
    $stmt_s->bind_param("i", $user_id);
    $stmt_s->execute();
    $status_res = $stmt_s->get_result();
    
    $live_orders = [];
    while ($row_s = $status_res->fetch_assoc()) {
        $live_orders[] = [
            'order_id' => intval($row_s['id']),
            'status' => trim($row_s['status'])
        ];
    }
    $stmt_s->close();
    $conn->close();

    echo json_encode([
        'error' => false,
        'has_unreads' => ($unread_count > 0),
        'unread_count' => $unread_count,
        'orders' => $live_orders 
    ]);
    exit();
}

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>My Orders - Granby Campus Canteen</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { 
            --granby-blue: #0d1b7a; 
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
        .order-item { padding: 24px; border-bottom: 1px solid rgba(0, 0, 0, 0.04); display: flex; align-items: center; gap: 20px; position: relative; transition: opacity 0.2s ease, display 0.2s ease; }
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

        .filter-tabs-container {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 10px;
        }
        .filter-tab {
            background: transparent;
            border: none;
            padding: 8px 16px;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-muted);
            cursor: pointer;
            border-radius: 10px;
            transition: all 0.2s ease;
        }
        .filter-tab:hover {
            color: var(--granby-blue);
            background: rgba(13, 27, 122, 0.05);
        }
        .filter-tab.active {
            background: var(--granby-blue);
            color: white;
        }

        /* --- STYLE ADDITION: TOTAL SPEND STATS CARD --- */
        .spend-stats-card {
            background: var(--surface);
            border-radius: 20px;
            border: 1px solid var(--border-color);
            padding: 16px 24px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 15px rgba(13,27,122,0.02);
        }
        .spend-meta h4 { font-size: 0.82rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        .spend-meta p { font-size: 1.6rem; font-weight: 800; color: var(--granby-blue); margin-top: 2px; }
        .spend-icon-frame { background: #f0fdf4; color: #16a34a; width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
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
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <a href="home.php" class="back-btn"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Your Order Summary</h2>
            </div>
        </div>

        <!-- FILTER TAB TOGGLES -->
        <div class="filter-tabs-container">
            <button class="filter-tab active" data-filter="all">All Orders</button>
            <button class="filter-tab" data-filter="active">Active Meals</button>
            <button class="filter-tab" data-filter="completed">Past History</button>
        </div>

        <!-- --- NEW COMPONENT INTEGRATION: LIFETIME TOTAL SPEND CARD --- -->
        <div class="spend-stats-card">
            <div class="spend-meta">
                <h4>Total Spend</h4>
                <p>₱<?= number_format($total_spend, 2); ?></p>
            </div>
            <div class="spend-icon-frame">
                <i class="bi bi-wallet2"></i>
            </div>
        </div>

        <div class="orders-card-box">
            <?php if ($result && $result->num_rows > 0): ?>
                <?php while($row = $result->fetch_assoc()): 
                    $order_id = intval($row['reference_order_id']);
                    $status = strtolower(trim($row['status']));
                    
                    if ($status === 'preparing') {
                        $box_class = "status-preparing"; $icon = "bi-fire";
                        $display_title = "Preparing your order";
                    } elseif ($status === 'ready' || $status === 'ready for pickup') {
                        $box_class = "status-ready"; $icon = "bi-check2-circle";
                        $display_title = "Ready for pickup counter";
                    } elseif ($status === 'completed') {
                        $box_class = "status-completed"; $icon = "bi-archive";
                        $display_title = "Transaction completed";
                    } else {
                        $box_class = "status-pending"; $icon = "bi-clock-history";
                        $display_title = "Food order received";
                    }
                ?>
                    <div class="order-item" id="order-row-<?= $order_id ?>" data-status="<?= $status ?>">
                        <div class="item-visual-frame">
                            <div class="icon-box <?= $box_class ?>" id="order-icon-box-<?= $order_id ?>">
                                <i class="bi <?= $icon ?>" id="order-icon-<?= $order_id ?>"></i>
                            </div>
                        </div>
                        
                        <div class="msg-body">
                            <div class="msg-text" id="order-title-<?= $order_id ?>" style="color: var(--granby-blue); font-weight: 700;"><?= $display_title; ?></div>
                            <div class="msg-sub">
                                Ticket: <strong>#<?= $order_id; ?></strong> | 
                                Placed: <?= date('M d, h:i A', strtotime($row['timestamp_date'])); ?> | 
                                Total: <strong style="color: var(--granby-blue);">₱<?= number_format($row['grand_total_bill'], 2); ?></strong>
                            </div>
                        </div>
                        
                        <div style="flex-shrink: 0; min-width: 110px; display: flex; justify-content: flex-end;">
                            <span class="status-badge <?= $box_class ?>" id="customer-status-<?= $order_id ?>" data-raw-status="<?= htmlspecialchars(trim($row['status'])) ?>">
                                <?= htmlspecialchars($row['status']) ?>
                            </span>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div id="empty-state" style="padding: 80px 20px; width: 100%; text-align: center; color: var(--text-muted);">
                    <i class="bi bi-receipt-cutoff" style="font-size: 3.5rem; display: block; margin-bottom: 15px; color: #cbd5e1;"></i>
                    <h2 style="font-weight: 700; font-size: 1.4rem; color: #64748b; margin-bottom: 5px;">No active orders</h2>
                    You haven't placed any transaction items yet.
                    <br><br>
                    <a href="home.php" class="btn-home"><i class="bi bi-arrow-left"></i> Back to Home</a>
                </div>
            <?php endif; ?>
            
            <div id="no-match-fallback" style="display: none; padding: 60px 20px; text-align: center; color: var(--text-muted);">
                <i class="bi bi-filter-circle" style="font-size: 2.5rem; display: block; margin-bottom: 10px; color: #cbd5e1;"></i>
                <p style="font-weight: 600;">No transactions matching this filter target.</p>
            </div>
        </div>
    </div>

    <script>
    let orderStateTracker = {};
    let currentActiveFilter = 'all';

    document.querySelectorAll('[id^="customer-status-"]').forEach(badge => {
        const orderId = badge.id.replace('customer-status-', '');
        orderStateTracker[orderId] = badge.getAttribute('data-raw-status').trim();
    });

    const filterTabs = document.querySelectorAll('.filter-tab');
    filterTabs.forEach(tab => {
        tab.addEventListener('click', function() {
            filterTabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            
            currentActiveFilter = this.getAttribute('data-filter');
            applyLayoutFilters();
        });
    });

    function applyLayoutFilters() {
        const rows = document.querySelectorAll('.order-item');
        let visibleCount = 0;

        rows.forEach(row => {
            const rawStatus = row.getAttribute('data-status');
            
            if (currentActiveFilter === 'all') {
                row.style.display = 'flex';
                visibleCount++;
            } else if (currentActiveFilter === 'active') {
                if (rawStatus === 'pending' || rawStatus === 'preparing' || rawStatus === 'ready' || rawStatus === 'ready for pickup') {
                    row.style.display = 'flex';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            } else if (currentActiveFilter === 'completed') {
                if (rawStatus === 'completed') {
                    row.style.display = 'flex';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            }
        });

        const fallbackMsg = document.getElementById('no-match-fallback');
        if(fallbackMsg) {
            fallbackMsg.style.display = (visibleCount === 0 && rows.length > 0) ? 'block' : 'none';
        }
    }

    function pollHeaderBadge() {
        fetch('my_orders.php?ajax_poll=1')
        .then(response => response.json())
        .then(data => {
            if(data.error) return;
            
            const badgeContainer = document.getElementById('global-badge-container');
            if (data.has_unreads && data.unread_count > 0) {
                const currentBadge = document.getElementById('global-badge-num');
                if (!currentBadge || parseInt(currentBadge.innerText) !== data.unread_count) {
                    badgeContainer.innerHTML = `<span class="notif-badge" id="global-badge-num">${data.unread_count}</span>`;
                }
            } else {
                if(document.getElementById('global-badge-num')) {
                    badgeContainer.innerHTML = '';
                }
            }

            if (data.orders) {
                data.orders.forEach(order => {
                    const id = order.order_id;
                    const cleanStatus = order.status; 
                    const normalized = cleanStatus.toLowerCase();

                    const targetRow = document.getElementById(`order-row-${id}`);
                    if (targetRow) {
                        targetRow.setAttribute('data-status', normalized);
                    }

                    if (orderStateTracker[id] !== undefined && orderStateTracker[id] !== cleanStatus) {
                        
                        if (normalized === 'preparing') {
                            alert(`🍳 Update on Order #${id}: Staff has started cooking your food!`);
                        } else if (normalized === 'ready' || normalized === 'ready for pickup') {
                            alert(`🎉 Order #${id} is Ready! Please proceed to the claim counter.`);
                        } else if (normalized === 'completed') {
                            alert(`✨ Transaction closed for Order #${id}. Thank you for dining!`);
                        }

                        const textTitle = document.getElementById(`order-title-${id}`);
                        const badgeStatus = document.getElementById(`customer-status-${id}`);
                        const iconFrame = document.getElementById(`order-icon-box-${id}`);
                        const iconGraphic = document.getElementById(`order-icon-${id}`);

                        if (badgeStatus) {
                            badgeStatus.innerText = cleanStatus;
                            badgeStatus.className = "status-badge"; 
                            if (iconFrame) iconFrame.className = "icon-box"; 
                            if (iconGraphic) iconGraphic.className = "bi"; 

                            if (normalized === 'preparing') {
                                badgeStatus.classList.add('status-preparing');
                                if (iconFrame) iconFrame.classList.add('status-preparing');
                                if (iconGraphic) iconGraphic.classList.add('bi-fire');
                                if (textTitle) textTitle.innerText = "Order is being cooked";
                            } else if (normalized === 'ready' || normalized === 'ready for pickup') {
                                badgeStatus.classList.add('status-ready');
                                if (iconFrame) iconFrame.classList.add('status-ready');
                                if (iconGraphic) iconGraphic.classList.add('bi-check2-circle');
                                if (textTitle) textTitle.innerText = "Ready for pickup counter";
                            } else if (normalized === 'completed') {
                                badgeStatus.classList.add('status-completed');
                                if (iconFrame) iconFrame.classList.add('status-completed');
                                if (iconGraphic) iconGraphic.classList.add('bi-archive');
                                if (textTitle) textTitle.innerText = "Transaction completed";
                            } else {
                                badgeStatus.classList.add('status-pending');
                                if (iconFrame) iconFrame.classList.add('status-pending');
                                if (iconGraphic) iconGraphic.classList.add('bi-clock-history');
                                if (textTitle) textTitle.innerText = "Food order received";
                            }
                        }
                        
                        applyLayoutFilters();
                    }
                    orderStateTracker[id] = cleanStatus;
                });
            }
        })
        .catch(error => console.error("Realtime operational sync dropping:", error));
    }
    
    setInterval(pollHeaderBadge, 4000);
    </script>
</body>
</html>