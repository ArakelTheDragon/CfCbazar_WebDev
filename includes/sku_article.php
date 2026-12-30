<?php
/**
 * Shared SKU digital-product article renderer.
 * Used by /diy/sku-.../index.php pages.
 */
declare(strict_types=1);

if (!function_exists('cfc_sku_map_path')) {
    function cfc_sku_map_path(): string
    {
        return (defined('CFC_ROOT') ? CFC_ROOT : dirname(__DIR__)) . '/assets/files/sku_map.json';
    }
}

if (!function_exists('cfc_sku_load')) {
    function cfc_sku_load(string $sku): ?array
    {
        static $map = null;
        if ($map === null) {
            $path = cfc_sku_map_path();
            if (!is_readable($path)) {
                return null;
            }
            $raw = json_decode((string) file_get_contents($path), true);
            $map = is_array($raw) ? $raw : [];
        }
        $item = $map[$sku] ?? null;
        return is_array($item) ? $item : null;
    }
}

if (!function_exists('cfc_sku_folder_real')) {
    /** Resolve the product folder under assets/files for a SKU. */
    function cfc_sku_folder_real(string $sku, array $item = []): ?string
    {
        $root = defined('CFC_ROOT') ? CFC_ROOT : dirname(__DIR__);
        $base = realpath($root . '/assets/files');
        if ($base === false) {
            return null;
        }

        $candidates = [];
        $fp = (string) ($item['file_path'] ?? '');
        if ($fp !== '') {
            $fp = str_replace(['\\'], '/', $fp);
            $fp = preg_replace('#^assets/files/#', '', $fp) ?? $fp;
            $candidates[] = $base . '/' . trim($fp, '/');
        }
        $candidates[] = $base . '/' . $sku;

        foreach ($candidates as $cand) {
            $real = realpath($cand);
            if ($real !== false && is_dir($real) && str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }

        // Fallback: folder name starts with SKU_
        $entries = @scandir($base) ?: [];
        $skuLower = strtolower($sku);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (stripos($entry, $sku) === 0 || str_starts_with(strtolower($entry), $skuLower . '_')) {
                $real = realpath($base . '/' . $entry);
                if ($real !== false && is_dir($real)) {
                    return $real;
                }
            }
        }
        return null;
    }
}

if (!function_exists('cfc_sku_find_cover_web')) {
    /** Public web path for a cover image, or null. */
    function cfc_sku_find_cover_web(string $folderReal): ?string
    {
        $root = defined('CFC_ROOT') ? CFC_ROOT : dirname(__DIR__);
        $base = realpath($root . '/assets/files');
        if ($base === false || !str_starts_with($folderReal, $base)) {
            return null;
        }
        $rel = substr($folderReal, strlen($base));
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);

        $preferred = [];
        $others = [];
        foreach (@scandir($folderReal) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $folderReal . '/' . $entry;
            if (!is_file($full)) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                continue;
            }
            $lower = strtolower($entry);
            if (str_contains($lower, 'cover') || str_starts_with($lower, 'thumb')) {
                $preferred[] = $entry;
            } else {
                $others[] = $entry;
            }
        }
        $pick = $preferred[0] ?? $others[0] ?? null;
        if ($pick === null) {
            return null;
        }
        return '/assets/files' . $rel . '/' . rawurlencode($pick);
    }
}

