<!<?php
session_start();

if (!isset($_SESSION['name'])) {
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Success - TastyTime</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --bg-pink: #f3a6a6;
            --success-green: #28a745;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        body { 
            background-color: var(--bg-pink); 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 100vh; 
            overflow: hidden; 
        }

        .phone-container { 
            width: 360px; 
            height: 720px; 
            background: var(--granby-blue); 
            border-radius: 40px; 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            box-shadow: 0 30px 60px rgba(0,0,0,0.4); 
            position: relative;
        }

        
        .modal-box {
            width: 85%;
            background: white;
            border-radius: 30px;
            padding: 45px 25px;
            text-align: center;
            position: relative;
            box-shadow: 0 15px 35px rgba(0,0,0,0.3);
            border-bottom: 6px solid var(--granby-yellow);
        }

        /* The Success Icon Wrapper */
        .icon-circle {
            width: 90px;
            height: 90px;
            background: #e8f5e9;
            color: var(--success-green);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            font-size: 50px;
        }

        h2 {
            color: var(--granby-blue);
            font-size: 1.6rem;
            font-weight: 800;
            margin-bottom: 10px;
            text-transform: uppercase;
        }

        p {
            color: #555;
            font-size: 1rem;
            line-height: 1.5;
            margin-bottom: 35px;
        }

        .user-name {
            color: var(--granby-blue);
            font-weight: 700;
            display: block;
        }

        .btn-continue {
            display: block;
            width: 100%;
            padding: 16px;
            background: var(--granby-yellow); 
            color: var(--granby-blue);
            text-decoration: none;
            border-radius: 15px;
            font-weight: 800;
            font-size: 1.1rem;
            text-transform: uppercase;
            transition: all 0.2s;
            box-shadow: 0 5px 15px rgba(255, 204, 0, 0.3);
        }

        .btn-continue:hover {
            transform: translateY(-2px);
            background: #ffd633;
        }

        .btn-continue:active {
            transform: translateY(1px);
        }

        /* Background Decoration */
        .decor {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            overflow: hidden;
            border-radius: 40px;
            pointer-events: none;
        }

        .circle {
            position: absolute;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
        }
    </style>
</head>
<body>
    <div class="phone-container">
        
        <div class="decor">
            <div class="circle" style="width: 200px; height: 200px; top: -50px; right: -50px;"></div>
            <div class="circle" style="width: 150px; height: 150px; bottom: -30px; left: -30px;"></div>
        </div>

        <div class="modal-box">
            <div class="icon-circle">
                <i class="bi bi-check-circle-fill"></i>
            </div>
            
            <h2>Success!</h2>
            <p>Welcome back, <span class="user-name"><?php echo htmlspecialchars($_SESSION['name']); ?></span><br>Ready to order something tasty?</p>

            <a href="home.php" class="btn-continue">Order Now</a>
        </div>
    </div>
</body>
</html>