<?php
// 1. FORCE EARLY SESSION INITIALIZATION 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// CENTRAL DATABASE CONFIGURATION
// ==========================================
$db_host = "localhost";
$db_port = 3306; // FIXED: Synced to Port 3306 to match your setup environment
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; // Target Database

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ==========================================
// SECURITY & SESSION VALIDATION
// ==========================================
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$user_handle = "@" . htmlspecialchars($_SESSION['username'] ?? 'User'); 
$current_page = basename($_SERVER['PHP_SELF']);

$checkout_type = filter_input(INPUT_GET, 'type', FILTER_DEFAULT) ?? 'cart';
$selected_ids_str = filter_input(INPUT_GET, 'selected', FILTER_DEFAULT) ?? '';
$checkout_items = [];
$total_amount = 0.00;
$error_message = "";

// --- System Notification Badge Counter ---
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
    $unread_count = 0;
}

// ==========================================
// DATA INITIALIZATION & POOLING
// ==========================================
if ($checkout_type === 'buy_now') {
    if (!isset($_SESSION['buy_now'])) {
        header("Location: home.php"); 
        exit();
    }
    $item = $_SESSION['buy_now'];
    
    $stmt = $conn->prepare("SELECT img, quantity, status FROM products WHERE id = ?");
    $stmt->bind_param("i", $item['product_id']);
    $stmt->execute();
    $prod_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    $checkout_items[] = [
        'id'        => $item['product_id'],
        'name'      => $item['name'],
        'price'     => $item['price'],
        'img'       => $prod_data['img'] ?? '',
        'quantity'  => $item['quantity'],
        'subtotal'  => $item['price'] * $item['quantity']
    ];
    $total_amount = $item['price'] * $item['quantity'];
} else {
    if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
        header("Location: cart.php");
        exit();
    }
    
    $allowed_ids = [];
    if (!empty($selected_ids_str)) {
        $allowed_ids = array_map('intval', explode(',', $selected_ids_str));
    }
    
    foreach ($_SESSION['cart'] as $p_id => $qty_data) {
        $p_id = intval($p_id);
        
        if (!empty($allowed_ids) && !in_array($p_id, $allowed_ids)) {
            continue;
        }

        $qty = is_array($qty_data) ? intval($qty_data['qty'] ?? 1) : intval($qty_data);
        if ($qty <= 0) continue;

        $stmt = $conn->prepare("SELECT id, name, price, img, quantity, status FROM products WHERE id = ?");
        $stmt->bind_param("i", $p_id);
        $stmt->execute();
        $prod = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        if ($prod) {
            $sub = $prod['price'] * $qty;
            $checkout_items[] = [
                'id'        => $prod['id'],
                'name'      => $prod['name'],
                'price'     => $prod['price'],
                'img'       => $prod['img'],
                'quantity'  => $qty,
                'subtotal'  => $sub
            ];
            $total_amount += $sub;
        }
    }

    if (empty($checkout_items)) {
        header("Location: cart.php");
        exit();
    }
}

