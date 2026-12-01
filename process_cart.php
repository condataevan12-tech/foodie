<?php
// Ensure session tracking matches across all directories
ini_set('session.cookie_path', '/');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Session expired. Please log in again.']);
    exit();
}

$user_id = intval($_SESSION['user_id']);

// 2. Database Connection
require_once('db_config.php');
if (!$conn) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
    exit();
}

// Keep session array structures clean
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = array();
}

// 3. Get Post Data
$raw_action = isset($_POST['action']) ? strtolower(trim($_POST['action'])) : 'add';
$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0; // From frontend form payload
$quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;

if ($product_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid product item identification.']);
    exit();
}

// Explicit action mapping
if (str_contains($raw_action, 'del') || str_contains($raw_action, 'rem') || $quantity <= 0) {
    $action = 'delete';
} elseif (str_contains($raw_action, 'updat') || str_contains($raw_action, 'set')) {
    $action = 'update';
} else {
    $action = 'add';
}

// =========================================================================
// ACTION BLOCK A: COMPLETE DELETION
// =========================================================================
if ($action === 'delete') {
    
    // Step 1: Wipe it out of the database table (MATCHED: item_id)
    $delete_query = "DELETE FROM cart WHERE user_id = ? AND item_id = ?";
    $db_success = false;
    
    if ($stmt = $conn->prepare($delete_query)) {
        $stmt->bind_param("ii", $user_id, $product_id);
        if ($stmt->execute()) {
            $db_success = true;
        }
        $stmt->close();
    }

    // Step 2: Wipe it out of the active PHP Session memory arrays
    unset($_SESSION['cart'][$product_id]);
    unset($_SESSION['cart'][(string)$product_id]);

    if ($db_success) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Item permanently removed from cart.',
            'cart_count' => count($_SESSION['cart'])
        ]);
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to remove item from database backend storage.'
        ]);
    }
    exit();
}

// =========================================================================
// ACTION BLOCK B: UPDATE QUANTITY EXPLICITLY (SET DIRECTLY)
// =========================================================================
if ($action === 'update') {
    // Explicitly overwrite the quantity (MATCHED: item_id)
    $save = $conn->prepare("UPDATE cart SET quantity = ? WHERE user_id = ? AND item_id = ?");
    $save->bind_param("iii", $quantity, $user_id, $product_id);
    
    if ($save->execute()) {
        $save->close();
        
        $_SESSION['cart'][$product_id] = $quantity;
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Cart quantity updated successfully.',
            'cart_count' => count($_SESSION['cart'])
        ]);
        exit();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database update error: ' . $save->error]);
        exit();
    }
}

// =========================================================================
// ACTION BLOCK C: ADD QUANTITY (ACCUMULATE)
// =========================================================================
if ($action === 'add') {
    // Check if item is already in database cart (MATCHED: item_id)
    $check = $conn->prepare("SELECT quantity FROM cart WHERE user_id = ? AND item_id = ?");
    $check->bind_param("ii", $user_id, $product_id);
    $check->execute();
    $res = $check->get_result();
    $row = $res->fetch_assoc();
    $check->close();

    if ($row) {
        // Accumulate item quantities (MATCHED: item_id)
        $new_qty = intval($row['quantity']) + $quantity;
        $save = $conn->prepare("UPDATE cart SET quantity = ? WHERE user_id = ? AND item_id = ?");
        $save->bind_param("iii", $new_qty, $user_id, $product_id);
    } else {
        // Insert clean fresh database entry row (MATCHED: item_id)
        $new_qty = $quantity;
        $save = $conn->prepare("INSERT INTO cart (user_id, item_id, quantity) VALUES (?, ?, ?)");
        $save->bind_param("iii", $user_id, $product_id, $new_qty);
    }

    if ($save->execute()) {
        $save->close();
        
        // Sync active session state
        $_SESSION['cart'][$product_id] = $new_qty;
        
        echo json_encode([
            'status' => 'success',
            'message' => 'Item successfully added to cart!',
            'cart_count' => count($_SESSION['cart'])
        ]);
        exit();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database update error: ' . $save->error]);
        exit();
    }
}

echo json_encode(['status' => 'error', 'message' => 'Invalid system request action path executed.']);
exit();
?>