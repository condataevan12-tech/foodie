<?php
session_start();

// 1. Database Connection (Port 3306)
$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "foodie_db";
$db_port = 3306;

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Database Connection failed: " . $conn->connect_error);
}

// 2. Soft Session Verification (Allows public access but tracks active sessions)
$is_logged_in = false;
$user_data = null;

if (isset($_SESSION['user_id'])) {
    $is_logged_in = true;
    $user_id = $_SESSION['user_id'];

    // Fetch logged-in user profile metrics safely
    $query = "SELECT * FROM users WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $stmt->close();
}

// 3. Time Limit Constraint Check for Announcements
$lockout_time = null;
$settings_res = $conn->query("SELECT setting_value FROM system_settings WHERE setting_key = 'inventory_lockout_time'");
if ($settings_res && $row = $settings_res->fetch_assoc()) {
    $lockout_time = $row['setting_value'];
}

// Evaluate if the announcement visibility window has expired
$announcement_expired = false;
if (!empty($lockout_time)) {
    if (time() > strtotime($lockout_time)) {
        $announcement_expired = true;
    }
}

// 4. Fetch the latest live announcement notice ONLY if it hasn't expired yet
$live_alert = null;
if (!$announcement_expired) {
    $ann_query = "SELECT title, message, alert_type FROM system_announcements WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1";
    $ann_result = $conn->query($ann_query);
    if ($ann_result && $ann_result->num_rows > 0) {
        $live_alert = $ann_result->fetch_assoc();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Foodie Portal - Granby Colleges of Science and Technology</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-blue-dark: #09135a;
            --granby-yellow: #ffcc00;
            --white: #ffffff;
            --text-muted: #a0aec0;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }

        html, body {
            -ms-overflow-style: none;
            scrollbar-width: none;
            background-color: var(--granby-blue);
            background-image: radial-gradient(circle, #1a2a8a 1px, transparent 1px);
            background-size: 30px 30px;
            color: var(--white);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar {
            display: none;
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 80px;
            background: var(--white);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .logo { 
            font-size: 1.8rem; 
            font-weight: 800; 
            color: var(--granby-blue); 
            letter-spacing: 0.5px;
            text-decoration: none;
        }
        .logo span { 
            color: var(--granby-yellow); 
        }

        .nav-links { 
            display: flex; 
            gap: 35px; 
            align-items: center; 
            list-style: none; 
        }

        .nav-links a { 
            text-decoration: none; 
            color: #555; 
            font-weight: 600; 
            font-size: 0.95rem;
            transition: 0.2s; 
        }

        .nav-links a:hover, .nav-links a.active { 
            color: var(--granby-blue); 
        }

        .btn-auth {
            padding: 8px 18px;
            background: var(--granby-blue);
            color: white !important;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.85rem;
            transition: 0.2s ease-in-out;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-auth:hover { 
            background: var(--granby-blue-dark); 
            transform: translateY(-1px); 
            box-shadow: 0 4px 10px rgba(13,27,122,0.3);
        }

        .hero-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 40px 80px;
        }

        .hero {
            display: flex;
            width: 100%;
            max-width: 1200px;
            justify-content: space-between;
            align-items: center;
            gap: 50px;
        }

        .hero-text { 
            flex: 1;
            max-width: 600px; 
        }
        
        .hero-text h1 { 
            font-size: 3.5rem; 
            color: var(--granby-yellow); 
            font-weight: 800; 
            line-height: 1.2; 
        }
        
        .hero-text p { 
            font-size: 1.05rem; 
            color: #e2e8f0; 
            margin: 20px 0 30px 0; 
            line-height: 1.6;
        }

        .btn-hero {
            padding: 10px 22px;
            background: var(--granby-yellow);
            color: var(--granby-blue) !important;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: 0.2s ease-in-out;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-hero:hover {
            background: #ffe066;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(255, 204, 0, 0.2);
        }

        .hero-image-side {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .nomnom-circle-landing {
            width: 320px; 
            height: 320px;
            background: var(--white);
            border-radius: 50%;
            border: 8px solid var(--granby-yellow);
            overflow: hidden;
            display: flex; 
            justify-content: center; 
            align-items: center;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
        }
        
        .nomnom-circle-landing img { 
            width: 100%; 
            height: 100%; 
            object-fit: cover; 
        }

        .footer-credit {
            text-align: center;
            padding: 25px;
            color: rgba(255,255,255,0.6);
            font-size: 0.8rem;
            font-weight: 600;
            background: var(--granby-blue-dark);
            border-top: 1px solid rgba(255,255,255,0.05);
        }

        .alert-modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(9, 19, 90, 0.6);
            backdrop-filter: blur(5px);
            z-index: 99999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            animation: fadeInOverlay 0.3s ease-out;
        }

        .alert-modal-box {
            background: var(--white);
            max-width: 520px;
            width: 100%;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 50px rgba(0,0,0,0.3);
            color: #2c3e50;
            animation: popUpBox 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .theme-border-info { border-top: 8px solid #0d1b7a; }
        .theme-border-warning { border-top: 8px solid #f97316; }
        .theme-border-danger { border-top: 8px solid #ef4444; }

        .alert-modal-body { padding: 35px; }
        
        .alert-modal-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .alert-modal-icon { font-size: 1.6rem; line-height: 1; }
        .theme-color-info { color: #0d1b7a; }
        .theme-color-warning { color: #f97316; }
        .theme-color-danger { color: #ef4444; }

        .alert-modal-title {
            margin: 0;
            font-weight: 800;
            font-size: 1.45rem;
            color: #1e293b;
            letter-spacing: -0.3px;
        }

        .alert-modal-msg {
            color: #475569;
            line-height: 1.65;
            font-size: 0.98rem;
            margin-bottom: 28px;
            font-weight: 500;
        }

        .btn-modal-dismiss {
            width: 100%;
            background: #1e293b;
            color: white;
            border: none;
            padding: 14px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s;
        }
        .btn-modal-dismiss:hover { background: #0f172a; }
        .btn-modal-dismiss:active { transform: scale(0.99); }

        @keyframes fadeInOverlay { from { opacity: 0; } to { opacity: 1; } }
        @keyframes popUpBox { from { opacity: 0; transform: translateY(20px) scale(0.95); } to { opacity: 1; transform: translateY(0) scale(1); } }

        @media (max-width: 930px) {
            .navbar { padding: 20px 30px; }
            .hero-container { padding: 40px 30px; }
            .hero { flex-direction: column-reverse; text-align: center; gap: 30px; }
            .hero-text h1 { font-size: 2.5rem; }
            .hero-text { display: flex; flex-direction: column; align-items: center; }
            .nomnom-circle-landing { width: 220px; height: 220px; }
        }
    </style>
</head>
<body>

    <?php if ($live_alert): 
        $alertType = htmlspecialchars($live_alert['alert_type']);
        $borderThemeClass = "theme-border-" . $alertType;
        $colorThemeClass = "theme-color-" . $alertType;
        
        $iconGraphic = "📢";
        if ($alertType === 'warning') { $iconGraphic = "⚠️"; }
        elseif ($alertType === 'danger') { $iconGraphic = "🚨"; }
    ?>
    <div id="homepageNoticeModal" class="alert-modal-backdrop">
        <div class="alert-modal-box <?= $borderThemeClass ?>">
            <div class="alert-modal-body">
                <div class="alert-modal-header">
                    <span class="alert-modal-icon <?= $colorThemeClass ?>"><?= $iconGraphic ?></span>
                    <h2 class="alert-modal-title"><?= htmlspecialchars($live_alert['title']) ?></h2>
                </div>
                <p class="alert-modal-msg"><?= nl2br(htmlspecialchars($live_alert['message'])) ?></p>
                <button onclick="dismissNoticeBoardModal()" class="btn-modal-dismiss">Acknowledge & Continue</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <nav class="navbar">
        <a href="homepage.php" class="logo">GRANBY COMFOOD<span>.</span></a>
        
        <ul class="nav-links">
            <li><a href="homepage.php" class="active">Home</a></li>
            <li><a href="about.php">About</a></li>
            
            <?php if ($is_logged_in && $user_data): ?>
                <?php if (strtolower($user_data['role']) === 'admin' || strtolower($user_data['role']) === 'staff'): ?>
                    <li><a href="staff_dashboard.php" class="btn-auth"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
                <?php else: ?>
                    <li><a href="home.php" class="btn-auth"><i class="bi bi-speedometer2"></i> Dashboard</a></li>
                <?php endif; ?>
            <?php else: ?>
                <li><a href="login.php">Login</a></li>
                <li><a href="signup.php" class="btn-auth"><i class="bi bi-person-plus"></i> Sign In</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <div class="hero-container">
        <header class="hero">
            <div class="hero-text">
                <?php if ($is_logged_in && $user_data): ?>
                    <h1>Welcome Back,<br><?php echo htmlspecialchars($user_data['username']); ?>!</h1>
                    <p>Ready to grab something tasty? Click down below to open your account portal dashboard, manage your food selections, or review current processing orders.</p>
                    
                    <?php if (strtolower($user_data['role']) === 'admin' || strtolower($user_data['role']) === 'staff'): ?>
                        <a href="staff_dashboard.php" class="btn-hero">Open Management Panel</a>
                    <?php else: ?>
                        <a href="home.php" class="btn-hero">Go to Foodie Dashboard</a>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <h1>Where every meal feels familiar.</h1>
                    <p>Skip the long queues at the canteen. Browse available meals, order online, and pick them up fresh between your classes at Granby.</p>
                    <a href="login.php" class="btn-hero">Get Started Now</a>
                <?php endif; ?>
            </div>
            
            <div class="hero-image-side">
                <div class="nomnom-circle-landing">
                    <img src="https://media.baamboozle.com/uploads/images/179129/dec49298-c4ee-4b64-bb01-55b11cb834fc.gif" alt="Mascot Animation">
                </div>
            </div>
        </header>
    </div>

    <div class="footer-credit">GRANBY COLLEGES • NAIC, CAVITE </div>

    <script>
    function dismissNoticeBoardModal() {
        const modal = document.getElementById('homepageNoticeModal');
        if (modal) {
            modal.style.transition = 'opacity 0.2s ease-out';
            modal.style.opacity = '0';
            setTimeout(() => modal.remove(), 200);
        }
    }
    </script>
</body>
</html>
<?php 
$conn->close(); 
?>