<?php
/**
 * CfCbazar GitHub Sync — Allowlist Edition
 * Installed to: /system/github_sync.php
 */
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);
set_time_limit(0);
ini_set('memory_limit', '512M');

$reusablePath = dirname(__DIR__) . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;

$settingsPath = dirname(__DIR__) . '/includes/settings_global.php';
if (is_file($settingsPath)) {
    require_once $settingsPath;
}

// ---- Auth ---------------------------------------------------------------------
$apiKeyOk = false;
$providedKey = '';
if (!empty($_SERVER['HTTP_X_API_KEY']) && is_string($_SERVER['HTTP_X_API_KEY'])) {
    $providedKey = $_SERVER['HTTP_X_API_KEY'];
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['api_key']) && is_string($_POST['api_key'])) {
    $providedKey = $_POST['api_key'];
}
$mgmtKey = $APIMANAGEMENT ?? '';
if (is_string($mgmtKey) && $mgmtKey !== '' && $providedKey !== '' && hash_equals($mgmtKey, $providedKey)) {
    $apiKeyOk = true;
}

if (!$apiKeyOk) {
    cfc_page_init([
        'url' => '/system/github.php',
        'parent_url' => '/system',
        'title' => 'GitHub Sync',
        'template' => 'Generic',
        'meta_title' => 'GitHub Sync | CfCbazar',
        'meta_desc' => 'Choose which files sync to GitHub and run pull or push.',
        'need_admin' => true,
        'need_login' => true,
        'need_session' => true,
        'is_frontend' => false,
        'is_backend' => true,
        'main_site' => false,
        'additional_file' => true,
        'to_be_backuped' => true,
        'to_be_synced_with_git' => true,
        'track' => false,
    ]);
} else {
    if (function_exists('enforce_https')) {
        enforce_https();
    }
    if (function_exists('checkSystemFlags')) {
        checkSystemFlags();
    }
}

// ---- Config -------------------------------------------------------------------
define('GH_PROJECT_ROOT', dirname(__DIR__));
define('GH_OWNER',  defined('GITHUB_OWNER')  ? GITHUB_OWNER  : 'ArakelTheDragon');
define('GH_REPO',   defined('GITHUB_REPO')   ? GITHUB_REPO   : 'CfCbazar_WebDev');
define('GH_BRANCH', defined('GITHUB_BRANCH') ? GITHUB_BRANCH : 'main');

if (!defined('GH_INCLUDES_FILE')) {
    define('GH_INCLUDES_FILE', GH_PROJECT_ROOT . '/system/github_includes.txt');
}
if (!defined('GH_EXCLUDES_FILE')) {
    define('GH_EXCLUDES_FILE', GH_PROJECT_ROOT . '/system/github_excludes.txt');
}
if (!defined('GH_MODE_FILE')) {
    define('GH_MODE_FILE', GH_PROJECT_ROOT . '/system/github_mode.txt');
}

$githubToken = '';
foreach (['GITHUB_FINEGRAINEDTOKEN', 'GITHUB_TOKEN'] as $tokenVar) {
    if (defined($tokenVar) && is_string(constant($tokenVar)) && constant($tokenVar) !== '') {
        $githubToken = constant($tokenVar);
        break;
    }
    if (isset($$tokenVar) && is_string($$tokenVar) && $$tokenVar !== '') {
        $githubToken = $$tokenVar;
        break;
    }
}

// =============================================================================
// Pattern file helpers
// =============================================================================

function ghs_read_patterns(string $file): array
{
    if (!is_file($file)) return [];
    $raw = @file_get_contents($file);
    if ($raw === false) return [];
    $out = [];
    foreach (preg_split('/\R/', $raw) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        $out[] = $line;
    }
    return $out;
}

function ghs_write_patterns(string $file, array $patterns, string $title): array
{
    $clean = [];
    foreach ($patterns as $p) {
        $p = trim((string)$p);
        if ($p === '' || str_starts_with($p, '#')) continue;
        if (str_contains($p, '..')) continue;
        $clean[] = $p;
    }
    $clean = array_values(array_unique($clean));

    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Cannot create directory: ' . $dir];
    }

    $header = "# {$title}\n"
            . "# One pattern per line. Lines starting with # are comments.\n"
            . "#   - folder/          → include the whole folder recursively\n"
            . "#   - path/to/file     → include one specific file\n"
            . "#   - *.ext            → include all files with this extension\n"
            . "# Saved: " . date('c') . "\n\n";

    $body = implode("\n", $clean);
    if ($body !== '') $body .= "\n";

    $written = @file_put_contents($file, $header . $body, LOCK_EX);
    if ($written === false) {
        return ['ok' => false, 'error' => 'Cannot write file: ' . $file];
    }
    return ['ok' => true, 'count' => count($clean)];
}

function ghs_get_mode(): string
{
    if (!is_file(GH_MODE_FILE)) return 'full';
    $m = strtolower(trim((string)@file_get_contents(GH_MODE_FILE)));
    return in_array($m, ['full', 'blacklist'], true) ? $m : 'full';
}

function ghs_set_mode(string $mode): bool
{
    if (!in_array($mode, ['full', 'blacklist'], true)) return false;
    $dir = dirname(GH_MODE_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) return false;
    return @file_put_contents(GH_MODE_FILE, $mode . "\n", LOCK_EX) !== false;
}

// =============================================================================
// Always-on safety exclusions (cannot be overridden by user patterns)
// =============================================================================

