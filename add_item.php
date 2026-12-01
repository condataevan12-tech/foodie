<?php
// 1. START OUTPUT BUFFERING & SECURE SESSION INITIALIZATION
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    // Enforce cookie security if running over HTTPS
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', 1);
    }
    session_start();
}

// Generate CSRF Token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. SECURITY ACCESS CONTROL GUARD
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && $_SESSION['role'] !== 'admin')) {
    header("Location: login.php");
    exit();
}

// 3. ENVIRONMENT CONFIGURATIONS
define('DB_HOST', getenv('DB_HOST') ?: "localhost");
define('DB_USER', getenv('DB_USER') ?: "root");
define('DB_PASS', getenv('DB_PASS') ?: "");
define('DB_NAME', getenv('DB_NAME') ?: "foodie_db");
define('DB_PORT', getenv('DB_PORT') ?: 3306);

$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
$db_error_banner = null;

if ($conn->connect_error) {
    $db_error_banner = "The menu registry database is offline. Please check your XAMPP MySQL ports.";
}

$current_page = basename(__FILE__);
$is_admin = ($_SESSION['role'] === 'admin');
$message = "";
$message_type = "";

// 4. TRANSACTIONAL FORM HANDLER
if ($_SERVER["REQUEST_METHOD"] == "POST" && !$db_error_banner) {
    
    // Validate CSRF Token
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("CSRF token validation failed.");
    }

    $item_name   = trim($_POST['item_name']);
    $description = trim($_POST['description'] ?? '');
    $price       = floatval($_POST['price'] ?? 0);
    $category    = trim($_POST['category']);
    $image       = trim($_POST['image']);
    $quantity    = intval($_POST['quantity'] ?? 0);
    $status      = ($quantity > 0) ? 'Available' : 'Out of Stock';

    // Server-side basic validation guard
    if (empty($item_name) || $price <= 0 || empty($category) || empty($image)) {
        $message = "Please populate all required fields with logical inputs.";
        $message_type = "error";
    } else {
        // Verify duplication defenses
        $check_duplicate = $conn->prepare("SELECT id FROM products WHERE name = ?");
        if ($check_duplicate) {
            $check_duplicate->bind_param("s", $item_name);
            $check_duplicate->execute();
            $check_result = $check_duplicate->get_result();

            if ($check_result->num_rows > 0) {
                $message = "This item name already exists in the canteen registry.";
                $message_type = "error";
            } else {
                $insert_stmt = $conn->prepare("INSERT INTO products (name, description, price, category, img, quantity, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                if ($insert_stmt) {
                    $insert_stmt->bind_param("ssdsiss", $item_name, $description, $price, $category, $image, $quantity, $status);
                    
                    if ($insert_stmt->execute()) {
                        $insert_stmt->close();
                        $check_duplicate->close();
                        header("Location: staff_dashboard.php?success=1");
                        exit();
                    } else {
                        $message = "Database Error: Could not save the new product record.";
                        $message_type = "error";
                    }
                    $insert_stmt->close();
                }
            }
            $check_duplicate->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Menu Item - Granby Comfood</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --bg-main: #f8fafc;
            --text-muted: #64748b;
            --text-main: #0f172a;
            --granby-blue: #0d1b7a;
            --granby-yellow: #ffcc00;
            --border-color: #e2e8f0;
            --danger: #ef4444;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        html, body { height: 100vh; overflow: hidden; }
        body { background: var(--bg-main); color: var(--text-main); display: flex; -webkit-font-smoothing: antialiased; }

        .sidebar { 
            width: 260px; 
            background: var(--granby-blue); 
            height: 100vh; 
            padding: 40px 20px; 
            position: fixed; 
            top: 0; left: 0;
            color: white; 
            box-shadow: 4px 0 15px rgba(0,0,0,0.05); 
            z-index: 100;
            display: flex; flex-direction: column;
        }
        .sidebar h2 { color: var(--granby-yellow); font-weight: 800; font-size: 1.4rem; margin-bottom: 40px; letter-spacing: 1px; margin-top: 0; line-height: 1.3; }
        
        .nav-menu-wrapper { display: flex; flex-direction: column; gap: 4px; flex-grow: 1; }
        .nav-link { 
            color: rgba(255,255,255,0.7); text-decoration: none; display: flex; align-items: center; gap: 12px; padding: 14px; border-radius: 12px; transition: 0.2s ease-in-out; font-weight: 600; font-size: 0.9rem;
        }
        .nav-link:hover, .nav-link.active-tab { background: rgba(255,255,255,0.1); color: var(--granby-yellow); }
        .logout-wrapper { margin-top: auto; padding-top: 20px; }

        .main-content { margin-left: 260px; padding: 40px; width: calc(100% - 260px); height: 100vh; overflow-y: auto; box-sizing: border-box; }
        .main-content::-webkit-scrollbar { display: none; }

        .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .top-bar h1 { font-weight: 800; font-size: 2.3rem; color: #000000; }
        .top-bar-subtitle { color: var(--text-muted); margin-top: -15px; margin-bottom: 30px; font-size: 0.95rem; font-weight: 500; }

        .panel-card { background: white; border-radius: 12px; padding: 35px; border: 1px solid var(--border-color); box-shadow: 0 4px 6px -1px rgba(0,0,0,0.01), 0 2px 4px -1px rgba(0,0,0,0.01); margin-bottom: 25px; }
        .form-grid-matrix { display: grid; grid-template-columns: 1.3fr 1fr; gap: 40px; align-items: start; }
        .filter-wrapper-box { display: flex; flex-direction: column; gap: 8px; margin-bottom: 22px; }
        .filter-wrapper-box label { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        
        .input-container-field { display: flex; align-items: center; gap: 10px; border: 1px solid #cbd5e1; padding: 10px 14px; border-radius: 8px; background: #ffffff; transition: border-color 0.2s; min-height: 46px; }
        .input-container-field:focus-within { border-color: var(--granby-blue); }
        
        .form-input-element, .select-box-field { width: 100%; border: none; outline: none; font-size: 0.9rem; background: transparent; color: var(--text-main); font-weight: 600; }
        .form-textarea-element { width: 100%; border: none; outline: none; font-size: 0.9rem; background: transparent; color: var(--text-main); font-weight: 600; resize: vertical; min-height: 80px; }

        .preview-pane-sticky { position: sticky; top: 0; display: flex; flex-direction: column; gap: 8px; }
        .preview-pane-sticky label { font-size: 0.75rem; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; }
        .image-preview-wrapper { width: 100%; height: 315px; background: #f8fafc; border-radius: 10px; display: flex; align-items: center; justify-content: center; overflow: hidden; border: 2px dashed #cbd5e1; }
        .image-preview-wrapper img { width: 100%; height: 100%; object-fit: cover; display: none; }
        .preview-placeholder { text-align: center; color: #94a3b8; padding: 20px; }

        .btn-ui { width: 100%; height: 46px; padding: 0 20px; border-radius: 8px; font-size: 0.9rem; font-weight: 700; cursor: pointer; border: none; transition: 0.2s; display: flex; align-items: center; justify-content: center; gap: 10px; text-decoration: none; text-transform: uppercase; letter-spacing: 0.5px; }
        .btn-primary { background: var(--granby-blue); color: white; box-shadow: 0 4px 12px rgba(13, 27, 122, 0.15); }
        .btn-primary:hover { opacity: 0.95; transform: translateY(-1px); }
        .btn-primary:disabled { background: #cbd5e1; color: #94a3b8; cursor: not-allowed; box-shadow: none; }

        .alert-banner { padding: 14px 20px; border-radius: 10px; font-weight: 600; font-size: 0.9rem; margin-bottom: 25px; display: flex; align-items: center; gap: 10px; }
        .alert-banner.danger { background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>GRANBY<br>COMFOOD</h2>
        <div class="nav-menu-wrapper">
            <a href="staff_dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i> Dashboard</a>
            <a href="completed_orders.php" class="nav-link"><i class="bi bi-check-circle"></i> Order History</a>
            <a href="add_item.php" class="nav-link active-tab"><i class="bi bi-plus-circle"></i> Add Menu Item</a>
            <a href="inventory_staff.php" class="nav-link"><i class="bi bi-boxes"></i> Inventory Staff</a>
            
            <?php if ($is_admin): ?>
                <a href="sales_report.php" class="nav-link"><i class="bi bi-graph-up-arrow"></i> Sales Report</a>
                <a href="audit_logs.php" class="nav-link"><i class="bi bi-journal-text"></i> System Audit Logs</a>
                <a href="user_logs.php" class="nav-link"><i class="bi bi-person-lines-fill"></i> User Session Logs</a>
                <a href="Backup.php" class="nav-link"><i class="bi bi-cloud-download"></i> Backup</a>
                <a href="admin_panel.php" class="nav-link"><i class="bi bi-shield-lock"></i> Admin Panel</a>
            <?php endif; ?>
        </div>
        <div class="logout-wrapper">
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
    </div>

    <div class="main-content">
        <div class="top-bar">
            <h1>Add New Menu Item</h1>
        </div>
        <p class="top-bar-subtitle">Publish fresh culinary selections directly to the public-facing application menus.</p>

        <?php if ($db_error_banner): ?>
            <div class="alert-banner danger">
                <i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($db_error_banner, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($message)): ?>
            <div class="alert-banner danger">
                <i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <div class="panel-card">
            <form action="" method="POST" class="form-grid-matrix">
                
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">
                
                <div class="form-fields-column">
                    <div class="filter-wrapper-box">
                        <label>Item Name</label>
                        <div class="input-container-field">
                            <input type="text" name="item_name" class="form-input-element" placeholder="e.g., Crispy Sisig Bowl" required autocomplete="off">
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Item Details / Description</label>
                        <div class="input-container-field" style="align-items: flex-start;">
                            <textarea name="description" class="form-textarea-element" placeholder="Provide context details, ingredients, or size options..." autocomplete="off"></textarea>
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Base Price (₱)</label>
                        <div class="input-container-field">
                            <span style="font-weight: 700; color: var(--text-muted); margin-right: 2px;">₱</span>
                            <input type="number" name="price" class="form-input-element" step="0.01" min="0.01" placeholder="0.00" required>
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Initial Stock Level</label>
                        <div class="input-container-field">
                            <input type="number" name="quantity" class="form-input-element" min="0" placeholder="e.g., 50" value="10" required>
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Category Group Reference</label>
                        <div class="input-container-field">
                            <select name="category" class="select-box-field">
                                <option value="Meals">Meals</option>
                                <option value="Supplies">Supplies</option>
                                <option value="Drinks">Drinks</option>
                                <option value="Snacks">Snacks</option>
                            </select>
                        </div>
                    </div>

                    <div class="filter-wrapper-box">
                        <label>Image Reference Filename</label>
                        <div class="input-container-field">
                            <input type="text" name="image" id="imageInput" class="form-input-element" placeholder="sisig.jpg" required autocomplete="off">
                        </div>
                        <small style="color: var(--text-muted); font-size: 0.75rem; margin-top: 4px; display: block;">
                            Enter the filename only (e.g., <b>sisig.jpg</b>). Do not prefix with a directory path name.
                        </small>
                    </div>

                    <button type="submit" class="btn-ui btn-primary" <?php if($db_error_banner) echo 'disabled'; ?>>
                        <i class="bi bi-cloud-arrow-up-fill"></i> Publish to Canteen Catalog
                    </button>
                </div>

                <div class="preview-pane-sticky">
                    <label>Dynamic Display Verification Node</label>
                    <div class="image-preview-wrapper" id="previewContainer">
                        <div class="preview-placeholder" id="placeholderText">
                            <i class="bi bi-images" style="font-size: 3.5rem; color: #cbd5e1;"></i>
                            <p style="margin-top: 10px; font-weight: 600;">Image Sandbox Node</p>
                        </div>
                        <img src="" id="itemPreview" alt="Menu item preview">
                    </div>
                </div>

            </form>
        </div>
    </div>

    <script>
    const imageInput = document.getElementById('imageInput');
    const itemPreview = document.getElementById('itemPreview');
    const placeholderText = document.getElementById('placeholderText');
    const previewContainer = document.getElementById('previewContainer');

    imageInput.addEventListener('input', function() {
        const filename = this.value.trim();
        if (filename) {
            itemPreview.src = "images/" + filename;
            itemPreview.style.display = 'block';
            placeholderText.style.display = 'none';
            previewContainer.style.border = '1px solid var(--border-color)';
            previewContainer.style.background = 'white';
        } else {
            revertDisplayPaneState();
        }
    });

    function revertDisplayPaneState() {
        itemPreview.style.display = 'none';
        itemPreview.src = "";
        placeholderText.style.display = 'block';
        placeholderText.innerHTML = '<i class="bi bi-images" style="font-size: 3.5rem; color: #cbd5e1;"></i><p style="margin-top: 10px; font-weight: 600;">Image Sandbox Node</p>';
        previewContainer.style.border = '2px dashed #cbd5e1';
        previewContainer.style.background = '#f8fafc';
    }

    itemPreview.onerror = function() {
        if (imageInput.value.trim() !== "") {
            this.style.display = 'none';
            placeholderText.style.display = 'block';
            placeholderText.innerHTML = '<i class="bi bi-x-circle-fill" style="color: var(--danger); font-size: 2.5rem;"></i><p style="color: var(--danger); font-weight: 700; margin-top:10px; font-size: 0.85rem;">Resource target not found in /images/</p>';
            previewContainer.style.border = '2px dashed var(--danger)';
            previewContainer.style.background = '#fef2f2';
        }
    };
    </script>
</body>
</html>
<?php
ob_end_flush();
?>