// ==========================================
// TRANSACTIONAL PROCESS ON SUBMISSION
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    if (empty($checkout_items)) {
        $error_message = "Your checkout pool is empty.";
    }

    if (empty($error_message)) {
        $order_status = 'Pending';
        
        $item_names_array = array_map(function($ci) {
            return $ci['name'] . " (x" . $ci['quantity'] . ")";
        }, $checkout_items);
        
        $final_item_names = implode(", ", $item_names_array);

        $conn->begin_transaction();

        try {
            foreach ($checkout_items as $order_item) {
                $check_stmt = $conn->prepare("SELECT quantity, status FROM products WHERE id = ? FOR UPDATE");
                $check_stmt->bind_param("i", $order_item['id']);
                $check_stmt->execute();
                $db_product = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if (!$db_product) {
                    throw new Exception("Product '" . $order_item['name'] . "' no longer exists.");
                }

                $current_db_stock = intval($db_product['quantity']);
                $current_db_status = strtolower($db_product['status'] ?? 'available');

                if ($current_db_stock < $order_item['quantity'] || $current_db_status !== 'available') {
                    throw new Exception("Insufficient stock for: '" . $order_item['name'] . "'. Only " . $current_db_stock . " units remaining.");
                }

                $new_stock = $current_db_stock - $order_item['quantity'];
                $new_status = ($new_stock === 0) ? 'Unavailable' : $db_product['status'];

                $update_stock_stmt = $conn->prepare("UPDATE products SET quantity = ?, status = ? WHERE id = ?");
                $update_stock_stmt->bind_param("isi", $new_stock, $new_status, $order_item['id']);
                $update_stock_stmt->execute();
                $update_stock_stmt->close();
            }

            $query_string = "INSERT INTO orders (user_id, item_name, total_price, status) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($query_string);
            $stmt->bind_param("isds", $user_id, $final_item_names, $total_amount, $order_status);
            $stmt->execute();
            $order_id = $conn->insert_id;
            $stmt->close();

            // Delete from data storage table if it's a structural cart checkout
            if ($checkout_type !== 'buy_now') {
                $stmt_db_del = $conn->prepare("DELETE FROM cart WHERE user_id = ? AND item_id = ?");
                if ($stmt_db_del) {
                    foreach ($checkout_items as $order_item) {
                        $target_id = intval($order_item['id']);
                        $stmt_db_del->bind_param("ii", $user_id, $target_id);
                        $stmt_db_del->execute();
                    }
                    $stmt_db_del->close();
                }
            }

            $conn->commit();

            // ========================================================
            // SESSION CLEANING & WRITE COMMIT
            // ========================================================
            if ($checkout_type === 'buy_now') {
                unset($_SESSION['buy_now']);
            } else {
                if (!empty($allowed_ids)) {
                    // Safe cleanup using flipped arrays to prevent scalar type key loss
                    $items_to_remove = array_column($checkout_items, 'id');
                    $_SESSION['cart'] = array_diff_key($_SESSION['cart'], array_flip($items_to_remove));
                } else {
                    unset($_SESSION['cart']);
                }
            }

            session_write_close();
            header("Location: order_success.php?success=1&order=" . $order_id);
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            $error_message = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Checkout - Granby Campus Canteen</title>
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

        html::-webkit-scrollbar, body::-webkit-scrollbar, .nav-menu::-webkit-scrollbar {
            display: none !important; width: 0 !important; height: 0 !important;
        }

        body { padding-top: 130px; padding-bottom: 60px; }
        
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

        .cart-pill-btn { background: var(--granby-yellow); color: var(--granby-blue); border: none; width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; cursor: pointer; text-decoration: none; transition: transform 0.2s; position: relative; font-weight: 700; }
        .profile-badge-handle { font-size: 0.8rem; font-weight: 600; color: white; background: rgba(255, 255, 255, 0.12); padding: 6px 14px; border-radius: 20px; }
        .logout-link { color: rgba(255, 255, 255, 0.7); font-size: 0.8rem; text-transform: uppercase; font-weight: 700; text-decoration: none; margin-left: 5px; }

        .container { max-width: 850px; margin: 0 auto; padding: 0 2%; width: 100%; }
        .back-btn { background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; display: flex; align-items: center; justify-content: center; text-decoration: none; font-size: 1.2rem; }

        .orders-card-box { background: var(--surface); border-radius: 24px; box-shadow: 0 10px 25px rgba(13,27,122,0.03); overflow: hidden; border: 1px solid var(--border-color); width: 100%; }
        .main-content-area { padding: 24px; display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 24px; }
        
        .alert-box { 
            grid-column: 1 / -1; background: #fee2e2; border: 1px solid #fca5a5; 
            padding: 16px 20px; border-radius: 14px; display: flex; align-items: center; 
            gap: 12px; color: var(--danger); font-size: 0.88rem; font-weight: 600; 
        }
        
        .summary-box h3, .billing-box h3 { 
            color: var(--granby-blue); font-weight: 700; margin-bottom: 20px; 
            font-size: 1.1rem; text-transform: uppercase; letter-spacing: 0.5px; 
        }
        
        .item-row { display: flex; justify-content: space-between; align-items: center; padding: 16px 0; border-bottom: 1px solid rgba(0, 0, 0, 0.04); gap: 15px; }
        .item-row:last-child { border-bottom: none; }
        
        .product-img-card { width: 52px; height: 52px; background: #f8fafc; border-radius: 14px; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; flex-shrink: 0; overflow: hidden; }
        .product-img-card img { width: 100%; height: 100%; object-fit: cover; }
        
        .item-details { flex-grow: 1; min-width: 0; }
        .item-details h5 { color: #334155; font-size: 0.98rem; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .item-details p { color: var(--text-muted); font-size: 0.82rem; font-weight: 500; margin-top: 2px; }
        .item-price { color: var(--text-main); font-weight: 700; font-size: 0.98rem; flex-shrink: 0; }
        
        .billing-box { background: #f8fafc; padding: 24px; border-radius: 20px; border: 1px solid var(--border-color); display: flex; flex-direction: column; justify-content: space-between; }
        .notice-card { background: var(--surface); border: 1px dashed #cbd5e1; padding: 16px; border-radius: 14px; margin-bottom: 15px; display: flex; gap: 12px; }
        .notice-card i { font-size: 1.3rem; color: var(--granby-blue); }
        
        .total-display { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-top: 15px; border-top: 2px dashed #cbd5e1; }
        .total-display h2 { color: var(--granby-blue); font-weight: 800; font-size: 1.6rem; letter-spacing: -0.5px; }
        
        .save-btn { 
            width: 100%; padding: 14px; background: var(--granby-blue); color: white; border: none; 
            border-radius: 14px; font-weight: 600; font-size: 0.9rem; cursor: pointer; 
            text-transform: uppercase; letter-spacing: 0.5px; transition: background 0.2s; 
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        }
        .save-btn:hover { background: #0a145c; }
        
        .footer-tag { 
            text-align: center; padding: 20px; font-size: 0.72rem; color: #94a3b8; 
            letter-spacing: 1px; font-weight: 700; background: #fafafa; 
            border-top: 1px solid rgba(0, 0, 0, 0.04); text-transform: uppercase; 
        }
        
        @media (max-width: 768px) { .main-content-area { grid-template-columns: 1fr; gap: 24px; padding: 24px; } }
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
                <li><a href="profile.php" class="<?= $current_page == 'profile.php' ? 'active' : '' ?>"><i class="bi bi-person"></i> Profile</a></li>
                <?php if ($is_admin): ?>
                    <li><a href="manage_users.php" style="color: var(--granby-yellow);"><i class="bi bi-shield-lock"></i> Admin</a></li>
                <?php endif; ?>
                <li style="margin-left: 10px; gap:10px;">
                    <span class="profile-badge-handle"><?= $user_handle ?></span>
                    <a href="cart.php" class="cart-pill-btn <?= $current_page == 'cart.php' ? 'active' : '' ?>"><i class="bi bi-cart"></i></a>
                    <a href="logout.php" class="logout-link">Logout</a>
                </li>
            </ul>
        </nav>
    </header>

    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 35px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <a href="<?= ($checkout_type === 'buy_now') ? 'home.php' : 'cart.php' ?>" class="back-btn"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Checkout Summary</h2>
            </div>
        </div>

        <div class="orders-card-box">
            <form method="POST" class="main-content-area">
                <?php if (!empty($error_message)): ?>
                    <div class="alert-box">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <div><?= htmlspecialchars($error_message) ?></div>
                    </div>
                <?php endif; ?>

                <div class="summary-box">
                    <h3>Items Ordered</h3>
                    <div style="max-height: 360px; overflow-y: auto; padding-right: 5px; scrollbar-width: none; -ms-overflow-style: none;">
                        <?php foreach ($checkout_items as $item): ?>
                            <div class="item-row">
                                <div class="product-img-card">
                                    <img src="images/<?php echo htmlspecialchars($item['img'] ?? ''); ?>" alt="Food" onerror="this.src='https://via.placeholder.com/150/f8fafc/0d1b7a?text=Food';">
                                </div>
                                <div class="item-details">
                                    <h5><?php echo htmlspecialchars($item['name']); ?></h5>
                                    <p>Qty: <?php echo $item['quantity']; ?> × ₱<?php echo number_format($item['price'], 2); ?></p>
                                </div>
                                <div class="item-price">
                                    ₱<?php echo number_format($item['subtotal'], 2); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="billing-box">
                    <div>
                        <h3>Billing & Payment</h3>
                        <div class="notice-card">
                            <div><i class="bi bi-shop"></i></div>
                            <div>
                                <h6 style="color: var(--granby-blue); font-weight: 700; font-size: 0.88rem; margin-bottom: 3px;">Over-the-Counter Payment</h6>
                                <p style="font-size: 0.75rem; color: var(--text-muted); line-height: 1.45;">Orders are prepared automatically. Please settle your total balance directly at the canteen counter upon pickup.</p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="total-display">
                            <span style="font-weight: 600; color: var(--text-muted); font-size: 0.9rem;">Grand Total:</span>
                            <h2>₱<?php echo number_format($total_amount, 2); ?></h2>
                        </div>
                        <button type="submit" name="place_order" class="save-btn" <?= empty($checkout_items) ? 'disabled' : '' ?>>
                            <i class="bi bi-check2-circle"></i> Place Order Now
                        </button>
                    </div>
                </div>
            </form>

            <div class="footer-tag">GRANBY COLLEGES • NAIC, CAVITE  </div>
        </div>
    </div>

    <script>
    function pollHeaderBadgeOnly() {
        fetch('notifications.php?ajax_poll=1')
        .then(response => response.json())
        .then(data => {
            if(data.error) return;
            const badgeContainer = document.getElementById('global-badge-container');
            if (data.has_unreads && data.unread_count > 0) {
                badgeContainer.innerHTML = `<span class="notif-badge" id="global-badge-num">${data.unread_count}</span>`;
            } else {
                badgeContainer.innerHTML = '';
            }
        })
        .catch(error => console.error("Badge sync mismatch:", error));
    }
    setInterval(pollHeaderBadgeOnly, 5000);
    </script>
</body>
</html>