function ghs_always_excluded(string $relPath): bool
{
    $relPath = str_replace('\\', '/', ltrim($relPath, '/'));
    if ($relPath === '' || $relPath === '.' || str_contains($relPath, '..')) return true;

    $allowedDotFiles = ['.gitignore', '.htaccess', '.gitattributes', '.github'];
    foreach (explode('/', $relPath) as $part) {
        if ($part === '') continue;
        if (str_starts_with($part, '.') && !in_array($part, $allowedDotFiles, true)) {
            return true;
        }
    }

    $hardPrefixes = [
        'vendor/', 'node_modules/', 'cache/', 'backups/',
        'storage/', 'uploads/', 'ebooks/', 'images/',
        'PHPMailer/', 'docker/',
    ];
    foreach ($hardPrefixes as $prefix) {
        if (str_starts_with($relPath, $prefix)) return true;
    }

    $hardFiles = [
        'includes/secrets.php',
        'system/management_api.php',
        'system/github_excludes.txt',
        'system/github_includes.txt',
        'system/github_mode.txt',
        'composer.lock',
        'server.php',
        'docker-compose.yml',
        'Dockerfile',
        'Dockerfile.dev',
        'traffic_log.json',
        'system/traffic_log.json',
        '29bcbe1b-1384-4841-b3d4-021b7d4374a6.html',
        'googlea7126c65e214f4bd.html',
        'pinterest-97dfa.html',
        'config.php',
        'data.jsonl',
        'php-error.log',
        'readme.md',
        'i72381_x.php',
        'i72433_chunk.php',
    ];
    if (in_array($relPath, $hardFiles, true)) return true;

    $base = strtolower(basename($relPath));
    if (in_array($base, ['.env', '.env.local', 'secrets.php', 'secrets.json'], true)) {
        return true;
    }

    if (preg_match('/\.(sql|sql\.gz|log|tmp|temp|bak|cache|zip|pem|key|crt|p12|pfx)$/i', $relPath)) {
        return true;
    }

    return false;
}

// =============================================================================
// Inclusion / exclusion decision
// =============================================================================

function ghs_matches_include(string $relPath, array $includes): bool
{
    foreach ($includes as $pat) {
        $pat = str_replace('\\', '/', trim($pat));
        if ($pat === '') continue;

        // *.ext
        if (str_starts_with($pat, '*.')) {
            $ext = substr($pat, 1);
            if (str_ends_with($relPath, $ext)) return true;
            continue;
        }

        // folder/*.ext
        if (str_contains($pat, '/*.')) {
            [$folder, $ext] = explode('/*', $pat, 2);
            $folder = rtrim($folder, '/');
            if (str_starts_with($relPath, $folder . '/') && str_ends_with($relPath, $ext)) {
                return true;
            }
            continue;
        }

        // folder/
        if (str_ends_with($pat, '/')) {
            $prefix = rtrim($pat, '/');
            if ($relPath === $prefix || str_starts_with($relPath, $prefix . '/')) {
                return true;
            }
            continue;
        }

        // Bare folder name
        if (strpos($pat, '/') === false && substr_count($pat, '.') === 0) {
            if ($relPath === $pat || str_starts_with($relPath, $pat . '/')) {
                return true;
            }
            continue;
        }

        // Exact file
        if ($relPath === $pat) return true;
    }
    return false;
}


function ghs_page_sync_flag(string $relPath): ?bool
{
    if (!str_ends_with(strtolower($relPath), '.php')) {
        return null;
    }
    $abs = GH_PROJECT_ROOT . '/' . ltrim(str_replace('\\', '/', $relPath), '/');
    if (!is_file($abs)) {
        return null;
    }
    $raw = @file_get_contents($abs, false, null, 0, 20000);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    if (preg_match("/'to_be_synced_with_git'\\s*=>\\s*(true|false)/", $raw, $m)) {
        return $m[1] === 'true';
    }
    if (preg_match('/\\$TO_BE_SYNCED_WITH_GIT\\s*=\\s*(true|false)\\s*;/', $raw, $m)) {
        return $m[1] === 'true';
    }
    return null;
}

function ghs_matches_exclude(string $relPath, array $excludes): bool
{
    foreach ($excludes as $pat) {
        $pat = str_replace('\\', '/', trim($pat));
        if ($pat === '' || str_starts_with($pat, '#')) {
            continue;
        }
        $prefix = rtrim($pat, '/');
        if ($relPath === $pat || $relPath === $prefix || str_starts_with($relPath, $prefix . '/')) {
            return true;
        }
    }
    return false;
}

function ghs_should_sync(string $relPath, string $mode, array $includes, array $excludes): bool
{
    if (ghs_always_excluded($relPath)) {
        return false;
    }
    $flag = ghs_page_sync_flag($relPath);
    if ($flag === false) {
        return false;
    }
    if ($flag === true) {
        return true;
    }
    if (ghs_matches_exclude($relPath, $excludes)) {
        return false;
    }
    if ($mode === 'full') {
        return ghs_matches_include($relPath, $includes);
    }
    return true;
}

// =============================================================================
// Collect local files
// =============================================================================

function ghs_collect_local_files(string $root, string $mode, array $includes, array $excludes): array
{
    $out = [];
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iter as $file) {
        if (!$file->isFile() || $file->isLink()) continue;
        $abs = str_replace('\\', '/', $file->getPathname());
        $rel = ltrim(substr($abs, strlen($root)), '/');
        if (!ghs_should_sync($rel, $mode, $includes, $excludes)) continue;
        if ($file->getSize() > 20 * 1024 * 1024) continue;
        $out[$rel] = $abs;
    }
    ksort($out);
    return $out;
}

// =============================================================================
// GitHub API
// =============================================================================

function ghs_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function ghs_api(string $method, string $url, string $token, ?string $jsonBody = null, int $timeout = 25): array
{
    $ch = curl_init($url);
    $headers = [
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: CfCbazar-GitHub-Sync',
    ];
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    if ($jsonBody !== null) $headers[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => $jsonBody,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        return ['ok' => false, 'status' => 0, 'body' => $err ?: 'curl failed', 'json' => null];
    }
    $decoded = json_decode($body, true);
    $ok = $status >= 200 && $status < 300;
    return ['ok' => $ok, 'status' => $status, 'body' => $body, 'json' => is_array($decoded) ? $decoded : null];
}

