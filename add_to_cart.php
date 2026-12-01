<?php
// Force error reporting on at the engine level
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// Set a custom shutdown function to catch hidden compilation errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error !== NULL && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        echo "<div style='padding:20px; background:#fee2e2; border:2px solid #ef4444; color:#991b1b; font-family:sans-serif; margin:20px; border-radius:8px;'>";
        echo "<h3 style='margin-top:0;'>🛑 Hidden Fatal Error Caught!</h3>";
        echo "<strong>Message:</strong> " . $error['message'] . "<br>";
        echo "<strong>File:</strong> " . $error['file'] . "<br>";
        echo "<strong>Line:</strong> " . $error['line'] . "<br>";
        echo "</div>";
    }
});

session_start();

echo "<div style='font-family:sans-serif; padding:20px; max-width:600px; margin:auto;'>";
echo "<h2>🔍 Execution Diagnostic Tracing (with 1-Day Expiry Support)</h2>";
echo "<hr>";

try {
    // 1. Session check
    if (!isset($_SESSION['user_id'])) {
        throw new Exception("User Session missing. You are not logged in.");
    }
    $user_id = intval($_SESSION['user_id']);
    echo "• Logged in as User ID: <strong>$user_id</strong><br>";

    // 2. Incoming parameter check
    if (!isset($_GET['id'])) {
        throw new Exception("URL parameter 'id' is completely missing. Check your homepage HTML links!");
    }
    $product_id = intval($_GET['id']);
    $quantity = isset($_GET['qty']) ? intval($_GET['qty']) : 1;
    echo "• Targeting Product ID: <strong>$product_id</strong> (Qty: $quantity)<br>";

    // 3. Initialize working runtime environment array variables
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    // 4. Calculate accumulation quantities and manage multidimensional time state
    $current_qty = 0;
    $timestamp = time(); // Capture current time for the 1-day validation window

    if (isset($_SESSION['cart'][$product_id])) {
        // Handle fallback if old session was a single integer, otherwise read array payload
        if (is_array($_SESSION['cart'][$product_id])) {
            $current_qty = intval($_SESSION['cart'][$product_id]['qty'] ?? 0);
            
            // If the item is already in the cart and NOT expired, we can keep its original timestamp.
            // If it's over 1 day old, it gets treated as a fresh entry for today.
            if ((time() - intval($_SESSION['cart'][$product_id]['added_at'] ?? 0)) < 86400) {
                $timestamp = intval($_SESSION['cart'][$product_id]['added_at']);
            }
        } else {
            $current_qty = intval($_SESSION['cart'][$product_id]);
        }
    }
    
    $final_qty = $current_qty + $quantity;

    // Save as a multi-dimensional array containing quantity AND creation date
    $_SESSION['cart'][$product_id] = [
        'qty' => $final_qty,
        'added_at' => $timestamp
    ];
    
    echo "• Active runtime session updated! Quantity: <strong>" . $_SESSION['cart'][$product_id]['qty'] . "</strong> | Timestamp: <strong>" . date("Y-m-d H:i:s", $_SESSION['cart'][$product_id]['added_at']) . "</strong><br>";

    // 5. Database execution handling safely isolated (Using your port 3306 as verified in your cart.php)
    echo "• Connecting to database on port 3306... ";
    $conn = @new mysqli("localhost", "root", "", "foodie_db", 3306);

    if ($conn->connect_error) {
        throw new Exception("Database Connection Failure: " . $conn->connect_error);
    }
    echo "<strong>Connected!</strong><br>";

    // Modified query to safely compile and track the 'added_at' timestamp field on duplicate additions
    $query = "INSERT INTO persistent_cart (user_id, product_id, quantity, added_at) VALUES (?, ?, ?, ?) 
              ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), added_at = VALUES(added_at)";
    
    $stmt = $conn->prepare($query);

    if (!$stmt) {
        throw new Exception("SQL Compilation Failed: " . $conn->error . " (If this errors, make sure you ran the ALTER TABLE SQL command to add the 'added_at' column!)");
    }

    $stmt->bind_param("iiii", $user_id, $product_id, $final_qty, $timestamp);
    
    if (!$stmt->execute()) {
        throw new Exception("SQL Insertion Execution Failure: " . $stmt->error);
    }
    
    echo "• Row successfully synchronized with <code>persistent_cart</code> database table.<br>";
    $stmt->close();
    $conn->close();

    echo "<br><div style='background:#dcfce7; color:#166534; padding:15px; border-radius:6px; border:1px solid #bbf7d0;'>";
    echo "🎉 <strong>Success!</strong> Item registered and timestamped securely.<br><br>";
    echo "<a href='cart.php' style='display:inline-block; padding:10px 20px; background:#166534; color:white; text-decoration:none; border-radius:4px; font-weight:bold;'>Go to Cart Page →</a>";
    echo "</div>";

} catch (Exception $e) {
    echo "<br><div style='background:#fee2e2; color:#991b1b; padding:15px; border-radius:6px; border:1px solid #fecaca;'>";
    echo "❌ <strong>An Exception Occurred:</strong><br>" . $e->getMessage();
    echo "</div>";
}

echo "</div>";
?>