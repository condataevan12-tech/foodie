<?php
// 1. START OUTPUT BUFFERING & SESSION MANAGEMENT
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Establish security token validation matrix
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. Database Connection (Standard MySQL Port 3306)
$db_host = "localhost";
$db_port = 3306; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 3. Security Access Control
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$user_id = intval($_SESSION['user_id']);
$current_page = basename($_SERVER['PHP_SELF']);

// Query checks 'user_id' and fetches all user row information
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

$username = !empty($user_data['username']) ? $user_data['username'] : 'user';
$user_handle = "@" . htmlspecialchars($username);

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

// System notifications state tracking payload variables
$submission_success = null;
$submission_error = null;

// --- HANDLE FEEDBACK SUBMISSIONS MATCHING CANTEEN_FEEDBACK SCHEMA ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_feedback'])) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $submission_error = "Security token mismatch configuration error.";
    } else {
        $feed_title = trim($_POST['feedback_type'] ?? 'General Help Request');
        $feed_msg = trim($_POST['feedback_msg'] ?? '');
        $alert_type = "info"; 

        if (empty($feed_msg)) {
            $submission_error = "Please provide your comments or suggestions before submitting.";
        } else {
            $stmt_insert = $conn->prepare("INSERT INTO canteen_feedback (user_id, title, message, alert_type) VALUES (?, ?, ?, ?)");
            $stmt_insert->bind_param("isss", $user_id, $feed_title, $feed_msg, $alert_type);

            if ($stmt_insert->execute()) {
                $submission_success = "Thank you! Your feedback has been received by cafeteria staff.";
            } else {
                $submission_error = "System pipeline failure: " . $conn->error;
            }
            $stmt_insert->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Help Center - Granby Campus Canteen</title>
    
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
            --danger-bg: #fff5f5;
            --danger-border: #fee2e2;
            --light-gray: #f8fafc;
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
        
        /* BACK BUTTON COMPONENT POSITIONING & METRICS PERFECTLY LINKED */
        .back-btn { 
            background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; 
            display: flex; align-items: center; justify-content: center; text-decoration: none; transition: 0.2s ease-in-out; font-size: 1.2rem;
        }
        .back-btn:hover { transform: translateX(-4px); }

        .settings-master-card { 
            background: var(--surface); 
            border-radius: 24px; 
            box-shadow: 0 10px 25px rgba(13,27,122,0.03); 
            overflow: hidden; 
            border: 1px solid var(--border-color); 
            padding: 32px;
        }

        .workspace-tabs { display: flex; gap: 20px; border-bottom: 1px solid var(--border-color); margin-bottom: 30px; }
        .tab-link { padding: 10px 4px; text-decoration: none; color: var(--text-muted); font-size: 0.88rem; font-weight: 600; border-bottom: 2px solid transparent; transition: 0.2s; }
        .tab-link.active { color: var(--granby-blue); border-bottom-color: var(--granby-blue); font-weight: 700; }

        /* TWIN COLUMN CONTENT SPLIT GRID ARCHITECTURE */
        .help-workspace-split { display: grid; grid-template-columns: 1.1fr 0.9fr; gap: 32px; }

        .faq-group-stack { display: flex; flex-direction: column; margin-bottom: 25px; }
        .group-stack-title { 
            font-size: 0.75rem; 
            font-weight: 800; 
            color: var(--granby-blue); 
            text-transform: uppercase; 
            letter-spacing: 0.6px; 
            border-bottom: 1px dashed var(--border-color); 
            padding-bottom: 8px; 
            margin-bottom: 20px;
        }

        .faq-item-box {
            background: var(--light-gray);
            padding: 20px;
            border-radius: 16px;
            margin-bottom: 16px;
            border: 1px solid #f1f5f9;
        }
        .faq-item-box h4 { font-size: 0.92rem; font-weight: 700; color: #1e293b; margin-bottom: 6px; display: flex; align-items: center; gap: 8px; }
        .faq-item-box h4 i { color: var(--granby-blue); }
        .faq-item-box p { font-size: 0.85rem; color: var(--text-muted); line-height: 1.6; }

        /* REFACTORED COMPLIANT SUBMISSION INTERFACE FORM */
        .feedback-form-card {
            background: var(--light-gray);
            border: 1px solid var(--border-color);
            border-radius: 18px;
            padding: 24px;
        }

        .input-group-stack { margin-bottom: 16px; display: flex; flex-direction: column; gap: 8px; }
        .input-group-stack label { font-size: 0.72rem; font-weight: 800; color: var(--text-main); text-transform: uppercase; letter-spacing: 0.5px; }
        
        .form-select-native, .form-textarea-native {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            font-size: 0.85rem;
            outline: none;
            background: #ffffff;
            color: var(--text-main);
            font-weight: 500;
            transition: all 0.2s;
        }
        .form-select-native:focus, .form-textarea-native:focus { border-color: var(--granby-blue); box-shadow: 0 0 0 3px rgba(13,27,122,0.05); }
        .form-textarea-native { resize: none; height: 110px; }
        
        .btn-submit-action {
            background: var(--granby-blue);
            color: #ffffff;
            border: none;
            width: 100%;
            padding: 14px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .btn-submit-action:hover { background: var(--granby-blue-hover); transform: translateY(-1px); }
        
        .system-banner-alert {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .system-banner-alert.success-state { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .system-banner-alert.error-state { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        .contact-channel-box { background: rgba(13, 27, 122, 0.03); padding: 18px; border-radius: 14px; margin-top: 20px; border: 1px dashed var(--border-color); }

        .footer-branding { text-align: center; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); letter-spacing: 1.2px; padding: 24px 0; border-top: 1px dashed var(--border-color); margin-top: 40px; }

        @media (max-width: 850px) {
            body { padding-top: 100px; }
            header { padding: 0 2%; }
            .nav-menu a { padding: 8px 10px; font-size: 0.75rem; gap: 4px; }
            .profile-badge-handle { padding: 4px 10px; font-size: 0.75rem; }
            .help-workspace-split { grid-template-columns: 1fr !important; gap: 24px; }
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
                        <i class="bi bi-person-circle" style="font-size:0.9rem; margin-right: 4px;"></i><?= $user_handle ?>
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
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Help Center</h2>
            </div>
            <div style="font-size: 0.82rem; font-weight: 700; color: var(--granby-blue); background: rgba(13, 27, 122, 0.05); padding: 6px 14px; border-radius: 10px;">
                <i class="bi bi-patch-question"></i> FAQ Portal
            </div>
        </div>

        <div class="settings-master-card">
            <div class="workspace-tabs">
                <a href="profile.php" class="tab-link">Overview</a>
                <a href="settings.php" class="tab-link">Settings</a>
           
            </div>
            
            <div class="help-workspace-split">
                
                <div>
                    <div class="faq-group-stack">
                        <div class="group-stack-title">Ordering Guidelines</div>
                        
                        <div class="faq-item-box">
                            <h4><i class="bi bi-check-circle-fill"></i> How do I place an order?</h4>
                            <p>Navigate to the main home log dashboard tab. Select preferred food menu selections from the panel items, review your cart totals, and confirm checkout layout options.</p>
                        </div>

                        <div class="faq-item-box">
                            <h4><i class="bi bi-exclamation-triangle-fill"></i> Can I modify my order after placement?</h4>
                            <p>Once orders are submitted into the database channel queue, they cannot be retracted manually. Please communicate shifts directly with the canteen counter desk staff.</p>
                        </div>
                    </div>

                    <div class="faq-group-stack">
                        <div class="group-stack-title">Service Policies</div>
                        <div class="faq-item-box">
                            <h4><i class="bi bi-clock-history"></i> Standard Pickup Procedures</h4>
                            <p>Canteen orders are normally systematically ready within 15 minutes post confirmation updates. Secure your collection mapping by verifying your generated User Account ID token numbers.</p>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="group-stack-title">Canteen Feedback Box</div>
                    
                    <div class="feedback-form-card">
                        <?php if($submission_success): ?>
                            <div class="system-banner-alert success-state">
                                <i class="bi bi-check-circle-fill"></i> <?= htmlspecialchars($submission_success) ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($submission_error): ?>
                            <div class="system-banner-alert error-state">
                                <i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($submission_error) ?>
                            </div>
                        <?php endif; ?>

                        <form action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>" method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            
                            <div class="input-group-stack">
                                <label for="feedback_type">Classification Category</label>
                                <select name="feedback_type" id="feedback_type" class="form-select-native">
                                    <option value="General Information">General Comment</option>
                                    <option value="Suggestion Box">Suggestion Box</option>
                                    <option value="Canteen Complaints">Service Complaint</option>
                                    <option value="Technical Bug">Portal Bug Report</option>
                                </select>
                            </div>

                            <div class="input-group-stack">
                                <label for="feedback_msg">Message Details</label>
                                <textarea name="feedback_msg" id="feedback_msg" class="form-textarea-native" placeholder="Type structural observations or recommendations directly into our database pipeline channels..."></textarea>
                            </div>

                            <button type="submit" name="submit_feedback" class="btn-submit-action">
                                <i class="bi bi-send"></i> Submit Feedback
                            </button>
                        </form>
                    </div>

                    <div class="contact-channel-box">
                        <h4 style="font-size: 0.8rem; font-weight: 700; color: var(--granby-blue); margin-bottom: 4px;">Still need assistance?</h4>
                        <p style="font-size: 0.78rem; color: var(--text-muted); line-height: 1.5;">Direct system configuration issues or inquiries straight to the web administration team at <strong>support@granby-comfood.edu</strong>.</p>
                    </div>
                </div>

            </div>

            <div class="footer-branding">
                GRANBY COLLEGES • NAIC, CAVITE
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