function ghs_api_repo(string $path, string $token, string $method = 'GET', ?array $payload = null, int $timeout = 25): array
{
    $url  = 'https://api.github.com/repos/' . rawurlencode(GH_OWNER) . '/' . rawurlencode(GH_REPO) . $path;
    $body = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $res  = ghs_api($method, $url, $token, $body, $timeout);
    // A revoked token makes GitHub return 401 even for a public repo.
    // Reads can fall back to anonymous access. Writes still need a valid token.
    if ($res['status'] === 401 && $token !== '' && strtoupper($method) === 'GET' && $payload === null) {
        $anon = ghs_api($method, $url, '', null, $timeout);
        if ($anon['ok']) {
            $anon['auth_failed'] = true;
            return $anon;
        }
    }
    return $res;
}

function ghs_token_rejected_message(): string
{
    return 'GitHub rejected the saved token (HTTP 401 Bad credentials). '
        . 'GITHUB_FINEGRAINEDTOKEN and GITHUB_TOKEN in includes/secrets.php are no longer valid. '
        . 'Push cannot update ' . GH_OWNER . '/' . GH_REPO
        . ' until you replace the token with a fine-grained PAT that has Contents: Read and write on that repo. '
        . 'Pull still works: the repo is public.';
}

function ghs_git_blob_sha(string $raw): string
{
    return sha1('blob ' . strlen($raw) . "\0" . $raw);
}

function ghs_remote_tree(string $token): array
{
    $ref = ghs_api_repo('/git/ref/heads/' . rawurlencode(GH_BRANCH), $token, 'GET', null, 20);
    if (!$ref['ok'] || empty($ref['json']['object']['sha'])) {
        $detail = ($ref['status'] === 401)
            ? ghs_token_rejected_message()
            : ('Cannot resolve branch ref: HTTP ' . $ref['status']);
        return ['ok' => false, 'error' => $detail];
    }
    $parent = (string) $ref['json']['object']['sha'];
    $commit = ghs_api_repo('/git/commits/' . rawurlencode($parent), $token, 'GET', null, 20);
    if (!$commit['ok'] || empty($commit['json']['tree']['sha'])) {
        return ['ok' => false, 'error' => 'Cannot load parent commit'];
    }
    $baseTree = (string) $commit['json']['tree']['sha'];
    $tree = ghs_api_repo('/git/trees/' . rawurlencode($baseTree) . '?recursive=1', $token, 'GET', null, 25);
    if (!$tree['ok'] || !isset($tree['json']['tree']) || !is_array($tree['json']['tree'])) {
        return ['ok' => false, 'error' => 'Cannot load tree: HTTP ' . $tree['status']];
    }
    if (!empty($tree['json']['truncated'])) {
        return ['ok' => false, 'error' => 'GitHub tree was truncated. Narrow the allowlist and try again.'];
    }
    $blobs = [];
    foreach ($tree['json']['tree'] as $node) {
        if (($node['type'] ?? '') !== 'blob') {
            continue;
        }
        $path = (string) ($node['path'] ?? '');
        $sha = (string) ($node['sha'] ?? '');
        if ($path !== '' && $sha !== '') {
            $blobs[$path] = $sha;
        }
    }
    return ['ok' => true, 'parent' => $parent, 'base_tree' => $baseTree, 'blobs' => $blobs];
}

function ghs_batch_reply(array $payload): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (function_exists('close_database')) {
        close_database();
    }
    exit;
}

// =============================================================================
// Pull
// =============================================================================

function ghs_pull(string $token, callable $log, bool $dryRun, string $mode, array $includes, array $excludes): array
{
    $written = 0; $skipped = 0; $errors = [];

    $log('Fetching tree for branch ' . GH_BRANCH . '…');
    $ref = ghs_api_repo('/git/ref/heads/' . rawurlencode(GH_BRANCH), $token);
    if (!$ref['ok'] || empty($ref['json']['object']['sha'])) {
        $errors[] = 'Cannot resolve branch ref: HTTP ' . $ref['status'];
        return compact('written', 'skipped', 'errors');
    }
    $commit = ghs_api_repo('/git/commits/' . rawurlencode($ref['json']['object']['sha']), $token);
    if (!$commit['ok'] || empty($commit['json']['tree']['sha'])) {
        $errors[] = 'Cannot load commit';
        return compact('written', 'skipped', 'errors');
    }
    $tree = ghs_api_repo('/git/trees/' . rawurlencode($commit['json']['tree']['sha']) . '?recursive=1', $token);
    if (!$tree['ok'] || empty($tree['json']['tree'])) {
        $errors[] = 'Cannot load tree';
        return compact('written', 'skipped', 'errors');
    }

    foreach ($tree['json']['tree'] as $node) {
        if (($node['type'] ?? '') !== 'blob') continue;
        $path = (string)($node['path'] ?? '');
        if ($path === '' || !ghs_should_sync($path, $mode, $includes, $excludes)) {
            $skipped++;
            continue;
        }
        $blob = ghs_api_repo('/git/blobs/' . rawurlencode((string)$node['sha']), $token);
        if (!$blob['ok'] || empty($blob['json']['content'])) {
            $errors[] = "Failed blob $path";
            continue;
        }
        $content = (string)$blob['json']['content'];
        if (($blob['json']['encoding'] ?? 'base64') === 'base64') {
            $content = base64_decode(str_replace("\n", '', $content), true);
            if ($content === false) {
                $errors[] = "base64 decode failed: $path";
                continue;
            }
        }
        $dest = GH_PROJECT_ROOT . '/' . $path;
        if ($dryRun) {
            $log("[dry-run] would write $path");
            $written++;
            continue;
        }
        $dir = dirname($dest);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $errors[] = "mkdir failed: $path";
            continue;
        }
        if (file_put_contents($dest, $content, LOCK_EX) === false) {
            $errors[] = "write failed: $path";
            continue;
        }
        $written++;
    }
    $log("Pull done. written=$written skipped=$skipped errors=" . count($errors));
    return compact('written', 'skipped', 'errors');
}

// =============================================================================
// Push
// =============================================================================

