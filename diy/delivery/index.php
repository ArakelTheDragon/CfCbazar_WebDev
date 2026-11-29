<?php
/**
 * CfCbazar Digital Delivery Portal
 * Location: /diy/delivery/index.php
 * Host: https://cfcbazar.cloud-ip.cc/diy/delivery/
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

/* --------------------------------------------------------------------------
 * Configuration
 * -------------------------------------------------------------------------- */

$completedOrdersFile = __DIR__ . '/../admin_delivery/completed_orders.json';
$skuMapFile = __DIR__ . '/../../assets/files/sku_map.json';
$completedDownloadsFile = __DIR__ . '/completed.json';

$assetsFilesDir = realpath(__DIR__ . '/../../assets/files');

$now = time();

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function isValidOrderId(string $id): bool
{
    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{5,39}$/', $id);
}

function loadSkuMapSafe(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }

    $raw = json_decode((string) @file_get_contents($path), true);
    if (!is_array($raw)) {
        return null;
    }

    $out = [];
    foreach ($raw as $k => $v) {
        if (!is_array($v) || !isset($v['link'])) {
            continue;
        }
        $key = ($k === 'DEFAULT') ? 'DEFAULT' : strtoupper(trim((string) $k));
        $out[$key] = [
            'name'      => (string) ($v['name'] ?? ''),
            'link'      => (string) $v['link'],
            'file_path' => (string) ($v['file_path'] ?? ''),
        ];
    }

    return $out;
}

function pickDownloadLink(array $entry, ?array $skuMap): string
{
    $stored = (string) ($entry['download_link'] ?? '');
    $sku = strtoupper(trim((string) ($entry['sku'] ?? '')));

    if ($skuMap !== null && $sku !== '' && isset($skuMap[$sku]['link']) && $skuMap[$sku]['link'] !== '') {
        return (string) $skuMap[$sku]['link'];
    }

    return $stored;
}

