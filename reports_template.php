<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Access Security Checkpoint
if (!isset($_SESSION['role']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'staff')) {
    header("Location: login.php");
    exit();
}

// Global Database Connection Handler (Port 3307)
function getReportConnection() {
    $conn = @new mysqli("localhost", "root", "", "foodie_db", 3307);
    if ($conn->connect_error) {
        die("<div class='alert-banner danger'>Database connection failure on port 3307: " . $conn->connect_error . "</div>");
    }
    return $conn;
}

// Reusable Layout Render Engine
function renderReportTable($reportTitle, $headers, $dataRows) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars($reportTitle); ?> - Granby System</title>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
        <style>
            :root {
                --granby-purple: #1e1145;
                --granby-blue: #0d1b7a;
                --granby-yellow: #ffcc00;
                --bg-light: #f4f7fe;
                --border-color: #000000; /* Clean, dark table grids matching the WPS reference */
            }
            * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
            body { background: var(--bg-light); display: flex; height: 100vh; overflow: hidden; }

            /* Sidebar Panel Styling */
            .sidebar { width: 260px; background: var(--granby-purple); padding: 30px 15px; position: fixed; height: 100vh; display: flex; flex-direction: column; }
            .sidebar h2 { color: white; font-weight: 800; font-size: 1.5rem; letter-spacing: 1.5px; margin-bottom: 30px; padding: 0 15px; }
            .sidebar h2 span { font-size: 0.85rem; display: block; font-weight: 400; letter-spacing: 3px; margin-top: 5px; }
            .nav-link { color: rgba(255, 255, 255, 0.75); text-decoration: none; display: flex; align-items: center; gap: 15px; padding: 12px 18px; border-radius: 8px; font-weight: 500; font-size: 0.95rem; transition: all 0.2s; }
            .nav-link.active, .nav-link:hover { background: rgba(255, 255, 255, 0.1); color: #ffffff; }
            .nav-link.active { border-left: 4px solid var(--granby-yellow); padding-left: 14px; }

            /* Content Canvas */
            .main { margin-left: 260px; padding: 40px; width: calc(100% - 260px); height: 100vh; overflow-y: auto; }
            
            /* Report Canvas (Mimicking Document Sheets in d6d82505-fd30-47eb-a022-1c44b38bb0bf.jpg) */
            .report-paper {
                background: white;
                padding: 40px;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.05);
                min-height: 100%;
            }
            .report-header-title {
                font-size: 1.4rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                margin-bottom: 25px;
                color: #000000;
            }

            /* Precise WPS-styled Table Grid Data Layout */
            .report-table {
                width: 100%;
                border-collapse: collapse;
                margin-top: 10px;
            }
            .report-table th, .report-table td {
                border: 1px solid var(--border-color);
                padding: 10px 12px;
                text-align: left;
                font-size: 0.9rem;
                color: #000000;
            }
            .report-table th {
                font-weight: 700;
                text-transform: uppercase;
                background-color: #ffffff;
            }
            .report-table tr:hover {
                background-color: #f8fafc;
            }
            .no-records {
                text-align: center !important;
                padding: 30px !important;
                color: #64748b;
                font-style: italic;
            }
        </style>
    </head>
    <body>

        <div class="sidebar">
            <h2>PORTAL<span>GRANBY SYSTEM</span></h2>
            <div style="display:flex; flex-direction:column; gap:4px; flex-grow:1;">
                <a href="dashboard.php" class="nav-link"><i class="bi bi-speedometer2"></i> Dashboard</a>
                <a href="audit_logs_view.php" class="nav-link <?php echo ($reportTitle == 'Audit Logs Report') ? 'active' : ''; ?>"><i class="bi bi-shield-check"></i> Audit Logs</a>
                <a href="user_logs_view.php" class="nav-link <?php echo ($reportTitle == 'User Activity Logs Report') ? 'active' : ''; ?>"><i class="bi bi-clock-history"></i> User Logs</a>
                <a href="sales_report_view.php" class="nav-link <?php echo ($reportTitle == 'Sales Transaction Report') ? 'active' : ''; ?>"><i class="bi bi-currency-dollar"></i> Sales Report</a>
                <a href="backup.php" class="nav-link"><i class="bi bi-database-down"></i> Backup Engine</a>
            </div>
            <a href="logout.php" class="nav-link" style="color: #fca5a5;"><i class="bi bi-box-arrow-right"></i> Sign Out</a>
        </div>

        <div class="main">
            <div class="report-paper">
                <div class="report-header-title"><?php echo htmlspecialchars($reportTitle); ?></div>
                <table class="report-table">
                    <thead>
                        <tr>
                            <?php foreach ($headers as $header): ?>
                                <th><?php echo htmlspecialchars($header); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($dataRows)): ?>
                            <?php foreach ($dataRows as $row): ?>
                                <tr>
                                    <?php foreach ($row as $cell): ?>
                                        <td><?php echo htmlspecialchars($cell ?? ''); ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo count($headers); ?>" class="no-records">No available log transactions found in database.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </body>
    </html>
    <?php
}
?>