function ghs_push(string $token, callable $log, bool $dryRun, string $mode, array $includes, array $excludes): array
{
    $uploaded = 0; $skipped = 0; $errors = []; $commitOut = null;

    $files = ghs_collect_local_files(GH_PROJECT_ROOT, $mode, $includes, $excludes);
    $log('Files to consider: ' . count($files));

    if ($dryRun) {
        foreach ($files as $rel => $_) $log("[dry-run] would upload $rel");
        return ['uploaded' => count($files), 'skipped' => 0, 'commit' => null, 'errors' => $errors];
    }

    $probe = ghs_api('GET', 'https://api.github.com/repos/' . rawurlencode(GH_OWNER) . '/' . rawurlencode(GH_REPO), $token, null, 15);
    if ($probe['status'] === 401) {
        $errors[] = ghs_token_rejected_message();
        return ['uploaded' => 0, 'skipped' => 0, 'commit' => null, 'errors' => $errors];
    }

    $ref = ghs_api_repo('/git/ref/heads/' . rawurlencode(GH_BRANCH), $token);
    if (!$ref['ok'] || empty($ref['json']['object']['sha'])) {
        $errors[] = 'Cannot resolve branch ref: HTTP ' . $ref['status'];
        return ['uploaded' => 0, 'skipped' => 0, 'commit' => null, 'errors' => $errors];
    }
    $parentSha = $ref['json']['object']['sha'];
    $commit = ghs_api_repo('/git/commits/' . rawurlencode($parentSha), $token);
    if (!$commit['ok'] || empty($commit['json']['tree']['sha'])) {
        $errors[] = 'Cannot load parent commit';
        return ['uploaded' => 0, 'skipped' => 0, 'commit' => null, 'errors' => $errors];
    }
    $baseTree = $commit['json']['tree']['sha'];

    $treeItems = [];
    foreach ($files as $rel => $abs) {
        $raw = @file_get_contents($abs);
        if ($raw === false) { $errors[] = "read failed: $rel"; $skipped++; continue; }
        $blob = ghs_api_repo('/git/blobs', $token, 'POST', [
            'content'  => base64_encode($raw),
            'encoding' => 'base64',
        ]);
        if (!$blob['ok'] || empty($blob['json']['sha'])) {
            $ghMsg = '';
            if (is_array($blob['json']) && !empty($blob['json']['message'])) {
                $ghMsg = ' - ' . $blob['json']['message'];
            } elseif (is_string($blob['body']) && $blob['body'] !== '') {
                $ghMsg = ' - ' . substr(trim($blob['body']), 0, 200);
            }
            $errors[] = "blob create failed: $rel (HTTP {$blob['status']}{$ghMsg})";
            if (count($errors) >= 5) {
                $errors[] = 'Stopping early after 5 blob errors.';
                break;
            }
            continue;
        }
        $treeItems[] = ['path' => $rel, 'mode' => '100644', 'type' => 'blob', 'sha' => $blob['json']['sha']];
        $uploaded++;
    }

    if (empty($treeItems)) {
        $errors[] = 'No files to commit.';
        return ['uploaded' => 0, 'skipped' => $skipped, 'commit' => null, 'errors' => $errors];
    }

    $newTree = ghs_api_repo('/git/trees', $token, 'POST', ['base_tree' => $baseTree, 'tree' => $treeItems]);
    if (!$newTree['ok'] || empty($newTree['json']['sha'])) {
        $errors[] = 'tree create failed: HTTP ' . $newTree['status'];
        return ['uploaded' => $uploaded, 'skipped' => $skipped, 'commit' => null, 'errors' => $errors];
    }

    $msg = 'Sync (' . $mode . ') from ' . (string)($_SERVER['HTTP_HOST'] ?? 'cfcbazar') . ' @ ' . date('c');
    $newCommit = ghs_api_repo('/git/commits', $token, 'POST', [
        'message' => $msg,
        'tree'    => $newTree['json']['sha'],
        'parents' => [$parentSha],
    ]);
    if (!$newCommit['ok'] || empty($newCommit['json']['sha'])) {
        $errors[] = 'commit create failed: HTTP ' . $newCommit['status'];
        return ['uploaded' => $uploaded, 'skipped' => $skipped, 'commit' => null, 'errors' => $errors];
    }
    $commitOut = $newCommit['json']['sha'];

    $upd = ghs_api_repo('/git/refs/heads/' . rawurlencode(GH_BRANCH), $token, 'PATCH', [
        'sha' => $commitOut, 'force' => false,
    ]);
    if (!$upd['ok']) {
        $errors[] = 'ref update failed: HTTP ' . $upd['status'];
        return ['uploaded' => $uploaded, 'skipped' => $skipped, 'commit' => $commitOut, 'errors' => $errors];
    }

    $log("Push done. commit=$commitOut uploaded=$uploaded");
    return ['uploaded' => $uploaded, 'skipped' => $skipped, 'commit' => $commitOut, 'errors' => $errors];
}

// =============================================================================
// Request handling
// =============================================================================

