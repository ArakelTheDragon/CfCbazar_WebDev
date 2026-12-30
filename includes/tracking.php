<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
/**
 * Page-visit tracking and digital-download helpers still used by the site.
 * Unused product-tracking admin helpers were removed.
 */

function updateTrackingJson() {
    global $conn, $APITrackingKey;

    $apiKey = $APITrackingKey;
    $remoteUrl = 'http://cfcbazar.atwebpages.com/diy/track/update.php';

    // Verify database connection is active
    if (!isset($conn) || !($conn instanceof mysqli)) {
        return false;
    }

    // Query product tracking table with delivered_at
    $sql = "SELECT id, tracking_number, product_name, description, download_link, status, created_by, created_at, email_downloader, delivered_at 
            FROM tracking 
            ORDER BY id ASC";
    $result = $conn->query($sql);

    if (!$result) {
        return false;
    }

    $trackingData = [];
    while ($row = $result->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $trackingData[] = $row;
    }

    // Prepare JSON envelope
    $payloadData = [
        'status'         => 'success',
        'last_updated'   => date('Y-m-d H:i:s'),
        'total_tracking' => count($trackingData),
        'tracking'       => $trackingData
    ];

    $jsonPayload = json_encode($payloadData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    // Push JSON payload via HTTP POST to atwebpages.com
    $ch = curl_init($remoteUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $jsonPayload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'X-API-KEY: ' . $apiKey
        ],
        CURLOPT_TIMEOUT        => 5
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ($httpCode === 200);
}


function getDownloadRecord(string $trackingNumber): ?array {
    global $conn;

    updateTrackingJson();

    $stmt = $conn->prepare("SELECT * FROM tracking WHERE tracking_number = ? AND status <> 'pending' LIMIT 1");
    $stmt->bind_param("s", $trackingNumber);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}


function markDownloadDelivered(int $id, string $emailDownloader): bool {
    global $conn;

    // Verify active MySQLi connection
    if (!isset($conn) || !($conn instanceof mysqli)) {
        return false;
    }

    // Update status, set email_downloader, and update delivered_at timestamp
    $stmt = $conn->prepare("UPDATE tracking SET email_downloader = ?, status = 'delivered', delivered_at = NOW() WHERE id = ?");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("si", $emailDownloader, $id);
    $ok = $stmt->execute();
    $stmt->close();

    // Trigger JSON sync AFTER database status has successfully updated
    if ($ok && function_exists('updateTrackingJson')) {
        updateTrackingJson();
    }

    return $ok;
}


function validateTrackingCSRF(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            die("Invalid tracking CSRF token.");
        }
    }
}


