<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json; charset=utf-8');

$redirectUri = 'https://cfcbazar.cloud-ip.cc/diy/admin_delivery/process_orders_gumroad.php';

function gumroadRequest(string $method, string $url, array $postFields = [], ?string $bearerToken = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];

    if ($bearerToken !== null && $bearerToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $bearerToken;
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 20,
    ]);

    if (strtoupper($method) === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }

    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => $httpCode, 'error' => $curlErr];
    }

    $decoded = json_decode($raw, true);
    return [
        'ok'        => $httpCode >= 200 && $httpCode < 300,
        'http_code' => $httpCode,
        'data'      => is_array($decoded) ? $decoded : ['raw' => $raw],
    ];
}

// 1. OAuth callback: exchange ?code=... for an access token
if (!empty($_GET['code'])) {
    $tokenRes = gumroadRequest('POST', 'https://api.gumroad.com/oauth/token', [
        'client_id'     => $GUMROADAPPLICATIONID,
        'client_secret' => $GUMROADAPPLICATIONSECRET,
        'code'          => (string) $_GET['code'],
        'redirect_uri'  => $redirectUri,
    ]);

    http_response_code($tokenRes['ok'] ? 200 : 400);
    echo json_encode($tokenRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// 2. Fetch orders/sales using configured access token
$token = $GUMROADACCESSTOKEN ?? '';
if ($token === '') {
    http_response_code(400);
    echo json_encode([
        'ok'           => false,
        'error'        => 'Missing access token and no OAuth code received.',
        'authorize_url'=> 'https://gumroad.com/oauth/authorize?client_id='
            . rawurlencode((string) $GUMROADAPPLICATIONID)
            . '&redirect_uri=' . rawurlencode($redirectUri)
            . '&scope=view_sales',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$salesRes = gumroadRequest('GET', 'https://api.gumroad.com/v2/sales', [], $token);
http_response_code($salesRes['ok'] ? 200 : 502);
echo json_encode($salesRes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
