<?php
// db_config.php

$servername = "localhost"; // Removed :3307 entirely
$username = "root";
$password = "";
$dbname = "foodie_db";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>