<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// --- ENVIRONMENT CONFIGURATIONS ---
define('DB_HOST', getenv('DB_HOST') ?: "localhost");
define('DB_USER', getenv('DB_USER') ?: "root");
define('DB_PASS', getenv('DB_PASS') ?: "");
define('DB_NAME', getenv('DB_NAME') ?: "foodie_db");
define('DB_PORT', getenv('DB_PORT') ?: 3306);

$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

if ($conn->connect_error) {
    if (file_exists('db_config.php')) {
        require_once('db_config.php');
    } else {
        die("The connection to our menu systems is currently offline. Please check your MySQL setup.");
    }
}

// Security Access Control
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Generate CSRF Token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$user_handle = "@" . htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8'); 
$current_page = basename($_SERVER['PHP_SELF']);

// --- LOAD PERSISTENT CART FROM THE DATABASE ---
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

// --- NOTIFICATION BADGE CHECK ---
$unread_count = 0;
$badge_query = "SELECT COUNT(*) AS unread FROM orders WHERE user_id = ? AND is_notified = 0";
if ($stmt_b = $conn->prepare($badge_query)) {
    $stmt_b->bind_param("i", $user_id);
    $stmt_b->execute();
    if ($badge_res = $stmt_b->get_result()->fetch_assoc()) {
        $unread_count = intval($badge_res['unread'] ?? 0);
    }
    $stmt_b->close();
}

// --- INVENTORY CATEGORIZATION & SEARCH ---
$allowed_categories = ['Meals', 'Supplies', 'Drinks', 'Snacks'];
$current_category = isset($_GET['cat']) ? trim($_GET['cat']) : 'Meals';
if (!in_array($current_category, $allowed_categories, true)) {
    $current_category = 'Meals';
}

$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

if (!empty($search_query)) {
    $query = "SELECT id, name, description, price, quantity, status, img, category FROM products WHERE name LIKE ? AND category = ? ORDER BY id DESC";
    $bind_term = "%" . $search_query . "%";
    $bind_cat = $current_category;
} else {
    $query = "SELECT id, name, description, price, quantity, status, img, category FROM products WHERE category = ? ORDER BY id DESC";
    $bind_cat = $current_category;
}