if (!function_exists('cfc_sku_list_package_files')) {
    /** Human-facing list of downloadable package files (no covers). */
    function cfc_sku_list_package_files(string $folderReal, int $limit = 12): array
    {
        $out = [];
        $skipExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        foreach (@scandir($folderReal) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $folderReal . '/' . $entry;
            if (!is_file($full)) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($ext, $skipExt, true)) {
                continue;
            }
            if (str_starts_with(strtolower($entry), 'sample_preview')) {
                continue;
            }
            $out[] = $entry;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('cfc_sku_load_preview_html')) {
    /**
     * Load sample_preview.html / .txt from the product folder if present.
     * HTML is returned as-is; TXT is escaped and wrapped.
     */
    function cfc_sku_load_preview_html(string $folderReal): string
    {
        $htmlPath = $folderReal . '/sample_preview.html';
        if (is_readable($htmlPath)) {
            $html = (string) file_get_contents($htmlPath);
            return $html;
        }
        $txtPath = $folderReal . '/sample_preview.txt';
        if (is_readable($txtPath)) {
            $txt = trim((string) file_get_contents($txtPath));
            if ($txt === '' || mb_strlen($txt) < 40) {
                return '';
            }
            // Reject binary / garbage extracts
            $alpha = preg_match_all('/\p{L}/u', $txt) ?: 0;
            if ($alpha < 30) {
                return '';
            }
            $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $parts = preg_split("/\n{2,}/", $txt) ?: [$txt];
            $buf = '';
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p === '') {
                    continue;
                }
                // Heading lines: short and Title Case-ish or starting with digits
                $first = strtok($p, "\n") ?: $p;
                if (
                    (mb_strlen($first) < 80 && !str_contains($first, '. ') && preg_match('/^(\d+[\.\)]\s+|[A-Z0-9].{0,70})$/u', $first))
                    && substr_count($p, "\n") === 0
                ) {
                    $buf .= '<h3>' . $h($first) . '</h3>';
                } else {
                    $buf .= '<p>' . nl2br($h($p)) . '</p>';
                }
            }
            return $buf;
        }
        return '';
    }
}

