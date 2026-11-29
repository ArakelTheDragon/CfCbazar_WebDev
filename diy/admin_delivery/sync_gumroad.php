<?php
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
set_time_limit(0);

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/config.php';

$token = trim((string) ($GUMROADACCESSTOKEN ?? ''));
$skuMapPath = $rootDir . '/assets/files/sku_map.json';
$assetsFilesReal = realpath($rootDir . '/assets/files');
$statePath = __DIR__ . '/gumroad_products_map.json';

function normalizeTitle(string $title): string
{
    $cleaned = str_replace('\\', ' ', $title);
    $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;
    return mb_strtolower(trim($cleaned), 'UTF-8');
}

function cleanProductTitle(string $title): string
{
    $cleaned = str_replace('\\', ' ', $title);
    $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;
    return trim($cleaned);
}

function gumroadApiRequest(string $method, string $url, string $token, array $postFields = []): array
{
    $ch = curl_init($url);
    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    if (in_array(strtoupper($method), ['POST', 'PUT'], true)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }

    $raw      = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => $httpCode, 'error' => $curlErr, 'data' => []];
    }

    $decoded = json_decode($raw, true);
    $data = is_array($decoded) ? $decoded : ['raw' => $raw];
    $apiOk = ($httpCode >= 200 && $httpCode < 300) && (!isset($data['success']) || !empty($data['success']));

    return [
        'ok'        => $apiOk,
        'http_code' => $httpCode,
        'error'     => $curlErr,
        'data'      => $data,
    ];
}

function resolveAssetTarget(?string $assetsBaseReal, string $rawFilePath, string $sku): ?string
{
    if ($assetsBaseReal === null || !is_dir($assetsBaseReal)) {
        return null;
    }

    $trimmed = trim($rawFilePath);
    if ($trimmed !== '') {
        $normalized = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $trimmed), DIRECTORY_SEPARATOR);
        if (str_starts_with($normalized, 'assets' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR)) {
            $normalized = substr($normalized, strlen('assets' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR));
        }
        $candidate = $assetsBaseReal . DIRECTORY_SEPARATOR . $normalized;
        $real = realpath($candidate);
        if ($real !== false && !is_link($real) && str_starts_with($real, $assetsBaseReal . DIRECTORY_SEPARATOR) && file_exists($real)) {
            return $real;
        }
    }

    // Fallback: match immediate entry under /assets/files/ starting with or containing SKU
    $skuClean = strtolower(trim($sku));
    if ($skuClean === '' || !preg_match('/^[a-z0-9._-]+$/i', $skuClean)) {
        return null;
    }

    $items = @scandir($assetsBaseReal);
    if (!is_array($items)) {
        return null;
    }

    foreach ($items as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $assetsBaseReal . DIRECTORY_SEPARATOR . $entry;
        $real = realpath($full);
        if ($real === false || is_link($real) || !str_starts_with($real, $assetsBaseReal . DIRECTORY_SEPARATOR)) {
            continue;
        }
        if (stripos($entry, $skuClean) === 0 || preg_match('/\b' . preg_quote($skuClean, '/') . '\b/i', $entry)) {
            return $real;
        }
    }

    return null;
}

function buildZipForTarget(string $targetReal, string $sku): ?array
{
    if (!class_exists('ZipArchive')) {
        return null;
    }

    $tempZip = tempnam(sys_get_temp_dir(), 'gumroad_zip_');
    if ($tempZip === false) {
        return null;
    }

    $zip = new ZipArchive();
    if ($zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tempZip);
        return null;
    }

    $added = 0;
    if (is_file($targetReal)) {
        if ($zip->addFile($targetReal, basename($targetReal))) {
            $added++;
        }
    } elseif (is_dir($targetReal)) {
        $rootFolder = basename($targetReal);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($targetReal, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || !$item->isFile()) {
                continue;
            }
            $fileReal = $item->getRealPath();
            if ($fileReal === false || !str_starts_with($fileReal, $targetReal . DIRECTORY_SEPARATOR)) {
                continue;
            }
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($fileReal, strlen($targetReal) + 1));
            if ($zip->addFile($fileReal, $rootFolder . '/' . $rel)) {
                $added++;
            }
        }
    }

    $zip->close();

    if ($added === 0 || !is_file($tempZip)) {
        @unlink($tempZip);
        return null;
    }

    $size = filesize($tempZip);
    if ($size === false || $size <= 0) {
        @unlink($tempZip);
        return null;
    }

    $safeSku = preg_replace('/[^a-zA-Z0-9._-]/', '_', $sku) ?: 'product';
    return [
        'zip_path' => $tempZip,
        'filename' => $safeSku . '.zip',
        'size'     => (int) $size,
    ];
}

