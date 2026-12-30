<?php
/**
 * /includes/ebay.php
 * Reusable eBay API helper for CfCbazar.
 *
 * Provides:
 *   - ebay_getAccessToken()        → OAuth refresh (uses existing ebay_tokens.json)
 *   - ebay_getActiveListings()     → GetSellerList with file cache
 *   - ebay_renderFeaturedCards()   → rotating "Was/Now" card HTML (used on homepage)
 *
 * Safe to include on any page. If no token exists yet (admin hasn't authenticated),
 * the renderer falls back to a cached response or returns '' so the page still loads.
 */

// -----------------------------------------------------------------------------
// Default paths — point at the SAME token file that process_orders.php writes to
// -----------------------------------------------------------------------------
if (!defined('EBAY_TOKEN_FILE')) {
    define('EBAY_TOKEN_FILE', __DIR__ . '/../diy/admin_delivery/ebay_tokens.json');
}
if (!defined('EBAY_CACHE_DIR')) {
    define('EBAY_CACHE_DIR', __DIR__ . '/cache');
}
if (!defined('EBAY_LISTINGS_CACHE_FILE')) {
    define('EBAY_LISTINGS_CACHE_FILE', EBAY_CACHE_DIR . '/ebay_listings.json');
}

// -----------------------------------------------------------------------------
// Token helpers
// -----------------------------------------------------------------------------

function ebay_loadTokenData(string $tokenFile = EBAY_TOKEN_FILE): array
{
    if (!file_exists($tokenFile)) return [];
    $raw = @file_get_contents($tokenFile);
    if ($raw === false) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function ebay_saveTokenData(array $data, string $tokenFile = EBAY_TOKEN_FILE): bool
{
    $dir = dirname($tokenFile);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    return @file_put_contents($tokenFile, $json, LOCK_EX) !== false;
}

/**
 * Return a valid access token, refreshing if needed.
 * Returns null on failure (missing refresh_token, HTTP error, etc.).
 */
function ebay_getAccessToken(
    string $appId,
    string $certId,
    string $tokenFile = EBAY_TOKEN_FILE
): ?string {
    $tokenData = ebay_loadTokenData($tokenFile);
    if (empty($tokenData['refresh_token'])) {
        return null;
    }

    if (!empty($tokenData['access_token'])
        && !empty($tokenData['expires_at'])
        && time() < ((int)$tokenData['expires_at'] - 60)
    ) {
        return $tokenData['access_token'];
    }

    $ch = curl_init('https://api.ebay.com/identity/v1/oauth2/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type'    => 'refresh_token',
            'refresh_token' => $tokenData['refresh_token'],
            'scope'         => 'https://api.ebay.com/oauth/api_scope',
        ]),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Basic ' . base64_encode($appId . ':' . $certId),
            'Content-Type: application/x-www-form-urlencoded',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || $response === false) {
        error_log("[ebay] OAuth refresh failed: HTTP {$httpCode}");
        return null;
    }

    $newData = json_decode($response, true);
    if (empty($newData['access_token'])) {
        error_log("[ebay] OAuth refresh returned no access_token");
        return null;
    }

    $tokenData['access_token'] = $newData['access_token'];
    $tokenData['expires_at']   = time() + (int)($newData['expires_in'] ?? 7200);
    ebay_saveTokenData($tokenData, $tokenFile);

    return $tokenData['access_token'];
}

// -----------------------------------------------------------------------------
// Listings
// -----------------------------------------------------------------------------

function ebay_readCache(string $cacheFile): array
{
    if ($cacheFile === '' || !file_exists($cacheFile)) return [];
    $data = json_decode((string)@file_get_contents($cacheFile), true);
    return is_array($data) ? $data : [];
}

/**
 * Fetch ALL currently-active listings via GetMyeBaySelling (auto-paginated).
 *
 * Why GetMyeBaySelling instead of GetSellerList:
 *   • GetSellerList requires a StartTimeFrom/StartTimeTo window (max ~90–120 days)
 *     and therefore MISSES long-running / GTC listings.
 *   • GetMyeBaySelling has no time window and is the eBay-recommended call for
 *     "give me my active listings", sorted by time-left by default.
 *
 * @param int $limit  0 = unlimited (return every active listing)
 */
