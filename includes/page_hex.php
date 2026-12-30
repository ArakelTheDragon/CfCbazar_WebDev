<?php
declare(strict_types=1);

/**
 * 16-bit page command protocol.
 *
 * Page id  = pages.id as uint16, wire form 0xHHHH (2 bytes).
 * Status   = uint16. Values below 0x0100 are protocol codes.
 *            A page may set $PAGE_HEX_STATUS to a listing/SKU id (>= 0x0100)
 *            so the status word is that listing id.
 *
 * Input:  0xPAGE
 * Output: 0xPAGE 0xSTATUS
 *
 * Protocol statuses:
 *   0x0000  ok (no listing id bound)
 *   0x0001  page not found
 *   0x0002  id does not fit in 16 bits
 *   0x0003  page not published
 *   0x0004  unauthorized
 *   0x0005  page unreachable
 *   0x0006  bad command
 */

function cfc_hex16(int $n): ?string
{
    if ($n < 0 || $n > 0xFFFF) {
        return null;
    }
    return sprintf('0x%04X', $n);
}

function cfc_parse_hex16(string $raw): ?int
{
    $raw = trim($raw);
    if (!preg_match('/^(?:0x)?([0-9A-Fa-f]{1,4})$/', $raw, $m)) {
        return null;
    }
    return hexdec($m[1]);
}

function cfc_page_row_by_slug(string $slug): ?array
{
    global $conn;
    if (!$conn instanceof mysqli) {
        return null;
    }
    $slug = trim($slug);
    $slug = preg_split('/[?#]/', $slug, 2)[0] ?? '';
    $slug = trim($slug, "/ \t\n\r");
    if ($slug === '') {
        $slug = 'index.php';
    }
    $stmt = $conn->prepare('SELECT id, slug, path, status FROM pages WHERE slug = ? LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $slug);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function cfc_bind_page_hex(string $slug): void
{
    global $PAGE_DB_ID, $PAGE_HEX_ID, $PAGE_HEX_STATUS;

    $row = cfc_page_row_by_slug($slug);
    $id = $row ? (int) $row['id'] : null;
    $PAGE_DB_ID = $id;
    $PAGE_HEX_ID = ($id !== null) ? cfc_hex16($id) : null;

    if (!isset($PAGE_HEX_STATUS)) {
        $PAGE_HEX_STATUS = 0x0000;
    }
}

function cfc_hex_mode_requested(): bool
{
    if ((string) ($_SERVER['HTTP_X_CFC_HEX'] ?? '') === '1') {
        return true;
    }
    if (isset($_GET['hex']) && (string) $_GET['hex'] === '1') {
        return true;
    }
    $cmd = $_GET['cmd'] ?? '';
    return is_string($cmd) && cfc_parse_hex16($cmd) !== null;
}

function cfc_emit_hex_result(?int $pageId = null, ?int $status = null): void
{
    global $PAGE_DB_ID, $PAGE_HEX_STATUS;

    if ($pageId === null) {
        $pageId = isset($PAGE_DB_ID) ? (int) $PAGE_DB_ID : 0;
    }
    if ($status === null) {
        $status = isset($PAGE_HEX_STATUS) ? (int) $PAGE_HEX_STATUS : 0;
    }

    $idHex = cfc_hex16($pageId);
    if ($idHex === null) {
        $idHex = '0x0000';
        $status = 0x0002;
    }

    $status = $status & 0xFFFF;
    $stHex = cfc_hex16($status) ?? '0x0000';

    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=utf-8');
        header('X-CFC-Page: ' . $idHex);
        header('X-CFC-Status: ' . $stHex);
        header('Cache-Control: no-store');
        http_response_code(200);
    }
    echo $idHex . ' ' . $stHex . "\n";
}
