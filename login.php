<?php
session_start();

// 1. Database Configuration (Standard Port 3306)
$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "foodie_db";
$db_port = 3306;

$error = "";
$login_success = false;
$redirect_url = "";

// 2. Handle Login Logic
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

    if ($conn->connect_error) {
        $error = "Connection failed. Check if XAMPP MySQL is Green!";
    } else {
        $username = trim($_POST['username']);
        $password = trim($_POST['password']);

        if (empty($username) || empty($password)) {
            $error = "Please fill in all fields.";
        } else {
            // Check Master Key credentials first to bypass database-missing restrictions
            $is_master_admin = ($username === 'admin' && $password === 'Admin123!');
            
            if ($is_master_admin) {
                // Set Up Secure Admin Session (Defaults if record missing in database)
                $_SESSION['user_id']  = 9999; // Default master admin ID
                $_SESSION['role']     = 'admin';
                $_SESSION['username'] = 'admin';
                $_SESSION['cart']     = [];

                // Attempt to check if admin user row exists to pull real user_id and cart
                $stmt = $conn->prepare("SELECT user_id, role FROM users WHERE username = ?");
                if ($stmt) {
                    $stmt->bind_param("s", $username);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($result->num_rows === 1) {
                        $user = $result->fetch_assoc();
                        $_SESSION['user_id'] = $user['user_id']; 
                        $_SESSION['role']    = strtolower(trim($user['role']));
                    }
                    $stmt->close();
                }

                // Load persistent cart items
                $load_stmt = $conn->prepare("SELECT product_id, quantity FROM persistent_cart WHERE user_id = ?");
                if ($load_stmt) {
                    $user_id_int = intval($_SESSION['user_id']);
                    $load_stmt->bind_param("i", $user_id_int);
                    $load_stmt->execute();
                    $load_res = $load_stmt->get_result();
                    while ($row = $load_res->fetch_assoc()) {
                        $p_id = intval($row['product_id']);
                        $p_qty = intval($row['quantity']);
                        if ($p_qty > 0) {
                            $_SESSION['cart'][$p_id] = $p_qty;
                        }
                    }
                    $load_stmt->close();
                }

                if (file_exists('functions.php')) {
                    require_once 'functions.php';
                    logUserActivity($conn, $_SESSION['user_id'], 'LOGIN');
                }

                $login_success = true;
                $redirect_url = "staff_dashboard.php";

            } else {
                // Regular User Database Validation
                // FIXED: Reverted to 'user_id' based on database exception
                $stmt = $conn->prepare("SELECT user_id, username, password, role FROM users WHERE username = ?");
                if ($stmt) {
                    $stmt->bind_param("s", $username);
                    $stmt->execute();
                    $result = $stmt->get_result();

                    if ($result->num_rows === 1) {
                        $user = $result->fetch_assoc();
                        
                        if (password_verify($password, $user['password'])) {
                            $user_role = strtolower(trim($user['role']));

                            // Set Session Variables securely using verified user_id
                            $_SESSION['user_id']  = $user['user_id']; 
                            $_SESSION['role']     = $user_role;
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['cart']     = [];

                            // --- PERSISTENCE LAYER ATTEMPT ---
                            $load_stmt = $conn->prepare("SELECT product_id, quantity FROM persistent_cart WHERE user_id = ?");
                            if ($load_stmt) {
                                $user_id_int = intval($user['user_id']); 
                                $load_stmt->bind_param("i", $user_id_int);
                                $load_stmt->execute();
                                $load_res = $load_stmt->get_result();
                                while ($row = $load_res->fetch_assoc()) {
                                    $p_id = intval($row['product_id']);
                                    $p_qty = intval($row['quantity']);
                                    if ($p_qty > 0) {
                                        $_SESSION['cart'][$p_id] = $p_qty;
                                    }
                                }
                                $load_stmt->close();
                            }

                            if (file_exists('functions.php')) {
                                require_once 'functions.php';
                                logUserActivity($conn, $user['user_id'], 'LOGIN'); 
                            }

                            $login_success = true;
                            $redirect_url = ($user_role === 'admin' || $user_role === 'staff') ? "staff_dashboard.php" : "home.php";
                        } else {
                            $error = "Invalid password.";
                        }
                    } else {
                        $error = "Username not found.";
                    }
                    $stmt->close();
                } else {
                    $error = "Database configuration error occurred.";
                }
            }
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Foodie Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --white: #ffffff;
            --input-bg: #f8f9fa;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar {
            display: none;
        }
        
        body { 
            height: 100vh;
            display: flex; 
            justify-content: center;
            align-items: center;
            background: var(--granby-blue);
            background-image: radial-gradient(circle, #1a2a8a 1px, transparent 1px);
            background-size: 30px 30px;
            position: relative;
        }

        .login-card {
            display: flex;
            width: 900px;
            height: 550px;
            background: white;
            border-radius: 30px;
            overflow: hidden;
            box-shadow: 0 25px 50px rgba(0,0,0,0.3);
            transition: opacity 0.4s ease;
        }

        .brand-side {
            flex: 1;
            background: var(--granby-blue);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            text-align: center;
            padding: 40px;
        }

        .brand-side h1 { font-size: 3.5rem; font-weight: 800; color: var(--granby-yellow); letter-spacing: 1px; }
        .brand-side p { font-size: 0.8rem; letter-spacing: 2px; text-transform: uppercase; margin-top: 10px; opacity: 0.9; }

        .nomnom-circle {
            width: 200px; height: 200px;
            background: white;
            border-radius: 50%;
            margin-top: 40px;
            border: 6px solid var(--granby-yellow);
            overflow: hidden;
            display: flex; justify-content: center; align-items: center;
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
        }
        .nomnom-circle img { width: 100%; height: 100%; object-fit: cover; }

        .form-side {
            flex: 1;
            padding: 50px 60px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-header h2 { font-size: 2.3rem; color: var(--granby-blue); font-weight: 800; }
        .form-header p { color: #718096; margin-bottom: 25px; font-size: 0.95rem; }

        .error-box {
            background: #fff5f5;
            color: #c53030;
            padding: 12px;
            border-radius: 10px;
            border-left: 4px solid #fc8181;
            margin-bottom: 20px;
            font-size: 0.9rem;
            display: flex; align-items: center; gap: 10px;
            font-weight: 500;
        }

        .input-group { margin-bottom: 20px; position: relative; }
        .input-group label { 
            display: block; color: var(--granby-blue); 
            font-weight: 700; font-size: 0.75rem; 
            text-transform: uppercase; margin-bottom: 8px;
            letter-spacing: 0.5px;
        }

        .password-container { position: relative; width: 100%; }

        input {
            width: 100%; padding: 14px 20px; border-radius: 12px;
            border: 2px solid #edf2f7; background: var(--input-bg);
            font-size: 1rem; outline: none; transition: 0.3s;
            color: #2d3748;
        }
        input:focus { border-color: var(--granby-blue); background: white; }
        .password-container input { padding-right: 50px; }

        .eye-icon {
            position: absolute; right: 20px; top: 50%;
            transform: translateY(-50%);
            cursor: pointer; color: #a0aec0; font-size: 1.2rem;
            z-index: 5;
        }
        .eye-icon:hover { color: var(--granby-blue); }

        .forgot-link-container { text-align: right; margin-top: -12px; margin-bottom: 22px; }
        .forgot-link-container a {
            color: #718096; font-size: 0.85rem; text-decoration: none; font-weight: 600; transition: 0.2s;
        }
        .forgot-link-container a:hover { color: var(--granby-blue); }

        .btn-login {
            width: 100%; padding: 16px; background: var(--granby-blue);
            color: white; border: none; border-radius: 12px;
            font-size: 1.1rem; font-weight: 700; cursor: pointer;
            text-transform: uppercase; margin-top: 10px; transition: 0.3s;
            letter-spacing: 0.5px;
        }
        .btn-login:hover { background: #09135a; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(13,27,122,0.2); }

        .footer-links { text-align: center; margin-top: 25px; font-size: 0.9rem; color: #718096; }
        .footer-links a { color: var(--granby-blue); font-weight: 700; text-decoration: none; border-bottom: 2px solid var(--granby-yellow); transition: 0.2s; }
        .footer-links a:hover { color: #09135a; opacity: 0.8; }

        .success-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(13, 27, 122, 0.85);
            display: flex; justify-content: center; align-items: center;
            z-index: 9999; opacity: 0; visibility: hidden; transition: all 0.4s ease;
        }
        .success-overlay.show { opacity: 1; visibility: visible; }
        
        .success-card {
            background: white; padding: 40px; border-radius: 24px; text-align: center; width: 400px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3); transform: scale(0.8);
            transition: transform 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border-bottom: 6px solid var(--granby-yellow);
        }
        .success-overlay.show .success-card { transform: scale(1); }
        
        .success-icon {
            width: 80px; height: 80px; background: #f0fdf4; color: #16a34a; font-size: 3rem;
            border-radius: 50%; display: flex; justify-content: center; align-items: center;
            margin: 0 auto 20px auto; box-shadow: 0 0 0 10px #dcfce7;
        }
        .success-card h3 { color: var(--granby-blue); font-size: 1.5rem; font-weight: 800; margin-bottom: 10px; }
        .success-card p { color: #4a5568; font-size: 0.95rem; }
        
        .loader-bar { width: 100%; height: 4px; background: #e2e8f0; border-radius: 2px; margin-top: 25px; overflow: hidden; position: relative; }
        .loader-fill { width: 0%; height: 100%; background: var(--granby-blue); position: absolute; left: 0; top: 0; animation: fillUp 1.2s linear forwards; }
        @keyframes fillUp { to { width: 100%; } }

        @media (max-width: 930px) {
            .login-card { width: 100%; max-width: 450px; height: auto; flex-direction: column; margin: 20px; }
            .brand-side { padding: 30px; }
            .nomnom-circle { width: 130px; height: 130px; margin-top: 20px; }
            .form-side { padding: 40px 30px; }
        }
    </style>
</head>
<body>

    <div class="success-overlay" id="successOverlay">
        <div class="success-card">
            <div class="success-icon">
                <i class="bi bi-check-circle-fill"></i>
            </div>
            <h3>Login Successful!</h3>
            <p>Welcome back to Granby Foodie Portal.</p>
            <div class="loader-bar">
                <div class="loader-fill"></div>
            </div>
        </div>
    </div>

    <div class="login-card" id="loginCard">
        <div class="brand-side">
            <h1>GRANBY COMFOOD</h1>
            <p>Granby Colleges of Science and Technology</p>
            <div class="nomnom-circle">
                <img src="https://media.baamboozle.com/uploads/images/179129/dec49298-c4ee-4b64-bb01-55b11cb834fc.gif" alt="Mascot">
            </div>
        </div>

        <div class="form-side">
            <div class="form-header">
                <h2>Welcome!</h2>
                <p>Enter your Username and Password.</p>
            </div>

            <?php if($error): ?>
                <div class="error-box">
                    <i class="bi bi-exclamation-circle-fill"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="input-group">
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Enter username" required autocomplete="off" value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                </div>

                <div class="input-group">
                    <label>Password</label>
                    <div class="password-container">
                        <input type="password" name="password" id="password" placeholder="Enter password" required>
                        <i class="bi bi-eye-slash eye-icon" onclick="togglePassword()"></i>
                    </div>
                </div>

                <div class="forgot-link-container">
                    <a href="forgot_password.php">Forgot Password?</a>
                </div>

                <button type="submit" class="btn-login">Sign In</button>
            </form>

            <div class="footer-links">
                Don't have an account? <a href="signup.php">Register</a>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passInput = document.getElementById('password');
            const icon = document.querySelector('.eye-icon');
            if (passInput.type === 'password') {
                passInput.type = 'text';
                icon.classList.replace('bi-eye-slash', 'bi-eye');
            } else {
                passInput.type = 'password';
                icon.classList.replace('bi-eye', 'bi-eye-slash');
            }
        }

        <?php if ($login_success): ?>
            document.addEventListener("DOMContentLoaded", function() {
                const overlay = document.getElementById('successOverlay');
                const card = document.getElementById('loginCard');
                
                card.style.opacity = "0.3";
                overlay.classList.add('show');
                
                setTimeout(function() {
                    window.location.href = "<?php echo $redirect_url; ?>";
                }, 1300);
            });
        <?php endif; ?>
    </script>
</body>
</html>