$mode      = strtolower((string)($_POST['mode'] ?? $_GET['mode'] ?? ''));
$syncMode  = ghs_get_mode();
$dryRun    = ((string)($_POST['dry_run'] ?? $_GET['dry_run'] ?? '')) === '1';
$wantsJson = (
    (isset($_SERVER['HTTP_ACCEPT']) && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json'))
    || ((string)($_GET['format'] ?? $_POST['format'] ?? '')) === 'json'
    || $apiKeyOk
);

$logLines = [];
$logger = static function (string $line) use (&$logLines): void {
    $logLines[] = '[' . date('H:i:s') . '] ' . $line;
};

$result = null; $errorTop = null; $saveMessage = null; $saveOk = false;

$isBatch = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')
    && ((string) ($_POST['batch'] ?? '')) === '1'
    && in_array($mode, ['pull', 'push'], true);

if ($isBatch) {
    ini_set('display_errors', '0');
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $includes = ghs_read_patterns(GH_INCLUDES_FILE);
    $excludes = ghs_read_patterns(GH_EXCLUDES_FILE);
    $restart = ((string) ($_POST['restart'] ?? '')) === '1';
    $batchSize = 40;
    $deadline = microtime(true) + 18;

    if ($githubToken === '') {
        ghs_batch_reply([
            'success' => false,
            'mode' => $mode,
            'error' => 'GITHUB_FINEGRAINEDTOKEN / GITHUB_TOKEN is not configured.',
            'result' => ['done' => true, 'offset' => 0, 'total' => 0, 'errors' => []],
            'log' => [],
        ]);
    }

    if ($mode === 'push' && !$dryRun) {
        $probe = ghs_api('GET', 'https://api.github.com/repos/' . rawurlencode(GH_OWNER) . '/' . rawurlencode(GH_REPO), $githubToken, null, 15);
        if ($probe['status'] === 401) {
            $msg = ghs_token_rejected_message();
            ghs_batch_reply([
                'success' => false,
                'mode' => $mode,
                'error' => $msg,
                'result' => ['done' => true, 'offset' => 0, 'total' => 0, 'errors' => [$msg]],
                'log' => $logLines,
            ]);
        }
    }

    if ($restart || !isset($_SESSION['ghs_job']) || !is_array($_SESSION['ghs_job']) || (($_SESSION['ghs_job']['op'] ?? '') !== $mode)) {
        $remote = ghs_remote_tree($githubToken);
        if (!$remote['ok']) {
            ghs_batch_reply([
                'success' => false,
                'mode' => $mode,
                'error' => (string) $remote['error'],
                'result' => ['done' => true, 'offset' => 0, 'total' => 0, 'errors' => [(string) $remote['error']]],
                'log' => $logLines,
            ]);
        }
        if ($mode === 'push') {
            $local = ghs_collect_local_files(GH_PROJECT_ROOT, $syncMode, $includes, $excludes);
            $todo = [];
            $unchanged = 0;
            $prepErrors = [];
            foreach ($local as $rel => $abs) {
                $raw = @file_get_contents($abs);
                if ($raw === false) {
                    $prepErrors[] = 'read failed: ' . $rel;
                    continue;
                }
                $sha = ghs_git_blob_sha($raw);
                $remoteSha = $remote['blobs'][$rel] ?? '';
                if ($remoteSha !== '' && hash_equals($remoteSha, $sha)) {
                    $unchanged++;
                    continue;
                }
                $todo[] = $rel;
            }
            $_SESSION['ghs_job'] = [
                'op' => 'push',
                'todo' => $todo,
                'offset' => 0,
                'tree' => [],
                'parent' => $remote['parent'],
                'base_tree' => $remote['base_tree'],
                'uploaded' => 0,
                'unchanged' => $unchanged,
                'written' => 0,
                'errors' => $prepErrors,
                'dry' => $dryRun,
            ];
            $logger('Push: ' . count($todo) . ' to upload, ' . $unchanged . ' unchanged.');
        } else {
            $todo = [];
            foreach ($remote['blobs'] as $path => $sha) {
                if (ghs_should_sync($path, $syncMode, $includes, $excludes)) {
                    $todo[] = ['path' => $path, 'sha' => $sha];
                }
            }
            $_SESSION['ghs_job'] = [
                'op' => 'pull',
                'todo' => $todo,
                'offset' => 0,
                'tree' => [],
                'parent' => $remote['parent'],
                'base_tree' => $remote['base_tree'],
                'uploaded' => 0,
                'unchanged' => 0,
                'written' => 0,
                'errors' => [],
                'dry' => $dryRun,
            ];
            $logger('Pull: ' . count($todo) . ' files.');
        }
        if ($dryRun || count($_SESSION['ghs_job']['todo']) === 0) {
            $job = $_SESSION['ghs_job'];
            unset($_SESSION['ghs_job']);
            $logger($dryRun ? 'Dry run. Nothing was written.' : 'Already in sync.');
            ghs_batch_reply([
                'success' => empty($job['errors']),
                'mode' => $mode,
                'error' => null,
                'result' => [
                    'done' => true,
                    'offset' => count($job['todo']),
                    'total' => count($job['todo']),
                    'uploaded' => 0,
                    'unchanged' => (int) $job['unchanged'],
                    'written' => 0,
                    'commit' => null,
                    'errors' => $job['errors'],
                ],
                'log' => $logLines,
            ]);
        }
    }

    if ($restart) {
        $job = $_SESSION['ghs_job'];
        ghs_batch_reply([
            'success' => empty($job['errors']),
            'mode' => $mode,
            'error' => null,
            'result' => [
                'done' => false,
                'offset' => 0,
                'total' => count($job['todo']),
                'uploaded' => 0,
                'unchanged' => (int) $job['unchanged'],
                'written' => 0,
                'commit' => null,
                'errors' => array_slice($job['errors'], 0, 15),
            ],
            'log' => $logLines,
        ]);
    }

    $job = $_SESSION['ghs_job'];
    $todo = $job['todo'];
    $total = count($todo);
    $offset = (int) $job['offset'];
    $worked = 0;

    while ($offset < $total && $worked < $batchSize && ($worked === 0 || microtime(true) < $deadline)) {
        if ($mode === 'push') {
            $rel = (string) $todo[$offset];
            $abs = GH_PROJECT_ROOT . '/' . $rel;
            $raw = @file_get_contents($abs);
            if ($raw === false) {
                $job['errors'][] = 'read failed: ' . $rel;
            } else {
                $blob = ghs_api_repo('/git/blobs', $githubToken, 'POST', [
                    'content' => base64_encode($raw),
                    'encoding' => 'base64',
                ], 18);
                if (!$blob['ok'] || empty($blob['json']['sha'])) {
                    $job['errors'][] = 'blob create failed: ' . $rel . ' (HTTP ' . $blob['status'] . ')';
                } else {
                    $job['tree'][] = [
                        'path' => $rel,
                        'mode' => '100644',
                        'type' => 'blob',
                        'sha' => $blob['json']['sha'],
                    ];
                    $job['uploaded']++;
                }
            }
        } else {
            $item = $todo[$offset];
            $path = (string) ($item['path'] ?? '');
            $sha = (string) ($item['sha'] ?? '');
            $blob = ghs_api_repo('/git/blobs/' . rawurlencode($sha), $githubToken, 'GET', null, 18);
            if (!$blob['ok'] || empty($blob['json']['content'])) {
                $job['errors'][] = 'Failed blob ' . $path;
            } else {
                $content = (string) $blob['json']['content'];
                $write = true;
                if (($blob['json']['encoding'] ?? 'base64') === 'base64') {
                    $decoded = base64_decode(str_replace("\n", '', $content), true);
                    if ($decoded === false) {
                        $job['errors'][] = 'base64 decode failed: ' . $path;
                        $write = false;
                    } else {
                        $content = $decoded;
                    }
                }
                if ($write) {
                    $dest = GH_PROJECT_ROOT . '/' . $path;
                    $dir = dirname($dest);
                    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                        $job['errors'][] = 'mkdir failed: ' . $path;
                    } elseif (file_put_contents($dest, $content, LOCK_EX) === false) {
                        $job['errors'][] = 'write failed: ' . $path;
                    } else {
                        $job['written']++;
                    }
                }
            }
        }
        $offset++;
        $worked++;
        if (count($job['errors']) >= 5) {
            $job['errors'][] = 'Stopped after 5 errors.';
            $offset = $total;
            break;
        }
    }

    $job['offset'] = $offset;
    $done = $offset >= $total;
    $commitOut = null;
    $commitNow = $done && $mode === 'push' && !empty($job['tree']) && count($job['errors']) < 5;
    if ($commitNow && microtime(true) + 8 > $deadline) {
        $done = false;
        $commitNow = false;
        $logger('Commit waits for the next batch.');
    }

    if ($commitNow) {
        $newTree = ghs_api_repo('/git/trees', $githubToken, 'POST', [
            'base_tree' => $job['base_tree'],
            'tree' => $job['tree'],
        ], 25);
        if (!$newTree['ok'] || empty($newTree['json']['sha'])) {
            $job['errors'][] = 'tree create failed: HTTP ' . $newTree['status'];
        } else {
            $msg = 'Sync (' . $syncMode . ') from ' . (string) ($_SERVER['HTTP_HOST'] ?? 'cfcbazar') . ' @ ' . date('c');
            $newCommit = ghs_api_repo('/git/commits', $githubToken, 'POST', [
                'message' => $msg,
                'tree' => $newTree['json']['sha'],
                'parents' => [$job['parent']],
            ], 20);
            if (!$newCommit['ok'] || empty($newCommit['json']['sha'])) {
                $job['errors'][] = 'commit create failed: HTTP ' . $newCommit['status'];
            } else {
                $commitOut = (string) $newCommit['json']['sha'];
                $upd = ghs_api_repo('/git/refs/heads/' . rawurlencode(GH_BRANCH), $githubToken, 'PATCH', [
                    'sha' => $commitOut,
                    'force' => false,
                ], 20);
                if (!$upd['ok']) {
                    $job['errors'][] = 'ref update failed: HTTP ' . $upd['status'];
                } else {
                    $logger('Push committed ' . $commitOut);
                }
            }
        }
    }

    if ($done) {
        unset($_SESSION['ghs_job']);
        $logger(($mode === 'pull' ? 'Pull' : 'Push') . ' finished.');
    } else {
        $_SESSION['ghs_job'] = $job;
        $logger($mode . ' ' . $offset . '/' . $total);
    }

    ghs_batch_reply([
        'success' => empty($job['errors']),
        'mode' => $mode,
        'error' => null,
        'result' => [
            'done' => $done,
            'offset' => $offset,
            'total' => $total,
            'uploaded' => (int) $job['uploaded'],
            'unchanged' => (int) $job['unchanged'],
            'written' => (int) $job['written'],
            'commit' => $commitOut,
            'errors' => array_slice($job['errors'], 0, 15),
        ],
        'log' => $logLines,
    ]);
}

