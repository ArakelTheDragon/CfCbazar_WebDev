<?php
declare(strict_types=1);

if (!function_exists('include_header')) {
    function include_header(?string $title = null, ?string $additional = null, string $robots = 'index, follow'): void {
        $title = $title ?? 'CfCbazar';
        $description = trim((string)$additional);
        if ($description === '') {
            $description = 'CfCbazar DIY tools, guides, games and eBooks.';
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (!is_string($path) || $path === '') { $path = '/'; }
        $path = '/' . ltrim($path, '/');
        $canonicalUrl = 'https://cfcbazar.cloud-ip.cc' . $path;
        $h = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $noindexExact = ['/login.php', '/register.php', '/forgot_password.php', '/profile.php', '/verify.php'];
        if ($robots === 'index, follow' && (in_array($path, $noindexExact, true) || str_contains($path, '/admin'))) {
            $robots = 'noindex, nofollow';
        }
        echo '<!doctype html><html lang="en"><head>';
        echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . $h($title) . '</title>';
        echo '<meta name="description" content="' . $h($description) . '">';
        echo '<meta name="robots" content="' . $h($robots) . '">';
        echo '<link rel="canonical" href="' . $h($canonicalUrl) . '">';
        echo '<link rel="stylesheet" href="/assets/css/styles.css">';
        echo '</head><body><header class="header"></header>';
    }
}

if (!function_exists('include_menu')) {
    function include_menu(): void {
        $email = strtolower(trim($_SESSION['email'] ?? ''));
        $logged_in = $email !== '';
        $menu = [
            ['Home', '/index.php'],
            ['DIY Catalog', '/diy/'],
            ['Games', '/games/'],
            ['Help', '/help/'],
            ['About', '/about.php'],
            ['eBay Store', 'https://ebay.us/m/DM1tRs'],
        ];
        echo '<nav class="main-nav"><button class="menu-toggle" aria-label="Menu">Menu</button><ul class="nav-menu">';
        foreach ($menu as [$t, $u]) {
            echo '<li><a href="' . htmlspecialchars($u) . '">' . htmlspecialchars($t) . '</a></li>';
        }
        if ($logged_in) {
            echo '<li><a href="/logout.php">Log Out</a></li>';
        } else {
            echo '<li><a href="/login.php">Sign In</a></li>';
        }
        echo '</ul></nav>';
    }
}

if (!function_exists('include_footer')) {
    function include_footer(): void {
        echo '<footer class="footer" style="padding:1em;text-align:center;">';
        echo '<p>&copy; CfCbazar. Everything here is designed & built in-house.</p>';
        echo '<p><a href="/t.php">Terms</a> | <a href="/contact.php">Contact</a> | <a href="/system/contributor.php">Submit article</a></p>';
        echo '</footer>';
        echo '<script src="/assets/js/scripts.js" defer></script>';
        echo '</body></html>';
    }
}

if (!function_exists('cfc_footer')) {
    function cfc_footer(string $githubUrl, string $toolName = 'Source Code'): void {
        $u = htmlspecialchars($githubUrl, ENT_QUOTES, 'UTF-8');
        $n = htmlspecialchars($toolName, ENT_QUOTES, 'UTF-8');
        echo '<div class="card" style="padding:20px;margin-top:24px;text-align:center;"><a href="' . $u . '" target="_blank" rel="noopener">' . $n . '</a></div>';
    }
}

if (!function_exists('showAdvertPopup')) {
    function showAdvertPopup(): void {
        $delay = 3000;
        echo <<<HTML
<div id="advertPopup" style="display:none; position:fixed; bottom:20px; right:20px; width:300px; background:#fff; border:1px solid #ccc; box-shadow:0 0 10px rgba(0,0,0,0.3); padding:15px; z-index:9999; font-size:0.95rem;">
    <span style="float:right; cursor:pointer;" onclick="document.getElementById('advertPopup').style.display='none';">✖</span>
    <strong>Feedback</strong><br>
    <a href="/contact.php" style="color:#0077cc; text-decoration:underline;">Click here to report an error or a feature.</a>
    <br><br>
    <strong>Write for CfCbazar</strong><br>
    <a href="/system/contributor.php" style="color:#0077cc; text-decoration:underline;">Submit an article for approval (registered users).</a>
</div>
<script>
setTimeout(function() {
    var el = document.getElementById('advertPopup');
    if (el) { el.style.display = 'block'; }
}, {$delay});
</script>
HTML;
    }
}

if (!function_exists('render_header')) {
    function render_header(string $title = '', string $additional = ''): int {
        include_header($title, $additional);
        include_menu();
        if (function_exists('showAdvertPopup')) {
            showAdvertPopup();
        }
        return 0;
    }
}

foreach ([
    'render_withdraw_link','render_workthr_teaser','render_worktoken_teaser','rfTradeWorkTokens',
    'render_ecosystem_content','render_device_table','renderCaptchaIfNeeded','render_token_price_tracker',
    'trackTokenPrice','getAmountsOut','refreshPrices','displayServerStatus','render_top_userbar',
    'render_worktoken_dashboard','show_disabled_message','frVersion'
] as $fn) {
    if (!function_exists($fn)) {
        eval('function ' . $fn . '(...$args) { return null; }');
    }
}
