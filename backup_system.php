<?php
// --- CONFIGURATION ---
define('DB_HOST', 'localhost');
define('DB_USER', 'your_username');
define('DB_PASS', 'your_password');
define('DB_NAME', 'your_database_name');
define('BACKUP_DIR', __DIR__ . '/backups/'); // Saves in a "backups" folder

// Ensure backup directory exists
if (!is_dir(BACKUP_DIR)) {
    mkdir(BACKUP_DIR, 0755, true);
}

// Generate filenames
$date = date('Y-m-d_H-i-s');
$sqlFile = BACKUP_DIR . DB_NAME . '_' . $date . '.sql';
$zipFile = $sqlFile . '.zip';

// --- STEP 1: CONNECT TO DATABASE ---
$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}
$mysqli->set_charset("utf8mb4");

// --- STEP 2: EXPORT TABLES & DATA ---
$handle = fopen($sqlFile, 'w+');
if (!$handle) {
    die("Cannot create SQL file. Check directory permissions.");
}

// Get all tables
$tables = [];
$result = $mysqli->query("SHOW TABLES");
while ($row = $result->fetch_row()) {
    $tables[] = $row[0];
}

// Loop through tables and write to file
foreach ($tables as $table) {
    // Write table structure
    $result = $mysqli->query("SHOW CREATE TABLE `$table`");
    $row = $result->fetch_row();
    fwrite($handle, "\n\n" . $row[1] . ";\n\n");
    
    // Get table data
    $result = $mysqli->query("SELECT * FROM `$table`");
    $numFields = $result->field_count;
    
    while ($row = $result->fetch_row()) {
        $insertQuery = "INSERT INTO `$table` VALUES(";
        for ($i = 0; $i < $numFields; $i++) {
            if (isset($row[$i])) {
                // Escape strings to prevent syntax errors
                $insertQuery .= '"' . $mysqli->real_escape_string($row[$i]) . '"';
            } else {
                $insertQuery .= 'NULL';
            }
            if ($i < ($numFields - 1)) {
                $insertQuery .= ',';
            }
        }
        $insertQuery .= ");\n";
        fwrite($handle, $insertQuery);
    }
}

fclose($handle);
$mysqli->close();

// --- STEP 3: COMPRESS TO ZIP ---
$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE) === TRUE) {
    $zip->addFile($sqlFile, basename($sqlFile));
    $zip->close();
    
    // Delete the uncompressed .sql file to save space
    unlink($sqlFile);
    
    echo "Backup successfully created: " . basename($zipFile);
} else {
    echo "Failed to create ZIP archive.";
}
?>