<?php
require_once 'reports_template.php';
$conn = getReportConnection();

$headers = ['Order ID', 'Customer Name', 'Purchased Item', 'Qty', 'Unit Price', 'Total Bill', 'Date'];
$dataRows = [];

$query = "SELECT order_id, customer_name, item_name, quantity, unit_price, total_amount, transaction_date FROM sales_report ORDER BY order_id DESC";
$result = $conn->query($query);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_row()) {
        // Formatting monetary amounts for cleaner visual display
        $row[4] = '₱' . number_format($row[4], 2);
        $row[5] = '₱' . number_format($row[5], 2);
        $dataRows[] = $row;
    }
}
$conn->close();

renderReportTable('Sales Transaction Report', $headers, $dataRows);
?>