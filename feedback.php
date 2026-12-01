<?php
session_start();

// 1. Database Connection Configuration
$db_host = "localhost";
$db_port = 3306; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// 2. Access Protection Control
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);
$is_admin = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
$current_page = basename($_SERVER['PHP_SELF']);

// Fetch active profile handle
$user_query = "SELECT username FROM users WHERE user_id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_data = $stmt->get_result()->fetch_assoc();
$stmt->close();
$user_handle = "@" . htmlspecialchars($user_data['username'] ?? 'user');

// Global navigation badging metrics
$unread_count = 0;
$test_notified = $conn->query("SHOW COLUMNS FROM orders LIKE 'is_notified'");
if ($test_notified && $test_notified->num_rows > 0) {
    $badge_q = "SELECT COUNT(*) AS unread FROM orders WHERE user_id = ? AND is_notified = 0";
    $stmt_b = $conn->prepare($badge_q);
    $stmt_b->bind_param("i", $user_id);
    $stmt_b->execute();
    $unread_count = intval($stmt_b->get_result()->fetch_assoc()['unread'] ?? 0);
    $stmt_b->close();
}
$cart_badge_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

// 3. Form Submission Handler Engine
$status_message = "";
$status_type = ""; // 'success' or 'error'

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $feedback_type = trim($_POST['feedback_type']);
    $message = trim($_POST['message']);
    
    if (empty($feedback_type) || empty($message)) {
        $status_message = "Please complete all fields before sending your thoughts.";
        $status_type = "error";
    } else {
        $insert_q = "INSERT INTO canteen_feedback (user_id, feedback_type, message) VALUES (?, ?, ?)";
        if ($stmt_i = $conn->prepare($insert_q)) {
            $stmt_i->bind_param("iss", $user_id, $feedback_type, $message);
            if ($stmt_i->execute()) {
                $status_message = "Thank you! Your feedback has been safely shared with the canteen staff.";
                $status_type = "success";
            } else {
                $status_message = "System fault processing data. Please try again later.";
                $status_type = "error";
            }
            $stmt_i->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Feedback Box - Granby Campus Canteen</title>
    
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
            --success: #22c55e;
            --light-gray: #f8fafc;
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
        body::-webkit-scrollbar {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        body { 
            padding-top: 130px; 
            padding-bottom: 60px; 
        }

        /* Header Architecture */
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
            display: inline-flex; align-items: center; gap: 6px;
        }
        .nav-menu a:hover, .nav-menu a.active { color: var(--granby-yellow); background: rgba(255, 255, 255, 0.1); }

        .notif-badge { background: var(--danger); color: white; font-size: 9px; padding: 2px 6px; border-radius: 10px; font-weight: 700; margin-left: 2px; }
        .cart-inline-badge { background: var(--granby-yellow); color: var(--granby-blue); font-size: 10px; padding: 2px 6px; border-radius: 10px; font-weight: 700; margin-left: 2px; }

        .profile-badge-handle { 
            font-size: 0.8rem; font-weight: 600; color: white; background: rgba(255, 255, 255, 0.12); padding: 6px 14px; border-radius: 20px; text-decoration: none;
        }
        .profile-badge-handle:hover, .profile-badge-handle.active { color: var(--granby-blue); background: var(--granby-yellow); }
        .logout-link { color: rgba(255, 255, 255, 0.7); font-size: 0.8rem; text-transform: uppercase; font-weight: 700; text-decoration: none; margin-left: 5px; }

        /* Exact Layout Alignment Container */
        .container { max-width: 1100px; margin: 0 auto; padding: 0 2%; width: 100%; }
        
        .back-btn { 
            background: var(--granby-yellow); color: var(--granby-blue); width: 42px; height: 42px; border-radius: 14px; 
            display: flex; align-items: center; justify-content: center; text-decoration: none; transition: 0.2s ease-in-out; font-size: 1.2rem;
        }
        .back-btn:hover { transform: translateX(-4px); }

        /* Master Card Box (Sized exactly like settings layout) */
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

        /* Form Sub-Elements */
        .form-label {
            display: block; font-size: 0.75rem; font-weight: 800; color: var(--granby-blue);
            text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 8px;
        }

        .form-control {
            width: 100%; padding: 14px 16px; font-size: 0.92rem; font-family: 'Poppins', sans-serif;
            background: var(--light-gray); border: 1px solid var(--border-color); border-radius: 14px;
            color: var(--text-main); transition: all 0.2s ease; outline: none; margin-bottom: 20px;
        }
        .form-control:focus {
            background: #fff; border-color: var(--granby-yellow);
            box-shadow: 0 4px 12px rgba(13, 27, 122, 0.04);
        }

        textarea.form-control { resize: none; min-height: 140px; }

        /* Status Alerts Matching App Theme */
        .status-alert {
            padding: 16px; border-radius: 14px; font-size: 0.88rem; font-weight: 600;
            margin-bottom: 24px; display: flex; align-items: center; gap: 10px;
        }
        .status-alert.success { background: #f0fdf4; color: var(--success); border: 1px solid #bbf7d0; }
        .status-alert.error { background: #fff5f5; color: var(--danger); border: 1px solid #fee2e2; }

        .submit-btn {
            background: var(--granby-blue); color: white; border: none;
            padding: 14px 28px; font-size: 0.9rem; font-weight: 700; border-radius: 14px;
            cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 8px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .submit-btn:hover { background: var(--granby-blue-hover); transform: translateY(-1px); }

        .footer-branding { text-align: center; font-size: 0.75rem; font-weight: 700; color: var(--text-muted); letter-spacing: 1.2px; padding: 24px 0; border-top: 1px dashed var(--border-color); margin-top: 40px; }

        @media (max-width: 850px) {
            body { padding-top: 100px; }
            .nav-menu { display: none; }
        }
    </style>
</head>
<body>

    <!-- Header System -->
    <header>
        <div class="header-left">
            <div class="logo-box"><i class="bi bi-egg-fried"></i></div>
            <a href="home.php" class="brand">GRANBY <span>COMFOOD</span></a>
        </div>
        <nav aria-label="Main Navigation">
            <ul class="nav-menu">
                <li><a href="home.php"><i class="bi bi-house"></i> Home</a></li>
                <li>
                    <a href="notifications.php">
                        <i class="bi bi-bell"></i> Notifications
                        <?php if ($unread_count > 0): ?><span class="notif-badge"><?= $unread_count ?></span><?php endif; ?>
                    </a>
                </li>
                <li><a href="my_orders.php"><i class="bi bi-receipt"></i> My Orders</a></li>
                <li>
                    <a href="cart.php">
                        <i class="bi bi-cart"></i> Cart
                        <?php if ($cart_badge_count > 0): ?><span class="cart-inline-badge"><?= $cart_badge_count ?></span><?php endif; ?>
                    </a>
                </li>
                <li style="margin-left: 10px; display: flex; align-items: center; gap:10px;">
                    <a href="profile.php" class="profile-badge-handle active">
                        <i class="bi bi-person-circle" style="margin-right: 4px;"></i><?= $user_handle ?>
                    </a>
                    <a href="logout.php" class="logout-link">Logout</a>
                </li>
            </ul>
        </nav>
    </header>

    <div class="container">
        <!-- Title & Exact Button Row Grid Positioning -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <a href="settings.php" class="back-btn" title="Back to Settings"><i class="bi bi-arrow-left"></i></a>
                <h2 style="color: var(--granby-blue); margin: 0; font-weight: 800; font-size: 1.8rem;">Settings</h2>
            </div>
            <div style="font-size: 0.82rem; font-weight: 700; color: var(--granby-blue); background: rgba(13, 27, 122, 0.05); padding: 6px 14px; border-radius: 10px;">
                <i class="bi bi-person-badge"></i> ID-<?php echo $user_id; ?>
            </div>
        </div>

        <!-- Sized Workspace Base Block -->
        <div class="settings-master-card">
            <div class="workspace-tabs">
                <a href="profile.php" class="tab-link">Overview</a>
                <a href="settings.php" class="tab-link active">Settings</a>
            </div>
            
            <?php if (!empty($status_message)): ?>
                <div class="status-alert <?= $status_type ?>">
                    <i class="bi <?= $status_type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                    <span><?= $status_message ?></span>
                </div>
            <?php endif; ?>

            <!-- Feedback Submission Core Grid -->
            <form action="feedback.php" method="POST" style="max-width: 650px;">
                
                <label class="form-label" for="feedback_type">Feedback Category</label>
                <select name="feedback_type" id="feedback_type" class="form-control" required>
                    <option value="" disabled selected> Select Feedback</option>
                    <option value="Menu Suggestion">Menu Suggestion (Meals you want added)</option>
                    <option value="Food Quality">Food Quality & Taste</option>
                    <option value="Canteen Service">Staff Service & Waiting Time</option>
                    <option value="App System Bug">System Bug / Portal Error</option>
                    <option value="Other Concerns">Other Campus Canteen Concerns</option>
                </select>

                <label class="form-label" for="message">Your Suggestions & Recommendations</label>
                <textarea name="message" id="message" class="form-control" placeholder="Write your specific insights or canteen recommendations here..." required></textarea>

                <button type="submit" class="submit-btn">
                    <i class="bi bi-send-check"></i> Send Feedback Record
                </button>
            </form>

            <div class="footer-branding">
                GRANBY COLLEGES • NAIC, CAVITE
            </div>
        </div>
    </div>

</body>
</html>