function findSkuAsset(?string $baseDir, string $sku, ?array $skuMap = null): ?string
{
    if ($baseDir === null || !is_dir($baseDir)) {
        return null;
    }

    $skuUpper = strtoupper(trim($sku));
    if ($skuUpper !== '' && $skuMap !== null && isset($skuMap[$skuUpper]['file_path']) && $skuMap[$skuUpper]['file_path'] !== '') {
        $rel = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, (string) $skuMap[$skuUpper]['file_path']), DIRECTORY_SEPARATOR);
        if (str_starts_with($rel, 'assets' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR)) {
            $rel = substr($rel, strlen('assets' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR));
        }
        $real = realpath($baseDir . DIRECTORY_SEPARATOR . $rel);
        if ($real !== false && !is_link($real) && str_starts_with($real, $baseDir . DIRECTORY_SEPARATOR) && file_exists($real)) {
            return $real;
        }
    }

    $skuLower = strtolower(trim($sku));
    if ($skuLower === '' || strlen($skuLower) < 2 || !preg_match('/^[a-z0-9._-]+$/i', $skuLower)) {
        return null;
    }

    $matches = [];
    try {
        $items = new DirectoryIterator($baseDir);
        foreach ($items as $item) {
            if ($item->isDot() || $item->isLink()) {
                continue;
            }
            $name = strtolower($item->getFilename());
            if (strpos($name, $skuLower) !== false) {
                $path = realpath($item->getPathname());
                if ($path !== false && str_starts_with($path, $baseDir . DIRECTORY_SEPARATOR)) {
                    $matches[] = ['name' => $name, 'path' => $path];
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[delivery] Asset search failed: ' . $e->getMessage());
        return null;
    }

    if (!$matches) {
        return null;
    }

    foreach ($matches as $match) {
        if ($match['name'] === $skuLower) {
            return $match['path'];
        }
    }

    usort($matches, static fn($a, $b) => strlen($a['name']) <=> strlen($b['name']));
    return $matches[0]['path'];
}

function findOrderEntry(string $orderId, string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }

    $all = json_decode((string) @file_get_contents($file), true);
    if (!is_array($all)) {
        return null;
    }

    $entry = $all[$orderId] ?? null;
    if ($entry === null) {
        foreach ($all as $key => $value) {
            if (strcasecmp((string) $key, $orderId) === 0) {
                $entry = $value;
                break;
            }
        }
    }

    return is_array($entry) ? $entry : null;
}

function logDownload(string $file, array $entry): bool
{
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        error_log("[delivery] Cannot open {$file}");
        return false;
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }

    $contents = stream_get_contents($fp);
    $all = [];
    if ($contents !== false && $contents !== '') {
        $parsed = json_decode($contents, true);
        if (is_array($parsed)) {
            $all = $parsed;
        }
    }

    $orderId = (string) $entry['order_id'];
    $nowStr = date('Y-m-d H:i:s');

    if (!isset($all[$orderId])) {
        $all[$orderId] = [
            'order_id'           => $orderId,
            'platform'           => (string) ($entry['platform'] ?? 'unknown'),
            'sku'                => (string) ($entry['sku'] ?? ''),
            'book_name'          => (string) ($entry['book_name'] ?? ''),
            'download_link'      => (string) ($entry['download_link'] ?? ''),
            'download_count'     => 1,
            'first_downloaded_at'=> $nowStr,
            'last_downloaded_at' => $nowStr,
        ];
    } else {
        $all[$orderId]['download_count'] = (int) ($all[$orderId]['download_count'] ?? 0) + 1;
        $all[$orderId]['last_downloaded_at'] = $nowStr;
        foreach (['download_link', 'book_name', 'sku', 'platform'] as $field) {
            if (!empty($entry[$field])) {
                $all[$orderId][$field] = (string) $entry[$field];
            }
        }
    }

    ftruncate($fp, 0);
    rewind($fp);
    $ok = fwrite($fp, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
    flock($fp, LOCK_UN);
    fclose($fp);

    return $ok;
}

function downloadSkuZip(string $assetPath, string $sku): never
{
    if (!class_exists('ZipArchive')) {
        http_response_code(503);
        exit('ZIP downloads are temporarily unavailable.');
    }

    $real = realpath($assetPath);
    if ($real === false || is_link($assetPath) || !file_exists($real)) {
        http_response_code(404);
        exit('Product files not found.');
    }

    $tempFile = tempnam(sys_get_temp_dir(), 'cfcbazar_zip_');
    if ($tempFile === false) {
        http_response_code(500);
        exit('Unable to prepare your download.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tempFile);
        http_response_code(500);
        exit('Unable to create ZIP archive.');
    }

    $added = 0;
    try {
        if (is_file($real)) {
            if ($zip->addFile($real, basename($real))) {
                $added++;
            }
        } elseif (is_dir($real)) {
            $rootName = basename($real);
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $item) {
                if ($item->isLink() || !$item->isFile()) {
                    continue;
                }
                $fileReal = $item->getRealPath();
                if ($fileReal === false || !str_starts_with($fileReal, $real . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', substr($fileReal, strlen($real) + 1));
                if ($zip->addFile($fileReal, $rootName . '/' . $relativePath)) {
                    $added++;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[delivery] ZIP creation error: ' . $e->getMessage());
        $zip->close();
        @unlink($tempFile);
        http_response_code(500);
        exit('An error occurred while preparing your ZIP download.');
    }

    $zip->close();

    if ($added === 0 || !is_file($tempFile)) {
        @unlink($tempFile);
        http_response_code(404);
        exit('No downloadable files were found for this product.');
    }

    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $sku) ?: 'product';
    $downloadName = $filename . '.zip';
    $fileSize = filesize($tempFile);
    if ($fileSize === false) {
        @unlink($tempFile);
        http_response_code(500);
        exit('Unable to prepare your download.');
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . $fileSize);
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');

    readfile($tempFile);
    @unlink($tempFile);
    exit;
}

$_SESSION['lookups'] = array_values(
    array_filter(
        $_SESSION['lookups'] ?? [],
        static fn($t) => is_int($t) && $t > $now - 3600
    )
);

$rateLimited = count($_SESSION['lookups']) >= 20;
$result = null;
$error = null;
$query = '';

if (isset($_GET['dl'])) {
    $dlId = trim((string) $_GET['dl']);
    if (!isValidOrderId($dlId)) {
        http_response_code(400);
        $error = 'Invalid order number.';
    } elseif (!isset($_SESSION['looked_up'][$dlId]) || $_SESSION['looked_up'][$dlId] < $now - 3600) {
        http_response_code(403);
        $error = 'Please look up your order number again before downloading.';
    } else {
        $entry = findOrderEntry($dlId, $completedOrdersFile);
        if ($entry === null) {
            http_response_code(404);
            $error = 'Order not found.';
        } else {
            $skuMap = loadSkuMapSafe($skuMapFile);
            $link = pickDownloadLink($entry, $skuMap);
            if ($link === '') {
                http_response_code(404);
                $error = 'Delivery link unavailable.';
            } else {
                logDownload($completedDownloadsFile, [
                    'order_id'      => (string) ($entry['order_id'] ?? $dlId),
                    'platform'      => (string) ($entry['platform'] ?? 'unknown'),
                    'sku'           => (string) ($entry['sku'] ?? ''),
                    'book_name'     => (string) ($entry['book_name'] ?? ''),
                    'download_link' => $link,
                ]);
                header('Location: ' . $link, true, 302);
                exit;
            }
        }
    }
}

if (isset($_GET['zip'])) {
    $zipId = trim((string) $_GET['zip']);
    if (!isValidOrderId($zipId)) {
        http_response_code(400);
        exit('Invalid order number.');
    }
    if (!isset($_SESSION['looked_up'][$zipId]) || $_SESSION['looked_up'][$zipId] < $now - 3600) {
        http_response_code(403);
        exit('Please look up your order number again before downloading.');
    }
    $entry = findOrderEntry($zipId, $completedOrdersFile);
    if ($entry === null) {
        http_response_code(404);
        exit('Order not found.');
    }
    $skuMap = loadSkuMapSafe($skuMapFile);
    $sku = trim((string) ($entry['sku'] ?? ''));
    $assetPath = findSkuAsset($assetsFilesDir, $sku, $skuMap);
    if ($assetPath === null) {
        http_response_code(404);
        exit('Local product files are unavailable.');
    }

    logDownload($completedDownloadsFile, [
        'order_id'      => (string) ($entry['order_id'] ?? $zipId),
        'platform'      => (string) ($entry['platform'] ?? 'unknown'),
        'sku'           => $sku,
        'book_name'     => (string) ($entry['book_name'] ?? ''),
        'download_link' => '',
    ]);

    downloadSkuZip($assetPath, $sku);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $query = trim((string) ($_POST['order_id'] ?? ''));
    if ($rateLimited) {
        $error = 'Too many lookup attempts. Please wait and try again.';
    } elseif ($query === '') {
        $error = 'Please enter your order number.';
    } elseif (!isValidOrderId($query)) {
        $error = 'That doesn\'t look like a valid eBay or Gumroad order number.';
    } elseif (!is_file($completedOrdersFile)) {
        $error = 'Order records are temporarily unavailable.';
    } else {
        $_SESSION['lookups'][] = $now;
        $entry = findOrderEntry($query, $completedOrdersFile);
        if ($entry === null) {
            $error = 'No order found with that number. If you just purchased, please wait a minute and try again.';
        } else {
            $skuMap = loadSkuMapSafe($skuMapFile);
            $link = pickDownloadLink($entry, $skuMap);
            $sku = trim((string) ($entry['sku'] ?? ''));
            $localAsset = findSkuAsset($assetsFilesDir, $sku, $skuMap);

            if ($link === '' && $localAsset === null) {
                $error = 'We found your order, but its download files are unavailable. Please contact support.';
            } else {
                $result = [
                    'order_id'      => (string) ($entry['order_id'] ?? $query),
                    'platform'      => (string) ($entry['platform'] ?? ''),
                    'sku'           => $sku,
                    'book_name'     => (string) ($entry['book_name'] ?? 'Your Digital Purchase'),
                    'download_link' => $link,
                    'has_local_zip' => $localAsset !== null,
                ];
                $_SESSION['looked_up'][$result['order_id']] = $now;
            }
        }
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Download Your Purchase — CfCbazar Group</title><style>
:root { --bg: #f4f6f9; --card: #fff; --ink: #1a2333; --muted: #6b7280; --brand: #0f6e5c; --brand-dark: #0a5345; --err: #b91c1c; --err-bg: #fef2f2; --ok: #065f46; --ok-bg: #ecfdf5; --border: #d1d5db; }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; padding: 24px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: linear-gradient(135deg, #eef2f7 0%, #f7f9fc 100%); color: var(--ink); display: flex; align-items: center; justify-content: center; }
.card { width: 100%; max-width: 480px; background: var(--card); border-radius: 14px; box-shadow: 0 10px 30px rgba(15,23,42,.08), 0 2px 6px rgba(15,23,42,.04); padding: 32px 28px 24px; }
.brand { font-size: 13px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--brand); margin-bottom: 6px; }
h1 { font-size: 22px; line-height: 1.3; margin: 0 0 8px; font-weight: 700; }
.lead { color: var(--muted); font-size: 15px; line-height: 1.5; margin: 0 0 22px; }
label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
input[type=text] { width: 100%; padding: 12px 14px; font-size: 16px; border: 1.5px solid var(--border); border-radius: 8px; outline: none; font-family: inherit; }
input[type=text]:focus { border-color: var(--brand); box-shadow: 0 0 0 3px rgba(15,110,92,.12); }
button { width: 100%; margin-top: 14px; padding: 12px 16px; font-size: 15px; font-weight: 600; color: #fff; background: var(--brand); border: none; border-radius: 8px; cursor: pointer; }
button:hover { background: var(--brand-dark); }
.hint { font-size: 12px; color: var(--muted); margin-top: 12px; text-align: center; line-height: 1.5; }
.alert { margin: 18px 0 0; padding: 12px 14px; border-radius: 8px; font-size: 14px; line-height: 1.45; }
.alert-error { background: var(--err-bg); color: var(--err); border: 1px solid #fecaca; }
.alert-success { background: var(--ok-bg); color: var(--ok); border: 1px solid #a7f3d0; margin-top: 22px; }
.alert-success h2 { font-size: 16px; margin: 0 0 6px; font-weight: 700; color: var(--ok); }
.alert-success p { margin: 0 0 14px; font-size: 14px; color: #065f46; }
.download-btn { display: block; width: 100%; padding: 13px 18px; margin-top: 10px; background: var(--brand); color: #fff !important; text-decoration: none; border-radius: 8px; font-weight: 600; font-size: 15px; text-align: center; }
.download-btn:hover { background: var(--brand-dark); }
.drive-btn { background: #2563eb; }
.drive-btn:hover { background: #1d4ed8; }
.order-ref { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; color: var(--muted); margin-top: 10px; }
footer { margin-top: 22px; font-size: 12px; color: var(--muted); text-align: center; line-height: 1.5; }
</style></head><body><main class="card"><div class="brand">CfCbazar Group</div>
<h1>Download your purchase</h1>
<p class="lead">Enter your eBay or Gumroad order number to retrieve your download.</p>
<form method="post" action="" autocomplete="off">
    <label for="order_id">Order number</label>
    <input type="text" id="order_id" name="order_id" placeholder="e.g. 12-34567-89012" value="<?= e($query) ?>" maxlength="40" required <?= $result !== null ? '' : 'autofocus' ?>>
    <button type="submit">Get my download</button>
</form>
<?php if ($error !== null): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($result !== null): ?>
    <div class="alert alert-success" role="status">
        <h2>Order found — you're all set.</h2>
        <p><strong><?= e($result['book_name']) ?></strong></p>
        <?php if ($result['has_local_zip']): ?>
            <a class="download-btn" href="?zip=<?= e(urlencode($result['order_id'])) ?>">Download ZIP</a>
        <?php endif; ?>
        <?php if ($result['download_link'] !== ''): ?>
            <a class="download-btn drive-btn" href="?dl=<?= e(urlencode($result['order_id'])) ?>" rel="noopener noreferrer" target="_blank">Open Delivery Link</a>
        <?php endif; ?>
        <div class="order-ref">Order: <?= e($result['order_id']) ?></div>
        <?php if ($result['platform'] !== ''): ?><div class="order-ref">Channel: <?= e($result['platform']) ?></div><?php endif; ?>
        <div class="order-ref">SKU: <?= e($result['sku']) ?></div>
    </div>
<?php endif; ?>
<p class="hint">Can't find your order? Check your spam folder, wait a minute after purchase, or reply to your purchase confirmation email.</p>
<footer>© <?= date('Y') ?> CfCbazar Group — Secure digital delivery</footer>
</main></body></html>
