<?php
session_start();
$message = "";

// Database configuration - Confirmed on Port 3306
$db_host = "localhost";
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 
$db_port = 3306; 

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Direct connection to port 3306
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);
    
    if ($conn->connect_error) { 
        die("Connection failed: " . $conn->connect_error); 
    }

    // Sanitize basic inputs
    $first_name  = mysqli_real_escape_string($conn, $_POST['first_name']);
    $middle_name = mysqli_real_escape_string($conn, $_POST['middle_name']);
    $last_name   = mysqli_real_escape_string($conn, $_POST['last_name']);
    $suffix      = mysqli_real_escape_string($conn, $_POST['suffix']);
    $username    = mysqli_real_escape_string($conn, $_POST['username']);
    $role        = mysqli_real_escape_string($conn, $_POST['role']);
    $password    = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Recovery Configuration Processing
    $security_question = mysqli_real_escape_string($conn, $_POST['security_question']);
    $security_answer   = mysqli_real_escape_string($conn, $_POST['security_answer']);

    // Handle Role-Specific Data
    if ($role === 'student') {
        $id_number = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['student_id'])));
        $course    = mysqli_real_escape_string($conn, $_POST['course']);
        $extra     = mysqli_real_escape_string($conn, $_POST['year_level'] ?? '1st Year');
    } else {
        $id_number = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['teacher_id'])));
        $course    = mysqli_real_escape_string($conn, $_POST['department']);
        $extra     = "Faculty";
    }

    // Validation Requirements
    if (empty($role)) {
        $message = "Please select a registration role.";
    } elseif (!preg_match('/^GC-\d+$/', $id_number)) {
        $message = "ID format must match the 'GC-XXXXXX' format (e.g., GC-123456).";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters long.";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
    } elseif (empty($security_question) || empty($security_answer)) {
        $message = "Please select a security question and provide an answer.";
    } else {
        // 1. Check for Duplicate Username
        $check_user = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
        $check_user->bind_param("s", $username);
        $check_user->execute();
        $check_user->store_result();
        $user_exists = $check_user->num_rows > 0;
        $check_user->close();

        // 2. Check for Duplicate Student / Employee School ID
        $check_id = $conn->prepare("SELECT user_id FROM users WHERE student_id = ?");
        $check_id->bind_param("s", $id_number);
        $check_id->execute();
        $check_id->store_result();
        $id_exists = $check_id->num_rows > 0;
        $check_id->close();

        if ($user_exists) {
            $message = "Username is already taken.";
        } elseif ($id_exists) {
            $message = "This ID Number is already registered to another account.";
        } else {
            // Hash password securely
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            // Prepared statement configuration matching your database columns
            $stmt = $conn->prepare("INSERT INTO users (first_name, middle_name, last_name, suffix, student_id, course, year_level, username, password, role, security_question, security_answer) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssssssssss", $first_name, $middle_name, $last_name, $suffix, $id_number, $course, $extra, $username, $hashed_password, $role, $security_question, $security_answer);

            if ($stmt->execute()) {
                header("Location: login.php?signup=success");
                exit();
            } else {
                $message = "Registration failed: " . $conn->error;
            }
            $stmt->close();
        }
    }
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Foodie Portal</title>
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
        
        html, body {
            height: 100vh;
            width: 100vw;
            display: flex; 
            overflow: hidden;
            background: #f0f2f5;
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar {
            display: none;
        }
        
        .signup-container { display: flex; width: 100%; height: 100%; }

        .brand-side {
            flex: 1;
            background: var(--granby-blue);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 60px;
            color: white;
            text-align: center;
        }

        .brand-title { color: var(--granby-yellow); font-size: 4.5rem; font-weight: 800; text-transform: uppercase; line-height: 1; }
        
        .nomnom-circle { 
            width: 250px; height: 250px; background: white; border-radius: 50%; 
            overflow: hidden; border: 8px solid var(--granby-yellow); margin-top: 30px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            display: flex; justify-content: center; align-items: center;
        }
        .nomnom-circle img { width: 100%; height: 100%; object-fit: cover; }

        .form-side {
            flex: 1.2;
            padding: 40px 80px;
            background: white;
            display: flex;
            flex-direction: column;
            justify-content: center;
            overflow-y: auto;
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        .form-side::-webkit-scrollbar {
            display: none;
        }

        .form-header h2 { font-size: 2.2rem; color: var(--granby-blue); font-weight: 800; }
        .form-header p { color: #718096; margin-bottom: 10px; }
        
        /* Using fractions to build multi-column rows cleanly */
        .form-grid { display: grid; grid-template-columns: repeat(12, 1fr); gap: 15px 20px; margin-top: 20px; }

        .col-12 { grid-column: span 12; }
        .col-6 { grid-column: span 6; }
        .col-4 { grid-column: span 4; }
        .col-3 { grid-column: span 3; }
        .col-2 { grid-column: span 2; }

        .input-group { position: relative; }
        .input-group label { display: block; color: var(--granby-blue); font-weight: 700; font-size: 0.75rem; text-transform: uppercase; margin-bottom: 5px; letter-spacing: 0.5px; }
        
        input, select { 
            width: 100%; padding: 12px 15px; border-radius: 10px; border: 2px solid #edf2f7; 
            background: var(--input-bg); font-size: 0.9rem; outline: none; transition: 0.2s;
        }

        input:focus, select:focus { border-color: var(--granby-blue); background: #fff; }

        .password-field-wrapper { position: relative; width: 100%; }
        .password-field-wrapper input { padding-right: 45px; }

        .eye-icon {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #a0aec0;
            font-size: 1.2rem;
            z-index: 5;
        }

        .btn-register { 
            width: 100%; padding: 16px; background: var(--granby-blue); color: white;
            border: none; border-radius: 12px; font-weight: 700; font-size: 1.1rem;
            margin-top: 30px; cursor: pointer; text-transform: uppercase; transition: 0.3s;
        }

        .btn-register:hover { background: #09135a; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(13, 27, 122, 0.2); }
        .hidden { display: none !important; }
        
        .login-link { text-align: center; margin-top: 20px; color: #718096; font-size: 0.9rem; }
        .login-link a { color: var(--granby-blue); font-weight: 700; text-decoration: none; border-bottom: 2px solid var(--granby-yellow); padding-bottom: 2px; }

        @media (max-width: 900px) {
            .brand-side { display: none; }
            .form-side { padding: 40px; }
            .col-4, .col-3, .col-2 { grid-column: span 6; }
        }
        @media (max-width: 550px) {
            .col-6, .col-4, .col-3, .col-2 { grid-column: span 12; }
        }
    </style>
</head>
<body>

    <div class="signup-container">
        <div class="brand-side">
            <h1 class="brand-title">GRANBY COMFOOD.</h1>
            <p style="letter-spacing: 3px; opacity: 0.9; font-weight: 600; margin-top: 10px;">GRANBY COLLEGES</p>
            <div class="nomnom-circle">
                <img src="https://media.baamboozle.com/uploads/images/179129/dec49298-c4ee-4b64-bb01-55b11cb834fc.gif" alt="Mascot">
            </div>
        </div>

        <div class="form-side">
            <div class="form-header">
                <h2>Create Account</h2>
                <p>Register to start ordering your favorite meals.</p>
            </div>

            <?php if($message): ?>
                <div style="color: #c53030; background: #fff5f5; padding: 12px; border-radius: 8px; margin-bottom: 15px; border-left: 4px solid #fc8181; font-size: 0.85rem; display: flex; align-items: center; gap: 10px;">
                    <i class="bi bi-exclamation-circle-fill"></i> <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-grid">
                    <div class="input-group col-12">
                        <label>Register as</label>
                        <select name="role" id="roleSelect" style="border: 2px solid var(--granby-yellow);" required onchange="toggleFields()">
                            <option value="" disabled selected> Select Role </option>
                            <option value="student">Student</option>
                            <option value="teacher">Teacher / Staff</option>
                        </select>
                    </div>

                    <div class="input-group col-4">
                        <label>First Name</label>
                        <input type="text" name="first_name" required>
                    </div>
                    <div class="input-group col-3">
                        <label>Middle Name</label>
                        <input type="text" name="middle_name" placeholder="Optional">
                    </div>
                    <div class="input-group col-3">
                        <label>Last Name</label>
                        <input type="text" name="last_name" required>
                    </div>
                    <div class="input-group col-2">
                        <label>Suffix</label>
                        <input type="text" name="suffix" placeholder="Jr.">
                    </div>

                    <div class="input-group student-field hidden col-6">
                        <label>Student ID</label>
                        <input type="text" name="student_id" id="student_id" placeholder="GC-XXXXXX">
                    </div>
                    <div class="input-group student-field hidden col-6">
                        <label>Course</label>
                        <select name="course">
                            <option value="BSIT">BSIT</option>
                            <option value="BSBA">BSBA</option>
                            <option value="BSCS">BSCS</option>
                            <option value="BSCRIM">BSCRIM</option>
                            <option value="BSA">BSA</option>
                            <option value="BSTM">BSTM</option>
                            <option value="BSED">BSED</option>
                        </select>
                    </div>
                    <div class="input-group student-field hidden col-12">
                        <label>Year Level</label>
                        <select name="year_level">
                            <option value="1st Year">1st Year</option>
                            <option value="2nd Year">2nd Year</option>
                            <option value="3rd Year">3rd Year</option>
                            <option value="4th Year">4th Year</option>
                        </select>
                    </div>

                    <div class="input-group teacher-field hidden col-6">
                        <label>Employee ID</label>
                        <input type="text" name="teacher_id" id="teacher_id" placeholder="GC-XXXXXX">
                    </div>
                    <div class="input-group teacher-field hidden col-6">
                        <label>Department</label>
                        <select name="department">
                            <option value="IT Dept">IT/CS Department</option>
                            <option value="Accountancy">Accountancy</option>
                            <option value="Criminology">Criminology</option>
                            <option value="Education">Education</option>
                            <option value="Tourism">Tourism</option>
                            <option value="Business Admin">Business Admin</option>
                        </select>
                    </div>

                    <div class="input-group col-12">
                        <label>Username</label>
                        <input type="text" name="username" required>
                    </div>

                    <div class="input-group col-12">
                        <label>Account Security Recovery Question</label>
                        <select name="security_question" required style="border: 2px solid #e2e8f0;">
                            <option value="" disabled selected> Choose a Recovery Question </option>
                            <option value="What was the name of your first elementary school?">What was the name of your first elementary school?</option>
                            <option value="What is the name of your favorite childhood pet?">What is the name of your favorite childhood pet?</option>
                            <option value="In what city or town did your parents meet?">In what city or town did your parents meet?</option>
                            <option value="What was your favorite food growing up?">What was your favorite food growing up?</option>
                        </select>
                    </div>

                    <div class="input-group col-12">
                        <label>Secret Security Answer</label>
                        <input type="text" name="security_answer" placeholder="Type your confidential answer here" required autocomplete="off">
                    </div>

                    <div class="input-group col-6">
                        <label>Password</label>
                        <div class="password-field-wrapper">
                            <input type="password" name="password" id="password" minlength="8" required>
                            <i class="bi bi-eye-slash eye-icon" onclick="togglePassword('password', this)"></i>
                        </div>
                    </div>

                    <div class="input-group col-6">
                        <label>Confirm Password</label>
                        <div class="password-field-wrapper">
                            <input type="password" name="confirm_password" id="confirm_password" required>
                            <i class="bi bi-eye-slash eye-icon" onclick="togglePassword('confirm_password', this)"></i>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-register">Register Account</button>
            </form>

            <p class="login-link">Already have an account? <a href="login.php">Sign In</a></p>
        </div>
    </div>

    <script>
        function toggleFields() {
            const role = document.getElementById('roleSelect').value;
            const sFields = document.querySelectorAll('.student-field');
            const tFields = document.querySelectorAll('.teacher-field');
            
            const studentIdInput = document.getElementById('student_id');
            const teacherIdInput = document.getElementById('teacher_id');

            if (role === 'student') {
                sFields.forEach(f => f.classList.remove('hidden'));
                tFields.forEach(f => f.classList.add('hidden'));
                studentIdInput.required = true;
                teacherIdInput.required = false;
                teacherIdInput.value = "";
            } else if (role === 'teacher') {
                tFields.forEach(f => f.classList.remove('hidden'));
                sFields.forEach(f => f.classList.add('hidden'));
                teacherIdInput.required = true;
                studentIdInput.required = false;
                studentIdInput.value = "";
            }
        }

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