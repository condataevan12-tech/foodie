<?php
session_start();
require_once('db_config.php');

// Security Access Control
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Fetching all items using your verified column name 'img'
$query = "SELECT id, name, price, img FROM products";
$result = mysqli_query($conn, $query);

if (!$result) {
    die("Query Failed: " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Canteen Menu | Granby Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --bg-canvas: #f4f7fe;
            --surface: #ffffff;
            --text-main: #0f172a;
            --text-muted: #64748b;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        body { background-color: var(--bg-canvas); color: var(--text-main); padding-top: 95px; }

        nav { 
            background: var(--granby-blue); padding: 0 4%; height: 70px; 
            display: flex; justify-content: space-between; align-items: center; color: white; 
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000; box-shadow: 0 4px 12px rgba(0,0,0,0.05); 
        }
        nav .brand { font-weight: 800; letter-spacing: 0.5px; font-size: 1.1rem; }
        nav a { color: white; text-decoration: none; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        nav a:hover { color: var(--granby-yellow); }

        .menu-container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .grid-layout { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 25px; margin-top: 20px; }

        .menu-card { 
            background: var(--surface); border-radius: 20px; overflow: hidden; 
            box-shadow: 0 10px 25px rgba(0,0,0,0.02); transition: all 0.3s ease; 
            border: 1px solid rgba(0,0,0,0.01); display: flex; flex-direction: column;
        }
        .menu-card:hover { transform: translateY(-5px); box-shadow: 0 15px 30px rgba(13,27,122,0.08); }

        .img-container { height: 200px; background: #fff; padding: 20px; display: flex; align-items: center; justify-content: center; }
        .img-container img { max-width: 100%; max-height: 100%; object-fit: contain; border-radius: 10px; }

        .info-container { padding: 20px; display: flex; flex-direction: column; flex-grow: 1; justify-content: space-between; }
        .item-name { font-size: 1.05rem; font-weight: 700; color: var(--text-main); margin-bottom: 8px; line-height: 1.3; }
        .item-price { color: var(--granby-blue); font-size: 1.3rem; font-weight: 800; margin-bottom: 15px; }

        .view-btn { 
            width: 100%; background: var(--granby-blue); color: white; border: none; 
            padding: 12px; border-radius: 12px; font-weight: 600; font-size: 0.9rem; 
            cursor: pointer; text-decoration: none; text-align: center; display: block; transition: background 0.2s; 
        }
        .view-btn:hover { background: #081152; color: var(--granby-yellow); }
    </style>
</head>
<body>

    <nav>
        <div class="brand">GRANBY CANTEEN</div>
        <a href="cart.php"><i class="bi bi-cart3"></i> View Cart</a>
    </nav>

    <main class="menu-container">
        <h2 style="color: var(--granby-blue); font-weight: 700;"><i class="bi bi-shop-window"></i> Available Products</h2>
        
        <div class="grid-layout">
            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <div class="menu-card">
                    <div class="img-container">
                        <img src="images/<?= htmlspecialchars($row['img'] ?? '') ?>" alt="<?= htmlspecialchars($row['name']) ?>" onerror="this.src='https://via.placeholder.com/200';">
                    </div>
                    
                    <div class="info-container">
                        <div>
                            <h3 class="item-name"><?= htmlspecialchars($row['name']) ?></h3>
                            <div class="item-price">₱<?= number_format($row['price'], 2) ?></div>
                        </div>
                        <a href="item_details.php?id=<?= $row['id'] ?>" class="view-btn">View Options</a>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    </main>

</body>
</html>