function uploadZipToGumroad(string $token, string $zipPath, string $filename, int $fileSize): array
{
    $presign = gumroadApiRequest('POST', 'https://api.gumroad.com/v2/files/presign', $token, [
        'filename'  => $filename,
        'file_size' => $fileSize,
    ]);

    if ((int) $presign['http_code'] === 429) {
        return ['ok' => false, 'rate_limited' => true, 'data' => $presign['data']];
    }

    if (!$presign['ok'] || empty($presign['data']['upload_id']) || empty($presign['data']['key']) || empty($presign['data']['parts'])) {
        return [
            'ok'    => false,
            'error' => 'Presign failed (HTTP ' . $presign['http_code'] . ')',
            'data'  => $presign['data'],
        ];
    }

    $uploadId = (string) $presign['data']['upload_id'];
    $key      = (string) $presign['data']['key'];
    $parts    = $presign['data']['parts'];

    $fp = fopen($zipPath, 'rb');
    if ($fp === false) {
        gumroadApiRequest('POST', 'https://api.gumroad.com/v2/files/abort', $token, [
            'upload_id' => $uploadId,
            'key'       => $key,
        ]);
        return ['ok' => false, 'error' => 'Cannot open temporary ZIP for reading'];
    }

    $completedParts = [];
    foreach ($parts as $part) {
        if (!is_array($part) || empty($part['presigned_url']) || empty($part['part_number'])) {
            continue;
        }
        $partNum = (int) $part['part_number'];
        $putUrl  = (string) $part['presigned_url'];

        $chunkSize = isset($part['size']) && (int) $part['size'] > 0 ? (int) $part['size'] : 104857600;
        $chunkData = fread($fp, $chunkSize);
        if ($chunkData === false) {
            fclose($fp);
            gumroadApiRequest('POST', 'https://api.gumroad.com/v2/files/abort', $token, [
                'upload_id' => $uploadId,
                'key'       => $key,
            ]);
            return ['ok' => false, 'error' => 'Failed reading ZIP chunk #' . $partNum];
        }

        $respHeaders = [];
        $ch = curl_init($putUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'PUT',
            CURLOPT_POSTFIELDS     => $chunkData,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/zip',
                'Content-Length: ' . strlen($chunkData),
            ],
            CURLOPT_HEADERFUNCTION => static function ($ch, $headerLine) use (&$respHeaders): int {
                $partsHdr = explode(':', $headerLine, 2);
                if (count($partsHdr) === 2) {
                    $respHeaders[strtolower(trim($partsHdr[0]))] = trim($partsHdr[1]);
                }
                return strlen($headerLine);
            },
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $putRaw  = curl_exec($ch);
        $putCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $putErr  = curl_error($ch);
        curl_close($ch);

        if ($putRaw === false || $putCode < 200 || $putCode >= 300) {
            fclose($fp);
            gumroadApiRequest('POST', 'https://api.gumroad.com/v2/files/abort', $token, [
                'upload_id' => $uploadId,
                'key'       => $key,
            ]);
            return [
                'ok'    => false,
                'error' => 'Part #' . $partNum . ' PUT failed (HTTP ' . $putCode . ', ' . $putErr . ')',
            ];
        }

        $etag = trim((string) ($respHeaders['etag'] ?? ''), '"');
        $completedParts[] = [
            'part_number' => $partNum,
            'etag'        => $etag,
        ];
    }

    fclose($fp);

    $complete = gumroadApiRequest('POST', 'https://api.gumroad.com/v2/files/complete', $token, [
        'upload_id' => $uploadId,
        'key'       => $key,
        'parts'     => $completedParts,
    ]);

    $fileUrl = (string) ($complete['data']['file_url'] ?? $presign['data']['file_url'] ?? '');
    if (!$complete['ok'] || $fileUrl === '') {
        return [
            'ok'    => false,
            'error' => 'Complete failed (HTTP ' . $complete['http_code'] . ')',
            'data'  => $complete['data'],
        ];
    }

    return [
        'ok'       => true,
        'file_url' => $fileUrl,
    ];
}