if (!function_exists('trackVisit')) {
    /**
     * Tracks a page visit against the `pages` table schema:
     *   id, title, slug, path, parent_id, status, template, meta_title, meta_desc,
     *   created_at, updated_at, visits, last_referrer, email, approved, content
     *
     * Call signature (named args used site-wide):
     *   trackVisit(slug:, parentUrl:, title:, template:, metaTitle:, metaDesc:)
     *
     * - slug is stored without a leading slash (e.g. "diy/index.php")
     * - path is stored with a leading slash (e.g. "/diy/index.php")
     * - parent_id is the parent URL string (e.g. "/diy"), not a numeric FK
     * - Existing rows: only visits + last_referrer + updated_at change
     * - New rows: full metadata insert; email/content stay NULL, approved=0
     */
    function trackVisit(
        string $slug,
        ?string $parentUrl = null,
        ?string $title = null,
        ?string $template = null,
        ?string $metaTitle = null,
        ?string $metaDesc = null
    ): ?int {
        global $conn;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return null;
        }

        if (!$conn instanceof mysqli) {
            return null;
        }

        // Remote hex exec must not create rows or inflate visit counts.
        $hexExec = ((string) ($_SERVER['HTTP_X_CFC_HEX'] ?? '') === '1');

        // --- Normalize slug (unique key, no leading slash) ---------------
        $slug = trim($slug);
        $slug = preg_split('/[?#]/', $slug, 2)[0] ?? '';
        $slug = preg_replace('#/+#', '/', $slug) ?? $slug;
        $slug = trim($slug, '/');
        if (str_contains($slug, '://')) {
            $slug = preg_replace('#^[a-z]+://[^/]+/#i', '', $slug) ?? $slug;
            $slug = trim($slug, '/');
        }
        $slug = mb_substr($slug, 0, 255);
        if ($slug === '') {
            $slug = 'index.php';
        }

        // path = unique key with leading slash
        $path = '/' . $slug;

        if ($hexExec) {
            return cfc_lookup_page_id($conn, $slug, $path);
        }

        // --- parent_id is a URL string in this schema, e.g. "/diy" --------
        $parentId = null;
        if ($parentUrl !== null && trim($parentUrl) !== '') {
            $pSlug = trim($parentUrl);
            $pSlug = preg_split('/[?#]/', $pSlug, 2)[0] ?? '';
            $pSlug = preg_replace('#/+#', '/', $pSlug) ?? $pSlug;
            $pSlug = trim($pSlug, '/');
            if (str_contains($pSlug, '://')) {
                $pSlug = preg_replace('#^[a-z]+://[^/]+/#i', '', $pSlug) ?? $pSlug;
                $pSlug = trim($pSlug, '/');
            }
            if ($pSlug !== '') {
                $parentId = '/' . $pSlug;
                $parentId = mb_substr($parentId, 0, 255);
            }
        }

        if ($title === null || trim($title) === '') {
            $title = ucfirst(str_replace(['.php', '_', '-'], ['', ' ', ' '], $slug));
        }
        $title = mb_substr(trim($title), 0, 255);

        $template = ($template === null || $template === '') ? null : mb_substr($template, 0, 100);
        $metaTitle = ($metaTitle === null || $metaTitle === '') ? null : mb_substr($metaTitle, 0, 255);
        $metaDesc = ($metaDesc === null || $metaDesc === '') ? null : $metaDesc;

        $referrer = $_SERVER['HTTP_REFERER'] ?? null;
        $referrer = is_string($referrer) ? mb_substr($referrer, 0, 255) : null;

        // ================================================================
        // Step 1: bump visits on an existing row (by path or slug).
        // Do not overwrite curated title/meta/content on every hit.
        // ================================================================
        $upd = $conn->prepare("
            UPDATE pages
               SET visits = visits + 1,
                   last_referrer = ?,
                   updated_at = NOW()
             WHERE path = ? OR slug = ?
             LIMIT 1
        ");
        if ($upd) {
            $upd->bind_param('sss', $referrer, $path, $slug);
            $upd->execute();
            $updatedRows = $upd->affected_rows;
            $upd->close();
            if ($updatedRows > 0) {
                return cfc_lookup_page_id($conn, $slug, $path);
            }
        }

        // ================================================================
        // Step 2: INSERT new page row. Matches pages table columns.
        // ON DUPLICATE KEY covers concurrent first-hits on uniq slug/path.
        // ================================================================
        $ins = $conn->prepare("
            INSERT INTO pages
                (title, slug, path, parent_id, status, template, meta_title, meta_desc,
                 visits, last_referrer, email, approved, content, created_at, updated_at)
            VALUES
                (?, ?, ?, ?, 'published', ?, ?, ?, 1, ?, NULL, 0, NULL, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                visits = visits + 1,
                last_referrer = VALUES(last_referrer),
                updated_at = NOW()
        ");

        if ($ins) {
            $ins->bind_param(
                'ssssssss',
                $title,
                $slug,
                $path,
                $parentId,
                $template,
                $metaTitle,
                $metaDesc,
                $referrer
            );
            $ins->execute();
            $newId = (int) $conn->insert_id;
            $ins->close();
            if ($newId > 0) {
                return $newId;
            }
            return cfc_lookup_page_id($conn, $slug, $path);
        }

        return cfc_lookup_page_id($conn, $slug, $path);
    }
}

if (!function_exists('cfc_lookup_page_id')) {
    /**
     * Resolve pages.id by path (preferred) or slug.
     */
    function cfc_lookup_page_id(mysqli $conn, string $slug, ?string $path = null): ?int
    {
        $path = $path ?? ('/' . ltrim($slug, '/'));
        $stmt = $conn->prepare('SELECT id FROM pages WHERE path = ? OR slug = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ss', $path, $slug);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$row) {
            return null;
        }
        $id = (int) $row['id'];
        return $id > 0 ? $id : null;
    }
}

