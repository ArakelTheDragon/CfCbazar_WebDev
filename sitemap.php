<?php
// /sitemap.php — XML sitemap for crawlers.
// Also refreshes /sitemap.xml, which nginx serves directly and uses as the
// 404/403 error document (docker/nginx/default.conf).
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Sitemap unavailable.');
}

require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}

$host = $_SERVER['HTTP_HOST'] ?? '';
if (is_string($host) && $host !== '') {
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
    $base = ($https ? 'https' : 'http') . '://' . $host;
} elseif (defined('SITE_URL') && SITE_URL !== '') {
    $base = rtrim((string) SITE_URL, '/');
} else {
    $base = 'https://cfcbazar.cloud-ip.cc';
}

$root = __DIR__;

/**
 * Paths nginx denies, plus the private routes in robots.txt.
 */
function sm_blocked(string $path): bool
{
    $path = strtolower(str_replace('\\', '/', $path));
    $p = trim($path, '/');
    if ($p === '') {
        return false;
    }
    if (str_contains($p, '..') || str_contains($p, '__')) {
        return true;
    }

    $deniedSegments = [
        'includes', 'private', 'vendor', 'phpmailer', 'logs', 'docker',
        'memory', 'system', 'node_modules', 'cgi-bin', 'backups', 'ebooks',
    ];
    $deniedFiles = [
        'admin.php', 'login.php', 'logout.php', 'register.php', 'verify.php',
        'forgot_password.php', 'mail.php', 'cron.php', 'cron_local.php',
        'server.php', 'profile.php', 'pagename.php', 'sitemap.php',
        'config.php', 'api.php', 'install.php', 'setup.php',
    ];

    foreach (explode('/', $p) as $part) {
        if ($part === '') {
            continue;
        }
        if ($part[0] === '.' || str_starts_with($part, 'admin') || str_contains($part, 'backup')) {
            return true;
        }
        if (in_array($part, $deniedSegments, true)) {
            return true;
        }
    }

    $baseName = basename($p);
    if (in_array($baseName, $deniedFiles, true) || str_contains($baseName, 'form')) {
        return true;
    }

    return false;
}

function sm_norm(string $path): string
{
    $path = str_replace('\\', '/', trim($path));
    $path = preg_replace('#/+#', '/', $path) ?? $path;
    if ($path === '' || $path === '/') {
        return '/';
    }
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }
    if ($path === '/index.php') {
        return '/';
    }
    if (str_ends_with($path, '/index.php')) {
        return substr($path, 0, -strlen('index.php'));
    }
    return $path;
}

function sm_file(string $root, string $path): ?string
{
    if ($path === '/') {
        $file = $root . '/index.php';
    } elseif (str_ends_with($path, '/')) {
        $file = $root . '/' . trim($path, '/') . '/index.php';
    } else {
        $file = $root . $path;
    }
    return is_file($file) ? $file : null;
}

/** @var array<string,string> $locs path => lastmod */
$locs = [];

$add = static function (string $path) use (&$locs, $root): void {
    $path = sm_norm($path);
    if (sm_blocked($path)) {
        return;
    }
    $file = sm_file($root, $path);
    if ($file === null) {
        return;
    }
    $ts = filemtime($file);
    $locs[$path] = ($ts !== false) ? gmdate('Y-m-d\TH:i:s\Z', $ts) : '';
};

if (isset($conn) && $conn instanceof mysqli) {
    $sql = "SELECT path, slug FROM pages WHERE status = 'published' ORDER BY path ASC";
    if ($res = $conn->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $path = trim((string) ($row['path'] ?? ''));
            if ($path === '' && !empty($row['slug'])) {
                $path = '/' . ltrim((string) $row['slug'], '/');
            }
            if ($path !== '') {
                $add($path);
            }
        }
        $res->free();
    } else {
        error_log('SITEMAP ERROR: Query failed: ' . $conn->error);
    }
}

foreach (['/', '/about.php', '/contact.php', '/info.php', '/news.php', '/t.php', '/c.php', '/diy/', '/games/', '/help/', '/diy/news/'] as $path) {
    $add($path);
}

$scanRoots = [
    $root . '/diy' => '/diy/',
    $root . '/games' => '/games/',
    $root . '/help' => '/help/',
];
foreach ($scanRoots as $abs => $prefix) {
    if (!is_dir($abs)) {
        continue;
    }
    foreach (scandir($abs) ?: [] as $name) {
        if ($name === '.' || $name === '..' || sm_blocked($prefix . $name . '/')) {
            continue;
        }
        $child = $abs . '/' . $name;
        if (!is_dir($child) || is_link($child)) {
            continue;
        }
        $add($prefix . $name . '/');
        if ($prefix === '/diy/' && $name === 'sky-fix') {
            foreach (scandir($child) ?: [] as $article) {
                if (!str_ends_with($article, '.php')) {
                    continue;
                }
                $add('/diy/sky-fix/' . $article);
            }
        }
        if ($prefix === '/diy/' && $name === 'survival') {
            $add('/diy/survival/business.php');
        }
    }
}

uksort($locs, static function (string $a, string $b): int {
    if ($a === '/') {
        return -1;
    }
    if ($b === '/') {
        return 1;
    }
    return strcmp($a, $b);
});

$xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
$xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($locs as $path => $lastmod) {
    $loc = $base . ($path === '/' ? '/' : $path);
    $priority = $path === '/' ? '1.0' : '0.8';
    $xml .= "  <url>\n";
    $xml .= '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if ($lastmod !== '') {
        $xml .= '    <lastmod>' . $lastmod . "</lastmod>\n";
    }
    $xml .= "    <changefreq>weekly</changefreq>\n";
    $xml .= '    <priority>' . $priority . "</priority>\n";
    $xml .= "  </url>\n";
}
$xml .= "</urlset>\n";

$static = $root . '/sitemap.xml';
if ((is_file($static) && is_writable($static)) || is_writable($root)) {
    @file_put_contents($static, $xml, LOCK_EX);
}

header('Content-Type: application/xml; charset=UTF-8');
echo $xml;
exit;