function buildGumroadDescription(array $item, string $cleanName, string $sku): string
{
    $gumroadDesc = trim((string) ($item['listing_description_gumroad'] ?? ''));
    if ($gumroadDesc === '') {
        $fallbackBase = trim((string) ($item['description'] ?? ''));
        if ($fallbackBase === '') {
            $fallbackBase = "Digital eGuide: {$cleanName}. Instant digital download.";
        }
        $gumroadDesc = $fallbackBase;
    }

    return $gumroadDesc . "\n\nSKU: " . $sku;
}

$errors = [];
$existingByTitle = [];
$existingProducts = [];

if ($token === '') {
    $errors[] = 'Missing $GUMROADACCESSTOKEN in config.php.';
}
if (!is_file($skuMapPath)) {
    $errors[] = 'sku_map.json not found at: ' . $skuMapPath;
}

$skuMap = [];
if (empty($errors)) {
    $decodedMap = json_decode((string) file_get_contents($skuMapPath), true);
    if (!is_array($decodedMap)) {
        $errors[] = 'Invalid JSON in sku_map.json.';
    } else {
        $skuMap = $decodedMap;
    }
}

$syncedMap = [];
if (is_file($statePath)) {
    $decodedState = json_decode((string) file_get_contents($statePath), true);
    if (is_array($decodedState)) {
        $syncedMap = $decodedState;
    }
}

if (empty($errors)) {
    $existingRes = gumroadApiRequest('GET', 'https://api.gumroad.com/v2/products', $token);
    if ($existingRes['ok'] && isset($existingRes['data']['products']) && is_array($existingRes['data']['products'])) {
        $existingProducts = $existingRes['data']['products'];
        foreach ($existingProducts as $prod) {
            if (!is_array($prod)) {
                continue;
            }
            $pId   = (string) ($prod['id'] ?? '');
            $pName = (string) ($prod['name'] ?? '');
            $norm  = normalizeTitle($pName);
            if ($norm !== '') {
                $existingByTitle[$norm] = [
                    'id'        => $pId,
                    'name'      => $pName,
                    'short_url' => (string) ($prod['short_url'] ?? ''),
                    'published' => !empty($prod['published']),
                ];
            }
        }
    } else {
        $errors[] = 'Failed to fetch existing Gumroad products (HTTP ' . $existingRes['http_code'] . '): '
            . json_encode($existingRes['data'], JSON_UNESCAPED_SLASHES);
    }
}

$queue = [];
if (empty($errors)) {
    foreach ($skuMap as $key => $item) {
        if (!is_array($item)) {
            continue;
        }
        $sku = trim((string) ($item['sku'] ?? $key));
        $listed = !empty($item['listed']);
        if ($sku === '' || strtoupper($sku) === 'DEFAULT' || !$listed) {
            continue;
        }
        $queue[] = $item;
    }
}

$totalEligible  = count($queue);
$runRequested   = isset($_GET['run']) && $_GET['run'] === '1';
$offset         = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;
$batchSize      = isset($_GET['batch']) ? max(1, min(20, (int) $_GET['batch'])) : 5;
$publishFlag    = (isset($_GET['publish']) && $_GET['publish'] === '1') ? 'true' : 'false';
$updateExisting = isset($_GET['update_existing']) && $_GET['update_existing'] === '1';

$endIndex       = min($totalEligible, $offset + $batchSize);
$logs           = [];
$createdThisRun = 0;
$updatedThisRun = 0;
$skippedThisRun = 0;
$rateLimited    = false;
$retryAfterSec  = null;

