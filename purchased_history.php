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

// Securely fetching order history
$query = "SELECT * FROM orders WHERE user_id = ? ORDER BY order_date DESC";
$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders | Granby Portal</title>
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

        .history-container {
            width: 100%;
            max-width: 1000px;
            background: var(--white);
            border-radius: 20px;
            box-shadow: 0 30px 60px rgba(0,0,0,0.5);
            overflow: hidden;
        }

        /* Header Navigation */
        .history-header {
            padding: 30px 50px;
            display: flex;
            align-items: center;
            justify-content: space-between;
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

        .header-title h1 { color: var(--granby-blue); font-size: 1.8rem; font-weight: 800; }

        /* Tabs Navigation */
        .profile-tabs {
            display: flex;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
            padding: 0 50px;
        }

        .tab-item {
            padding: 18px 25px;
            text-decoration: none;
            color: #94a3b8; font-weight: 700; font-size: 0.9rem;
            display: flex; align-items: center; gap: 10px;
            border-bottom: 3px solid transparent;
            transition: 0.3s;
        }

        .tab-item.active {
            color: var(--granby-blue);
            border-bottom: 3px solid var(--granby-blue);
            background: #fff;
        }

        /* Body & Table Wrapper with Responsive Hidden Scrollbars */
        .history-body { 
            padding: 40px 50px; 
            overflow-x: auto;
            -ms-overflow-style: none;  /* Mobile IE/Edge horizontal container control */
            scrollbar-width: none;     /* Firefox fallback */
        }
        .history-body::-webkit-scrollbar {
            display: none;             /* Chrome/Safari horizontal container control */
        }

        .history-table { width: 100%; border-collapse: collapse; }
        .history-table th {
            text-align: left; padding: 15px;
            color: #64748b; font-size: 0.75rem;
            text-transform: uppercase; letter-spacing: 1px;
            border-bottom: 2px solid #f1f5f9;
        }

        .history-table td {
            padding: 20px 15px;
            border-bottom: 1px solid #f1f5f9;
            color: #475569; font-size: 0.9rem;
        }

        .order-id { font-weight: 700; color: var(--granby-blue); }
        .total-price { font-weight: 800; color: #1e293b; }

        /* Status Badges */
        .status-badge {
            padding: 6px 14px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
        }

        .status-completed { background: #ecfdf5; color: var(--success); }
        .status-pending { background: #fffbeb; color: var(--pending); }
        .status-cancelled { background: #fef2f2; color: var(--danger); }

        .btn-view {
            color: var(--granby-blue);
            text-decoration: none;
            font-size: 1.1rem;
            transition: 0.2s;
        }
        .btn-view:hover { color: var(--granby-gold); }

        .empty-state {
            text-align: center; padding: 60px;
            color: #cbd5e1;
        }
        .empty-state i { font-size: 4rem; margin-bottom: 15px; display: block; }

        .footer-tag {
            text-align: center; padding: 25px;
            font-size: 0.75rem; color: #94a3b8;
            letter-spacing: 1.5px; font-weight: 700;
            background: #fafafa; border-top: 1px solid #f1f5f9;
        }

        @media (max-width: 768px) {
            .history-header, .history-body, .profile-tabs { padding: 20px; }
            .history-table th:nth-child(2), .history-table td:nth-child(2) { display: none; }
        }
    </style>
</head>
<body>

<div class="history-container">
    <div class="history-header">
        <div class="header-title">
            <a href="profile.php" class="back-btn"><i class="bi bi-chevron-left"></i></a>
            <h1>Order History</h1>
        </div>
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--granby-blue);">
            <i class="bi bi-person-circle"></i> ID: <?php echo $user_id; ?>
        </div>
    </div>

    <div class="profile-tabs">
        <a href="profile.php" class="tab-item">
            <i class="bi bi-person-badge"></i> Basic Info
        </a>
        <a href="purchased_history.php" class="tab-item active">
            <i class="bi bi-clock-history"></i> Purchased History
        </a>
    </div>

    <div class="history-body">
        <?php if (mysqli_num_rows($result) > 0): ?>
            <table class="history-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Items</th>
                        <th>Order Date</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td class="order-id">#G-<?php echo str_pad($row['id'], 5, '0', STR_PAD_LEFT); ?></td>
                            <td>
                                <div style="max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    <strong><?php echo htmlspecialchars($row['item_name'] ?? 'Order Item'); ?></strong>
                                </div>
                            </td>
                            <td><?php echo date("M d, Y", strtotime($row['order_date'])); ?></td>
                            <td class="total-price">₱<?php echo number_format($row['total_price'], 2); ?></td>
                            <td>
                                <?php 
                                    $status = strtolower($row['status'] ?? 'pending');
                                    $badgeClass = 'status-pending';
                                    if ($status == 'completed' || $status == 'delivered') $badgeClass = 'status-completed';
                                    if ($status == 'cancelled' || $status == 'failed') $badgeClass = 'status-cancelled';
                                ?>
                                <span class="status-badge <?php echo $badgeClass; ?>">
                                    <?php echo htmlspecialchars($row['status'] ?? 'Pending'); ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <a href="view_order.php?id=<?php echo $row['id']; ?>" class="btn-view" title="View Details">
                                    <i class="bi bi-receipt"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="empty-state">
                <i class="bi bi-bag-x"></i>
                <h3>No records found</h3>
                <p>Your purchase history will appear here once you make an order.</p>
                <a href="home.php" style="color: var(--granby-gold); text-decoration: none; font-weight: 700; margin-top: 15px; display: inline-block;">Order Now</a>
            </div>
        <?php endif; ?>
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