<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database configuration (Uses your local MySQL configuration)
require_once('db_config.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Security: Enforce Strict Integer casting for ID validation
$id = isset($_GET['id']) ? intval($_GET['id']) : die("Product ID missing");

// Use Prepared Statements to ensure secure database queries
$stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$item = $result->fetch_assoc();
$stmt->close();

if (!$item) { 
    die("Product not found"); 
}

$product_name = htmlspecialchars($item['name']);
$name_low = strtolower($product_name);
$product_price = floatval($item['price']);

// Determine if the item is a valid meal item
$is_meal = (
    str_contains($name_low, 'adobo') ||
    str_contains($name_low, 'chicken pastil') ||
    str_contains($name_low, 'siomai rice') ||
    str_contains($name_low, 'sinigang') ||
    str_contains($name_low, 'spaghetti') ||
    str_contains($name_low, 'burger') ||
    str_contains($name_low, 'hotdog') ||
    str_contains($name_low, 'menudo') ||
    str_contains($name_low, 'egg')
);

/**
 * 1. DYNAMIC SYSTEM DESCRIPTION FALLBACKS
 * Handled exclusively for meals. Non-meals are kept completely empty.
 */
$short_desc = "";
if ($is_meal) {
    $short_desc = !empty($item['description']) ? htmlspecialchars($item['description']) : match(true) {
        str_contains($name_low, 'adobo')          => "Savory and slow-cooked traditional Filipino stew served with a hot scoop of fluffy white rice.",
        str_contains($name_low, 'chicken pastil') => "Budget-friendly, shredded savory chicken meat wrapped carefully with seasoned steamed rice.",
        str_contains($name_low, 'siomai rice')    => "Steamed pork siomai dimensions served with fresh rice and special chili-garlic oil.",
        str_contains($name_low, 'sinigang')       => "A Filipino home-style favorite—tender meat and fresh vegetables in a sour and savory tamarind-based broth, best served with hot rice.",
        str_contains($name_low, 'spaghetti')      => "Pinoy-style sweet spaghetti sauce topped with sliced red hotdogs and heavily grated cheddar cheese.",
        str_contains($name_low, 'burger')         => "A classic student favorite—savory grilled beef patty inside a toasted, soft bun.",
        str_contains($name_low, 'hotdog')         => "A tender, juicy classic red hotdog inside a warm bun with optional dressing.",
        str_contains($name_low, 'menudo')         => "Hearty stew containing tender pork cubes, diced potatoes, and carrots simmered in rich tomato gravy.",
        str_contains($name_low, 'egg')            => "A fresh, protein-packed perfectly fried sunny-side-up or scrambled egg cooked to order.",
        default                                   => ""
    };
}

/**
 * 2. COMPREHENSIVE INGREDIENTS LIST ASSIGNMENT
 * Only applies ingredients if the item is explicitly a meal.
 */
$ingredients = $is_meal ? match(true) {
    str_contains($name_low, 'adobo')          => ["Pork/Chicken Meat", "Soy Sauce", "Native Vinegar", "Garlic Florets", "Whole Peppercorns", "Laurel Leaves", "Steamed White Rice"],
    str_contains($name_low, 'chicken pastil') => ["Shredded Chicken Breast", "Native Spices", "Soy Sauce", "Garlic Fried Rice Blend", "Wrapped Banana Leaf Profile"],
    str_contains($name_low, 'siomai rice')    => ["Ground Pork Meat", "Shrimp Extracted Essence", "Wonton Wrappers", "Garlic Oils", "Soy Sauce", "Calamansi Essence", "Garlic Rice"],
    str_contains($name_low, 'sinigang')       => ["Pork/Beef Cuts", "Tamarind Sinigang Broth", "Water Spinach (KangKong)", "Radish Slices", "String Beans", "Tomatoes", "Steamed Rice"],
    str_contains($name_low, 'spaghetti')      => ["Premium Pasta Straws", "Sweet-Style Tomato Puree", "Ground Beef/Pork", "Sliced Red Hotdogs", "Grated Cheddar Cheese Dairy"],
    str_contains($name_low, 'burger')         => ["Toasted Sesame Seed Buns", "Flame-Grilled Beef Patty", "Cucumbers", "Signature Mayo-Ketchup Sauce Blend"],
    str_contains($name_low, 'hotdog')         => ["Classic Red Juicy Hotdog Tender", "Toasted Soft Bun", "Ketchup Drizzle", "Yellow Mustard Sauce Dressing"],
    str_contains($name_low, 'menudo')         => ["Diced Choice Pork", "Pork Liver Cuts", "Tomato Sauce reduction", "Cubed Potatoes", "Fresh Carrots", "Bell Peppers", "Hot White Rice"],
    str_contains($name_low, 'egg')            => ["Fresh Grade-A Chicken Egg", "Vegetable Oil Fry Cooking medium", "Pinch of Iodized Salt Flourish"],
    default                                   => []
} : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $product_name ?> | Granby Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { 
            --granby-blue: #0d1b7a; 
            --granby-yellow: #ffcc00; 
            --bg-light: #f4f7fe; 
            --surface: #ffffff;
            --text-dark: #0f172a;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --ease-out-expo: cubic-bezier(0.16, 1, 0.3, 1);
            --transition: all 300ms var(--ease-out-expo);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        
        html, body { 
            background-color: var(--bg-light); 
            min-height: 100vh; 
            display: flex; 
            flex-direction: column;
        }

        /* Sleek customized scrollbar track */
        html::-webkit-scrollbar, body::-webkit-scrollbar { 
            width: 8px;
            background: var(--bg-light);
        }
        html::-webkit-scrollbar-thumb, body::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }
        html::-webkit-scrollbar-thumb:hover, body::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        
        nav { background: var(--granby-blue); padding: 18px 4%; display: flex; justify-content: space-between; align-items: center; color: white; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        nav a { color: white; text-decoration: none; font-weight: 600; font-size: 0.9rem; display: flex; align-items: center; gap: 8px; transition: var(--transition); }
        nav a:hover { color: var(--granby-yellow); }

        .wrapper { flex: 1; display: flex; align-items: center; justify-content: center; padding: 40px 20px; }
        
        .product-card { 
            background: var(--surface); 
            width: 100%; 
            max-width: 1100px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            border-radius: 24px; 
            overflow: hidden; 
            box-shadow: 0 15px 40px rgba(13,27,122,0.04); 
            border: 1px solid var(--border-color); 
        }
        
        .img-panel { padding: 50px; display: flex; align-items: center; justify-content: center; background: #fff; border-right: 1px solid var(--border-color); }
        .img-panel img { width: 100%; max-width: 440px; border-radius: 16px; object-fit: contain; transition: var(--transition); }
        .product-card:hover .img-panel img { transform: scale(1.02); }
        
        .info-panel { padding: 50px; display: flex; flex-direction: column; justify-content: center; background: var(--surface); }
        .price { color: var(--granby-blue); font-size: 3rem; font-weight: 800; letter-spacing: -1px; }
        .product-title { font-size: 2.2rem; font-weight: 800; color: var(--text-dark); margin: 2px 0 20px 0; line-height: 1.2; letter-spacing: -0.5px; }
        
        .details-header { font-size: 0.8rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; border-top: 1px solid var(--border-color); padding-top: 20px; margin-bottom: 10px; letter-spacing: 1px; }
        .description { font-size: 0.95rem; line-height: 1.6; color: #475569; margin-bottom: 25px; }
        
        .ingredients-container { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 30px; }
        .ingredient-tag { background: #f1f5f9; color: #334155; font-size: 0.8rem; font-weight: 600; padding: 6px 14px; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; border: 1px solid #e2e8f0; }
        
        .btn-row { display: flex; gap: 16px; margin-top: 10px; }
        .btn { flex: 1; height: 56px; border-radius: 12px; border: none; font-weight: 700; font-size: 1rem; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: var(--transition); text-transform: uppercase; letter-spacing: 0.5px; }
        .btn-yellow { background: var(--granby-yellow); color: var(--granby-blue); box-shadow: 0 4px 10px rgba(255,204,0,0.15); }
        .btn-yellow:hover { background: #f5c200; transform: translateY(-2px); box-shadow: 0 6px 15px rgba(255,204,0,0.25); }
        .btn-blue { background: var(--granby-blue); color: white; box-shadow: 0 4px 10px rgba(13,27,122,0.15); }
        .btn-blue:hover { background: #071254; transform: translateY(-2px); box-shadow: 0 6px 15px rgba(13,27,122,0.25); }

        @media (max-width: 912px) {
            .product-card { grid-template-columns: 1fr; max-width: 550px; }
            .img-panel { padding: 30px; border-right: none; border-bottom: 1px solid var(--border-color); }
            .info-panel { padding: 35px 30px; }
        }

        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(13, 27, 122, 0.3); backdrop-filter: blur(8px); display: none; justify-content: center; align-items: center; z-index: 1000; }
        .modal-content { background: var(--surface); width: 100%; max-width: 380px; padding: 35px 30px; border-radius: 20px; text-align: center; box-shadow: 0 20px 50px rgba(0,0,0,0.15); border: 1px solid var(--border-color); animation: modalIn 0.3s var(--ease-out-expo); }
        @keyframes modalIn { from { transform: scale(0.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        
        .qty-box { display: flex; align-items: center; justify-content: center; gap: 24px; background: var(--bg-light); padding: 14px; border-radius: 14px; margin: 20px 0 10px 0; border: 1px solid var(--border-color); }
        .qty-btn { width: 40px; height: 40px; border: 1px solid var(--border-color); background: var(--surface); border-radius: 8px; font-size: 1.2rem; font-weight: 700; color: var(--granby-blue); cursor: pointer; transition: var(--transition); }
        .qty-btn:hover { background: var(--granby-blue); color: white; }
        #qty-num { font-size: 1.6rem; font-weight: 700; color: var(--granby-blue); min-width: 40px; user-select: none; }
        
        .subtotal-display { font-size: 0.95rem; font-weight: 700; color: var(--text-dark); margin-bottom: 20px; }
        .subtotal-display span { color: var(--granby-blue); font-weight: 800; }

        .submit-btn { width: 100%; height: 52px; border: none; border-radius: 12px; font-weight: 700; font-size: 0.95rem; text-transform: uppercase; letter-spacing: 0.5px; cursor: pointer; transition: var(--transition); }
        .cancel-txt { margin-top: 16px; color: var(--text-muted); cursor: pointer; font-weight: 700; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.8px; transition: color 0.2s; user-select: none; }
        .cancel-txt:hover { color: #ef4444; }
    </style>
</head>
<body>

    <nav>
        <a href="home.php"><i class="bi bi-arrow-left"></i> Back to Marketplace</a>
        <div style="font-weight: 700; letter-spacing: 0.5px; font-size: 0.9rem;">CONCEPCION CAMPUS CANTEEN</div>
    </nav>

    <main class="wrapper">
        <article class="product-card">
            <div class="img-panel">
                <img src="images/<?= htmlspecialchars($item['img'] ?? '') ?>" alt="<?= $product_name ?>" onerror="this.src='https://via.placeholder.com/600';">
            </div>

            <div class="info-panel">
                <div class="price">₱<?= number_format($product_price, 2) ?></div>
                <h1 class="product-title"><?= $product_name ?></h1>
                
                <?php if (!empty($short_desc)): ?>
                    <h2 class="details-header">Description</h2>
                    <p class="description"><?= $short_desc ?></p>
                <?php endif; ?>

                <?php if (!empty($ingredients)): ?>
                    <h2 class="details-header">Recipe & Ingredients</h2>
                    <div class="ingredients-container">
                        <?php foreach ($ingredients as $ing): ?>
                            <span class="ingredient-tag">
                                <i class="bi bi-patch-check-fill" style="color: var(--granby-blue); font-size:0.85rem;"></i>
                                <?= htmlspecialchars($ing) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="btn-row">
                    <button class="btn btn-yellow" onclick="showPopup('cart')">
                        <i class="bi bi-cart-plus"></i> Add to Cart
                    </button>
                    <button class="btn btn-blue" onclick="showPopup('buy')">
                        Buy Now
                    </button>
                </div>
            </div>
        </article>
    </main>

    <div class="modal-overlay" id="qtyModal">
        <div class="modal-content">
            <h2 style="color: var(--granby-blue); font-weight: 800; font-size: 1.35rem; letter-spacing: -0.5px;">Set Quantity</h2>
            <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 2px; font-weight: 500;"><?= $product_name ?></p>

            <div class="qty-box">
                <button class="qty-btn" onclick="adjustQty(-1)">-</button>
                <span id="qty-num">1</span>
                <button class="qty-btn" onclick="adjustQty(1)">+</button>
            </div>

            <div class="subtotal-display">Total: <span id="modal-subtotal">₱<?= number_format($product_price, 2) ?></span></div>

            <button class="submit-btn" id="confirmBtn" onclick="finalizeAction()">Confirm</button>
            <div class="cancel-txt" onclick="hidePopup()">Cancel Action</div>
        </div>
    </div>

    <script>
        let currentQty = 1;
        let currentMode = '';
        const basePrice = <?= $product_price ?>;
        const productId = <?= intval($id) ?>;

        function updateSubtotalDisplay() {
            const total = basePrice * currentQty;
            document.getElementById('modal-subtotal').innerText = '₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function showPopup(mode) {
            currentMode = mode;
            document.getElementById('qtyModal').style.display = 'flex';
            const btn = document.getElementById('confirmBtn');
            
            updateSubtotalDisplay();
            
            if(mode === 'cart') {
                btn.innerText = 'Add to Cart';
                btn.style.background = '#ffcc00';
                btn.style.color = '#0d1b7a';
                btn.style.boxShadow = '0 4px 12px rgba(255, 204, 0, 0.2)';
            } else {
                btn.innerText = 'Proceed to Checkout';
                btn.style.background = '#0d1b7a';
                btn.style.color = '#fff';
                btn.style.boxShadow = '0 4px 12px rgba(13, 27, 122, 0.2)';
            }
        }

        function hidePopup() { 
            document.getElementById('qtyModal').style.display = 'none'; 
            currentQty = 1;
            document.getElementById('qty-num').innerText = currentQty;
            updateSubtotalDisplay();
        }

        function adjustQty(v) {
            currentQty += v;
            if (currentQty < 1) currentQty = 1;
            document.getElementById('qty-num').innerText = currentQty;
            updateSubtotalDisplay();
        }

        function finalizeAction() {
            const formData = new FormData();
            formData.append('product_id', productId);
            formData.append('quantity', currentQty);
            
            if (currentMode === 'cart') {
                formData.append('action', 'add');
            } else {
                formData.append('action', 'buy_now'); 
            }

            const confirmBtn = document.getElementById('confirmBtn');
            confirmBtn.disabled = true; // Avoid accidental duplicate request fires

            fetch('process_cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if(!response.ok) {
                    throw new Error('Server returned unsafe connection error.');
                }
                return response.json();
            })
            .then(data => {
                confirmBtn.disabled = false;
                hidePopup();
                if (data.status === 'success') {
                    if (currentMode === 'cart') {
                        alert(data.message);
                    } else {
                        window.location.href = 'checkout.php'; 
                    }
                } else {
                    alert('System processing exception: ' + data.message);
                }
            })
            .catch(error => {
                confirmBtn.disabled = false;
                console.error('Network transaction trace failure:', error);
                alert('Backend network transaction failed.');
            });
        }

        window.onclick = function(e) {
            if (e.target == document.getElementById('qtyModal')) hidePopup();
        }
    </script>
</body>
</html>