if (empty($errors) && $runRequested) {
    for ($i = $offset; $i < $endIndex; $i++) {
        $item      = $queue[$i];
        $sku       = trim((string) ($item['sku'] ?? (string) $i));
        $rawName   = trim((string) ($item['name'] ?? ''));
        $cleanName = cleanProductTitle($rawName);
        $normName  = normalizeTitle($cleanName);

        if ($cleanName === '') {
            $skippedThisRun++;
            $logs[] = ['index' => $i, 'sku' => $sku, 'title' => '(empty)', 'status' => 'skipped_empty_name'];
            continue;
        }

        $knownId = $syncedMap[$sku]['gumroad_id'] ?? ($existingByTitle[$normName]['id'] ?? null);
        $alreadyUploadedZip = !empty($syncedMap[$sku]['zip_uploaded_at']);

        if ($knownId !== null && $alreadyUploadedZip && !$updateExisting) {
            if (!isset($syncedMap[$sku]['gumroad_id'])) {
                $syncedMap[$sku] = [
                    'sku'        => $sku,
                    'gumroad_id' => $knownId,
                    'short_url'  => $existingByTitle[$normName]['short_url'] ?? '',
                    'synced_at'  => gmdate('c'),
                    'source'     => 'existing_gumroad_match',
                ];
                file_put_contents($statePath, json_encode($syncedMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }
            $skippedThisRun++;
            $logs[] = [
                'index'      => $i,
                'sku'        => $sku,
                'title'      => $cleanName,
                'status'     => 'exists_and_synced',
                'gumroad_id' => $knownId,
            ];
            continue;
        }

        // Build ZIP from /assets/files/ if available
        $uploadedFileUrl = null;
        $zipNote = 'no_local_file_or_zip_skipped';
        $targetPath = resolveAssetTarget($assetsFilesReal, (string) ($item['file_path'] ?? ''), $sku);

        if ($targetPath !== null) {
            $zipInfo = buildZipForTarget($targetPath, $sku);
            if ($zipInfo !== null) {
                $up = uploadZipToGumroad($token, $zipInfo['zip_path'], $zipInfo['filename'], $zipInfo['size']);
                @unlink($zipInfo['zip_path']);

                if (!empty($up['rate_limited'])) {
                    $rateLimited = true;
                    $msg = (string) ($up['data']['message'] ?? 'Rate limited during file upload.');
                    if (preg_match('/(\d+)\s*seconds/i', $msg, $m)) {
                        $retryAfterSec = (int) $m[1];
                    }
                    $logs[] = [
                        'index'   => $i,
                        'sku'     => $sku,
                        'title'   => $cleanName,
                        'status'  => 'rate_limited_429_upload',
                        'http'    => 429,
                        'message' => $msg,
                    ];
                    break;
                }

                if ($up['ok'] && !empty($up['file_url'])) {
                    $uploadedFileUrl = (string) $up['file_url'];
                    $zipNote = 'zip_uploaded (' . $zipInfo['filename'] . ')';
                } else {
                    $zipNote = 'zip_upload_failed: ' . ($up['error'] ?? 'unknown');
                }
            } else {
                $zipNote = 'zip_build_failed_or_missing_ZipArchive';
            }
        }

        $priceFloat = isset($item['price']) ? (float) $item['price'] : 1.99;
        $priceCents = (int) round($priceFloat * 100);
        $safeDescription = buildGumroadDescription($item, $cleanName, $sku);

        $payload = [
            'name'                => $cleanName,
            'price'               => $priceCents,
            'price_currency_type' => 'usd',
            'description'         => $safeDescription,
            'published'           => $publishFlag,
        ];
        if ($uploadedFileUrl !== null) {
            $payload['files'] = [
                ['url' => $uploadedFileUrl],
            ];
        }

        if ($knownId !== null) {
            $res = gumroadApiRequest('PUT', 'https://api.gumroad.com/v2/products/' . rawurlencode((string) $knownId), $token, $payload);
            $actionType = 'updated';
        } else {
            $res = gumroadApiRequest('POST', 'https://api.gumroad.com/v2/products', $token, $payload);
            $actionType = 'created';
        }

        if ((int) $res['http_code'] === 429) {
            $rateLimited = true;
            $msg = (string) ($res['data']['message'] ?? 'Rate limited.');
            if (preg_match('/(\d+)\s*seconds/i', $msg, $m)) {
                $retryAfterSec = (int) $m[1];
            }
            $logs[] = [
                'index'   => $i,
                'sku'     => $sku,
                'title'   => $cleanName,
                'status'  => 'rate_limited_429',
                'http'    => 429,
                'message' => $msg,
            ];
            break;
        }

        if ($res['ok'] && isset($res['data']['product']['id'])) {
            $product = $res['data']['product'];
            $pId = (string) $product['id'];
            $pUrl = (string) ($product['short_url'] ?? '');

            $syncedMap[$sku] = [
                'sku'             => $sku,
                'gumroad_id'      => $pId,
                'short_url'       => $pUrl,
                'zip_uploaded_at' => $uploadedFileUrl !== null ? gmdate('c') : ($syncedMap[$sku]['zip_uploaded_at'] ?? null),
                'synced_at'       => gmdate('c'),
                'source'          => $actionType,
            ];
            $existingByTitle[$normName] = [
                'id'        => $pId,
                'name'      => $cleanName,
                'short_url' => $pUrl,
                'published' => ($publishFlag === 'true'),
            ];
            file_put_contents($statePath, json_encode($syncedMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            if ($actionType === 'created') {
                $createdThisRun++;
            } else {
                $updatedThisRun++;
            }

            $logs[] = [
                'index'      => $i,
                'sku'        => $sku,
                'title'      => $cleanName,
                'status'     => $actionType,
                'gumroad_id' => $pId,
                'detail'     => $zipNote,
            ];
        } else {
            $logs[] = [
                'index'    => $i,
                'sku'      => $sku,
                'title'    => $cleanName,
                'status'   => 'error',
                'http'     => $res['http_code'],
                'detail'   => $zipNote,
                'response' => $res['data'],
            ];
        }

        if ($i + 1 < $endIndex) {
            sleep(6);
        }
    }
}

if (isset($_GET['format']) && $_GET['format'] === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'                  => empty($errors),
        'errors'              => $errors,
        'total_eligible'      => $totalEligible,
        'existing_gumroad'    => count($existingProducts),
        'synced_map_count'    => count($syncedMap),
        'offset'              => $offset,
        'batch_size'          => $batchSize,
        'next_offset'         => $rateLimited ? $offset : min($totalEligible, $endIndex),
        'created_this_run'    => $createdThisRun,
        'updated_this_run'    => $updatedThisRun,
        'skipped_this_run'    => $skippedThisRun,
        'rate_limited'        => $rateLimited,
        'retry_after_seconds' => $retryAfterSec,
        'logs'                => $logs,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$nextOffset = $rateLimited ? $offset : min($totalEligible, $endIndex);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Gumroad ZIP Listing Sync — CfCbazar</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f7f6; color: #222; margin: 0; padding: 24px; }
        .wrap { max-width: 940px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
        h1 { margin-top: 0; color: #2c3e50; }
        .stats { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
        .stat { background: #f8fafc; border: 1px solid #e2e8f0; padding: 10px 14px; border-radius: 6px; font-size: 14px; }
        .controls { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 18px; }
        input[type="number"] { width: 75px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 4px; }
        button { background: #d63384; color: #fff; border: none; padding: 10px 16px; border-radius: 4px; font-weight: bold; cursor: pointer; font-size: 14px; }
        button.secondary { background: #2c3e50; }
        button:disabled { opacity: 0.5; cursor: not-allowed; }
        .alert-err { background: #fde8e8; border: 1px solid #f8b4b4; color: #9b1c1c; padding: 12px; border-radius: 6px; margin-bottom: 16px; }
        .alert-warn { background: #fef3c7; border: 1px solid #fcd34d; color: #92400e; padding: 12px; border-radius: 6px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 12px; }
        th, td { border: 1px solid #e2e8f0; padding: 8px; text-align: left; }
        th { background: #f1f5f9; }
        code { background: #f1f5f9; padding: 2px 5px; border-radius: 3px; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Gumroad ZIP Listing Sync</h1>
    <p>
        <a href="/diy/admin_delivery/index.php">← Back to Delivery Dashboard</a> |
        <a href="https://cfcbazar.cloud-ip.cc/diy/delivery/" target="_blank" rel="noopener">Open Delivery Portal</a>
    </p>

    <?php foreach ($errors as $err): ?>
        <div class="alert-err"><?php echo htmlspecialchars($err); ?></div>
    <?php endforeach; ?>

    <?php if ($rateLimited): ?>
        <div class="alert-warn">
            <strong>Rate Limited (HTTP 429):</strong> Gumroad throttled requests.
            <?php if ($retryAfterSec !== null): ?>
                Retry after ~<strong><?php echo (int) $retryAfterSec; ?></strong> seconds.
            <?php endif; ?>
            Loop stopped at index <code><?php echo (int) $nextOffset; ?></code> with prior progress saved.
        </div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat">Eligible SKUs: <strong id="statEligible"><?php echo (int) $totalEligible; ?></strong></div>
        <div class="stat">Existing on Gumroad: <strong id="statExisting"><?php echo count($existingProducts); ?></strong></div>
        <div class="stat">Mapped in JSON: <strong id="statMapped"><?php echo count($syncedMap); ?></strong></div>
        <div class="stat">Created: <strong id="statCreated"><?php echo (int) $createdThisRun; ?></strong></div>
        <div class="stat">Updated: <strong id="statUpdated"><?php echo (int) $updatedThisRun; ?></strong></div>
        <div class="stat">Skipped: <strong id="statSkipped"><?php echo (int) $skippedThisRun; ?></strong></div>
    </div>

    <form method="get" class="controls" id="syncForm">
        <input type="hidden" name="run" value="1">
        <label>Offset: <input type="number" name="offset" id="offsetInput" min="0" value="<?php echo (int) $nextOffset; ?>"></label>
        <label>Batch Size: <input type="number" name="batch" id="batchInput" min="1" max="20" value="<?php echo (int) $batchSize; ?>"></label>
        <label><input type="checkbox" name="publish" id="publishInput" value="1" <?php echo $publishFlag === 'true' ? 'checked' : ''; ?>> Publish immediately</label>
        <label><input type="checkbox" name="update_existing" id="updateExistingInput" value="1" <?php echo $updateExisting ? 'checked' : ''; ?>> Re-upload ZIP &amp; update existing</label>
        <button type="submit">Run Batch Now</button>
        <button type="button" class="secondary" id="autoLoopBtn">Auto-Run Remaining Batches</button>
        <button type="button" class="secondary" id="stopLoopBtn" disabled>Stop Auto-Loop</button>
    </form>

    <div id="liveStatus" style="font-size:13px; color:#475569; margin-bottom:10px;">
        Showing items <?php echo (int) $offset; ?> to <?php echo (int) $endIndex; ?> of <?php echo (int) $totalEligible; ?>.
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>SKU</th>
                <th>Title</th>
                <th>Status</th>
                <th>Gumroad ID / ZIP Details</th>
            </tr>
        </thead>
        <tbody id="logBody">
        <?php foreach ($logs as $row): ?>
            <tr>
                <td><?php echo (int) ($row['index'] ?? 0); ?></td>
                <td><code><?php echo htmlspecialchars((string) ($row['sku'] ?? '')); ?></code></td>
                <td><?php echo htmlspecialchars((string) ($row['title'] ?? '')); ?></td>
                <td><strong><?php echo htmlspecialchars((string) ($row['status'] ?? '')); ?></strong></td>
                <td>
                    <?php
                    $partsOut = [];
                    if (!empty($row['gumroad_id'])) {
                        $partsOut[] = 'ID: <code>' . htmlspecialchars((string) $row['gumroad_id']) . '</code>';
                    }
                    if (!empty($row['detail'])) {
                        $partsOut[] = htmlspecialchars((string) $row['detail']);
                    }
                    if (!empty($row['message'])) {
                        $partsOut[] = htmlspecialchars((string) $row['message']);
                    }
                    if (!empty($row['response'])) {
                        $partsOut[] = '<code>' . htmlspecialchars(json_encode($row['response'], JSON_UNESCAPED_SLASHES) ?: '') . '</code>';
                    }
                    echo implode(' — ', $partsOut);
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
(function () {
    const totalEligible = <?php echo (int) $totalEligible; ?>;
    const autoBtn = document.getElementById('autoLoopBtn');
    const stopBtn = document.getElementById('stopLoopBtn');
    const offsetInput = document.getElementById('offsetInput');
    const batchInput = document.getElementById('batchInput');
    const publishInput = document.getElementById('publishInput');
    const updateExistingInput = document.getElementById('updateExistingInput');
    const logBody = document.getElementById('logBody');
    const liveStatus = document.getElementById('liveStatus');
    const statCreated = document.getElementById('statCreated');
    const statUpdated = document.getElementById('statUpdated');
    const statSkipped = document.getElementById('statSkipped');
    const statMapped = document.getElementById('statMapped');

    let running = false;

    function appendRows(rows) {
        for (let i = 0; i < rows.length; i++) {
            const r = rows[i];
            const tr = document.createElement('tr');
            const detailBits = [];
            if (r.gumroad_id) detailBits.push('ID: <code>' + String(r.gumroad_id) + '</code>');
            if (r.detail) detailBits.push(String(r.detail));
            if (r.message) detailBits.push(String(r.message));
            if (r.response) detailBits.push('<code>' + JSON.stringify(r.response) + '</code>');
            tr.innerHTML =
                '<td>' + Number(r.index ?? 0) + '</td>' +
                '<td><code>' + String(r.sku ?? '') + '</code></td>' +
                '<td>' + String(r.title ?? '') + '</td>' +
                '<td><strong>' + String(r.status ?? '') + '</strong></td>' +
                '<td>' + detailBits.join(' — ') + '</td>';
            logBody.appendChild(tr);
        }
    }

    async function runLoop() {
        running = true;
        autoBtn.disabled = true;
        stopBtn.disabled = false;

        let currentOffset = Math.max(0, parseInt(offsetInput.value || '0', 10));
        const batch = Math.max(1, Math.min(20, parseInt(batchInput.value || '5', 10)));
        const pub = publishInput.checked ? '1' : '0';
        const upd = updateExistingInput.checked ? '1' : '0';

        for (let step = 0; currentOffset < totalEligible && running; step++) {
            liveStatus.textContent = 'Running batch ' + (step + 1) + ' from offset ' + currentOffset + ' of ' + totalEligible + '...';

            const url = '?format=json&run=1&offset=' + encodeURIComponent(currentOffset)
                + '&batch=' + encodeURIComponent(batch)
                + '&publish=' + encodeURIComponent(pub)
                + '&update_existing=' + encodeURIComponent(upd);

            const resp = await fetch(url, { cache: 'no-store' });
            const data = await resp.json();

            if (!data.ok) {
                liveStatus.textContent = 'Error: ' + (data.errors || []).join(' | ');
                break;
            }

            appendRows(data.logs || []);
            statCreated.textContent = String(Number(statCreated.textContent || '0') + Number(data.created_this_run || 0));
            statUpdated.textContent = String(Number(statUpdated.textContent || '0') + Number(data.updated_this_run || 0));
            statSkipped.textContent = String(Number(statSkipped.textContent || '0') + Number(data.skipped_this_run || 0));
            statMapped.textContent = String(data.synced_map_count ?? statMapped.textContent);

            if (data.rate_limited) {
                liveStatus.textContent = 'Rate limited (429). Retry after ' + (data.retry_after_seconds || 'several') + ' seconds. Stopped at offset ' + data.next_offset + '.';
                offsetInput.value = String(data.next_offset);
                break;
            }

            currentOffset = Number(data.next_offset ?? (currentOffset + batch));
            offsetInput.value = String(currentOffset);

            if (currentOffset >= totalEligible) {
                liveStatus.textContent = 'Completed all ' + totalEligible + ' eligible listings.';
                break;
            }
        }

        running = false;
        autoBtn.disabled = false;
        stopBtn.disabled = true;
    }

    autoBtn.addEventListener('click', function () {
        if (!running) {
            runLoop();
        }
    });

    stopBtn.addEventListener('click', function () {
        running = false;
        liveStatus.textContent = 'Stopping after current batch completes...';
    });
})();
</script>
</body>
</html>
