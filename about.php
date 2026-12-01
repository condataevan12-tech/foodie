<?php
session_start();

// 1. Database Connection (Standard Port 3306)
$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "foodie_db";
$db_port = 3306;

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Database Connection failed: " . $conn->connect_error);
}

// 2. Soft Session Verification (Maintains current header state)
$is_logged_in = false;
$user_data = null;

if (isset($_SESSION['user_id'])) {
    $is_logged_in = true;
    $user_id = $_SESSION['user_id'];

    // Fetch user details safely
    $query = "SELECT * FROM users WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - Granby ComFood Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-blue-dark: #09135a;
            --granby-yellow: #ffcc00;
            --white: #ffffff;
            --text-main: #1e293b;
            --text-muted: #e2e8f0;
            --bg-card: rgba(255, 255, 255, 0.06);
            --border-card: rgba(255, 255, 255, 0.12);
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

        /* STICKY NAVBAR HEADER MATCHING THE HOMEPAGE */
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

        /* ABOUT CONTENT WRAPPER CONTAINER */
        .about-container {
            flex: 1;
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        /* MAIN STATEMENT CARD MAPPING */
        .about-card-master {
            background: var(--bg-card);
            border: 1px solid var(--border-card);
            border-radius: 28px;
            padding: 50px;
            backdrop-filter: blur(10px);
            box-shadow: 0 20px 45px rgba(0,0,0,0.15);
        }

        .about-card-master h1 {
            font-size: 2.8rem;
            color: var(--granby-yellow);
            font-weight: 800;
            margin-bottom: 25px;
            letter-spacing: -0.5px;
        }

        .about-card-master p {
            font-size: 1.1rem;
            color: var(--text-muted);
            line-height: 1.75;
            margin-bottom: 35px;
            text-align: justify;
        }

        .about-card-master p.highlight-statement {
            border-top: 1px dashed rgba(255, 255, 255, 0.15);
            padding-top: 30px;
            color: var(--white);
            font-weight: 500;
        }

        /* ACTION HUBS SECTION BUTTON */
        .action-hub {
            display: flex;
            justify-content: flex-start;
            margin-top: 10px;
        }

        .btn-hub {
            padding: 12px 26px;
            background: var(--granby-yellow);
            color: var(--granby-blue) !important;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.2s ease-in-out;
        }

        .btn-hub:hover {
            background: #ffe066;
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(255, 204, 0, 0.25);
        }

        /* SYSTEM TRADEMARK CREDITS FOOTER PANEL */
        .footer-credit {
            text-align: center;
            padding: 25px;
            color: rgba(255,255,255,0.6);
            font-size: 0.8rem;
            font-weight: 600;
            background: var(--granby-blue-dark);
            border-top: 1px solid rgba(255,255,255,0.05);
            margin-top: auto;
        }

        /* RESPONSIVE DESIGN ADJUSTMENTS BREAKPOINTS */
        @media (max-width: 930px) {
            .navbar { padding: 20px 30px; }
            .about-container { padding: 40px 20px; }
            .about-card-master { padding: 35px; }
            .about-card-master h1 { font-size: 2.2rem; }
            .about-card-master p { font-size: 1rem; }
        }
    </style>
</head>
<body>

    <nav class="navbar" aria-label="Main Navigation">
        <a href="homepage.php" class="logo">GRANBY COMFOOD<span>.</span></a>
        
        <ul class="nav-links">
            <li><a href="homepage.php">Home</a></li>
            <li><a href="about.php" class="active">About</a></li>
            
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

    <div class="about-container">
        
        <div class="about-card-master">
            <h1>About Us</h1>
            
            <p>The Digital School Canteen System is a technology-based platform developed to improve the efficiency and convenience of school canteen operations. The system enables users to order food digitally, monitor transactions, and reduce waiting time through a fast and organized process.</p>
            
            <p class="highlight-statement">We aim to provide a reliable and user-friendly service that enhances the overall canteen experience for students, teachers, and staff while promoting a more modern and efficient school environment.</p>
            
            <div class="action-hub">
                <?php if ($is_logged_in && $user_data): ?>
                    <?php if (strtolower($user_data['role']) === 'admin' || strtolower($user_data['role']) === 'staff'): ?>
                        <a href="staff_dashboard.php" class="btn-hub"><i class="bi bi-arrow-left-circle"></i> Return to Management Panel</a>
                    <?php else: ?>
                        <a href="home.php" class="btn-hub"><i class="bi bi-arrow-left-circle"></i> Return to Foodie Dashboard</a>
                    <?php endif; ?>
                <?php else: ?>
                   
                <?php endif; ?>
            </div>
        </div>

    </div>

    <div class="footer-credit">GRANBY COLLEGES • NAIC, CAVITE</div>

</body>
</html>
<?php 
$conn->close(); 
?>