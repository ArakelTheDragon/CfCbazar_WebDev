<?php
/**
 * Custom Edge Protection (Mini Cloudflare)
 * File: /includes/edge_protection.php
 * Uses the existing $conn MySQL connection.
 */
declare(strict_types=1);

if (!function_exists('custom_edge_protection')) {
    /**
     * @param mysqli $conn The database connection
     */
    function custom_edge_protection(mysqli $conn): void
    {
        // 1. Auto-create the tracking table if it doesn't exist
        $conn->query("CREATE TABLE IF NOT EXISTS edge_visits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            timestamp DECIMAL(15,4) NOT NULL,
            INDEX(timestamp),
            INDEX(ip)
        ) ENGINE=InnoDB;");

        // 2. Gather Data
        $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ua   = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Browser';
        $now  = microtime(true);
        $window = 5.0; // 5 seconds

        // 3. Cleanup old records (older than 5 seconds) to keep the table tiny
        $stmt = $conn->prepare("DELETE FROM edge_visits WHERE timestamp < ?");
        $cutoff = $now - $window;
        $stmt->bind_param("d", $cutoff);
        $stmt->execute();
        $stmt->close();

        // 4. Count Global & User Visits in the last 5 seconds
        // (Count BEFORE inserting the current visit)
        $globalCount = (int)$conn->query("SELECT COUNT(*) FROM edge_visits")->fetch_row()[0];

        $stmt = $conn->prepare("SELECT COUNT(*) FROM edge_visits WHERE ip = ?");
        $stmt->bind_param("s", $ip);
        $stmt->execute();
        $userCount = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();

        // 5. Log the current visit
        $stmt = $conn->prepare("INSERT INTO edge_visits (ip, timestamp) VALUES (?, ?)");
        $stmt->bind_param("sd", $ip, $now);
        $stmt->execute();
        $stmt->close();

        // 6. Decision Flow
        $isGoogleBot = stripos($ua, 'Googlebot') !== false;

        // GOOGLEBOT BYPASS: If it's a well-behaved Googlebot, skip all throttling.
        if ($isGoogleBot && $userCount <= 10) {
            return;
        }

        // GLOBAL THROTTLE: More than 50 visits in 5s from all users
        if ($globalCount > 50) {
            http_response_code(429);
            header('Retry-After: 5');

            // JS-based delay page (safer than server sleep for high traffic)
            echo '<!DOCTYPE html><html><head><title>Please wait</title>';
            echo '<style>body{font-family:sans-serif;text-align:center;padding:50px;}</style>';
            echo '<script>setTimeout(() => { window.location.reload(); }, 5000);</script>';
            echo '</head><body><h2>High traffic detected</h2><p>Please wait 5 seconds while we catch up...</p></body></html>';
            exit;
        }

        // USER THROTTLE: A single user (or aggressive bot) exceeds 10 visits in 5s
        if ($userCount > 10) {
            sleep(5);
        }
    }
}
