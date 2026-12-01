<?php
session_start();
// Database connection using Port 3307 as per your local XAMPP setup
$conn = new mysqli("localhost", "root", "", "foodie_db", 3307);

// Check database connection
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// Security Access Control
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);

// Validate if an Order ID is provided via URL parameter
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: purchased_history.php");
    exit();
}

$order_id = intval($_GET['id']);

// Securely fetching individual order details ensuring it belongs to the logged-in user
$query = "SELECT * FROM orders WHERE id = ? AND user_id = ?";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "ii", $order_id, $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($result);

// Redirect back if order doesn't exist or doesn't belong to the user
if (!$order) {
    header("Location: purchased_history.php");
    exit();
}

// Generate uniform Order Reference string
$order_reference = "#G-" . str_pad($order['id'], 5, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Invoice <?php echo $order_reference; ?> | Granby Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --granby-blue: #0d1b7a;
            --granby-gold: #ffcc00;
            --white: #ffffff;
            --bg-light: #f4f7fe;
            --success: #10b981;
            --pending: #f59e0b;
            --danger: #ef4444;
            --text-muted: #94a3b8;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        /* HIDE WINDOW SCROLLBARS BUT RETAIN SCROLLABILITY */
        html, body {
            -ms-overflow-style: none;  /* IE and Edge */
            scrollbar-width: none;     /* Firefox */
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar {
            display: none;             /* Chrome, Safari, and Opera */
        }

        body { 
            background-color: var(--granby-blue); 
            min-height: 100vh;
            padding: 40px 20px; 
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .invoice-container {
            width: 100%;
            max-width: 700px;
            background: var(--white);
            border-radius: 20px;
            box-shadow: 0 30px 60px rgba(0,0,0,0.5);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        /* Header Layout */
        .invoice-header {
            padding: 30px 40px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #f1f5f9;
        }

        .header-title { display: flex; align-items: center; gap: 15px; }
        
        .back-btn {
            background: var(--bg-light);
            color: var(--granby-blue);
            width: 40px; height: 40px;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            text-decoration: none; transition: 0.3s;
        }
        .back-btn:hover { background: var(--granby-gold); transform: translateX(-3px); }

        .header-title h1 { color: var(--granby-blue); font-size: 1.5rem; font-weight: 800; }

        /* Content Summary Blocks */
        .invoice-body { padding: 40px; }

        .meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 35px;
        }

        .meta-item label {
            display: block;
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 800;
            color: var(--text-muted);
            margin-bottom: 5px;
            letter-spacing: 0.5px;
        }

        .meta-item span {
            color: #1e293b;
            font-size: 0.95rem;
            font-weight: 600;
        }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            margin-top: 3px;
        }
        .status-completed { background: #ecfdf5; color: var(--success); }
        .status-pending { background: #fffbeb; color: var(--pending); }
        .status-cancelled { background: #fef2f2; color: var(--danger); }

        /* Pricing Card Structure */
        .receipt-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 25px;
        }

        .receipt-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            color: #475569;
            font-size: 0.95rem;
        }
        .receipt-row:not(:last-child) { border-bottom: 1px dashed #e2e8f0; }

        .receipt-row.total-row {
            border-top: 2px solid #cbd5e1;
            margin-top: 8px;
            padding-top: 15px;
            font-size: 1.2rem;
            font-weight: 800;
            color: var(--granby-blue);
        }

        .item-qty {
            color: var(--text-muted);
            font-size: 0.85rem;
            font-weight: 500;
            margin-left: 5px;
        }

        .footer-tag {
            text-align: center; padding: 25px;
            font-size: 0.75rem; color: var(--text-muted);
            letter-spacing: 1.5px; font-weight: 700;
            background: #fafafa; border-top: 1px solid #f1f5f9;
        }

        @media (max-width: 576px) {
            .invoice-header, .invoice-body { padding: 20px; }
            .meta-grid { grid-template-columns: 1fr; gap: 15px; }
        }
    </style>
</head>
<body>

<div class="invoice-container">
    <div class="invoice-header">
        <div class="header-title">
            <a href="purchased_history.php" class="back-btn"><i class="bi bi-chevron-left"></i></a>
            <h1>Order Invoice</h1>
        </div>
        <div style="font-weight: 700; color: var(--granby-blue); font-size: 1rem;">
            <?php echo $order_reference; ?>
        </div>
    </div>

    <div class="invoice-body">
        <div class="meta-grid">
            <div class="meta-item">
                <label>Order Reference ID</label>
                <span><?php echo $order_reference; ?></span>
            </div>
            <div class="meta-item">
                <label>Date Ordered</label>
                <span><?php echo date("F d, Y • h:i A", strtotime($order['order_date'])); ?></span>
            </div>
            <div class="meta-item">
                <label>Account Owner Reference ID</label>
                <span>ID: <?php echo $user_id; ?></span>
            </div>
            <div class="meta-item">
                <label>Fulfillment Status</label>
                <div>
                    <?php 
                        $status = strtolower($order['status'] ?? 'pending');
                        $badgeClass = 'status-pending';
                        if ($status == 'completed' || $status == 'delivered') $badgeClass = 'status-completed';
                        if ($status == 'cancelled' || $status == 'failed') $badgeClass = 'status-cancelled';
                    ?>
                    <span class="status-badge <?php echo $badgeClass; ?>">
                        <?php echo htmlspecialchars($order['status'] ?? 'Pending'); ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="receipt-card">
            <div class="receipt-row">
                <span>
                    <strong><?php echo htmlspecialchars($order['item_name'] ?? 'Order Item'); ?></strong>
                    <span class="item-qty">x1</span>
                </span>
                <span>₱<?php echo number_format($order['total_price'], 2); ?></span>
            </div>
            
            <div class="receipt-row total-row">
                <span>Grand Total</span>
                <span>₱<?php echo number_format($order['total_price'], 2); ?></span>
            </div>
        </div>
    </div>

    <div class="footer-tag">
        GRANBY COLLEGES • NAIC, CAVITE • PORTAL 2.0
    </div>
</div>

<?php 
mysqli_stmt_close($stmt);
mysqli_close($conn); 
?>
</body>
</html>