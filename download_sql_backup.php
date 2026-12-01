<?php
session_start();

// Guard Layer: Ensure only authenticated admins can trigger a raw DB export
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'admin') {
    die("Unauthorized access context.");
}

// Global Core Connection Parameters (Port 3307 for Local Instance)
$host = "127.0.0.1";
$db_user = "root";
$db_pass = "";
$db_name = "student_form";
$db_port = 3307; 

$mysqli = new mysqli($host, $db_user, $db_pass, $db_name, $db_port);

if ($mysqli->connect_error) {
    die("Database fallback link failed: " . $mysqli->connect_error);
}

// Capture the target filter component requested by the user interface
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$tables = [];

// Determine exactly what tables to target based on selection
if ($filter === 'students') {
    $tables = ['student_form']; 
} elseif ($filter === 'teachers') {
    // If the 'teacher' table doesn't exist yet, gracefully handle it
    $check = $mysqli->query("SHOW TABLES LIKE 'teacher'");
    if ($check->num_rows > 0) {
        $tables = ['teacher'];
    }
} else {
    // Default to a comprehensive full system backup
    $result = $mysqli->query("SHOW TABLES");
    while ($row = $result->fetch_row()) {
        $tables[] = $row[0];
    }
}

if (empty($tables)) {
    die("No active tables discovered matching target criteria.");
}

// Construct clear, structured SQL document metadata headers
$sql_backup = "-- Granby Colleges of Science and Technology\n";
$sql_backup .= "-- Automated Database Backup Utility Engine\n";
$sql_backup .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
$sql_backup .= "-- Category Scope: " . strtoupper($filter) . "\n";
$sql_backup .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $table) {
    // 1. Structure Schema Creation Logic
    $create_table_res = $mysqli->query("SHOW CREATE TABLE `$table` ");
    if ($create_table_res) {
        $create_row = $create_table_res->fetch_row();
        $sql_backup .= "DROP TABLE IF EXISTS `$table`;\n";
        $sql_backup .= $create_row[1] . ";\n\n";
    }

    // 2. Extract Data Rows and Convert to INSERT queries
    $data_query = "SELECT * FROM `$table`";
    // Apply granular conditions if scoped down inside shared user tables
    if ($table === 'student_form' && $filter === 'students') {
        $data_query .= " WHERE role = 'student'";
    } elseif ($table === 'student_form' && $filter === 'admins') {
        $data_query .= " WHERE role = 'admin'";
    }

    $data_res = $mysqli->query($data_query);
    if ($data_res) {
        while ($row = $data_res->fetch_assoc()) {
            $sql_backup .= "INSERT INTO `$table` VALUES(";
            $values = [];
            foreach ($row as $value) {
                if (is_null($value)) {
                    $values[] = "NULL";
                } else {
                    $values[] = "'" . $mysqli->real_escape_string($value) . "'";
                }
            }
            $sql_backup .= implode(", ", $values) . ");\n";
        }
        $sql_backup .= "\n";
    }
}

$sql_backup .= "SET FOREIGN_KEY_CHECKS=1;\n";

// Log the operation history into backup_history table before downloading
$final_filename = date("Y-m-d_H-i-s") . "_" . $filter . ".sql";
$stmt = $mysqli->prepare("INSERT INTO backup_history (filename) VALUES (?)");
$stmt->bind_param("s", $final_filename);
$stmt->execute();
$stmt->close();
$mysqli->close();

// Stream the true file download directly down to the local browser window
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $final_filename . '"');
header('Content-Length: ' . strlen($sql_backup));

echo $sql_backup;
exit();
?>