<?php
declare(strict_types=1);
$TO_BE_SYNCED_WITH_GIT = true;


/**
 * Remote page command API.
 *
 * Auth: header X-API-Key: <APIMANAGEMENT>
 *
 *   GET/POST  cmd=0xHHHH     run the page with that pages.id
 *   GET/POST  cmd=list       one line per published page: 0xID 0x0000
 *
 * Wire result is always:
 *   0xPAGE 0xSTATUS
 *
 * Status below 0x0100 is a protocol code. A page that sets
 * $PAGE_HEX_STATUS to a listing/SKU id returns that id instead.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/page_hex.php';

$expected = '';
if (isset($APIMANAGEMENT) && is_string($APIMANAGEMENT)) {
    $expected = $APIMANAGEMENT;
} elseif (defined('APIMANAGEMENT')) {
    $expected = (string) APIMANAGEMENT;
}

$given = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
if ($expected === '' || $given === '' || !hash_equals($expected, $given)) {
    cfc_emit_hex_result(0, 0x0004);
    exit;
}

$raw = file_get_contents('php://input');
$raw = is_string($raw) ? trim($raw) : '';
$cmd = '';
if (isset($_GET['cmd'])) {
    $cmd = (string) $_GET['cmd'];
} elseif (isset($_POST['cmd'])) {
    $cmd = (string) $_POST['cmd'];
} elseif ($raw !== '') {
    $json = json_decode($raw, true);
    if (is_array($json) && isset($json['cmd'])) {
        $cmd = (string) $json['cmd'];
    } else {
        $cmd = $raw;
    }
}
$cmd = trim($cmd);

if (strtolower($cmd) === 'list') {
    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
    }
    if ($conn instanceof mysqli) {
        $res = $conn->query("SELECT id FROM pages WHERE status = 'published' AND id BETWEEN 1 AND 65535 ORDER BY id ASC LIMIT 500");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $hex = cfc_hex16((int) $row['id']);
                if ($hex !== null) {
                    echo $hex . " 0x0000\n";
                }
            }
        }
    }
    exit;
}

$id = cfc_parse_hex16($cmd);
if ($id === null || $id === 0) {
    cfc_emit_hex_result(0, 0x0006);
    exit;
}

$row = null;
if ($conn instanceof mysqli) {
    $stmt = $conn->prepare('SELECT id, slug, path, status FROM pages WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    }
}

if (!$row) {
    cfc_emit_hex_result($id, 0x0001);
    exit;
}

if ((string) ($row['status'] ?? '') !== 'published') {
    cfc_emit_hex_result($id, 0x0003);
    exit;
}

$path = (string) ($row['path'] ?? '');
if ($path === '') {
    $path = '/' . ltrim((string) $row['slug'], '/');
}
if (!preg_match('#^/[A-Za-z0-9_./-]+$#', $path) || str_contains($path, '..')) {
    cfc_emit_hex_result($id, 0x0005);
    exit;
}

$host = $_SERVER['HTTP_HOST'] ?? 'cfcbazar.cloud-ip.cc';
$url = 'https://' . $host . $path;

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 12,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_HTTPHEADER     => ['X-CFC-Hex: 1', 'Accept: text/plain'],
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 2,
    CURLOPT_USERAGENT      => 'CfC-PageCmd/1',
]);
$body = curl_exec($ch);
$http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if (is_string($body) && preg_match('/^(0x[0-9A-Fa-f]{4}) (0x[0-9A-Fa-f]{4})\s*$/', trim($body), $m)) {
    if (!headers_sent()) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-CFC-Page: ' . strtoupper($m[1]));
        header('X-CFC-Status: ' . strtoupper($m[2]));
    }
    echo strtoupper($m[1]) . ' ' . strtoupper($m[2]) . "\n";
    exit;
}

// Page is addressable but does not speak the hex protocol yet.
cfc_emit_hex_result($id, ($http >= 200 && $http < 400) ? 0x0000 : 0x0005);