// ---- Save patterns ----------------------------------------------------------
if ($mode === 'save_patterns' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $incInput = (string)($_POST['includes'] ?? '');
    $excInput = (string)($_POST['excludes'] ?? '');
    $newMode  = strtolower((string)($_POST['sync_mode'] ?? 'full'));

    $splitLines = static function (string $input): array {
        $out = [];
        foreach (preg_split('/\R/', $input) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            $out[] = $line;
        }
        return $out;
    };

    $incResult = ghs_write_patterns(GH_INCLUDES_FILE, $splitLines($incInput), 'GitHub Sync — allowlist patterns');
    $excResult = ghs_write_patterns(GH_EXCLUDES_FILE, $splitLines($excInput), 'GitHub Sync — blocklist patterns');
    $modeOk    = ghs_set_mode($newMode);

    $saveOk = $incResult['ok'] && $excResult['ok'] && $modeOk;
    $saveMessage = $saveOk
        ? 'Saved. Mode: ' . $newMode . '. Includes: ' . ($incResult['count'] ?? 0) . ', excludes: ' . ($excResult['count'] ?? 0) . '.'
        : 'Save failed. Check directory permissions on /system/.';
    $logger('save_patterns: ' . $saveMessage);
    if ($saveOk) $syncMode = $newMode;
}

// ---- Pull / Push / Preview --------------------------------------------------
if (in_array($mode, ['pull', 'push', 'preview'], true)) {
    $includes = ghs_read_patterns(GH_INCLUDES_FILE);
    $excludes = ghs_read_patterns(GH_EXCLUDES_FILE);

    if ($mode === 'preview') {
        $files = ghs_collect_local_files(GH_PROJECT_ROOT, $syncMode, $includes, $excludes);
        $result = [
            'mode'       => $syncMode,
            'file_count' => count($files),
            'files'      => array_map('strval', array_keys($files)),
        ];
    } elseif ($githubToken === '') {
        $errorTop = 'GITHUB_FINEGRAINEDTOKEN / GITHUB_TOKEN is not configured.';
    } else {
        try {
            if ($mode === 'pull') {
                $result = ghs_pull($githubToken, $logger, $dryRun, $syncMode, $includes, $excludes);
            } else {
                $result = ghs_push($githubToken, $logger, $dryRun, $syncMode, $includes, $excludes);
            }
        } catch (Throwable $e) {
            $errorTop = $e->getMessage();
            $logger('Exception: ' . $e->getMessage());
        }
    }
}

