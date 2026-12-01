<?php
require_once 'reports_template.php';
$conn = getReportConnection();

$headers = ['Log ID', 'Username', 'Role Account', 'Login Time', 'Logout Time', 'Status'];
$dataRows = [];

$query = "SELECT id, username, role, login_time, logout_time, status FROM user_logs ORDER BY id DESC";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_row()) {
        $dataRows[] = $row;
    }
}
$conn->close();

renderReportTable('User Activity Logs Report', $headers, $dataRows);
?>