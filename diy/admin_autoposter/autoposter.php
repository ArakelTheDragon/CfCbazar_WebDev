<?php
// autoposter.php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

// --- Config ------------------------------------------------------------------
$configFile = __DIR__ . '/../../config.php';

if (!is_readable($configFile)) {
    http_response_code(500);
    echo json_encode(['error' => 'config.php not found.']);
    exit;
}

require_once $configFile;

$pageId     = $pageId     ?? (defined('PAGE_ID')     ? PAGE_ID     : '');
$pageToken  = $page_token ?? (defined('PAGE_TOKEN')  ? PAGE_TOKEN  : '');
$apiVersion = $api_version ?? (defined('API_VERSION') ? API_VERSION : 'v26.0');
$jsonFile   = $json_file  ?? (defined('JSON_FILE')   ? JSON_FILE   : __DIR__ . '/posts.json');

if ($pageId === '' || $pageToken === '') {
    http_response_code(500);
    echo json_encode(['error' => 'PAGE_ID and PAGE_TOKEN must be set in includes/secrets.php']);
    exit;
}

// -----------------------------------------------------------------------------
// TEST MODE (?test=1)
// -----------------------------------------------------------------------------
if (isset($_GET['test']) && $_GET['test'] === '1') {
    $baseUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : 'https://cfcbazar.42web.io';
    $mailEndpoint = $baseUrl . '/mail.php';
    $adminEmail = 'cfcbazar@gmail.com';

    $payload = [
        'email'   => $adminEmail,
        'subject' => "⚠️ TEST ALERT: autoposter.php",
        'message' => "This is a simulated error from autoposter.php to verify the mail.php integration.",
        'heading' => "Autoposter Test Alert",
        'intro'   => "Testing the error notification system.",
    ];

    $ch = curl_init($mailEndpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    echo json_encode([
        'test' => true,
        'http_code' => $httpCode,
        'mail_response' => json_decode((string)$response, true) ?? $response
    ], JSON_PRETTY_PRINT);
    exit;
}
// -----------------------------------------------------------------------------

/**
 * Pull the first http/https URL out of a block of text.
 */
function extract_first_url(string $text): string
{
    if (preg_match('~https?://[^\s<>"]+~i', $text, $m)) {
        return rtrim($m[0], '.,;:!?)');
    }
    return '';
}

/**
 * Post to a Facebook Page feed.
 */
function fb_post(string $pageId, string $token, string $message, string $version, string $link = ''): array
{
    $url = "https://graph.facebook.com/{$version}/{$pageId}/feed";

    $fields = [
        'message'      => $message,
        'access_token' => $token,
    ];

    if ($link !== '') {
        $fields['link'] = $link;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'error' => "cURL: {$curlErr}"];
    }

    $decoded = json_decode((string)$response, true);

    if ($httpCode >= 200 && $httpCode < 300 && isset($decoded['id'])) {
        return ['ok' => true, 'post_id' => $decoded['id']];
    }

    return [
        'ok'    => false,
        'error' => $decoded['error']['message'] ?? "HTTP {$httpCode}",
    ];
}

// --- Read the state ----------------------------------------------------------
if (!is_readable($jsonFile)) {
    http_response_code(500);
    echo json_encode(['error' => "JSON file not found: {$jsonFile}"]);
    exit;
}

$raw   = file_get_contents($jsonFile);
$state = json_decode($raw, true);

if (!is_array($state) || !isset($state['posts']) || !is_array($state['posts'])) {
    http_response_code(500);
    echo json_encode(['error' => 'Invalid posts.json — expected {"next": 0, "posts": [...]}']);
    exit;
}

$posts = $state['posts'];
$next  = (int)($state['next'] ?? 0);

if (empty($posts)) {
    http_response_code(500);
    echo json_encode(['error' => 'No posts in posts.json']);
    exit;
}

if ($next < 0 || $next >= count($posts)) {
    $next = 0;
}

$item = $posts[$next];
$link = '';

if (is_array($item) && isset($item['message']) && is_string($item['message'])) {
    $message = trim($item['message']);
    if (isset($item['link']) && is_string($item['link'])) {
        $link = trim($item['link']);
    }
} elseif (is_string($item)) {
    $message = trim($item);
} else {
    http_response_code(500);
    echo json_encode(['error' => "Invalid post at index {$next}"]);
    exit;
}

if ($message === '') {
    http_response_code(500);
    echo json_encode(['error' => "Empty message at index {$next}"]);
    exit;
}

if ($link === '') {
    $link = extract_first_url($message);
}

// --- Post it -----------------------------------------------------------------
$result = fb_post($pageId, $pageToken, $message, $apiVersion, $link);

if ($result['ok']) {
    $state['next'] = $next + 1;
    file_put_contents(
        $jsonFile,
        json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
} else {
    // If Facebook API failed, send HTTP 500 so the cron job knows it failed
    http_response_code(500);
}

// --- Report ------------------------------------------------------------------
echo json_encode([
    'posted_index' => $next,
    'total_posts'  => count($posts),
    'next_index'   => $state['next'] ?? $next,
    'message'      => mb_substr($message, 0, 80) . (mb_strlen($message) > 80 ? '…' : ''),
    'link'         => $link,
    'result'       => $result,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);