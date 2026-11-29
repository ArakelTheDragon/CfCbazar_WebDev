<?php
// /diy/admin_delivery/index.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$rootDir = dirname(__DIR__, 2);

// ------------------------
// Load reusable functions
// ------------------------
$reusablePath = $rootDir . '/includes/reusable.php';
if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

// ------------------------
// Settings
// ------------------------
require_once $rootDir . '/includes/settings_global.php';
$NEED_SESSION = true;
$NEED_LOGIN   = true;
// $NEED_CART    = false;
$NEED_ADMIN         = true;   // 1
// $NEED_MODERATOR     = false;   // 2
// $NEED_CONTRIBUTOR   = false;   // 3
// $NEED_VIP           = false;   // 4
// $NEED_STANDARD_USER = false;   // 5
// $IS_FRONTEND        = true;
// $IS_BACKEND         = false;

// ------------------------

    $url        = "diy/admin_delivery/index.php";
    $parent_url = "diy";
    $title      = "Authorization Declined - Delivery Dashboard";
    $template   = "Generic";
    $meta_title = $title;
    $meta_desc  = "OAuth authorization was declined for CfCbazar Delivery Dashboard.";
    $full_url   = build_full_url($url);

setReturnUrl($url);

// ------------------------

    $url        = "diy/admin_delivery/index.php";
    $parent_url = "diy";
    $title      = "eBay OAuth Token Exchange";
    $template   = "Generic";
    $meta_title = $title;
    $meta_desc  = "eBay OAuth token exchange status for CfCbazar Delivery Dashboard.";
    $full_url   = build_full_url($url);

setReturnUrl($url);

// ------------------------
// System
// ------------------------
enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {
    exit(1);
}
custom_edge_protection($conn);

// Load API credentials ($eBayAppID, $eBayCertID, $eBaySignNew, Gumroad variables)
$configPath = $rootDir . '/config.php';
if (file_exists($configPath)) {
    require_once $configPath;
}

// Handle case where user declines authorization
if (isset($_GET['error']) && $_GET['error'] === 'access_denied') {

    trackVisit(
        slug:      $url,
        parentUrl: $parent_url,
        title:     $title,
        template:  $template,
        metaTitle: $meta_title,
        metaDesc:  $meta_desc
    );    render_header($title, $meta_desc);

    echo '<main class="content"><div class="container">';
    echo '<h1>Authorization Declined</h1>';
    echo '<div class="info-card"><p>You chose not to grant consent to the application.</p>';
    echo '<p><a href="/diy/admin_delivery/index.php">Return to Delivery Dashboard</a></p></div>';
    echo '</div></main>';

    cfc_footer(
        "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_delivery/index.php",
        "Source Code"
    );
    include_footer();
    close_database();
    exit;
}

