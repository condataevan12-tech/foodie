<?php
// Prevent redeclaration if this file is included multiple times
if (!function_exists('logUserActivity')) {
    /**
     * Logs user authentication events (LOGIN / LOGOUT) to the database
     * * @param mysqli $conn The active database link
     * @param int $userId The ID of the authenticated user
     * @param string $action Must be 'LOGIN' or 'LOGOUT'
     */
    function logUserActivity($conn, $userId, $action) {
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
        
        // Match the user_logs schema columns exactly
        $stmt = $conn->prepare("INSERT INTO user_logs (user_id, action, ip_address) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iss", $userId, $action, $ip_address);
            $stmt->execute();
            $stmt->close();
        }
    }
}
?>