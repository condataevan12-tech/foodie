<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// 1. Ensure the user is actually logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$user_id = intval($_SESSION['user_id']);

// 2. Connect to database - Fixed port to 3306 to match your cart.php config
$conn = new mysqli("localhost", "root", "", "foodie_db", 3306);
if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
    exit();
}

// ==========================================
// ACTION 1: HANDLE AJAX DELETION (TRASH CAN)
// ==========================================
if (isset($_POST['action']) && $_POST['action'] === 'delete') {
    $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;

    if ($product_id > 0) {
        // Remove from the MySQL database table permanently
        $stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ? AND item_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $user_id, $product_id);
            $stmt->execute();
            $stmt->close();
        }

        // Remove from active PHP Session memory cleanly
        unset($_SESSION['cart'][$product_id]);

        // Return clean success response back to interface
        echo json_encode([
            'status' => 'success',
            'cart_count' => count($_SESSION['cart'] ?? [])
        ]);
        exit();
    }

    echo json_encode(['status' => 'error', 'message' => 'Invalid product ID.']);
    exit();
}

// ==========================================
// ACTION 2: HANDLE QUANTITY STEPPER SYNCING (+/-)
// ==========================================
if (isset($_POST['cart_data'])) {
    $incoming_cart = json_decode($_POST['cart_data'], true);

    if (is_array($incoming_cart)) {
        
        // Prepare statement outside the loop for optimization
        $stmt = $conn->prepare("INSERT INTO cart (user_id, item_id, quantity) VALUES (?, ?, ?) 
                                ON DUPLICATE KEY UPDATE quantity = ?");
        
        foreach ($incoming_cart as $id => $data) {
            $product_id = intval($id);
            
            // Handle both structural formats gracefully
            $qty = is_array($data) ? intval($data['qty'] ?? 1) : intval($data);

            if ($qty > 0) {
                // CRITICAL FIX: Retain the original timestamp if it exists, otherwise generate a fresh one
                $existing_timestamp = isset($_SESSION['cart'][$product_id]['added_at']) 
                                      ? intval($_SESSION['cart'][$product_id]['added_at']) 
                                      : time();

                // Save both properties smoothly to Session
                $_SESSION['cart'][$product_id] = [
                    'qty' => $qty,
                    'added_at' => $existing_timestamp
                ];

                // Sync database record
                if ($stmt) {
                    $stmt->bind_param("iiii", $user_id, $product_id, $qty, $qty);
                    $stmt->execute();
                }
            } else {
                // Defensive handling: If quantity drops to zero or below, treat it as a delete
                unset($_SESSION['cart'][$product_id]);
                $del_stmt = $conn->prepare("DELETE FROM cart WHERE user_id = ? AND item_id = ?");
                if ($del_stmt) {
                    $del_stmt->bind_param("ii", $user_id, $product_id);
                    $del_stmt->execute();
                    $del_stmt->close();
                }
            }
        }
        
        if ($stmt) {
            $stmt->close();
        }
        
        echo json_encode(['status' => 'success']);
        exit();
    }
}

echo json_encode(['status' => 'error', 'message' => 'No valid operation requested.']);
exit();
?>