$products = [];
if ($stmt = $conn->prepare($query)) {
    if (!empty($search_query)) {
        $stmt->bind_param("ss", $bind_term, $bind_cat);
    } else {
        $stmt->bind_param("s", $bind_cat);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $products = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// --- LIVE BROADCAST SYSTEM ALERTS ---
$live_alert = null;
$alert_query = "SELECT id, title, message, alert_type, action_url FROM system_alerts WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY id DESC LIMIT 1";
if ($alert_stmt = $conn->query($alert_query)) {
    if ($alert_stmt->num_rows > 0) {
        $potential_alert = $alert_stmt->fetch_assoc();
        $cookie_name = "dismissed_alert_" . intval($potential_alert['id']);
        
        if (!isset($_COOKIE[$cookie_name])) {
            $live_alert = $potential_alert;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard - Granby Campus Canteen</title>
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
            --max-width: 1200px;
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

        .container { max-width: var(--max-width); margin: 0 auto; padding: 0 2%; width: 100%; }

        .search-inline-row { margin-bottom: 25px; width: 100%; max-width: 420px; position: relative; }
        .search-inline-row i { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--text-muted); font-size: 1.1rem; }
        .search-inline-input { width: 100%; padding: 12px 16px 12px 48px; border-radius: 16px; border: 1.5px solid var(--border-color); background: var(--surface); font-size: 0.9rem; outline: none; transition: all 0.2s ease; color: var(--text-main); box-shadow: 0 4px 10px rgba(0,0,0,0.01); }
        .search-inline-input:focus { border-color: var(--granby-blue); box-shadow: 0 4px 14px rgba(13, 27, 122, 0.08); }

        .categories { display: flex; gap: 10px; margin: 15px 0 30px 0; overflow-x: auto; padding-bottom: 5px; scrollbar-width: none; }
        .categories::-webkit-scrollbar { display: none; }
        
        .cat-btn { padding: 10px 26px; border-radius: 25px; background: var(--surface); color: var(--granby-blue); text-decoration: none; font-weight: 600; font-size: 0.85rem; transition: all 0.2s ease; box-shadow: 0 4px 10px rgba(0,0,0,0.02); border: 1px solid transparent; white-space: nowrap; }
        .cat-btn:hover, .cat-btn.active { background: var(--granby-yellow); color: var(--granby-blue); font-weight: 700; }

        .product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 24px; width: 100%; }
        
        .food-card { background: var(--surface); border-radius: 20px; overflow: hidden; border: 1px solid var(--border-color); position: relative; display: flex; flex-direction: column; box-shadow: 0 8px 20px rgba(0,0,0,0.02); transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .food-card:hover:not(.disabled-card) { transform: translateY(-4px); box-shadow: 0 12px 28px rgba(13, 27, 122, 0.08); }
        .food-card.disabled-card { opacity: 0.55; }

        .badge { position: absolute; top: 14px; left: 14px; padding: 5px 14px; border-radius: 15px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; z-index: 10; letter-spacing: 0.3px; }
        .badge-available { background: #e0e7ff; color: var(--granby-blue); }
        .badge-unavailable { background: #fee2e2; color: var(--danger); }

        .food-img { height: 180px; width: 100%; display: flex; align-items: center; justify-content: center; padding: 15px; cursor: pointer; background: #ffffff; border-bottom: 1px solid #f8fafc; }
        .food-img img { width: 100%; height: 100%; object-fit: cover; border-radius: 10px; }

        .food-info { padding: 20px; display: flex; flex-direction: column; flex: 1; justify-content: space-between; }
        .food-details-group { display: flex; flex-direction: column; flex: 1; justify-content: flex-start; margin-bottom: 15px; }
        .food-info h3 { font-size: 1.1rem; font-weight: 700; color: var(--text-main); line-height: 1.3; }
        .food-info p { font-size: 0.78rem; color: var(--text-muted); margin-top: 6px; line-height: 1.4; height: 40px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }

        .price-row { display: flex; justify-content: space-between; align-items: center; margin-top: auto; width: 100%; }
        .price { font-size: 1.3rem; font-weight: 700; color: var(--granby-blue); }
        .stock-indicator { font-size: 0.75rem; color: var(--text-muted); display: block; margin-top: 2px; font-weight: 500; }

        .add-cart-trigger { background: var(--granby-yellow); color: var(--granby-blue); border: none; padding: 8px 18px; border-radius: 14px; font-weight: 700; font-size: 0.85rem; cursor: pointer; display: flex; align-items: center; gap: 6px; transition: background 0.2s, transform 0.1s; }
        .add-cart-trigger:hover { background: #e6b800; transform: translateY(-1px); }
        .btn-disabled { background: #e2e8f0; color: #94a3b8; border: none; padding: 8px 18px; border-radius: 14px; font-weight: 600; font-size: 0.85rem; cursor: not-allowed; display: flex; align-items: center; justify-content: center; }

        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(13, 27, 122, 0.4); z-index: 3000; justify-content: center; align-items: center; backdrop-filter: blur(4px); padding: 20px; }
        .qty-modal-card { background: var(--surface); width: 100%; max-width: 360px; padding: 30px 24px; border-radius: 24px; text-align: center; box-shadow: 0 20px 45px rgba(13, 27, 122, 0.15); animation: modalPop 0.2s ease-out; }
        @keyframes modalPop { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }

        .qty-modal-card h2 { color: var(--granby-blue); font-weight: 700; font-size: 1.4rem; }
        .qty-modal-card p { color: var(--text-muted); margin-bottom: 20px; font-size: 0.85rem; }
        .modal-stepper { background: var(--bg-canvas); display: flex; justify-content: space-between; align-items: center; padding: 8px 16px; border-radius: 16px; margin-bottom: 20px; }
        .modal-stepper .step-btn { background: var(--surface); width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 6px rgba(0,0,0,0.05); font-size: 1.3rem; color: var(--granby-blue); border: none; cursor: pointer; font-weight: 600; }
        .modal-stepper input { font-size: 1.8rem; font-weight: 700; width: 60px; border: none; background: transparent; text-align: center; color: var(--granby-blue); }

        .btn-add-modal { background: var(--granby-blue); color: white; width: 100%; padding: 14px; border-radius: 16px; font-weight: 700; border: none; cursor: pointer; font-size: 0.9rem; text-transform: uppercase; transition: background 0.2s; margin-bottom: 14px; letter-spacing: 0.5px; }
        .btn-add-modal:hover { background: var(--granby-blue-hover); }
        .btn-cancel { background: none; border: none; color: #94a3b8; font-weight: 600; text-transform: uppercase; cursor: pointer; font-size: 0.75rem; }
        .btn-cancel:hover { color: var(--danger); }

        .notice-backdrop { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(13, 27, 122, 0.4); z-index: 5000; display: flex; justify-content: center; align-items: center; backdrop-filter: blur(6px); padding: 20px; opacity: 1; }
        .notice-card { background: var(--surface); width: 100%; max-width: 500px; border-radius: 24px; box-shadow: 0 25px 50px -12px rgba(13, 27, 122, 0.25); overflow: hidden; border: 2px solid transparent; animation: modalPop 0.3s cubic-bezier(0.34, 1.56, 0.64, 1); }
        .notice-card.alert-danger { border-color: var(--danger); }
        .notice-card.alert-warning { border-color: var(--granby-yellow); }
        .notice-card.alert-info { border-color: var(--granby-blue); }
        .notice-content { padding: 32px; text-align: center; }
        .notice-badge-container { margin-bottom: 16px; }
        .type-badge { background: #fee2e2; color: var(--danger); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; padding: 6px 16px; border-radius: 20px; letter-spacing: 0.5px; display: inline-block; }
        .alert-warning .type-badge { background: #fef9c3; color: #854d0e; }
        .alert-info .type-badge { background: #e0e7ff; color: var(--granby-blue); }
        .notice-title { color: var(--text-main); font-size: 1.4rem; font-weight: 800; margin-bottom: 12px; }
        .notice-message { color: var(--text-muted); font-size: 0.9rem; line-height: 1.6; margin-bottom: 24px; }
        .notice-actions { display: flex; flex-direction: column; gap: 10px; width: 100%; }
        .btn-notice { width: 100%; padding: 14px; border-radius: 14px; font-weight: 700; font-size: 0.9rem; text-transform: uppercase; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s ease; border: none; text-decoration: none; }
        .btn-notice-primary { background: var(--granby-blue); color: white; }
        .btn-notice-primary:hover { background: var(--granby-blue-hover); }
        .btn-notice-secondary { background: var(--bg-canvas); color: var(--text-muted); }
        .btn-notice-secondary:hover { background: #e2e8f0; color: var(--text-main); }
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
                <li><a href="home.php" class="<?= $current_page == 'home.php' && empty($search_query) ? 'active' : '' ?>"><i class="bi bi-house"></i> Home</a></li>
                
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

    <main class="container">
        <div class="search-inline-row">
            <form action="home.php" method="GET">
                <i class="bi bi-search"></i>
                <input type="hidden" name="cat" value="<?= htmlspecialchars($current_category, ENT_QUOTES, 'UTF-8') ?>">
                <input type="text" name="search" class="search-inline-input" placeholder="Search inside <?= htmlspecialchars(strtolower($current_category), ENT_QUOTES, 'UTF-8') ?>..." value="<?= htmlspecialchars($search_query, ENT_QUOTES, 'UTF-8') ?>">
            </form>
        </div>

        <section class="categories" aria-label="Product categories">
            <?php foreach(['Meals', 'Supplies', 'Drinks', 'Snacks'] as $cat): ?>
                <a href="home.php?cat=<?= urlencode($cat) ?><?= !empty($search_query) ? '&search='.urlencode($search_query) : '' ?>" 
                   class="cat-btn <?= ($current_category === $cat) ? 'active' : '' ?>">
                    <?= $cat ?>
                </a>
            <?php endforeach; ?>
        </section>

        <div class="product-grid">
            <?php 
            if (!empty($products)):
                foreach ($products as $item): 
                    $quantity = intval($item['quantity'] ?? 0);
                    $db_status = $item['status'] ?? 'Available';
                    $is_instock = ($quantity > 0 && strcasecmp($db_status, 'available') === 0);
                    $target_id = intval($item['id']);
                    $main_image = !empty($item['img']) ? trim($item['img']) : '';
                    $item_category = $item['category'] ?? '';
                    $lowercase_name = strtolower(trim($item['name']));

                    // --- INVENTORY DESCRIPTION PLACEHOLDER CLEANUP ---
                    if (!empty($item['description']) && trim($item['description']) !== 'sfsfsaf') {
                        $short_desc = htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8');
                    } else {
                        if (strpos($lowercase_name, 'siopao') !== false) {
                            $short_desc = "Soft, steaming hot traditional steamed bun stuffed with savory meat fillings.";
                        } elseif (strpos($lowercase_name, 'lugaw') !== false) {
                            $short_desc = "A warm rice porridge cooked until soft and smooth, perfect for campus mornings.";
                        } elseif (strpos($lowercase_name, 'egg') !== false) {
                            $short_desc = "Freshly prepared hard boiled egg, packed with clean protein.";
                        } else {
                            $short_desc = "Delicious campus " . htmlspecialchars(strtolower($item_category), ENT_QUOTES, 'UTF-8') . " treat.";
                        }
                    }

                    // --- IMAGE ROUTING STRATEGY ---
                    if (!empty($main_image)) {
                        $image_src = "images/" . $main_image;
                    } else {
                        if (strpos($lowercase_name, 'siopao') !== false) {
                            $image_src = "images/siopao.jpg";
                        } elseif (strpos($lowercase_name, 'lugaw') !== false) {
                            $image_src = "images/lugaw.jpg";
                        } elseif (strpos($lowercase_name, 'boiled egg') !== false) {
                            $image_src = "images/boiled egg.jpg";
                        } elseif (strpos($lowercase_name, 'spaghetti') !== false) {
                            $image_src = "images/Spaghetti.jpg";
                        } else {
                            $image_src = "images/granby_logo.png";
                        }
                    }
            ?>
                    <div class="food-card <?= !$is_instock ? 'disabled-card' : '' ?>" id="product-card-<?= $target_id ?>">
                        <span class="badge <?= $is_instock ? 'badge-available' : 'badge-unavailable' ?>" id="badge-text-<?= $target_id ?>">
                            <?= $is_instock ? 'Available' : 'Out of Stock' ?>
                        </span>

                        <div class="food-img" onclick="<?= $is_instock ? "window.location.href='item_details.php?id=".$target_id."';" : "event.stopPropagation();" ?>">
                            <img src="<?= htmlspecialchars($image_src, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>" onerror="this.src='images/granby_logo.png';">
                        </div>
                        
                        <div class="food-info">
                            <div class="food-details-group">
                                <h3><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <?php if (strtolower($item_category) !== 'supplies' && strtolower($item_category) !== 'drinks'): ?>
                                    <p><?= $short_desc ?></p>
                                <?php else: ?>
                                    <p style="visibility: hidden;"></p>
                                <?php endif; ?>
                            </div>
                            
                            <div class="price-row">
                                <div>
                                    <span class="price">₱<?= number_format($item['price'], 2) ?></span>
                                    <span class="stock-indicator" id="stock-count-text-<?= $target_id ?>" style="<?= !$is_instock ? 'display:none;' : '' ?>">
                                        <?= $quantity ?> left
                                    </span>
                                </div>
                                
                                <div id="action-wrapper-<?= $target_id ?>">
                                    <?php if ($is_instock): ?>
                                        <button class="add-cart-trigger" 
                                                id="cart-btn-<?= $target_id ?>"
                                                data-max-stock="<?= $quantity ?>"
                                                onclick="openSharedModal(event, <?= $target_id ?>, '<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>', this)">
                                            + Add
                                        </button>
                                    <?php else: ?>
                                        <button class="btn-disabled" type="button" disabled>
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
            <?php 
                endforeach; 
            else: 
            ?>
                <div style="text-align: center; padding: 80px 20px; color: var(--text-muted); grid-column: 1 / -1;">
                    <i class="bi bi-egg-fried" style="font-size: 2.5rem; display: block; margin-bottom: 12px; opacity: 0.5;"></i>
                    No items found matching your criteria right now.
                </div>
            <?php endif; ?>
        </div>
    </main>

    <div id="globalQtyModal" class="modal-overlay" onclick="closeSharedModal()">
        <div class="qty-modal-card" onclick="event.stopPropagation();">
            <h2>Set Quantity</h2>
            <p id="modalProductName">Product Name</p>
            
            <div class="modal-stepper">
                <button class="step-btn" onclick="changeSharedQty(-1)">-</button>
                <input type="number" id="globalQtyVal" value="1" readonly>
                <button class="step-btn" onclick="changeSharedQty(1)">+</button>
            </div>

            <button class="btn-add-modal" id="modalSubmitButton" onclick="submitSharedAction('add')">Add to Cart</button>
            <button class="btn-cancel" onclick="closeSharedModal()">Cancel</button>
        </div>
    </div>

    <?php if ($live_alert): 
        $alertType = htmlspecialchars($live_alert['alert_type'] ?? 'info', ENT_QUOTES, 'UTF-8');
        $tagLabel = ($alertType === 'danger') ? 'Urgent Alert' : (($alertType === 'warning') ? 'Warning' : 'Notice');
    ?>
    <div id="broadcastNoticeOverlay" class="notice-backdrop" data-alert-id="<?= intval($live_alert['id']) ?>">
        <div class="notice-card alert-<?= $alertType ?>">
            <div class="notice-content">
                <div class="notice-badge-container">
                    <span class="type-badge"><?= $tagLabel ?></span>
                </div>
                <h2 class="notice-title"><?= htmlspecialchars($live_alert['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p class="notice-message"><?= nl2br(htmlspecialchars($live_alert['message'], ENT_QUOTES, 'UTF-8')) ?></p>
                
                <div class="notice-actions">
                    <?php if (!empty($live_alert['action_url'])): ?>
                        <a href="<?= htmlspecialchars($live_alert['action_url'], ENT_QUOTES, 'UTF-8') ?>" class="btn-notice btn-notice-primary">
                            View Details <i class="bi bi-arrow-right"></i>
                        </a>
                    <?php endif; ?>
                    <button onclick="dismissPremiumModal()" class="btn-notice btn-notice-secondary">
                        Dismiss
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script>
        let activeProductId = null;
        let maxAllowedStock = 999; 
        let activeTriggerButton = null;
        const csrfToken = "<?= $_SESSION['csrf_token'] ?? ''; ?>";

        function openSharedModal(event, id, name, buttonElement) {
            event.stopPropagation(); 
            activeProductId = id;
            activeTriggerButton = buttonElement;
            maxAllowedStock = parseInt(buttonElement.getAttribute('data-max-stock')) || 1;
            
            document.getElementById('modalProductName').textContent = name;
            document.getElementById('globalQtyVal').value = 1;
            document.getElementById('globalQtyModal').style.display = 'flex';
        }

        function closeSharedModal() {
            document.getElementById('globalQtyModal').style.display = 'none';
            activeProductId = null;
        }

        function changeSharedQty(delta) {
            const input = document.getElementById('globalQtyVal');
            if (input) {
                let newVal = parseInt(input.value) + delta;
                if (newVal >= 1 && newVal <= maxAllowedStock) { 
                    input.value = newVal; 
                }
            }
        }

        function submitSharedAction(actionType) {
            if (!activeProductId) return;

            const qty = parseInt(document.getElementById('globalQtyVal').value);
            const submitBtn = document.getElementById('modalSubmitButton');
            submitBtn.textContent = "Processing...";
            submitBtn.disabled = true;

            const formData = new FormData();
            formData.append('product_id', activeProductId);
            formData.append('quantity', qty);
            formData.append('action', actionType);
            formData.append('csrf_token', csrfToken);

            fetch('process_cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) throw new Error('Network response failure.');
                return response.json();
            })
            .then(data => {
                submitBtn.textContent = "Add to Cart";
                submitBtn.disabled = false;
                closeSharedModal();
                
                if (data.status === 'success') {
                    let badge = document.getElementById('header-cart-badge-num');
                    const normalizedCount = parseInt(data.cart_count) || 0;

                    if (normalizedCount > 0) {
                        if (!badge) {
                            const container = document.getElementById('header-cart-container');
                            badge = document.createElement('span');
                            badge.id = 'header-cart-badge-num';
                            badge.className = 'cart-inline-badge';
                            container.appendChild(badge);
                        }
                        badge.textContent = normalizedCount;
                    } else if (badge) {
                        badge.remove();
                    }
                } else {
                    alert(data.message || "Could not complete action.");
                }
            })
            .catch(error => {
                console.error('Error:', error);
                submitBtn.textContent = "Add to Cart";
                submitBtn.disabled = false;
            });
        }

        function dismissPremiumModal() {
            const overlay = document.getElementById('broadcastNoticeOverlay');
            if (overlay) {
                const alertId = overlay.getAttribute('data-alert-id');
                const d = new Date();
                d.setTime(d.getTime() + (24 * 60 * 60 * 1000));
                document.cookie = "dismissed_alert_" + alertId + "=1;expires=" + d.toUTCString() + ";path=/";
                overlay.style.display = 'none';
            }
        }
    </script>
</body>
</html>