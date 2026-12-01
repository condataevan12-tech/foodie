<?php
session_start();

define('SIMULATE_25_HOURS_OLD', false); 

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$user_handle = "@" . htmlspecialchars($_SESSION['username'] ?? 'User'); 
$current_page = basename($_SERVER['PHP_SELF']);

$cart_items = [];
$total_payment = 0;

$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "foodie_db";
$db_port = 3306;

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Secure Traditional Fallback Removal Handler
if (isset($_GET['action']) && $_GET['action'] === 'remove') {
    $product_to_remove = isset($_GET['id']) ? intval($_GET['id']) : 0;

    if ($product_to_remove > 0 && $user_id > 0) {
        $stmt_del = $conn->prepare("DELETE FROM persistent_cart WHERE user_id = ? AND product_id = ?");
        if ($stmt_del) {
            $stmt_del->bind_param("ii", $user_id, $product_to_remove);
            $stmt_del->execute();
            $stmt_del->close();
        }
        if (isset($_SESSION['cart'][$product_to_remove])) {
            unset($_SESSION['cart'][$product_to_remove]);
        }
    }
    header("Location: cart.php");
    exit();
}

// System Notification Badge System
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

// PERSISTENT CART BADGE QUANTITY CALCULATION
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

// Secure Data Rendering & Expiration Window Verification
if (!empty($_SESSION['cart'])) {
    $ids = array_map('intval', array_keys($_SESSION['cart']));
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $query = "SELECT * FROM products WHERE id IN ($placeholders)";
        
        if ($stmt_p = $conn->prepare($query)) {
            $types = str_repeat('i', count($ids));
            $stmt_p->bind_param($types, ...$ids);
            $stmt_p->execute();
            $result = $stmt_p->get_result();

            $expiration_window_seconds = 24 * 60 * 60; 

            while ($row = $result->fetch_assoc()) {
                $id = $row['id'];
                
                if (is_array($_SESSION['cart'][$id])) {
                    $qty = intval($_SESSION['cart'][$id]['qty'] ?? 1);
                    $added_at = intval($_SESSION['cart'][$id]['added_at'] ?? time());
                } else {
                    $qty = intval($_SESSION['cart'][$id]);
                    $added_at = time();
                }
                
                if ($qty <= 0) continue;
                
                if (SIMULATE_25_HOURS_OLD) {
                    $added_at = $added_at - (25 * 60 * 60);
                }
                
                $is_expired = (time() - $added_at) > $expiration_window_seconds;
                $subtotal = $row['price'] * $qty;
                
                if (!$is_expired) {
                    $total_payment += $subtotal;
                }
                
                $row['quantity'] = $qty;
                $row['subtotal'] = $subtotal;
                $row['is_expired'] = $is_expired; 
                $cart_items[] = $row;
            }
            $stmt_p->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Shopping Cart - Granby Campus Canteen</title>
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

        .container { max-width: 1100px; margin: 0 auto; padding: 0 2%; width: 100%; }
        
        .back-btn { 
            background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; 
            display: flex; align-items: center; justify-content: center; text-decoration: none; transition: 0.2s ease-in-out; font-size: 1.2rem;
        }
        .back-btn:hover { transform: translateX(-4px); }

        .select-all-toolbar { display: flex; align-items: center; gap: 12px; padding: 16px 24px; background: var(--surface); border-radius: 16px; margin-bottom: 16px; border: 1px solid var(--border-color); font-size: 0.9rem; font-weight: 600; }
        .shop-checkbox { width: 19px; height: 19px; cursor: pointer; accent-color: var(--granby-blue); }
        .shop-checkbox:disabled { cursor: not-allowed; opacity: 0.5; }

        .cart-layout-grid { display: grid; grid-template-columns: 1fr; gap: 32px; align-items: start; }
        @media (min-width: 850px) { .cart-layout-grid { grid-template-columns: 1.75fr 1.1fr; } }

        /* Unified Card Styling matching the Notifications view container */
        .cart-master-card { 
            background: var(--surface); 
            border-radius: 24px; 
            box-shadow: 0 10px 25px rgba(13,27,122,0.03); 
            overflow: hidden; 
            border: 1px solid var(--border-color); 
        }
        
        /* Unified row styling that perfectly mimics notification structures */
        .cart-item-row { 
            padding: 24px; 
            border-bottom: 1px solid rgba(0, 0, 0, 0.04); 
            display: flex; 
            align-items: center; 
            gap: 18px; 
            transition: all 0.3s ease; 
        }
        .cart-item-row.removing-row { opacity: 0; transform: scale(0.95); }
        
        .cart-item-row.expired-item { 
            background-color: #fafbfc; 
            border-left: 4px solid var(--text-muted);
        }
        .cart-item-row.expired-item .product-details h3,
        .cart-item-row.expired-item .unit-price,
        .cart-item-row.expired-item .subtotal-box .value {
            color: #94a3b8 !important;
        }
        .cart-item-row.expired-item .item-img-frame {
            filter: grayscale(1);
            opacity: 0.6;
        }
        .expired-badge {
            background: #f1f5f9;
            color: var(--text-muted);
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 6px;
            font-weight: 600;
            display: inline-block;
            margin-top: 4px;
            border: 1px solid #cbd5e1;
        }

        .cart-item-inner-content { display: flex; flex-direction: column; gap: 20px; flex-grow: 1; }
        @media (min-width: 550px) { .cart-item-inner-content { flex-direction: row; align-items: center; justify-content: space-between; } }

        .product-meta-group { display: flex; align-items: center; gap: 20px; }
        .item-img-frame { width: 60px; height: 60px; background: #f8fafc; border-radius: 12px; display: flex; align-items: center; justify-content: center; padding: 6px; flex-shrink: 0; border: 1px solid var(--border-color); overflow: hidden; }
        .item-img-frame img { width: 100%; height: 100%; object-fit: cover; }

        .product-details h3 { font-size: 0.95rem; color: var(--text-main); font-weight: 600; }
        .product-details .unit-price { font-size: 0.82rem; color: var(--text-muted); }

        .item-controls-group { display: flex; align-items: center; justify-content: space-between; gap: 24px; flex-grow: 1; }
        @media (min-width: 550px) { .item-controls-group { justify-content: flex-end; flex-grow: 0; } }

        .qty-stepper { display: inline-flex; align-items: center; background: #f1f5f9; border-radius: 10px; padding: 3px; }
        .qty-stepper button { border: none; background: var(--surface); width: 30px; height: 30px; border-radius: 8px; cursor: pointer; font-weight: 600; display: flex; align-items: center; justify-content: center; }
        .qty-stepper button:disabled { opacity: 0.35; cursor: not-allowed; }
        .qty-stepper span { margin: 0 12px; font-weight: 600; min-width: 20px; text-align: center; }

        .subtotal-box { text-align: right; min-width: 90px; }
        .subtotal-box .label { display: block; font-size: 0.62rem; text-transform: uppercase; color: var(--text-muted); font-weight: 600; }
        .subtotal-box .value { font-size: 0.98rem; font-weight: 600; }

        .btn-delete-notif { background: transparent; border: none; color: #cbd5e1; font-size: 1.15rem; cursor: pointer; padding: 8px; border-radius: 10px; display: flex; align-items: center; justify-content: center; text-decoration: none; }
        .btn-delete-notif:hover { background: #fff1f2; color: var(--danger) !important; }

        .summary-sidebar-panel { background: var(--surface); border-radius: 24px; padding: 32px; border: 1px solid var(--border-color); position: sticky; top: 130px; }
        .summary-sidebar-panel h2 { font-size: 1.1rem; margin-bottom: 24px; padding-bottom: 12px; border-bottom: 1px solid var(--border-color); }
        .summary-sidebar-panel .label { font-size: 0.88rem; color: var(--text-muted); }
        .summary-row { display: flex; justify-content: space-between; margin-bottom: 14px; font-size: 0.88rem; }
        .summary-row.total-row { margin-top: 24px; padding-top: 18px; border-top: 1px dashed rgba(15, 23, 42, 0.12); }
        .summary-row.total-row .value { font-size: 1.35rem; font-weight: 700; color: var(--granby-blue); }

        .btn-stack { display: flex; flex-direction: column; gap: 10px; margin-top: 24px; }
        .btn-home { background: var(--granby-blue); color: white; padding: 12px 32px; border-radius: 14px; text-decoration: none; font-weight: 600; font-size: 0.9rem; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: none; cursor: pointer; }
        .btn-home:hover { background: #0a145c; }
        .btn-home:disabled { background: #cbd5e1; color: #94a3b8; cursor: not-allowed; }
        .btn-continue { background: #f1f5f9; color: var(--text-muted); }
        
        .test-notice {
            background: #fffbeb;
            border: 1px solid #fef3c7;
            color: #b45309;
            padding: 12px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        @media (max-width: 768px) {
            header { padding: 0 2%; }
            .nav-menu a { padding: 8px 10px; font-size: 0.75rem; gap: 4px; }
            .profile-badge-handle { padding: 4px 10px; font-size: 0.75rem; }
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
                <a href="home.php" class="back-btn" title="Back to Home"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Shopping Cart</h2>
            </div>
        </div>

        <?php if (SIMULATE_25_HOURS_OLD): ?>
            <div class="test-notice">
                <i class="bi bi-info-circle-fill"></i>
                <strong>Simulation Mode Active:</strong> All items are forced to act as if they are 25 hours old to test visual grayscale behavior. Flip <code>SIMULATE_25_HOURS_OLD</code> to false to stop.
            </div>
        <?php endif; ?>

        <?php if (empty($cart_items)): ?>
            <div class="cart-master-card" style="border-style: dashed; border-width: 1.5px; background: transparent;">
                <div style="padding: 80px 20px; text-align: center; color: var(--text-muted);">
                    <i class="bi bi-basket2" style="font-size: 3.5rem; display: block; margin-bottom: 15px; color: #cbd5e1;"></i>
                    <h2 style="font-weight: 700; font-size: 1.4rem; color: #64748b; margin-bottom: 5px;">Your cart is empty</h2>
                    Items you add will appear here.
                    <br><br>
                    <a href="home.php" class="btn-home"><i class="bi bi-arrow-left"></i> Return to Menu</a>
                </div>
            </div>
        <?php else: ?>
            <div class="select-all-toolbar">
                <input type="checkbox" id="select-all-checkbox" class="shop-checkbox" checked onchange="toggleSelectAll(this)">
                <label for="select-all-checkbox" style="cursor: pointer; user-select: none;">Select All (<span id="total-lines-label"><?= count($cart_items) ?></span> lines)</label>
            </div>

            <div class="cart-layout-grid">
                <div class="cart-master-card" id="cart-items-container">
                    <?php foreach ($cart_items as $item): ?>
                    <div class="cart-item-row <?= $item['is_expired'] ? 'expired-item' : '' ?>" id="item-row-<?= $item['id'] ?>">
                        
                        <input type="checkbox" class="shop-checkbox row-item-checkbox" data-id="<?= $item['id'] ?>" 
                               <?= $item['is_expired'] ? 'disabled' : 'checked' ?> onchange="calculateGrandTotal()">

                        <div class="cart-item-inner-content">
                            <div class="product-meta-group">
                                <div class="item-img-frame">
                                    <img src="images/<?= htmlspecialchars($item['img']) ?>" onerror="this.src='https://via.placeholder.com/60/f8fafc/0d1b7a?text=Food';">
                                </div>
                                <div class="product-details">
                                    <h3><?= htmlspecialchars($item['name']) ?></h3>
                                    <div class="unit-price">₱<?= number_format($item['price'], 2) ?></div>
                                    <?php if($item['is_expired']): ?>
                                        <div class="expired-badge"><i class="bi bi-exclamation-triangle"></i> Not Available Today</div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="item-controls-group">
                                <div class="qty-stepper">
                                    <button type="button" id="minus-btn-<?= $item['id'] ?>" onclick="updateQty(<?= $item['id'] ?>, -1)" <?= ($item['quantity'] <= 1 || $item['is_expired']) ? 'disabled' : '' ?>>-</button>
                                    <span id="qty-<?= $item['id'] ?>"><?= $item['quantity'] ?></span>
                                    <button type="button" onclick="updateQty(<?= $item['id'] ?>, 1)" <?= $item['is_expired'] ? 'disabled' : '' ?>>+</button>
                                </div>
                                
                                <div class="subtotal-box">
                                    <span class="label">Subtotal</span>
                                    <span class="value">₱<span id="subtotal-<?= $item['id'] ?>"><?= number_format($item['subtotal'], 2) ?></span></span>
                                </div>

                                <button type="button" class="btn-delete-notif" onclick="deleteCartItem(<?= $item['id'] ?>)" title="Remove Item">
                                    <i class="bi bi-trash3-fill"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <aside class="summary-sidebar-panel">
                    <h2>Order Summary</h2>
                    <div class="summary-row">
                        <span class="label">Selected Items</span>
                        <span class="value" id="items-summary-count">0 items selected</span>
                    </div>
                    <div class="summary-row total-row">
                        <span class="label">Total Amount Due</span>
                        <span class="value">₱<span id="grand-total"><?= number_format($total_payment, 2) ?></span></span>
                    </div>

                    <div class="btn-stack">
                        <button type="button" class="btn-home" id="checkout-trigger-btn">Proceed to Checkout <i class="bi bi-arrow-right"></i></button>
                        <a href="home.php" class="btn-home btn-continue"><i class="bi bi-search"></i> Continue Browsing</a>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </div>

    <script>
        let cartData = {};
        <?php foreach ($cart_items as $item): ?>
            cartData[<?= $item['id'] ?>] = { 
                qty: <?= $item['quantity'] ?>, 
                price: <?= $item['price'] ?>,
                expired: <?= $item['is_expired'] ? 'true' : 'false' ?>
            };
        <?php endforeach; ?>

        function toggleSelectAll(masterBox) {
            document.querySelectorAll('.row-item-checkbox:not(:disabled)').forEach(box => box.checked = masterBox.checked);
            calculateGrandTotal();
        }

        function updateQty(id, delta) {
            if (cartData[id] && !cartData[id].expired && (cartData[id].qty + delta > 0)) {
                cartData[id].qty += delta;
                document.getElementById('qty-' + id).innerText = cartData[id].qty;
                
                const minusBtn = document.getElementById('minus-btn-' + id);
                if(minusBtn) minusBtn.disabled = (cartData[id].qty <= 1);
                
                let newSubtotal = cartData[id].qty * cartData[id].price;
                document.getElementById('subtotal-' + id).innerText = newSubtotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                
                calculateGrandTotal();
                autoSyncSession(); 
            }
        }

        function calculateGrandTotal() {
            let runningTotal = 0;
            let checkedItemsCount = 0;
            let targetQuantitiesSum = 0;
            const validBoxes = document.querySelectorAll('.row-item-checkbox:not(:disabled)');
            const allCheckedBoxes = document.querySelectorAll('.row-item-checkbox:checked');
            
            allCheckedBoxes.forEach(box => {
                let id = box.getAttribute('data-id');
                if (cartData[id] && !cartData[id].expired) {
                    runningTotal += cartData[id].qty * cartData[id].price;
                    checkedItemsCount++;
                    targetQuantitiesSum += cartData[id].qty;
                }
            });

            document.getElementById('grand-total').innerText = runningTotal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('items-summary-count').innerText = targetQuantitiesSum + " items selected";
            
            const masterSelectAllBox = document.getElementById('select-all-checkbox');
            if (masterSelectAllBox) {
                masterSelectAllBox.checked = (checkedItemsCount === validBoxes.length && validBoxes.length > 0);
            }

            const checkoutBtn = document.getElementById('checkout-trigger-btn');
            if (checkoutBtn) checkoutBtn.disabled = (checkedItemsCount === 0);
            
            const headerCartBadge = document.getElementById('header-cart-badge-num');
            if (headerCartBadge) {
                const uniqueItemsCount = Object.keys(cartData).length;
                if (uniqueItemsCount > 0) {
                    headerCartBadge.innerText = uniqueItemsCount;
                } else {
                    const container = document.getElementById('header-cart-container');
                    if (container && headerCartBadge) headerCartBadge.remove();
                }
            }
        }

        function autoSyncSession() {
            if (Object.keys(cartData).length === 0) return Promise.resolve();
            const formData = new FormData();
            
            const cleanSyncData = {};
            for (let id in cartData) {
                cleanSyncData[id] = cartData[id].qty;
            }
            formData.append('cart_data', JSON.stringify(cleanSyncData));

            return fetch('update_cart_session.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .catch(err => console.error("Session Sync Failed:", err));
        }

        function deleteCartItem(productId) {
            if (confirm("Remove this item from your cart?")) {
                const formData = new FormData();
                formData.append('product_id', productId);
                formData.append('action', 'delete');

                fetch('update_cart_session.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success' || data.success === true) {
                        const targetRow = document.getElementById('item-row-' + productId);
                        if (targetRow) {
                            targetRow.classList.add('removing-row');
                            
                            setTimeout(() => {
                                targetRow.remove();
                                delete cartData[productId];
                                
                                const remainingRows = document.querySelectorAll('.cart-item-row');
                                if (remainingRows.length === 0) {
                                    location.reload();
                                    return;
                                }

                                const totalLinesLabel = document.getElementById('total-lines-label');
                                if (totalLinesLabel) totalLinesLabel.innerText = remainingRows.length;
                                
                                calculateGrandTotal();
                            }, 300);
                        }
                    } else {
                        window.location.href = `cart.php?action=remove&id=${productId}`;
                    }
                })
                .catch(error => {
                    console.error("Network sync interruption:", error);
                    window.location.href = `cart.php?action=remove&id=${productId}`;
                });
            }
        }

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
            calculateGrandTotal();
            setInterval(pollHeaderBadge, 5000);
        });

        const checkoutBtn = document.getElementById('checkout-trigger-btn');
        if (checkoutBtn) {
            checkoutBtn.addEventListener('click', function() {
                const itemsToCheckout = [];
                document.querySelectorAll('.row-item-checkbox:checked').forEach(box => {
                    itemsToCheckout.push(parseInt(box.getAttribute('data-id')));
                });

                this.innerHTML = 'Securing Allocations... <i class="bi bi-hourglass-split"></i>';
                this.style.pointerEvents = 'none';

                autoSyncSession().then(() => {
                    window.location.href = 'checkout.php?selected=' + itemsToCheckout.join(','); 
                });
            });
        }
    </script>
</body>
</html>