// Intercept authorization code returned by eBay during OAuth redirect
if (isset($_GET['code'])) {
    $authCode    = (string) $_GET['code'];
    $redirectUri = 'https://cfcbazar.cloud-ip.cc/diy/admin_delivery/index.php';
    $tokenUrl    = 'https://api.ebay.com/identity/v1/oauth2/token';
    $credentials = base64_encode((string) ($eBayAppID ?? '') . ':' . (string) ($eBayCertID ?? ''));

    $postData = [
        'grant_type'   => 'authorization_code',
        'code'         => $authCode,
        'redirect_uri' => $redirectUri,
    ];

    $headers = [
        'Authorization: Basic ' . $credentials,
        'Content-Type: application/x-www-form-urlencoded',
    ];

    $ch = curl_init($tokenUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($postData),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);


    trackVisit(
        slug:      $url,
        parentUrl: $parent_url,
        title:     $title,
        template:  $template,
        metaTitle: $meta_title,
        metaDesc:  $meta_desc
    );    render_header($title, $meta_desc);

    echo '<main class="content"><div class="container">';
    if ($httpCode === 200 && is_string($response)) {
        $tokenData = json_decode($response, true);
        if (!is_array($tokenData)) {
            $tokenData = [];
        }
        $tokenData['expires_at'] = time() + (int) ($tokenData['expires_in'] ?? 7200);

        $tokenFile = __DIR__ . '/ebay_tokens.json';
        file_put_contents($tokenFile, json_encode($tokenData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        echo '<h1>Authentication Successful</h1>';
        echo '<div class="info-card">';
        echo '<p>Your eBay OAuth tokens have been generated and saved to <code>ebay_tokens.json</code>.</p>';
        echo '<p><a href="/diy/admin_delivery/index.php">Return to Delivery Dashboard</a></p>';
        echo '</div>';
    } else {
        echo '<h1>Token Exchange Failed</h1>';
        echo '<div class="info-card">';
        echo '<p><strong>HTTP Code:</strong> ' . htmlspecialchars((string) $httpCode) . '</p>';
        echo '<p><strong>cURL Error:</strong> ' . htmlspecialchars($curlErr) . '</p>';
        echo '<pre>' . htmlspecialchars((string) $response) . '</pre>';
        echo '</div>';
    }
    echo '</div></main>';

    cfc_footer(
        "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_delivery/index.php",
        "Source Code"
    );
    include_footer();
    close_database();
    exit;
}

// --- Page metadata -----------------------------------------------------------
$url        = "diy/admin_delivery/index.php";
$parent_url = "diy";
$title      = "CfCbazar Delivery Dashboard (eBay & Gumroad)";
$template   = "Generic";
$meta_title = "CfCbazar Delivery Dashboard (eBay & Gumroad)";
$meta_desc  = "Manage shared SKUs, eBay delivery/OAuth endpoints, and Gumroad listing sync and order processing.";

// Absolute URL for canonical / share links
$full_url   = build_full_url($url);

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

setReturnUrl($url);

// <head>, CSS/JS from /assets/, nav
render_header($title, $meta_desc);

$ebaySignUrl     = htmlspecialchars((string) ($eBaySignNew ?? '#'), ENT_QUOTES, 'UTF-8');
$gumroadAppId    = trim((string) ($GUMROADAPPLICATIONID ?? ''));
$gumroadRedirect = 'https://cfcbazar.cloud-ip.cc/diy/admin_delivery/process_orders_gumroad.php';
$gumroadAuthUrl  = $gumroadAppId !== ''
    ? 'https://gumroad.com/oauth/authorize?client_id='
        . rawurlencode($gumroadAppId)
        . '&redirect_uri=' . rawurlencode($gumroadRedirect)
        . '&scope=view_sales+edit_products'
    : '';

// --- page body (high-level functions only) ---
echo '<main class="content">';
echo '<div class="container">';

echo '<h1>' . htmlspecialchars($title) . '</h1>';

echo <<<HTML
<div class="info-card">
    <p><strong>Author:</strong> CfCbazar Group</p>
    <p>Central control hub for shared digital SKU mapping, <strong>eBay</strong> order/OAuth workflows, and <strong>Gumroad</strong> listing sync and order processing.</p>
</div>

<h2>1. Shared Catalog &amp; SKU Map</h2>
<div class="info-card">
    <p><strong>Platform Scope:</strong> Shared across digital delivery channels (<code>/assets/files/sku_map.json</code>).</p>
    <ul>
        <li><a href="/diy/admin_delivery/add_sku.php" target="_blank" rel="noopener">[Shared SKU Map] Manage SKU Map (add_sku.php)</a></li>
    </ul>
</div>

<h2>2. eBay Workflows</h2>
<div class="info-card">
    <p><strong>Platform Scope:</strong> eBay production OAuth, order polling, and 30-day delivery history.</p>
    <ul>
        <li><a href="/diy/admin_delivery/process_orders.php" target="_blank" rel="noopener">[eBay] Run Order Poller (process_orders.php)</a></li>
        <li><a href="/diy/admin_delivery/history.php" target="_blank" rel="noopener">[eBay] View 30-Day History (history.php)</a></li>
        <li><a href="{$ebaySignUrl}">[eBay] Sign In / Refresh OAuth Tokens</a></li>
    </ul>
</div>

<h2>3. Gumroad Workflows</h2>
<div class="info-card">
    <p><strong>Platform Scope:</strong> Gumroad listing synchronization and order processing.</p>
    <p><strong>Registered Redirect URI:</strong> <code>https://cfcbazar.cloud-ip.cc/diy/admin_delivery/process_orders_gumroad.php</code></p>
    <ul>
        <li><a href="/diy/admin_delivery/sync_gumroad.php" target="_blank" rel="noopener">[Gumroad] Sync Listings (sync_gumroad.php)</a></li>
        <li><a href="/diy/admin_delivery/process_orders_gumroad.php" target="_blank" rel="noopener">[Gumroad] Process Orders (process_orders_gumroad.php)</a></li>
HTML;

if ($gumroadAuthUrl !== '') {
    $safeGumroadAuth = htmlspecialchars($gumroadAuthUrl, ENT_QUOTES, 'UTF-8');
    echo "        <li><a href=\"{$safeGumroadAuth}\" target=\"_blank\" rel=\"noopener\">[Gumroad] OAuth Authorize</a></li>\n";
}

echo <<<HTML
    </ul>
</div>
HTML;

echo '</div>';
echo '</main>';

// --- mandatory footer ---
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_delivery/index.php",
    "Source Code"
);
include_footer();
close_database();
?>
