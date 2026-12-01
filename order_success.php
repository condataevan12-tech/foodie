<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Database Connection (FIXED: Synced to Port 3306 to match your setup environment)
$conn = new mysqli("localhost", "root", "", "foodie_db", 3306);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// Security Check: Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// 2. GET ORDER ID FROM REDIRECT URL & ENFORCE REFRESH/URL PROTECTION
if (!isset($_GET['order']) || empty($_GET['order'])) {
    header("Location: home.php");
    exit();
}

$display_order_id = intval($_GET['order']);
$user_id = intval($_SESSION['user_id']);

// DYNAMIC COLUMN DETECTOR FALLBACKS (Checks for item_name and total_price modifications)
$total_column = "total_price"; 
$test_fields = $conn->query("SHOW COLUMNS FROM orders LIKE 'grand_total'");
if ($test_fields && $test_fields->num_rows > 0) { $total_column = "grand_total"; }

$item_column = "item_name";
$test_items = $conn->query("SHOW COLUMNS FROM orders LIKE 'ordered_items'");
if ($test_items && $test_items->num_rows > 0) { 
    $item_column = "ordered_items"; 
} else {
    $test_items2 = $conn->query("SHOW COLUMNS FROM orders LIKE 'items'");
    if ($test_items2 && $test_items2->num_rows > 0) { $item_column = "items"; }
}

// 3. FETCH COMPRESSED RECEIPT DETAILS FOR THE DISPATCHED ORDER
$order_items_summary = "Items summary unavailable";
$order_total_price = 0.00;
$order_status = "pending"; // Standard lowercase default