function ebay_getActiveListings(
    string $accessToken,
    string $devId,
    string $appId,
    string $certId,
    int $limit = 0,
    int $cacheTtl = 600,
    string $cacheFile = EBAY_LISTINGS_CACHE_FILE
): array {
    // Fresh cache?
    if ($cacheFile !== '' && file_exists($cacheFile)) {
        $age = time() - (int)filemtime($cacheFile);
        if ($age < $cacheTtl) {
            $cached = ebay_readCache($cacheFile);
            if (!empty($cached)) return $cached;
        }
    }

    $perPage    = ($limit > 0) ? min($limit, 200) : 200;
    $maxPages   = 50;   // 50 × 200 = 10,000 listings upper bound
    $allItems   = [];
    $pageNumber = 1;
    $totalPages = 1;
    $successfulPages = 0;

    do {
        $xmlRequest = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<GetMyeBaySellingRequest xmlns="urn:ebay:apis:eBLBaseComponents">' . "\n"
            . '  <RequesterCredentials>' . "\n"
            . '    <eBayAuthToken>' . htmlspecialchars($accessToken, ENT_XML1) . '</eBayAuthToken>' . "\n"
            . '  </RequesterCredentials>' . "\n"
            . '  <ActiveList>' . "\n"
            . '    <Include>true</Include>' . "\n"
            . '    <Pagination>' . "\n"
            . '      <EntriesPerPage>' . (int)$perPage    . '</EntriesPerPage>' . "\n"
            . '      <PageNumber>'     . (int)$pageNumber . '</PageNumber>'     . "\n"
            . '    </Pagination>' . "\n"
            . '  </ActiveList>' . "\n"
            . '</GetMyeBaySellingRequest>';

        $headers = [
            'X-EBAY-API-COMPATIBILITY-LEVEL: 1173',
            'X-EBAY-API-DEV-NAME: '   . $devId,
            'X-EBAY-API-APP-NAME: '   . $appId,
            'X-EBAY-API-CERT-NAME: '  . $certId,
            'X-EBAY-API-CALL-NAME: GetMyeBaySelling',
            'X-EBAY-API-SITEID: 0',
            'Content-Type: text/xml',
        ];

        $ch = curl_init('https://api.ebay.com/ws/api.dll');
        curl_setopt_array($ch, [
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => $xmlRequest,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 25,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr !== '' || $httpCode !== 200 || $response === false) {
            error_log("[ebay] GetMyeBaySelling failed (page {$pageNumber}): HTTP {$httpCode} - {$curlErr}");
            if ($successfulPages === 0) return ebay_readCache($cacheFile);
            break;
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response);
        if ($xml === false) {
            error_log("[ebay] Failed to parse GetMyeBaySelling XML (page {$pageNumber}): " . substr((string)$response, 0, 800));
            if ($successfulPages === 0) return ebay_readCache($cacheFile);
            break;
        }

        // Explicitly surface eBay errors instead of silently falling back
        $ack = (string)($xml->Ack ?? '');
        if ($ack === 'Failure') {
            $errMsg = (string)($xml->Errors->LongMessage ?? $xml->Errors->ShortMessage ?? 'unknown');
            error_log("[ebay] GetMyeBaySelling Ack=Failure: {$errMsg}");
            if ($successfulPages === 0) return ebay_readCache($cacheFile);
            break;
        }

        $successfulPages++;

        if (isset($xml->ActiveList->PaginationResult->TotalNumberOfPages)) {
            $totalPages = max(1, (int)$xml->ActiveList->PaginationResult->TotalNumberOfPages);
        }

        if (!isset($xml->ActiveList->ItemArray->Item)) {
            break;
        }

        foreach ($xml->ActiveList->ItemArray->Item as $item) {
            $price = (float)($item->SellingStatus->CurrentPrice ?? 0);
            if ($price <= 0) continue;

            $currency = 'USD';
            $priceAttrs = $item->SellingStatus->CurrentPrice->attributes();
            if ($priceAttrs && isset($priceAttrs['currencyID'])) {
                $currency = (string)$priceAttrs['currencyID'];
            }

            $itemId  = (string)($item->ItemID ?? '');
            $viewUrl = (string)($item->ListingDetails->ViewItemURL ?? '');
            if ($viewUrl === '' && $itemId !== '') {
                $viewUrl = 'https://www.ebay.com/itm/' . rawurlencode($itemId);
            }

            $image = '';
            if (isset($item->PictureDetails->GalleryURL)) {
                $image = (string)$item->PictureDetails->GalleryURL;
            }
            if ($image === '' && isset($item->PictureDetails->PictureURL)) {
                foreach ($item->PictureDetails->PictureURL as $p) {
                    $image = (string)$p;
                    break;
                }
            }

            $allItems[] = [
                'item_id'  => $itemId,
                'title'    => (string)($item->Title ?? 'eBay Listing'),
                'price'    => $price,
                'currency' => $currency,
                'image'    => $image,
                'url'      => $viewUrl !== '' ? $viewUrl : '#',
            ];

            if ($limit > 0 && count($allItems) >= $limit) break 2;
        }

        $pageNumber++;
    } while ($pageNumber <= $totalPages && $pageNumber <= $maxPages);

    // Persist cache — and loudly log any failure to write it
    if ($cacheFile !== '' && $successfulPages > 0) {
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                error_log("[ebay] Failed to create cache dir: {$dir}");
            }
        }
        $written = @file_put_contents(
            $cacheFile,
            json_encode($allItems, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
        if ($written === false) {
            error_log("[ebay] Failed to write cache file: {$cacheFile}");
        }
    }

    return $allItems;
}

/**
 * Render the rotating featured cards.
 * Returns '' when there are no listings to show (so the page keeps working).
 *
 * @param int $limit  0 = render ALL active listings (default)
 *                    >0 = cap at that many cards
 */

/**
 * Core listing name only. Returns null when the item is resale-rights, not a product.
 * Caller appends " · DIY-made" (the only DIY mark — no second badge).
 */
function cfc_diy_listing_title(string $raw): ?string
{
    $t = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($t === '') {
        return null;
    }

    $rights = '/\b(master\s+resale\s+rights|resale\s+rights|resell\s+rights|private\s+label\s+rights|plr\s+bundle|mrr\s+bundle|mrr\s+rights|plr\s+rights)\b/i';
    $hasProduct = '/\b(guide|checklist|planner|cookbook|recipe|circuit|workbook|journal|ebook|e-book|pack)\b/i';
    if (preg_match($rights, $t) && !preg_match($hasProduct, $t)) {
        return null;
    }

    $probe = preg_replace('/\b(mrr|plr|master\s*resale|resale\s*rights|with\s*master\s*resale\s*rights)\b/i', ' ', $t);
    $probe = trim(preg_replace('/[^a-z0-9]+/i', ' ', (string) $probe));
    if ($probe === '' || preg_match('/^(bundle|pack|ebook|ebooks|digital|download|rights|resale)( (bundle|pack|ebook|ebooks|digital|download|rights|resale))*$/i', $probe)) {
        return null;
    }

    if (str_contains($t, '|')) {
        $parts = array_values(array_filter(array_map('trim', explode('|', $t)), static fn($p) => $p !== ''));
        if ($parts) {
            $t = $parts[count($parts) - 1];
        }
    }

    $t = preg_replace('/\s*[\(\[][^)\]]*[\)\]]/u', '', $t);
    $t = preg_replace('/\s*\+\s*free\b.*$/i', '', (string) $t);
    $t = preg_replace('/\b(mrr|plr)\b/i', '', (string) $t);
    $t = preg_replace('/\b(master\s+resale\s+rights|resale\s+rights)\b/i', '', (string) $t);
    $t = trim(preg_replace('/\s+/', ' ', (string) $t), " \t\n\r\0\x0B-–—·|: ");

    if ($t === '' || strlen($t) < 3) {
        return null;
    }

    return $t;
}

function ebay_renderFeaturedCards(
    float $wasPrice  = 4.99,
    int   $rotateMs  = 8000,
    int   $limit     = 0,       // ← 0 = unlimited
    int   $cacheTtl  = 600,
    ?string $appId   = null,
    ?string $certId  = null,
    ?string $devId   = null
): string {
    $appId  = $appId  ?? ($GLOBALS['eBayAppID']  ?? null);
    $certId = $certId ?? ($GLOBALS['eBayCertID'] ?? null);
    $devId  = $devId  ?? ($GLOBALS['eBayDevID']  ?? null);

    if (!$appId || !$certId || !$devId) {
        $configFile = __DIR__ . '/../config.php';
        if (file_exists($configFile)) {
            include $configFile;
            $appId  = $appId  ?: ($eBayAppID  ?? null);
            $certId = $certId ?: ($eBayCertID ?? null);
            $devId  = $devId  ?: ($eBayDevID  ?? null);
        }
    }

    if (!$appId || !$certId || !$devId) {
        error_log("[ebay] Missing API credentials for featured cards");
        $listings = ebay_readCache(EBAY_LISTINGS_CACHE_FILE);
    } else {
        $accessToken = ebay_getAccessToken($appId, $certId);
        $listings = $accessToken
            ? ebay_getActiveListings($accessToken, $devId, $appId, $certId, $limit, $cacheTtl)
            : ebay_readCache(EBAY_LISTINGS_CACHE_FILE);
    }

    // Debug aid — leave in for now, remove once it works
    error_log("[ebay] renderer: " . count($listings) . " listing(s) received, limit={$limit}");

    if (empty($listings)) return '';

    // Only slice when a positive limit was requested.
    if ($limit > 0) {
        $listings = array_slice($listings, 0, $limit);
    }

    $cardsHtml = '';
    $shown = 0;

    foreach ($listings as $item) {
        $core = cfc_diy_listing_title((string)($item['title'] ?? ''));
        if ($core === null) {
            continue;
        }

        $price    = (float)$item['price'];
        $currency = htmlspecialchars((string)($item['currency'] ?? 'USD'), ENT_QUOTES, 'UTF-8');
        $title    = htmlspecialchars($core, ENT_QUOTES, 'UTF-8') . ' · DIY-made';
        $url      = htmlspecialchars((string)($item['url']      ?? '#'), ENT_QUOTES, 'UTF-8');
        $image    = (string)($item['image'] ?? '');

        $discount = 0;
        if ($wasPrice > 0 && $price > 0 && $wasPrice > $price) {
            $discount = (int)round((($wasPrice - $price) / $wasPrice) * 100);
        }

        $active = $shown === 0 ? ' active' : '';
        $shown++;

        $cardsHtml .= '<a href="' . $url . '" class="ebay-card' . $active . '"'
              . ' target="_blank" rel="noopener noreferrer">';

        if ($image !== '') {
            $cardsHtml .= '<img src="' . htmlspecialchars($image, ENT_QUOTES, 'UTF-8') . '"'
                  . ' alt="' . $title . '" class="ebay-card-img" loading="lazy">';
        }

        $cardsHtml .= '<div class="ebay-card-body">';
        $cardsHtml .= '<h3 class="ebay-card-title">' . $title . '</h3>';
        $cardsHtml .= '<div class="ebay-price-block">';
        $cardsHtml .= '<span class="ebay-was-price">Was $' . number_format($wasPrice, 2) . '</span>';
        $cardsHtml .= '<span class="ebay-current-price">Now $' . number_format($price, 2) . ' ' . $currency . '</span>';
        if ($discount > 0) {
            $cardsHtml .= '<span class="ebay-discount-badge">-' . $discount . '%</span>';
        }
        $cardsHtml .= '</div></div></a>';
    }

    if ($cardsHtml === '') {
        return '';
    }

    $html  = '<section class="ebay-rotator-container" aria-label="DIY smart deals we put together">';
    $html .= '<h2>DIY smart deals we put together. DIY-made.</h2>';
    $html .= '<div class="ebay-rotator" id="ebayRotator" data-rotate-ms="' . (int)$rotateMs . '">';
    $html .= $cardsHtml;
    $html .= '</div></section>';
    return $html;
}


/**
 * Render static "featured" cards using the same markup as the eBay rotator.
 *
 * Each entry: [
 *   'title'    => 'DIY Tools',
 *   'subtitle' => 'Free open source tools',   // optional
 *   'url'      => '/diy/index.php',
 *   'image'    => 'https://.../tools.png',    // optional
 *   'emoji'    => '🛠️',                       // optional when no image
 *   'badge'    => 'FREE',                     // optional
 *   'badge_color' => '#1b8a3a',               // optional
 * ]
 *
 * Returns '' if $cards is empty. Does not set .active (caller owns that after shuffle).
 */
function ebay_renderStaticCards(array $cards): string
{
    if (empty($cards)) {
        return '';
    }

    $html = '';
    foreach ($cards as $c) {
        $title    = htmlspecialchars((string)($c['title']    ?? 'Link'), ENT_QUOTES, 'UTF-8');
        $subtitle = htmlspecialchars((string)($c['subtitle'] ?? ''),      ENT_QUOTES, 'UTF-8');
        $urlRaw   = (string)($c['url'] ?? '#');
        $url      = htmlspecialchars($urlRaw, ENT_QUOTES, 'UTF-8');
        $image    = (string)($c['image'] ?? '');
        $emoji    = (string)($c['emoji'] ?? '');
        $badge    = (string)($c['badge'] ?? '');
        $badgeCol = htmlspecialchars((string)($c['badge_color'] ?? '#1b8a3a'), ENT_QUOTES, 'UTF-8');

        $isExternal = (bool) preg_match('~^https?://~i', $urlRaw);
        $html .= '<a href="' . $url . '" class="ebay-card"';
        if ($isExternal) {
            $html .= ' target="_blank" rel="noopener noreferrer"';
        }
        $html .= '>';

        if ($image !== '') {
            $html .= '<img src="' . htmlspecialchars($image, ENT_QUOTES, 'UTF-8') . '"'
                  . ' alt="' . $title . '" class="ebay-card-img" loading="lazy">';
        } elseif ($emoji !== '') {
            $html .= '<div class="ebay-card-emoji" aria-hidden="true">'
                  . htmlspecialchars($emoji, ENT_QUOTES, 'UTF-8') . '</div>';
        }

        $html .= '<div class="ebay-card-body">';
        $html .= '<h3 class="ebay-card-title">' . $title . '</h3>';

        if ($subtitle !== '') {
            $html .= '<p class="ebay-card-subtitle">' . $subtitle . '</p>';
        }

        if ($badge !== '') {
            $html .= '<span class="ebay-card-badge" style="background:' . $badgeCol . ';">'
                   . htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        $html .= '</div></a>';
    }

    return $html;
}
