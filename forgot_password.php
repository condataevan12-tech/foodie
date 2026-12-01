<?php
session_start();

// Database Configuration (Port 3307 for XAMPP)
$db_host = "localhost";
$db_port = 3306;
$db_user = "root";
$db_pass = "";
$db_name = "foodie_db";

$error = "";
$success = "";

// State tracking variables for the multi-step layout
$step = 1; 
$username_verified = "";
$fetched_question = "";

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
if ($conn->connect_error) {
    $error = "Connection failed. Check if XAMPP MySQL is Green!";
}

// STEP 1: Verify Username and Fetch Security Question
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_step1'])) {
    $username = trim($_POST['username']);
    
    if (empty($username)) {
        $error = "Please enter your username.";
    } else {
        $stmt = $conn->prepare("SELECT username, security_question FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (!empty($user['security_question'])) {
                $step = 2;
                $username_verified = $user['username'];
                $fetched_question = $user['security_question'];
            } else {
                $error = "This account has not set up recovery questions. Contact Admin.";
            }
        } else {
            $error = "Username not found.";
        }
        $stmt->close();
    }
}

// STEP 2: Verify Secret Answer & Reset Password
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action_step2'])) {
    $username = trim($_POST['verified_username']);
    $answer = trim($_POST['security_answer']);
    $new_password = trim($_POST['new_password']);
    $confirm_password = trim($_POST['confirm_password']);
    $fetched_question = $_POST['security_question']; 

    if (empty($answer) || empty($new_password) || empty($confirm_password)) {
        $error = "Please fill out all fields.";
        $step = 2;
        $username_verified = $username;
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
        $step = 2;
        $username_verified = $username;
    } elseif (strlen($new_password) < 8) {
        $error = "Password must be at least 8 characters long.";
        $step = 2;
        $username_verified = $username;
    } else {
        $stmt = $conn->prepare("SELECT security_answer FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if (strtolower($answer) === strtolower($user['security_answer'])) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = ?");
            $update_stmt->bind_param("ss", $hashed_password, $username);
            
            if ($update_stmt->execute()) {
                $success = "Password reset successfully! Redirecting to login...";
                $step = 3; 
                header("refresh:2;url=login.php");
            } else {
                $error = "An error occurred. Please try again.";
                $step = 2;
                $username_verified = $username;
            }
            $update_stmt->close();
        } else {
            $error = "Incorrect answer to security question.";
            $step = 2;
            $username_verified = $username;
        }
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Recovery - Foodie Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --white: #ffffff;
            --input-bg: #f8f9fa;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        /* HIDE WINDOW SYSTEM SCROLLBARS */
        html, body {
            -ms-overflow-style: none;  
            scrollbar-width: none;     
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar {
            display: none;             
        }
        
        body { 
            min-height: 100vh;
            display: flex; 
            justify-content: center;
            align-items: center;
            background: var(--granby-blue);
            background-image: radial-gradient(circle, #1a2a8a 1px, transparent 1px);
            background-size: 30px 30px;
            padding: 20px;
        }

        .login-card {
            display: flex;
            width: 900px;
            min-height: 550px; /* Allows container to grow naturally when extra inputs drop in */
            background: white;
            border-radius: 30px;
            overflow: hidden;
            box-shadow: 0 25px 50px rgba(0,0,0,0.3);
        }

        /* Left Side: Branding Panel */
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

        /* Right Side: Form View Container */
        .form-side {
            flex: 1;
            padding: 50px 60px; 
            display: flex;
            flex-direction: column;
            justify-content: center;
            overflow-y: auto;
            
            /* HIDE INTERNAL CONTAINER SCROLLBARS */
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        .form-side::-webkit-scrollbar {
            display: none;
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

        .success-box {
            background: #ecfdf5;
            color: #065f46;
            padding: 12px;
            border-radius: 10px;
            border-left: 4px solid #34d399;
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

        .question-highlight {
            background: var(--input-bg);
            border: 2px dashed #cbd5e1;
            padding: 14px 20px;
            border-radius: 12px;
            color: #334155;
            font-weight: 600;
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .password-container {
            position: relative;
            width: 100%;
        }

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

        @media (max-width: 930px) {
            .login-card { width: 100%; max-width: 450px; min-height: auto; flex-direction: column; margin: 20px; }
            .brand-side { padding: 30px; }
            .nomnom-circle { width: 130px; height: 130px; margin-top: 20px; }
            .form-side { padding: 40px 30px; }
        }
    </style>
</head>
<body>

    <div class="login-card">
        <div class="brand-side">
            <h1>FOODIE</h1>
            <p>Granby Colleges of Science and Technology</p>
            <div class="nomnom-circle">
                <img src="https://media.baamboozle.com/uploads/images/179129/dec49298-c4ee-4b64-bb01-55b11cb834fc.gif" alt="Mascot">
            </div>
        </div>

        <div class="form-side">
            <div class="form-header">
                <h2>Recovery</h2>
                <p>Recover your profile access security credentials.</p>
            </div>

            <?php if($error): ?>
                <div class="error-box">
                    <i class="bi bi-exclamation-circle-fill"></i> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if($success): ?>
                <div class="success-box">
                    <i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if($step === 1): ?>
                <form method="POST" action="">
                    <input type="hidden" name="action_step1" value="1">
                    <div class="input-group">
                        <label>Username</label>
                        <input type="text" name="username" placeholder="Enter username" required autocomplete="off" value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>
                    <button type="submit" class="btn-login">Verify Account</button>
                </form>
            <?php endif; ?>

            <?php if($step === 2): ?>
                <form method="POST" action="">
                    <input type="hidden" name="action_step2" value="1">
                    <input type="hidden" name="verified_username" value="<?php echo htmlspecialchars($username_verified); ?>">
                    <input type="hidden" name="security_question" value="<?php echo htmlspecialchars($fetched_question); ?>">

                    <div class="input-group">
                        <label>Security Question</label>
                        <div class="question-highlight">
                            <i class="bi bi-question-circle-fill" style="color: var(--granby-blue); margin-right: 5px;"></i> 
                            <?php echo htmlspecialchars($fetched_question); ?>
                        </div>
                    </div>

                    <div class="input-group">
                        <label>Secret Answer</label>
                        <input type="text" name="security_answer" placeholder="Type answer here" required autocomplete="off">
                    </div>

                    <div class="input-group">
                        <label>New Password</label>
                        <div class="password-container">
                            <input type="password" name="new_password" id="new_password" placeholder="Min. 8 characters" minlength="8" required>
                            <i class="bi bi-eye-slash eye-icon" onclick="togglePassword('new_password', this)"></i>
                        </div>
                    </div>

                    <div class="input-group">
                        <label>Confirm Password</label>
                        <div class="password-container">
                            <input type="password" name="confirm_password" id="confirm_password" placeholder="Retype password" required>
                            <i class="bi bi-eye-slash eye-icon" onclick="togglePassword('confirm_password', this)"></i>
                        </div>
                    </div>

                    <button type="submit" class="btn-login">Reset Password</button>
                </form>
            <?php endif; ?>

            <div class="footer-links">
                Remembered your password? <a href="login.php">Sign In</a>
            </div>
        </div>
    </div>

    <script>
        function togglePassword(inputId, icon) {
            const input = document.getElementById(inputId);
            if (input.type === "password") {
                input.type = "text";
                icon.classList.replace("bi-eye-slash", "bi-eye");
            } else {
                input.type = "password";
                icon.classList.replace("bi-eye", "bi-eye-slash");
            }
        }
    </script>
</body>
</html>