if (!function_exists('cfc_sku_article_body')) {
    function cfc_sku_article_body(array $meta): void
    {
        $sku = (string) ($meta['sku'] ?? '');
        $item = cfc_sku_load($sku) ?? [];
        $name = (string) ($meta['name'] ?? $item['name'] ?? ('Product ' . $sku));
        $desc = (string) ($meta['description'] ?? $item['description'] ?? '');
        $category = (string) ($meta['category'] ?? $item['category'] ?? 'Digital Guides');
        $price = $meta['price'] ?? ($item['price'] ?? null);
        $urls = is_array($item['public_urls'] ?? null) ? $item['public_urls'] : [];
        $ebay = (string) ($meta['ebay'] ?? $urls['ebay'] ?? $item['public_url'] ?? '');
        $gumroad = (string) ($meta['gumroad'] ?? $urls['gumroad'] ?? '');
        if ($gumroad !== '' && str_contains($gumroad, '?')) {
            $gumroad = strtok($gumroad, '?') ?: $gumroad;
        }
        $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $priceLabel = ($price !== null && $price !== '')
            ? ' · $' . number_format((float) $price, 2)
            : '';

        $folderReal = cfc_sku_folder_real($sku, $item);
        $coverWeb = $folderReal ? cfc_sku_find_cover_web($folderReal) : null;
        $packageFiles = $folderReal ? cfc_sku_list_package_files($folderReal) : [];
        $previewFromDisk = $folderReal ? cfc_sku_load_preview_html($folderReal) : '';
        $sampleHtml = '';
        if (!empty($meta['sample_html']) && is_string($meta['sample_html'])) {
            $sampleHtml = $meta['sample_html'];
        } elseif ($previewFromDisk !== '') {
            $sampleHtml = $previewFromDisk;
        }

        echo '<main class="content sku-article">';
        echo '<div class="container">';
        echo '<p class="muted"><a href="/diy/">DIY catalog</a> · <a href="/diy/ebook-guides/">eBook guides</a></p>';
        echo '<h1>' . $h($name) . '</h1>';
        echo '<div class="info-card card">';
        echo '<p><strong>SKU:</strong> ' . $h($sku) . '</p>';
        echo '<p><strong>Category:</strong> ' . $h($category) . '</p>';
        if ($price !== null && $price !== '') {
            echo '<p><strong>List price:</strong> $' . $h(number_format((float) $price, 2)) . '</p>';
        }
        if ($desc !== '') {
            echo '<p>' . $h($desc) . '</p>';
        }
        echo '<p>Digital product from <strong>CfCbazar Group</strong>. Purchase on eBay (delivery in eBay messages) or on Gumroad (instant download).</p>';
        echo '<style>
.sku-buy{display:flex;flex-wrap:wrap;gap:14px;margin:20px 0 8px}
.sku-buy a{
  display:inline-flex;align-items:center;justify-content:center;gap:8px;
  min-width:min(100%,220px);width:auto;margin:0;padding:16px 28px;
  border-radius:12px;font-weight:800;font-size:1.15rem;line-height:1.2;
  text-decoration:none;border:2px solid transparent;
  box-shadow:0 6px 16px rgba(0,0,0,.14);
  transition:transform .15s ease,box-shadow .15s ease,filter .15s ease
}
.sku-buy a:hover{transform:translateY(-2px);box-shadow:0 10px 22px rgba(0,0,0,.18);filter:brightness(1.03)}
.sku-buy a.buy-ebay{background:#e53238;color:#fff;border-color:#c42127}
.sku-buy a.buy-ebay:hover{background:#c42127;color:#fff}
.sku-buy a.buy-gum{background:#ff90e8;color:#111;border-color:#e56bcf}
.sku-buy a.buy-gum:hover{background:#ff6fe0;color:#111}
@media (max-width:560px){.sku-buy a{width:100%;min-width:0}}
.sku-cover{max-width:320px;width:100%;height:auto;border-radius:12px;box-shadow:0 8px 20px rgba(0,0,0,.12);margin:8px 0 16px}
.sku-sample h2{margin-top:0}
.sku-sample ul{margin:0 0 12px;padding-left:1.2em}
.sku-sample li{margin:4px 0}
</style>';
        echo '<div class="sku-buy" role="group" aria-label="Purchase options">';
        if ($ebay !== '') {
            echo '<a class="buy-ebay" href="' . $h($ebay) . '" target="_blank" rel="noopener noreferrer">Buy on eBay' . $h($priceLabel) . '</a>';
        } else {
            echo '<a class="buy-ebay" href="https://ebay.us/m/DM1tRs" target="_blank" rel="noopener noreferrer">Buy on eBay' . $h($priceLabel) . '</a>';
        }
        if ($gumroad !== '') {
            echo '<a class="buy-gum" href="' . $h($gumroad) . '" target="_blank" rel="noopener noreferrer">Buy on Gumroad' . $h($priceLabel) . '</a>';
        }
        echo '</div>';
        echo '</div>';

        // Cover + package + text sample
        echo '<div class="info-card card sku-sample">';
        echo '<h2>Sample preview</h2>';
        if ($coverWeb) {
            echo '<img class="sku-cover" src="' . $h($coverWeb) . '" alt="' . $h($name) . ' cover">';
        }
        if ($packageFiles) {
            echo '<h3>What\'s in the download</h3><ul>';
            foreach ($packageFiles as $pf) {
                echo '<li>' . $h($pf) . '</li>';
            }
            echo '</ul>';
        }
        if ($sampleHtml !== '') {
            echo $sampleHtml;
        } else {
            echo '<p class="muted">A free text sample will appear here when a preview is available for this guide. The full file is delivered after purchase.</p>';
        }
        echo '<p class="muted">The full guide is delivered as a digital download after purchase.</p>';
        echo '</div>';

        echo '<h2>About this guide</h2>';
        echo '<p>On-site product card for SKU <code>' . $h($sku) . '</code>. Fulfillment files stay under the matching folder in <code>/assets/files/</code>.</p>';
        echo '<p><a href="/diy/ebook-guides/">All SKU eBook guides</a> · <a href="/">Home</a></p>';
        echo '</div></main>';
    }
}