$stmt = $conn->prepare("SELECT $item_column, $total_column, status FROM orders WHERE id = ? AND user_id = ?");
if ($stmt) {
    $stmt->bind_param("ii", $display_order_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    if ($result) {
        $order_items_summary = $result[$item_column];
        $order_total_price = floatval($result[$total_column]);
        $order_status = strtolower(trim($result['status'])); // Standardize comparison matching
    }
    $stmt->close();
}

// 4. CLEAN UP SESSIONS HERE AFTER A SUCCESSFUL ORDER PLACEMENT
if (isset($_SESSION['cart'])) {
    unset($_SESSION['cart']); 
}
if (isset($_SESSION['buy_now'])) {
    unset($_SESSION['buy_now']);
}

// Calculate the visual timeline CSS width modifications dynamically
$tracker_width = "20%";
if ($order_status === 'preparing' || $order_status === 'cooking') {
    $tracker_width = "50%";
} elseif ($order_status === 'completed' || $order_status === 'ready') {
    $tracker_width = "100%";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Success - Granby Campus Canteen</title>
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
            --success-green: #22c55e;
            --border-color: #e2e8f0;
            --ease-out-expo: cubic-bezier(0.16, 1, 0.3, 1);
            --transition: all 250ms var(--ease-out-expo);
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
            background-color: var(--bg-canvas); 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            min-height: 100vh; 
            padding: 24px;
        }

        .success-card { 
            background: var(--surface); 
            width: 100%; 
            max-width: 480px; 
            border-radius: 24px; 
            padding: 40px; 
            text-align: center; 
            box-shadow: 0 10px 30px rgba(13, 27, 122, 0.04); 
            border: 1px solid var(--border-color);
            animation: cardEntrance 0.5s var(--ease-out-expo) forwards;
        }

        @keyframes cardEntrance {
            from { transform: translateY(20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .icon-wrapper {
            width: 72px; height: 72px;
            background: #f0fdf4;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 20px;
            color: var(--success-green);
            font-size: 2.2rem;
            border: 2px solid #bbf7d0;
            animation: scaleInIcon 0.4s var(--ease-out-expo) 0.1s both;
        }

        @keyframes scaleInIcon {
            from { transform: scale(0); }
            to { transform: scale(1); }
        }
        
        h1 { 
            color: var(--granby-blue); 
            font-weight: 800; 
            margin-bottom: 6px; 
            font-size: 1.65rem;
            letter-spacing: -0.5px;
        }
        
        .instruction { 
            color: var(--text-muted); 
            font-size: 0.85rem; 
            margin-bottom: 25px; 
            line-height: 1.5; 
            font-weight: 500;
        }

        /* --- VISUAL LIVE PROGRESS TRACKER --- */
        .status-tracker {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 0 auto 30px;
            max-width: 340px;
            position: relative;
        }
        .tracker-node {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            z-index: 2;
        }
        .node-dot {
            width: 28px; height: 28px;
            border-radius: 50%;
            background: #e2e8f0;
            color: var(--text-muted);
            font-size: 0.75rem;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700;
            transition: var(--transition);
            border: 2px solid var(--surface);
        }
        .node-label {
            font-size: 0.7rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .tracker-line {
            position: absolute;
            top: 14px; left: 0; right: 0;
            height: 3px;
            background: #e2e8f0;
            z-index: 1;
        }
        .tracker-line-fill {
            height: 100%; 
            width: <?php echo $tracker_width; ?>; /* Adjusted dynamically from database updates */
            background: var(--granby-blue);
            transition: var(--transition);
        }
        
        /* Active Node Modifier Styling states */
        .tracker-node.active .node-dot {
            background: var(--granby-blue);
            color: white;
            box-shadow: 0 0 0 4px rgba(13, 27, 122, 0.15);
        }
        .tracker-node.active .node-label {
            color: var(--granby-blue);
        }
        
        /* --- DYNAMIC RECEIPT BOX BLOCK --- */
        .ref-container { 
            border: 1px solid var(--border-color); 
            background: #f8fafc;
            border-radius: 16px; 
            padding: 20px; 
            margin-bottom: 25px; 
            text-align: left;
        }
        .ref-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px dashed var(--border-color);
        }
        .ref-label { 
            color: var(--text-muted); 
            font-size: 0.72rem; 
            text-transform: uppercase; 
            font-weight: 700; 
            letter-spacing: 0.8px; 
        }
        .ref-number { 
            color: var(--granby-blue); 
            font-size: 1.3rem; 
            font-weight: 800; 
        }
        .receipt-items {
            font-size: 0.82rem;
            color: var(--text-main);
            font-weight: 500;
            line-height: 1.5;
            margin-bottom: 10px;
            word-break: break-word;
        }
        .receipt-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--granby-blue);
            padding-top: 4px;
        }
        
        /* --- ACTION NAVIGATION CLUSTER --- */
        .btn-home { 
            background: var(--granby-yellow); 
            color: var(--granby-blue); 
            text-decoration: none; 
            display: flex; 
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px; 
            border-radius: 12px; 
            font-weight: 700; 
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            transition: var(--transition); 
            margin-bottom: 15px;
        }
        .btn-home:hover { 
            transform: translateY(-1px); 
            box-shadow: 0 6px 15px rgba(255, 204, 0, 0.25); 
        }
        .lnk-track {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--granby-blue);
            text-decoration: none;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: var(--transition);
        }
        .lnk-track:hover {
            color: #050d47;
            gap: 8px;
        }
    </style>
</head>
<body>

<div class="success-card">
    <div class="icon-wrapper">
        <i class="bi bi-check2"></i>
    </div>
    
    <h1>Order Confirmed</h1>
    <p class="instruction">
        Your order status update syncs instantly below. Present your reference number to settle payment adjustments at the canteen desk counter.
    </p>
    
    <div class="status-tracker">
        <div class="tracker-line"><div class="tracker-line-fill"></div></div>
        
        <div class="tracker-node active">
            <div class="node-dot"><i class="bi bi-receipt"></i></div>
            <div class="node-label">Placed</div>
        </div>
        
        <div class="tracker-node <?php if ($order_status === 'preparing' || $order_status === 'cooking' || $order_status === 'completed' || $order_status === 'ready') echo 'active'; ?>">
            <div class="node-dot"><i class="bi bi-fire"></i></div>
            <div class="node-label">Cooking</div>
        </div>
        
        <div class="tracker-node <?php if ($order_status === 'completed' || $order_status === 'ready') echo 'active'; ?>">
            <div class="node-dot"><i class="bi bi-bag-check"></i></div>
            <div class="node-label">Ready</div>
        </div>
    </div>
    
    <div class="ref-container">
        <div class="ref-row">
            <span class="ref-label">Reference ID</span>
            <span class="ref-number">#<?php echo $display_order_id; ?></span>
        </div>
        <div style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; color: var(--text-muted); margin-bottom: 5px; letter-spacing: 0.5px;">Items Ordered:</div>
        <div class="receipt-items">
            <?php echo htmlspecialchars($order_items_summary); ?>
        </div>
        <div class="receipt-total">
            <span>Total Bill:</span>
            <span style="font-size: 1.1rem; font-weight: 800;">₱<?php echo number_format($order_total_price, 2); ?></span>
        </div>
    </div>

    <a href="home.php" class="btn-home">
        <i class="bi bi-house"></i> Continue Shopping
    </a>
    
    <div>
        <a href="my_orders.php" class="lnk-track">Track Orders History <i class="bi bi-arrow-right"></i></a>
    </div>
</div>

</body>
</html>