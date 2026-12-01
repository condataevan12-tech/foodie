<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome - Foodie Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Brand Colors from your screenshots */
            --foodie-navy: #0d1b7a;      /* The deep blue background */
            --foodie-yellow: #ffcc00;    /* Vibrant yellow for button/border */
            --foodie-white: #ffffff;
            --foodie-text-gray: #718096;
            --foodie-accent-red: #d9534f;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        body { 
            /* Matching the deep blue from your 'Create Account' sidebar */
            background-color: var(--foodie-navy); 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 100vh;
            width: 100vw;
            overflow: hidden;
            position: relative;
        }

        /* Subtle repeating logo pattern on the blue background */
        body::before {
            content: "";
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            background-image: url('images/granby_logo.png'); 
            background-size: 200px;
            background-repeat: repeat;
            opacity: 0.05; 
            z-index: 0;
        }

        /* White Pop-up Card */
        .pop-card {
            background: var(--foodie-white);
            width: 90%;
            max-width: 480px;
            padding: 50px 40px;
            border-radius: 30px;
            text-align: center;
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 1;
            animation: popIn 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        @keyframes popIn {
            from { transform: scale(0.8); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }

        /* Mascot Circle with Yellow Border */
        .mascot-container { 
            width: 180px; 
            height: 180px; 
            background: white; 
            border-radius: 50%; 
            margin: 0 auto 30px;
            overflow: hidden; 
            border: 8px solid var(--foodie-yellow);
            display: flex;
            justify-content: center;
            align-items: center;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }

        .mascot-container img { 
            width: 100%; 
            height: 100%; 
            object-fit: cover; 
        }

        .welcome-text h2 {
            font-size: 2.2rem;
            color: var(--foodie-navy);
            font-weight: 800;
            margin-bottom: 5px;
            text-transform: uppercase;
        }

        .welcome-text .username {
            color: var(--foodie-accent-red);
            display: block;
            font-size: 1.6rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .welcome-text p {
            color: var(--foodie-text-gray);
            font-size: 1rem;
            margin-bottom: 40px;
            line-height: 1.5;
        }

        /* The Big Yellow Action Button */
        .btn-action {
            display: block;
            background: var(--foodie-yellow);
            color: var(--foodie-navy);
            font-size: 1.1rem;
            font-weight: 800;
            padding: 18px;
            border-radius: 15px;
            text-decoration: none;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: all 0.3s ease;
            box-shadow: 0 6px 0px #cca300;
        }

        .btn-action:hover {
            transform: translateY(-3px);
            box-shadow: 0 9px 0px #cca300;
            background: #ffd633;
        }

        .btn-action:active {
            transform: translateY(2px);
            box-shadow: 0 2px 0px #cca300;
        }

        .footer-brand {
            margin-top: 30px;
            font-size: 0.75rem;
            color: #cbd5e0;
            letter-spacing: 2px;
            font-weight: 700;
            text-transform: uppercase;
        }
    </style>
</head>
<body>

    <div class="pop-card">
        <div class="mascot-container">
            <img src="https://media.baamboozle.com/uploads/images/179129/dec49298-c4ee-4b64-bb01-55b11cb834fc.gif" alt="Mascot">
        </div>

        <div class="welcome-text">
            <h2>Welcome</h2>
            <span class="username">@<?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>
            <p>Your account is ready.<br>Let's find something delicious!</p>
        </div>

        <a href="home.php" class="btn-action">GET STARTED</a>
        
        <div class="footer-brand">Granby Colleges • Naic, Cavite</div>
    </div>

</body>
</html>