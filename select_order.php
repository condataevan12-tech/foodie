<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Database Connection (Port 3307 for XAMPP Localhost Stack)
$db_host = "localhost";
$db_port = 3307; 
$db_user = "root";
$db_pass = ""; 
$db_name = "foodie_db"; 

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name, $db_port);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Security Check: Redirect to login if user session does not exist
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$query = "SELECT * FROM products WHERE id = ?";
$stmt = $conn->prepare($query);
$item = null;

if ($stmt) {
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$item) {
    die("<div style='font-family:Poppins,sans-serif; text-align:center; margin-top:50px;'><h3>Product not found or unavailable.</h3><a href='home.php'>Return Home</a></div>");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customize Order - Granby ComFood</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --bg-canvas: #f4f7fe;
            --surface: #ffffff;
            --text-main: #1e293b;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --ease-out-expo: cubic-bezier(0.16, 1, 0.3, 1);
            --transition: all 250ms var(--ease-out-expo);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        body { 
            background-color: var(--bg-canvas); 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            padding: 20px;
        }
        
        .app-container { 
            width: 100%;
            max-width: 400px; 
            height: 780px; 
            background: var(--surface); 
            border-radius: 32px; 
            overflow: hidden; 
            position: relative; 
            display: flex; 
            flex-direction: column; 
            box-shadow: 0 15px 35px rgba(13, 27, 122, 0.06);
            border: 1px solid var(--border-color);
        }
        
        /* Top Image Header Section */
        .item-header { position: relative; width: 100%; height: 260px; background: #e2e8f0; }
        .item-header img { width: 100%; height: 100%; object-fit: cover; }
        
        .back-btn { 
            position: absolute; 
            top: 24px; 
            left: 24px; 
            background: var(--surface); 
            width: 42px; 
            height: 42px; 
            border-radius: 50%; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            text-decoration: none; 
            color: var(--granby-blue); 
            box-shadow: 0 4px 12px rgba(0,0,0,0.1); 
            transition: var(--transition);
            font-size: 1.1rem;
        }
        .back-btn:hover {
            transform: scale(1.05);
            background: var(--granby-yellow);
        }

        .details-container { padding: 25px; flex-grow: 1; overflow-y: auto; scrollbar-width: none; }
        .details-container::-webkit-scrollbar { display: none; }
        
        .item-title { font-size: 1.45rem; font-weight: 800; color: var(--granby-blue); letter-spacing: -0.5px; }
        .item-price { font-size: 1.25rem; color: var(--granby-blue); font-weight: 700; margin-bottom: 20px; }

        /* Choice Customization Row Items */
        .option-group { margin-top: 24px; }
        .option-group h4 { font-size: 0.75rem; color: var(--text-muted); margin-bottom: 12px; text-transform: uppercase; letter-spacing: 1px; font-weight: 700; }
        
        .option-item { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            padding: 16px 18px; 
            border: 1px solid var(--border-color); 
            border-radius: 16px; 
            margin-bottom: 10px; 
            cursor: pointer;
            transition: var(--transition);
            background: var(--surface);
        }
        .option-item span { font-size: 0.95rem; font-weight: 600; color: var(--text-main); }
        .option-item input { accent-color: var(--granby-blue); width: 20px; height: 20px; cursor: pointer; }
        
        /* Interactive Highlight Modifiers */
        .option-item:hover { border-color: #cbd5e1; background: #f8fafc; }
        .option-item.selected { border-color: var(--granby-blue); background: #f0f3ff; }
        .option-item.selected span { color: var(--granby-blue); }

        /* Bottom Sticky Footer Row */
        .footer-action { padding: 20px 25px 25px; border-top: 1px solid var(--border-color); background: var(--surface); }
        .add-to-cart-btn { 
            width: 100%; 
            background: var(--granby-yellow); 
            color: var(--granby-blue); 
            border: none; 
            padding: 16px; 
            border-radius: 16px; 
            font-weight: 700; 
            font-size: 0.95rem; 
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .add-to-cart-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(255, 204, 0, 0.3);
        }
    </style>
</head>
<body>

<div class="app-container">
    <div class="item-header">
        <a href="home.php" class="back-btn"><i class="bi bi-arrow-left"></i></a>
        <img src="images/<?= htmlspecialchars($item['img'] ?? '') ?>" onerror="this.src='https://via.placeholder.com/400x300';">
    </div>

    <div class="details-container">
        <h2 class="item-title"><?= htmlspecialchars($item['name'] ?? 'Menu Item') ?></h2>
        <p class="item-price">₱<?= number_format($item['price'] ?? 0.00, 2) ?></p>

        <form id="orderForm" action="process_cart.php" method="POST">
            <input type="hidden" name="product_id" value="<?= $id ?>">

            <div class="option-group">
                <h4>Order Type</h4>
                <label class="option-item selected">
                    <span>Ala Carte</span>
                    <input type="radio" name="order_type" value="Ala Carte" checked>
                </label>
                <label class="option-item">
                    <span>With Meal (Drink + Fries)</span>
                    <input type="radio" name="order_type" value="Meal">
                </label>
            </div>

            <div class="option-group">
                <h4>Spice Level</h4>
                <label class="option-item selected">
                    <span>Not Spicy</span>
                    <input type="radio" name="spice" value="Regular" checked>
                </label>
                <label class="option-item">
                    <span>Spicy</span>
                    <input type="radio" name="spice" value="Spicy">
                </label>
            </div>
            
            <div style="height: 40px;"></div> </form>
    </div>

    <div class="footer-action">
        <button type="submit" form="orderForm" class="add-to-cart-btn">
            <i class="bi bi-cart-plus-fill"></i> Add to Order
        </button>
    </div>
</div>

<script>
    // Visual live class toggle when clicking custom radio buttons
    document.querySelectorAll('.option-item input').forEach(input => {
        input.addEventListener('change', function() {
            const parentGroup = this.closest('.option-group');
            parentGroup.querySelectorAll('.option-item').forEach(el => el.classList.remove('selected'));
            
            if(this.checked) {
                this.closest('.option-item').classList.add('selected');
            }
        });
    });
</script>

</body>
</html>