// ---- JSON ---------------------------------------------------------------
if ($wantsJson && in_array($mode, ['pull', 'push', 'preview'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success'   => $errorTop === null && empty($result['errors'] ?? []),
        'mode'      => $mode,
        'sync_mode' => $syncMode,
        'dry_run'   => $dryRun,
        'repo'      => GH_OWNER . '/' . GH_REPO,
        'branch'    => GH_BRANCH,
        'result'    => $result,
        'error'     => $errorTop,
        'log'       => $logLines,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (function_exists('close_database')) {
        close_database();
    }
    exit;
}

// ---- HTML ---------------------------------------------------------------
header('Content-Type: text/html; charset=utf-8');

$includes = ghs_read_patterns(GH_INCLUDES_FILE);
$excludes = ghs_read_patterns(GH_EXCLUDES_FILE);
if (!isset($title) || !is_string($title) || $title === '') {
    $title = 'GitHub Sync';
}
if (!isset($meta_desc) || !is_string($meta_desc)) {
    $meta_desc = 'Choose which files sync to GitHub and run pull or push.';
}
render_header($title, $meta_desc);
?>
<style>
.gh-sync { max-width: 860px; margin: 0 auto; }
.gh-sync h1 { font-size: 1.35rem; margin: 0 0 .5rem; }
.gh-sync h2 { font-size: 1rem; margin: 0 0 .75rem; }
.gh-sync .card { background: #fff; border: 1px solid var(--border, #dee2e6); border-radius: 12px; padding: 1.1rem 1.2rem; margin-bottom: 1rem; }
.gh-sync .meta { color: var(--muted, #666); font-size: .9rem; margin: 0 0 .8rem; }
.gh-sync .meta.tight { margin-bottom: .5rem; }
.gh-sync button { display: inline-block; width: auto; margin: .25rem .35rem .25rem 0; padding: .55rem 1rem; border: 0; border-radius: 8px; background: #0d6efd; color: #fff; font-weight: 600; cursor: pointer; font-size: .9rem; }
.gh-sync button.secondary { background: #6c757d; }
.gh-sync button.danger { background: #b02a37; }
.gh-sync button.preview { background: #0f766e; }
.gh-sync label { display: inline-flex; align-items: center; gap: .4rem; font-size: .9rem; font-weight: 600; margin: .25rem .5rem .25rem 0; }
.gh-sync pre { background: #111; color: #d8f5d0; padding: 1rem; border-radius: 8px; overflow: auto; font-size: .8rem; line-height: 1.4; max-height: 420px; }
.gh-sync textarea { width: 100%; box-sizing: border-box; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .85rem; padding: .6rem; border: 1px solid #ccc; border-radius: 8px; min-height: 180px; }
.gh-sync .err { background: #fdecea; color: #8a1f11; padding: .75rem; border-radius: 8px; margin-bottom: 1rem; }
.gh-sync .ok { background: #e8f7ee; color: #0d5c2e; padding: .75rem; border-radius: 8px; margin-bottom: 1rem; }
.gh-sync .warn { background: #fff7e6; color: #8a5800; padding: .75rem; border-radius: 8px; margin-bottom: 1rem; }
.gh-sync code { background: #eee; padding: 0 .25rem; border-radius: 4px; }
.gh-sync .mode-pill { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .72rem; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; }
.gh-sync .mode-pill.full { background: #dcfce7; color: #166534; }
.gh-sync .mode-pill.blacklist { background: #fef3c7; color: #92400e; }
.gh-sync .row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.gh-sync .file-list { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: .6rem .8rem; max-height: 280px; overflow: auto; font-family: ui-monospace, monospace; font-size: .78rem; line-height: 1.5; }
.gh-sync fieldset { border: 1px solid #e5e7eb; border-radius: 8px; padding: .8rem; margin: 0 0 .5rem; }
.gh-sync legend { font-size: .85rem; font-weight: 600; padding: 0 .4rem; }
@media (max-width: 680px) { .gh-sync .row { grid-template-columns: 1fr; } }
</style>
<main class="content">
<div class="container gh-sync">
<?php if (!empty($PAGE_HEX_ID)): ?>
<!-- cfc-page <?php echo ghs_h((string) $PAGE_HEX_ID); ?> <?php echo ghs_h(sprintf('0x%04X', (int) ($PAGE_HEX_STATUS ?? 0))); ?> -->
<?php endif; ?>
<!-- =====================================================================
     Sync status
===================================================================== -->
<div class="card">
  <h1>GitHub Sync <span class="mode-pill <?= ghs_h($syncMode) ?>"><?= ghs_h($syncMode === 'full' ? 'allowlist' : 'blocklist') ?></span></h1>
  <p class="meta">
    Repo: <code><?= ghs_h(GH_OWNER . '/' . GH_REPO) ?></code>
    · Branch: <code><?= ghs_h(GH_BRANCH) ?></code>
    · Token: <?= $githubToken !== '' ? '<span style="color:#0d5c2e">configured</span>' : '<span style="color:#b02a37">missing</span>' ?>
  </p>
  <p class="meta">
    A PHP file with <code>$TO_BE_SYNCED_WITH_GIT = true</code> or <code>'to_be_synced_with_git' => true</code> is synced.
    <code>false</code> is never synced. Files with no flag follow the lists below.
    Secrets, logs, and <code>config.php</code> stay out either way.
    Push and pull run in short batches from one click. Unchanged files are skipped.
  </p>

  <?php if ($errorTop): ?>
    <div class="err"><?= ghs_h($errorTop) ?></div>
  <?php endif; ?>

  <?php if ($saveMessage !== null): ?>
    <div class="<?= $saveOk ? 'ok' : 'err' ?>"><?= ghs_h($saveMessage) ?></div>
  <?php endif; ?>

  <?php if (is_array($result) && $mode !== 'preview'): ?>
    <div class="<?= empty($result['errors']) ? 'ok' : 'err' ?>">
      <?php if ($mode === 'pull'): ?>
        Pull: written=<?= (int)($result['written'] ?? 0) ?>,
        skipped=<?= (int)($result['skipped'] ?? 0) ?>,
        errors=<?= count($result['errors'] ?? []) ?>
      <?php else: ?>
        Push: uploaded=<?= (int)($result['uploaded'] ?? 0) ?>,
        commit=<?= ghs_h((string)($result['commit'] ?? '—')) ?>,
        errors=<?= count($result['errors'] ?? []) ?>
      <?php endif; ?>
      <?php if (!empty($result['errors'])): ?>
        <ul><?php foreach (array_slice($result['errors'], 0, 15) as $e): ?>
          <li><?= ghs_h($e) ?></li>
        <?php endforeach; ?></ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <form method="post" id="gh-run">
    <button type="submit" name="mode" value="preview" class="preview">Preview file list</button>
    <button type="button" id="gh-pull" class="secondary">Pull from GitHub</button>
    <button type="button" id="gh-push" class="danger">Push to GitHub</button>
    <label><input type="checkbox" id="gh-dry" value="1"> Dry run</label>
  </form>
  <p id="gh-progress" class="meta" hidden></p>
  <pre id="gh-live" hidden></pre>
</div>

<!-- =====================================================================
     Preview result
===================================================================== -->
<?php if (is_array($result) && $mode === 'preview'): ?>
  <div class="card">
    <h2>Preview <span class="count-badge"><?= (int)($result['file_count'] ?? 0) ?> files</span></h2>
    <p class="meta tight">Mode: <code><?= ghs_h((string)($result['mode'] ?? $syncMode)) ?></code></p>
    <?php if (!empty($result['files'])): ?>
      <div class="file-list">
        <?php foreach ($result['files'] as $f): ?>
          <div><?= ghs_h((string)$f) ?></div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="warn">No files matched the current rules.</div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- =====================================================================
     Allowlist / Blocklist editor
===================================================================== -->
<div class="card">
  <h2>Sync Mode &amp; Patterns</h2>
  <form method="post">
    <fieldset>
      <legend>Active Mode</legend>
      <label>
        <input type="radio" name="sync_mode" value="full" <?= $syncMode === 'full' ? 'checked' : '' ?>>
        Allowlist (<code>github_includes.txt</code>)
      </label>
      <label>
        <input type="radio" name="sync_mode" value="blacklist" <?= $syncMode === 'blacklist' ? 'checked' : '' ?>>
        Blocklist (<code>github_excludes.txt</code>)
      </label>
    </fieldset>

    <div class="row">
      <div>
        <label for="includes">Allowlist patterns (<code>system/github_includes.txt</code>)</label>
        <textarea id="includes" name="includes" spellcheck="false"><?= ghs_h(implode("\n", $includes)) ?></textarea>
      </div>
      <div>
        <label for="excludes">Blocklist patterns (<code>system/github_excludes.txt</code>)</label>
        <textarea id="excludes" name="excludes" spellcheck="false"><?= ghs_h(implode("\n", $excludes)) ?></textarea>
      </div>
    </div>

    <button type="submit" name="mode" value="save_patterns" class="secondary">Save Patterns &amp; Mode</button>
  </form>
</div>

<!-- =====================================================================
     Execution log
===================================================================== -->
<?php if (!empty($logLines)): ?>
  <div class="card">
    <h2>Execution Log</h2>
    <pre><?= ghs_h(implode("\n", $logLines)) ?></pre>
  </div>
<?php endif; ?>
<script>
(function () {
  var progress = document.getElementById('gh-progress');
  var live = document.getElementById('gh-live');
  var dry = document.getElementById('gh-dry');
  var buttons = [document.getElementById('gh-pull'), document.getElementById('gh-push')];

  function setBusy(on) {
    buttons.forEach(function (b) { if (b) b.disabled = on; });
  }

  async function run(op) {
    var label = op === 'pull' ? 'Pull' : 'Push';
    if (!confirm(label + (dry.checked ? ' (dry run)' : '') + ' against GitHub? It keeps going until every batch finishes.')) {
      return;
    }
    setBusy(true);
    progress.hidden = false;
    live.hidden = false;
    live.textContent = '';
    var restart = '1';
    var guard = 0;
    try {
      while (guard < 500) {
        guard++;
        var body = new FormData();
        body.set('mode', op);
        body.set('format', 'json');
        body.set('batch', '1');
        body.set('restart', restart);
        if (dry.checked) body.set('dry_run', '1');
        var res = await fetch(window.location.pathname, {
          method: 'POST',
          body: body,
          credentials: 'same-origin',
          headers: { 'Accept': 'application/json' }
        });
        var text = await res.text();
        var data;
        try {
          data = JSON.parse(text);
        } catch (e) {
          live.textContent += '\nStopped. The reply was not JSON. Log in again if the session expired.';
          break;
        }
        var result = data.result || {};
        var total = result.total || 0;
        var offset = result.offset || 0;
        progress.textContent = label + ' ' + offset + '/' + total
          + ' · uploaded ' + (result.uploaded || 0)
          + ' · written ' + (result.written || 0)
          + ' · unchanged ' + (result.unchanged || 0);
        if (Array.isArray(data.log)) {
          data.log.forEach(function (line) { live.textContent += line + '\n'; });
        }
        if (data.error) {
          live.textContent += data.error + '\n';
        }
        live.scrollTop = live.scrollHeight;
        if (data.error || (result.done && !data.success)) {
          if (Array.isArray(result.errors)) {
            result.errors.forEach(function (line) { live.textContent += line + '\n'; });
          }
          break;
        }
        if (result.done) {
          if (result.commit) {
            live.textContent += 'Commit ' + result.commit + '\n';
          }
          break;
        }
        restart = '0';
      }
    } catch (e) {
      live.textContent += '\n' + (e && e.message ? e.message : 'Request failed') + '\n';
    }
    setBusy(false);
  }

  document.getElementById('gh-pull').addEventListener('click', function () { run('pull'); });
  document.getElementById('gh-push').addEventListener('click', function () { run('push'); });
})();
</script>
</div>
</main>
<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/system/github.php',
    'Source Code'
);
include_footer();
close_database();
?>
