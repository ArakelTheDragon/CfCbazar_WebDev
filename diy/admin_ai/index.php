<?php
// /diy/admin_ai/index.php — beam model only; applies via management API
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ------------------------
// Load reusable functions
// ------------------------
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

// ------------------------
// Settings
// ------------------------
require_once __DIR__ . '/../../includes/settings_global.php';

// Admin-only page in the browser. Machine clients may use the management API key.
$NEED_SESSION = true;
$NEED_LOGIN   = true;
$NEED_CART    = false;
$NEED_ADMIN   = true;
//   $OllamaKey    = '...';

$AI_MACHINE_AUTH = false;
$aiProvidedKey = '';
if (!empty($_SERVER['HTTP_X_API_KEY']) && is_string($_SERVER['HTTP_X_API_KEY'])) {
    $aiProvidedKey = trim($_SERVER['HTTP_X_API_KEY']);
} elseif (!empty($_SERVER['HTTP_AUTHORIZATION']) && is_string($_SERVER['HTTP_AUTHORIZATION'])
    && preg_match('/^Bearer\s+(\S+)/i', $_SERVER['HTTP_AUTHORIZATION'], $mAuth)) {
    $aiProvidedKey = trim($mAuth[1]);
}
$aiExpectedKey = '';
if (isset($APIMANAGEMENT) && is_string($APIMANAGEMENT) && $APIMANAGEMENT !== '') {
    $aiExpectedKey = $APIMANAGEMENT;
} elseif (isset($GLOBALS['APIMANAGEMENT']) && is_string($GLOBALS['APIMANAGEMENT']) && $GLOBALS['APIMANAGEMENT'] !== '') {
    $aiExpectedKey = $GLOBALS['APIMANAGEMENT'];
}
// Optional:
//   $AI_SCAN_ROOT       = '/var/www/site';
//   $AI_BACKUP_DIR      = __DIR__ . '/.ai_backups';
//   $AI_PENDING_DIR     = sys_get_temp_dir() . '/cfcbazar_ai_pending_' . substr(hash('sha256', __DIR__), 0, 12);
//   $AI_MAX_READ        = 12;
//   $AI_MAX_BYTES       = 120000;
//   $AI_MAX_CHANGES     = 6;
//   $AI_MAX_OUTPUT_TOKENS = 16384;  // num_predict for JSON phases
//   $AI_JSON_RETRIES    = 2;
//   $AI_CHUNK_SIZE      = 3;        // pages per analysis AI call

// ------------------------
// System
// ------------------------
enforce_https();
checkSystemFlags();

$isApiRequest     = isset($_GET['api']) && $_GET['api'] === '1';
$isRewriteRequest = isset($_GET['api']) && $_GET['api'] === 'rewrite';
$isAgentRequest   = isset($_GET['api']) && $_GET['api'] === 'agent';
$isApplyRequest   = isset($_GET['api']) && $_GET['api'] === 'apply';
$isManageRequest  = isset($_GET['api']) && $_GET['api'] === 'manage';
$isUnifiedRequest = isset($_GET['api']) && $_GET['api'] === 'unified';
$isChatRequest    = isset($_GET['api']) && $_GET['api'] === 'chat'; // alias for machine/clients
$isAnyApi         = $isApiRequest || $isRewriteRequest || $isAgentRequest || $isApplyRequest || $isManageRequest || $isUnifiedRequest || $isChatRequest;

// Machine API access: same key as management API (header only). Skips browser login + CSRF.
if ($isAnyApi && $aiProvidedKey !== '' && $aiExpectedKey !== '' && hash_equals($aiExpectedKey, $aiProvidedKey)) {
    $AI_MACHINE_AUTH = true;
    $NEED_LOGIN = false;
    $NEED_ADMIN = false;
}

// Gate before any API headers so login/admin redirects from bootstrap() can run.
if (bootstrap() !== 0) {
    if ($isAnyApi && !headers_sent()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'error' => [
                'code'    => 'FORBIDDEN',
                'message' => 'Admin login required.',
                'details' => [],
            ],
        ]);
    }
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
if (empty($_SESSION['ai_admin_csrf']) || !is_string($_SESSION['ai_admin_csrf'])) {
    $_SESSION['ai_admin_csrf'] = bin2hex(random_bytes(32));
}
$AI_CSRF_TOKEN = $_SESSION['ai_admin_csrf'];
if ($isAnyApi && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($AI_MACHINE_AUTH)) {
    $csrfHeader = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($csrfHeader === '' || !hash_equals($AI_CSRF_TOKEN, $csrfHeader)) {
        http_response_code(419);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>false,'error'=>['code'=>'CSRF_FAILED','message'=>'Security token expired. Reload the page and try again.','details'=>[]]]);
        exit;
    }
}

if ($isAnyApi) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    ob_start();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    @set_time_limit(1800);
    @ini_set('memory_limit', '512M');

    register_shutdown_function(function () {
        $err = error_get_last();
        if ($err && in_array($err['type'],
                [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok' => false,
                'error' => [
                    'code'    => 'FATAL',
                    'message' => 'Fatal server error.',
                    'details' => ['php_error' => $err['message']],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
    });
}

// Key fallback
if (!isset($OllamaKey) || !is_string($OllamaKey) || trim($OllamaKey) === '') {
    foreach ([__DIR__ . '/../../config.php', __DIR__ . '/config.php'] as $cfg) {
        if (file_exists($cfg)) { require_once $cfg; break; }
    }
}

/* =========================================================================
   CONFIG
   ========================================================================= */
$AI_SCAN_ROOT         = rtrim($AI_SCAN_ROOT         ?? ($_SERVER['DOCUMENT_ROOT'] ?? __DIR__), '/\\');
$AI_BACKUP_DIR        = rtrim($AI_BACKUP_DIR        ?? (sys_get_temp_dir() . '/cfcbazar_ai_backups_' . substr(hash('sha256', __DIR__), 0, 12)), '/\\');
$AI_PENDING_DIR       = rtrim($AI_PENDING_DIR       ?? (sys_get_temp_dir() . '/cfcbazar_ai_pending_' . substr(hash('sha256', __DIR__), 0, 12)), '/\\');
$AI_MAX_READ          = $AI_MAX_READ          ?? 12;
$AI_MAX_BYTES         = $AI_MAX_BYTES         ?? 120000;
$AI_MAX_CHANGES       = $AI_MAX_CHANGES       ?? 6;
$AI_MAX_OUTPUT_TOKENS = $AI_MAX_OUTPUT_TOKENS ?? 16384;
$AI_JSON_RETRIES      = $AI_JSON_RETRIES      ?? 2;
$AI_CHUNK_SIZE        = $AI_CHUNK_SIZE        ?? 3;
$AI_BEAM_CHUNK_CHARS  = $AI_BEAM_CHUNK_CHARS  ?? 6000;  // max chars sent to beam per call
$AI_MEMORY_FILE       = $AI_MEMORY_FILE       ?? (sys_get_temp_dir() . '/cfcbazar_ai_memory_' . substr(hash('sha256', __DIR__), 0, 12) . '.json');
$AI_MEMORY_MAX_NOTES  = $AI_MEMORY_MAX_NOTES  ?? 24;
$AI_MEMORY_NOTE_CHARS = $AI_MEMORY_NOTE_CHARS ?? 400;
$AI_MEMORY_CONTEXT    = $AI_MEMORY_CONTEXT    ?? 3500;  // memory chars injected into the answer call
$AI_ALLOWED_EXTS      = $AI_ALLOWED_EXTS      ?? ['php', 'html', 'htm', 'md'];
$AI_SKIP_PATTERNS     = $AI_SKIP_PATTERNS     ?? [
    '#(^|/)\.#',
    '#^/(vendor|node_modules|includes|assets|\.ai_backups)/#',
    '#^/(config\.php|includes/settings_local\.php|includes/settings_global\.php)$#',
    '#diy/ai/index\.php$#',
    '#memory\.json$#',
];

/** Only the beam model is allowed on this portal. */
$AI_ALLOWED_MODEL = 'beam';

$managementSkillFile = __DIR__ . '/management_skill.php';
if (!is_readable($managementSkillFile)) {
    $managementSkillFile = __DIR__ . '/skills/management_api.php';
}
if (is_readable($managementSkillFile)) {
    require_once $managementSkillFile;
}

/**
 * Resolve management API key from config ($APIMANAGEMENT).
 */
function ai_management_key(): string {
    if (isset($GLOBALS['APIMANAGEMENT']) && is_string($GLOBALS['APIMANAGEMENT']) && $GLOBALS['APIMANAGEMENT'] !== '') {
        return $GLOBALS['APIMANAGEMENT'];
    }
    if (defined('APIMANAGEMENT') && is_string(APIMANAGEMENT) && APIMANAGEMENT !== '') {
        return APIMANAGEMENT;
    }
    return '';
}

/**
 * Write a site-relative file via /system/management_api.php.
 * @return array{ok:bool,error?:string,message?:string}
 */
function ai_management_write(string $relPath, string $content): array {
    try {
        if (!class_exists('CfCbazarManagementSkill')) {
            return ['ok'=>false,'error'=>'Management API skill module is missing.'];
        }
        $base = defined('SITE_URL') ? rtrim((string)SITE_URL,'/') : '';
        if ($base === '' && !empty($_SERVER['HTTP_HOST'])) $base = 'https://' . $_SERVER['HTTP_HOST'];
        $skill = new CfCbazarManagementSkill($base, ai_management_key());
        $result = $skill->execute('site_write', ['path'=>$relPath,'content'=>$content], true);
        if (empty($result['success'])) {
            return ['ok'=>false,'error'=>(string)($result['error']??'Management API write failed.')];
        }
        $check = $skill->execute('site_read', ['path'=>$relPath]);
        if (empty($check['success']) || !isset($check['data']) || !hash_equals(hash('sha256',$content), hash('sha256',(string)$check['data']))) {
            return ['ok'=>false,'error'=>'Write was accepted, but read-back verification failed.'];
        }
        return ['ok'=>true,'message'=>'File written and verified.'];
    } catch (Throwable $e) {
        error_log('AI management write: '.$e->getMessage());
        return ['ok'=>false,'error'=>'Management API request failed.'];
    }
}

function ai_force_beam_model(string $model): string {
    global $AI_ALLOWED_MODEL;
    return $AI_ALLOWED_MODEL;
}

/* =========================================================================
   RESPONSE HELPERS — all API responses are structured JSON
   ========================================================================= */

function ollama_json_send(array $data, int $status = 200): void {
    while (ob_get_level() > 0) { @ob_end_clean(); }

    if (!isset($data['ok'])) {
        $data['ok'] = !isset($data['error']);
    }

    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }

    $encoded = json_encode($data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

    if ($encoded === false) {
        if (!headers_sent()) http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => [
                'code'    => 'RESPONSE_ENCODE_FAILED',
                'message' => 'Response encoding failed: ' . json_last_error_msg(),
                'details' => [],
            ],
        ], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    echo $encoded;
    exit;
}

/**
 * Emit a structured error response.
 *
 *   { "ok": false, "error": { "code": "...", "message": "...", "details": {...} } }
 */
function ollama_respond_error(int $status, string $message, array $details = [], string $code = ''): void {
    if ($code === '') {
        $map = [
            400 => 'BAD_REQUEST',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => 'CONFLICT',
            413 => 'PAYLOAD_TOO_LARGE',
            415 => 'UNSUPPORTED_MEDIA_TYPE',
            422 => 'UNPROCESSABLE',
            500 => 'SERVER_ERROR',
            502 => 'UPSTREAM_ERROR',
            504 => 'UPSTREAM_TIMEOUT',
        ];
        $code = $map[$status] ?? ('HTTP_' . $status);
    }
    ollama_json_send([
        'error' => [
            'code'    => $code,
            'message' => $message,
            'details' => $details,
        ],
    ], $status);
}

function ollama_ensure_ready($key): string {
    if (!is_string($key) || trim($key) === '') {
        error_log('Ollama API key is missing or empty.');
        ollama_respond_error(500, 'API configuration is unavailable.', [], 'AI_KEY_MISSING');
    }
    if (!function_exists('curl_init')) {
        error_log('PHP cURL extension is unavailable.');
        ollama_respond_error(500, 'Server HTTP client is unavailable.', [], 'CURL_MISSING');
    }
    return trim($key);
}

function ollama_read_input(): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        ollama_respond_error(405, 'POST requests are required.');
    }
    $ct = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($ct === 'application/json') {
        $raw   = file_get_contents('php://input');
        $input = json_decode($raw === false ? '' : $raw, true);
        if (!is_array($input)) {
            ollama_respond_error(400, 'Invalid JSON request body.', [
                'json_error' => json_last_error_msg(),
            ]);
        }
        return $input;
    }
    if ($ct === 'application/x-www-form-urlencoded' || $ct === 'multipart/form-data') {
        return $_POST;
    }
    ollama_respond_error(415, 'Use application/json or form-encoded data.', [
        'received_content_type' => $ct,
    ]);
    return [];
}

/* =========================================================================
   OLLAMA CALL
   ========================================================================= */

function ollama_extract_text(array $result): string {
    foreach (['response', 'output', 'text'] as $k) {
        if (isset($result[$k]) && is_string($result[$k]) && trim($result[$k]) !== '') {
            return trim($result[$k]);
        }
    }
    if (isset($result['message'])) {
        if (is_string($result['message']) && trim($result['message']) !== '') {
            return trim($result['message']);
        }
        if (is_array($result['message']) && isset($result['message']['content']) && is_string($result['message']['content'])) {
            $c = trim($result['message']['content']);
            if ($c !== '') return $c;
        }
    }
    if (isset($result['messages']) && is_array($result['messages'])) {
        for ($i = count($result['messages']) - 1; $i >= 0; $i--) {
            $m = $result['messages'][$i];
            if (is_array($m) && isset($m['content']) && is_string($m['content']) && trim($m['content']) !== '') {
                return trim($m['content']);
            }
        }
    }
    return '';
}

/**
 * Call Ollama Cloud generate (with chat fallback). Retries empty/transient failures.
 */
function ollama_call_api(string $key, string $model, string $prompt,
                         ?string $system = null, array $opts = []): array {
    $timeout = (int)($opts['_timeout'] ?? 600);
    $retries = (int)($opts['_retries'] ?? 3);
    $allowEmpty = !empty($opts['_allow_empty']);
    unset($opts['_timeout'], $opts['_retries'], $opts['_allow_empty']);

    $baseOpts = $opts;
    $lastError = '';
    $lastBody = '';

    $providedMessages = (isset($opts['_messages']) && is_array($opts['_messages'])) ? $opts['_messages'] : null;
    unset($opts['_messages']);

    for ($attempt = 1; $attempt <= max(1, $retries); $attempt++) {
        $useChat = ($providedMessages !== null) || ($attempt >= 3);
        $tempBoost = min(0.2, 0.05 * ($attempt - 1));

        if ($useChat) {
            if ($providedMessages !== null) {
                $messages = $providedMessages;
            } else {
                $messages = [];
                if ($system !== null && $system !== '') {
                    $messages[] = ['role' => 'system', 'content' => $system];
                }
                $messages[] = ['role' => 'user', 'content' => $prompt];
            }
            $payload = [
                'model' => $model,
                'messages' => $messages,
                'stream' => false,
            ];
            $endpoint = 'https://ollama.com/api/chat';
        } else {
            $payload = ['model' => $model, 'prompt' => $prompt, 'stream' => false];
            if ($system !== null && $system !== '') $payload['system'] = $system;
            $endpoint = 'https://ollama.com/api/generate';
        }

        foreach ($baseOpts as $k => $v) {
            if ($k === '' || str_starts_with((string)$k, '_')) continue;
            if ($k === 'options' && is_array($v)) {
                $opt = $v;
                if (isset($opt['temperature']) && is_numeric($opt['temperature'])) {
                    $opt['temperature'] = min(1.0, (float)$opt['temperature'] + $tempBoost);
                }
                // Slightly reduce output budget on later retries to avoid stalls
                if ($attempt > 1 && isset($opt['num_predict']) && (int)$opt['num_predict'] > 2048) {
                    $opt['num_predict'] = max(2048, (int)((int)$opt['num_predict'] * 0.75));
                }
                $payload['options'] = $opt;
                continue;
            }
            $payload[$k] = $v;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            ollama_respond_error(400, 'Could not encode the AI request.', [
                'json_error' => json_last_error_msg(),
            ]);
        }

        $ch = curl_init($endpoint);
        if ($ch === false) {
            error_log('Could not init Ollama cURL.');
            ollama_respond_error(500, 'Could not initialize the AI request.', [], 'CURL_INIT_FAILED');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $key,
            ],
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        $response = curl_exec($ch);
        $err      = curl_error($ch);
        $code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            $lastError = 'curl: ' . $err;
            error_log("Ollama cURL error (attempt {$attempt}): " . $err);
            if ($attempt < $retries) { usleep(400000 * $attempt); continue; }
            ollama_respond_error(502, 'Could not connect to the AI service.', [
                'curl_error' => $err,
                'timeout'    => $timeout,
                'attempts'   => $attempt,
            ], 'AI_TIMEOUT');
        }

        $lastBody = (string)$response;
        if ($code !== 200) {
            $lastError = 'HTTP ' . $code;
            error_log("Ollama HTTP status {$code} (attempt {$attempt})");
            // Retry transient upstream errors
            if (in_array($code, [408, 429, 500, 502, 503, 504], true) && $attempt < $retries) {
                usleep(500000 * $attempt);
                continue;
            }
            ollama_respond_error(502, 'The AI service returned an error.', [
                'upstream_status' => $code,
                'upstream_body'   => substr($lastBody, 0, 2000),
                'attempts'        => $attempt,
            ], 'AI_UPSTREAM');
        }

        $result = json_decode($lastBody, true);
        if (!is_array($result)) {
            $lastError = 'invalid json envelope';
            error_log("Ollama invalid JSON (attempt {$attempt})");
            if ($attempt < $retries) { usleep(300000 * $attempt); continue; }
            ollama_respond_error(502, 'Invalid response envelope from the AI service.', [
                'raw_excerpt' => substr($lastBody, 0, 2000),
                'attempts'    => $attempt,
            ], 'AI_BAD_ENVELOPE');
        }

        $text = ollama_extract_text($result);
        // Normalize so callers can always use ['response']
        $result['response'] = $text;
        $result['_attempts'] = $attempt;
        $result['_endpoint'] = $useChat ? 'chat' : 'generate';

        if ($text === '') {
            $lastError = 'empty model text';
            error_log("Ollama empty text (attempt {$attempt}, endpoint={$result['_endpoint']})");
            if ($attempt < $retries) {
                usleep(350000 * $attempt);
                continue;
            }
            if ($allowEmpty) {
                return $result;
            }
            ollama_respond_error(502, 'The model returned an empty response after retry.', [
                'hint'     => 'Beam returned no text after several attempts. Try a shorter question or wait a moment.',
                'attempts' => $attempt,
                'endpoint' => $result['_endpoint'],
            ], 'AI_EMPTY');
        }

        return $result;
    }

    ollama_respond_error(502, 'The model returned an empty response after retry.', [
        'hint'  => $lastError !== '' ? $lastError : 'Exhausted retries.',
        'body'  => substr($lastBody, 0, 500),
    ], 'AI_EMPTY');
    return [];
}

/** Ollama call in JSON mode (format:json) with a bounded num_predict. */
function ollama_call_json_api(string $key, string $model, string $prompt,
                              ?string $system = null, int $numPredict = 16384,
                              int $timeout = 600): array {
    return ollama_call_api($key, $model, $prompt, $system, [
        'format'   => 'json',
        'options'  => [
            'num_predict' => $numPredict,
            'temperature' => 0.2,
        ],
        '_timeout' => $timeout,
    ]);
}


/**
 * Hard cap so a single beam request stays small.
 */
function ai_chunk_text(string $text, int $max): string {
    if ($max < 1) return '';
    if (strlen($text) <= $max) return $text;
    return substr($text, 0, $max) . "\n[chunk truncated]";
}

function ai_memory_default(): array {
    return ['updated' => null, 'notes' => []];
}

function ai_memory_load(string $path): array {
    if (!is_file($path)) return ai_memory_default();
    $raw = @file_get_contents($path);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data) || !isset($data['notes']) || !is_array($data['notes'])) {
        return ai_memory_default();
    }
    return $data;
}

function ai_memory_save(string $path, array $data): bool {
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }
    $fh = @fopen($path, 'c+');
    if ($fh === false) return false;
    if (!flock($fh, LOCK_EX)) { fclose($fh); return false; }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) { flock($fh, LOCK_UN); fclose($fh); return false; }
    ftruncate($fh, 0);
    rewind($fh);
    $ok = fwrite($fh, $json) !== false;
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $ok;
}

function ai_memory_context(array $memory, int $maxChars): string {
    $lines = [];
    $notes = $memory['notes'] ?? [];
    if (!is_array($notes)) return '';
    foreach (array_reverse($notes) as $note) {
        if (!is_array($note)) continue;
        $s = trim((string)($note['summary'] ?? ''));
        if ($s === '') continue;
        if (preg_match('/^(User:|TOOL RESULT|I inspected path:|I am using tool)/i', $s)) continue;
        if (strlen($s) < 8) continue;
        $lines[] = '- ' . $s;
    }
    $lines = array_reverse($lines);
    return ai_chunk_text(implode("\n", $lines), $maxChars);
}

function ai_build_chat_messages(string $system, array $turns, int $maxTurns = 12): array {
    $system = trim($system);
    if (strlen($system) > 12000) {
        $system = substr($system, 0, 12000) . "\n[system truncated]";
    }
    $msgs = [];
    if ($system !== '') {
        $msgs[] = ['role' => 'system', 'content' => $system];
    }
    $slice = array_slice($turns, -1 * max(2, $maxTurns));
    $lastIdx = count($slice) - 1;
    foreach ($slice as $i => $m) {
        if (!is_array($m)) continue;
        $role = (string)($m['role'] ?? '');
        $content = trim((string)($m['content'] ?? ''));
        if ($content === '' || !in_array($role, ['user', 'assistant', 'system'], true)) continue;
        if ($role === 'system' && $i > 0) {
            $role = 'user';
            $content = "CONTEXT:\n" . $content;
        }
        $isToolPayload = (stripos($content, 'TOOL RESULT') !== false);
        $limit = $isToolPayload ? (($i === $lastIdx) ? 14000 : 2500) : 8000;
        if (strlen($content) > $limit) {
            $content = substr($content, 0, $limit) . "\n[truncated]";
        }
        $msgs[] = ['role' => $role, 'content' => $content];
    }
    if ($msgs && end($msgs)['role'] === 'assistant') {
        $msgs[] = ['role' => 'user', 'content' => 'Continue.'];
    }
    return $msgs;
}

function ai_memory_remember(string $path, string $summary, int $maxNotes, int $maxChars): void {
    $summary = trim(preg_replace('/\s+/', ' ', $summary) ?? '');
    if ($summary === '' || preg_match('/^(User:|TOOL RESULT)/i', $summary)) return;
    if (strlen($summary) < 12) return;
    $summary = ai_chunk_text($summary, $maxChars);
    $summary = str_replace("\n[chunk truncated]", '', $summary);
    try {
        $mem = ai_memory_load($path);
        $notes = is_array($mem['notes'] ?? null) ? $mem['notes'] : [];
        if ($notes) {
            $last = trim((string)(($notes[count($notes) - 1]['summary'] ?? '')));
            if ($last === $summary) return;
        }
        $notes[] = ['at' => gmdate('c'), 'summary' => $summary];
        if (count($notes) > $maxNotes) $notes = array_slice($notes, -1 * $maxNotes);
        $mem['notes'] = array_values($notes);
        $mem['updated'] = gmdate('c');
        ai_memory_save($path, $mem);
    } catch (Throwable $e) { /* ignore */ }
}

/**
 * Two beam calls at once. Returns name => ['ok'=>bool, 'result'=>array|null, 'error'=>string|null].
 * Does not abort the other call if one fails.
 */
function ollama_call_parallel(string $key, array $jobs): array {
    $mh = curl_multi_init();
    if ($mh === false) {
        return array_fill_keys(array_keys($jobs), ['ok' => false, 'result' => null, 'error' => 'curl_multi_init failed']);
    }
    $handles = [];
    foreach ($jobs as $name => $payload) {
        $timeout = (int)($payload['_timeout'] ?? 175);
        unset($payload['_timeout']);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $ch = curl_init('https://ollama.com/api/generate');
        if ($ch === false || $json === false) {
            $handles[$name] = null;
            continue;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $key,
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$name] = $ch;
    }
    $running = 0;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) curl_multi_select($mh, 1.0);
    } while ($running && $status === CURLM_OK);

    $out = [];
    foreach ($handles as $name => $ch) {
        if ($ch === null) {
            $out[$name] = ['ok' => false, 'result' => null, 'error' => 'could not start request'];
            continue;
        }
        $response = curl_multi_getcontent($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        if ($response === false || $response === null || $response === '') {
            $out[$name] = ['ok' => false, 'result' => null, 'error' => $err !== '' ? $err : 'empty response'];
            continue;
        }
        $decoded = json_decode($response, true);
        if ($code !== 200 || !is_array($decoded) || !isset($decoded['response']) || !is_string($decoded['response'])) {
            $out[$name] = [
                'ok' => false,
                'result' => null,
                'error' => 'HTTP ' . $code . ' ' . substr((string)$response, 0, 300),
            ];
            continue;
        }
        $out[$name] = ['ok' => true, 'result' => $decoded, 'error' => null];
    }
    curl_multi_close($mh);
    return $out;
}

/* =========================================================================
   AI JSON PARSING
   ========================================================================= */

/**
 * Best-effort extraction of a JSON object from an AI response.
 * Populates $reason with the failure cause when returning null.
 */
function ai_extract_json(string $text, ?string &$reason = null): ?array {
    $reason = null;
    $text = trim($text);
    if ($text === '') { $reason = 'empty response'; return null; }

    // Strip UTF-8 BOM
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);

    // Remove control chars that json_decode rejects (keeps \t \n \r)
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

    // Unwrap a single markdown fence, if present
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $m)) {
        $text = $m[1];
    }

    // Direct parse
    $decoded = json_decode($text, true);
    if (is_array($decoded)) return $decoded;
    $reason = 'json_decode: ' . json_last_error_msg();

    // Fallback: extract outermost {...}
    $start = strpos($text, '{');
    $end   = strrpos($text, '}');
    if ($start === false || $end === false || $end < $start) {
        $reason .= '; no {…} block found';
        return null;
    }

    $candidate = substr($text, $start, $end - $start + 1);
    $decoded   = json_decode($candidate, true);
    if (is_array($decoded)) return $decoded;

    // Try removing trailing commas before } or ] (very common AI mistake)
    $fixed   = preg_replace('/,(\s*[}\]])/', '$1', $candidate);
    $decoded = json_decode($fixed, true);
    if (is_array($decoded)) return $decoded;

    $reason .= '; fallback also failed: ' . json_last_error_msg();

    // Truncation heuristic
    if (strlen($text) > 100 && !preg_match('/[}\]]\s*$/', $text)) {
        $reason .= '; response appears truncated';
    }
    return null;
}

/**
 * Ask Ollama for a JSON object, retry once (or $retries) on parse/shape failure,
 * and return the parsed array on success. Emits a structured error on total failure.
 *
 * @param callable $validator  fn(array $parsed): ?string — return error string if shape invalid
 * @param string   $phase      'plan' | 'analysis' | …
 */
function ai_call_json_with_retry(
    string $key,
    string $model,
    string $prompt,
    string $system,
    string $phase,
    callable $validator,
    int $retries,
    ?int $numPredictOverride = null,
    int $callTimeout = 175
): array {
    $attempts     = [];
    $lastRaw      = '';
    $lastReason   = '';
    $numPredict   = $numPredictOverride ?? ($GLOBALS['AI_MAX_OUTPUT_TOKENS'] ?? 8192);

    for ($i = 0; $i <= $retries; $i++) {
        $sys = $system;
        if ($i > 0) {
            $sys .= "\n\nCRITICAL RETRY: Your previous response failed validation. Reason: {$lastReason}.\n"
                  . "Respond with ONLY one valid JSON object. The very first character must be '{' "
                  . "and the very last must be '}'. No prose, no markdown fences, no explanations.";
        }

        $r = ollama_call_json_api($key, $model, $prompt, $sys, $numPredict, $callTimeout);
        $lastRaw = $r['response'];
        $reason  = null;
        $parsed  = ai_extract_json($lastRaw, $reason);

        $validationErr = null;
        if ($parsed === null) {
            $validationErr = 'json_parse_failed: ' . ($reason ?? 'unknown');
        } else {
            $validationErr = $validator($parsed);
        }

        $attempts[] = [
            'attempt'    => $i + 1,
            'raw_length' => strlen($lastRaw),
            'error'      => $validationErr,
        ];

        if ($validationErr === null) {
            return ['parsed' => $parsed, 'raw' => $lastRaw, 'attempts' => $attempts];
        }
        $lastReason = $validationErr;
    }

    // Total failure — assemble a rich structured error
    $hint = 'This portal uses the beam model only. Retry or simplify the request.';
    if (preg_match('/truncated|no \{…\} block/i', $lastReason) ||
        (strlen($lastRaw) > 100 && !preg_match('/[}\]]\s*$/', $lastRaw))) {
        $hint = 'The AI response appears truncated. Pages are analysed in chunks; '
              . 'narrow the goal, or raise $AI_MAX_OUTPUT_TOKENS / lower $AI_CHUNK_SIZE.';
    }

    ollama_respond_error(502, "AI returned an unusable {$phase}.", [
        'phase'          => $phase,
        'model'          => $model,
        'reason'         => $lastReason,
        'raw_length'     => strlen($lastRaw),
        'raw_excerpt'    => substr($lastRaw, 0, 4000),
        'raw_tail'       => substr($lastRaw, max(0, strlen($lastRaw) - 400)),
        'attempts'       => $attempts,
        'num_predict'    => $numPredict,
        'hint'           => $hint,
    ], 'AI_BAD_' . strtoupper($phase));

    // Unreachable
    return [];
}

/* =========================================================================
   PATH / FILESYSTEM HELPERS
   ========================================================================= */

function ai_resolve_path(string $root, string $relPath, bool $allowCreate = false): string {
    $relPath = trim(str_replace('\\', '/', $relPath));
    if ($relPath === '' || str_contains($relPath, "\0") || $relPath[0] === '/' || preg_match('#^[a-zA-Z]:#', $relPath)) {
        throw new Exception('Invalid relative path.');
    }
    $parts = explode('/', $relPath);
    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..') throw new Exception('Path traversal is not allowed.');
    }
    $rootReal = realpath($root);
    if ($rootReal === false) throw new Exception('Site root is not accessible.');
    $rootReal = rtrim($rootReal, DIRECTORY_SEPARATOR);
    $cursor = $rootReal;
    foreach ($parts as $i => $part) {
        $cursor .= DIRECTORY_SEPARATOR . $part;
        $last = $i === count($parts)-1;
        if (is_link($cursor)) throw new Exception('Symbolic links are not permitted.');
        if (file_exists($cursor)) {
            $real = realpath($cursor);
            if ($real === false || ($real !== $rootReal && !str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR))) {
                throw new Exception('Resolved path escapes the site root.');
            }
            $cursor = $real;
        } elseif (!$last || !$allowCreate) {
            throw new Exception('Path does not exist: ' . $relPath);
        }
    }
    if ($allowCreate && !is_dir(dirname($cursor))) {
        throw new Exception('Parent directory must already exist.');
    }
    return $cursor;
}

function ai_scan_files(string $root, array $allowedExts, array $skipPatterns, int $maxDepth = 6): array {
    $out = [];
    if (!is_dir($root)) return $out;

    set_error_handler(static function () { return true; });
    try {
        $iter = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $iter->setMaxDepth($maxDepth);

        foreach ($iter as $file) {
            if ($file->isLink() || !$file->isFile()) continue;
            $resolvedFile = realpath($file->getPathname());
            $resolvedRoot = realpath($root);
            if ($resolvedFile === false || $resolvedRoot === false ||
                ($resolvedFile !== $resolvedRoot && !str_starts_with($resolvedFile, rtrim($resolvedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))) continue;
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, $allowedExts, true)) continue;

            $relPath = '/' . ltrim(
                str_replace('\\', '/', substr($file->getPathname(), strlen($root))),
                '/'
            );

            $skip = false;
            foreach ($skipPatterns as $pat) {
                if (@preg_match($pat, $relPath)) { $skip = true; break; }
            }
            if ($skip) continue;

            $out[] = [
                'path'  => $relPath,
                'abs'   => $file->getPathname(),
                'size'  => $file->getSize(),
                'mtime' => $file->getMTime(),
                'ext'   => $ext,
            ];
        }
    } catch (Throwable $e) {
        error_log('ai_scan_files: ' . $e->getMessage());
    } finally {
        restore_error_handler();
    }

    usort($out, fn($a, $b) => strcmp($a['path'], $b['path']));
    return $out;
}

function ai_extract_page_meta(string $content): array {
    $meta = ['title' => null, 'url' => null, 'template' => null, 'description' => null];
    $map  = ['title' => 'title', 'url' => 'url', 'template' => 'template', 'meta_desc' => 'description'];
    foreach ($map as $var => $key) {
        if (preg_match('/\$' . $var . '\s*=\s*["\']([^"\']{1,300})["\']/', $content, $m)) {
            $meta[$key] = $m[1];
        }
    }
    if ($meta['title'] === null && preg_match('/<title>(.*?)<\/title>/is', $content, $m)) {
        $meta['title'] = trim(html_entity_decode($m[1]));
    }
    return $meta;
}

function ai_build_manifest(array $files): array {
    $manifest = [];
    foreach ($files as $f) {
        $snippet = @file_get_contents($f['abs'], false, null, 0, 4000);
        $meta    = $snippet !== false
            ? ai_extract_page_meta($snippet)
            : ['title' => null, 'template' => null, 'description' => null];

        $manifest[] = [
            'path'        => $f['path'],
            'title'       => $meta['title'],
            'template'    => $meta['template'],
            'description' => $meta['description'],
            'size'        => $f['size'],
            'mtime'       => date('Y-m-d', $f['mtime']),
        ];
    }
    return $manifest;
}

function ai_manifest_for_prompt(array $manifest, bool $withDescription = true): string {
    $lines = [];
    foreach ($manifest as $m) {
        $line = $m['path'];
        if ($m['title'])    $line .= ' | ' . $m['title'];
        if ($m['template']) $line .= ' | tpl:' . $m['template'];
        if ($withDescription && $m['description']) {
            $line .= ' | ' . mb_substr($m['description'], 0, 100);
        }
        $line .= ' | ' . $m['size'] . 'B';
        $lines[] = $line;
    }
    return implode("\n", $lines);
}

function ai_pending_dir(string $dir): void {
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new Exception('Cannot create pending directory: ' . $dir);
        }
    }
    if (!is_writable($dir)) {
        throw new Exception('Pending directory is not writable: ' . $dir);
    }
    @chmod($dir, 0700);
    foreach (glob($dir . '/*.json') ?: [] as $f) {
        if (@filemtime($f) < time() - 3600) @unlink($f);
    }
}

/* =========================================================================
   API ROUTER
   ========================================================================= */
if ($isAnyApi) {
    try {


function ai_detect_site_intent(string $text): ?array {
    $text = trim($text);
    if ($text === '' || stripos($text, 'TOOL RESULT') !== false) return null;

    if (preg_match('/\bevery file under\s+((?:diy|includes|system|games|help|assets)(?:\/[a-zA-Z0-9._\/-]*)*)/i', $text, $m)
        || preg_match('/\b(?:list|show|ls)\b[\s\S]{0,60}\b(?:files?|dir(?:ectory)?|folder|contents?)\b[\s\S]{0,80}?((?:diy|includes|system|games|help|assets|diy\/admin_ai)(?:\/[a-zA-Z0-9._-]*)*)/i', $text, $m)
        || preg_match('/\b(?:list|show|map)\b[\s\S]{0,40}\b((?:diy\/admin_ai|diy|includes|system|games|help|assets)(?:\/[a-zA-Z0-9._-]*)*)\b/i', $text, $m)) {
        $path = trim($m[1], '/ ');
        if ($path === '') $path = 'diy';
        return ['tool' => 'site_list', 'args' => ['path' => $path]];
    }
    if (preg_match('/\b(?:list|show)\b[\s\S]{0,40}\bdiy\/admin_ai\b/i', $text)) {
        return ['tool' => 'site_list', 'args' => ['path' => 'diy/admin_ai']];
    }
    if (preg_match('/\b(?:read|open|cat|show contents of)\b[\s\S]{0,40}\b((?:[a-zA-Z0-9._-]+\/)+[a-zA-Z0-9._-]+\.(?:php|json|md|txt|css|js|yml|yaml|html))\b/i', $text, $m)) {
        return ['tool' => 'site_read', 'args' => ['path' => $m[1]]];
    }
    if (preg_match('/\b(?:does|check if)\b[\s\S]{0,20}\b((?:[a-zA-Z0-9._-]+\/)*[a-zA-Z0-9._-]+)\b[\s\S]{0,15}\bexist/i', $text, $m)) {
        return ['tool' => 'site_exists', 'args' => ['path' => $m[1]]];
    }
    if (preg_match('/\bsearch\b[\s\S]{0,20}(?:for\s+)?[\'\"]([^\'\"]{2,80})[\'\"]/i', $text, $m)) {
        $path = 'diy';
        if (preg_match('/\bin\s+((?:diy|includes|system|games|help|assets)(?:\/[a-zA-Z0-9._-]*)*)/i', $text, $pm)) {
            $path = $pm[1];
        }
        return ['tool' => 'site_search', 'args' => ['path' => $path, 'query' => $m[1], 'content' => true]];
    }
    return null;
}

function ai_format_tool_result_markdown(string $tool, array $result): string {
    if (empty($result['success'])) {
        return "**Tool `{$tool}` failed:** " . (string)($result['error'] ?? 'unknown error');
    }
    $name = (string)($result['tool'] ?? $tool);
    if ($name === 'site_list') {
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
        $lines = ["## Listing", "", "| Path | Type | Size |", "|---|---|---:|"];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $lines[] = '| `' . (string)($row['path'] ?? '') . '` | ' . (string)($row['type'] ?? '') . ' | ' . (string)($row['size'] ?? '') . ' |';
        }
        if (count($lines) === 4) $lines[] = '| _(empty)_ | | |';
        return implode("\n", $lines);
    }
    if ($name === 'site_read') {
        $body = (string)($result['data'] ?? '');
        if (strlen($body) > 12000) $body = substr($body, 0, 12000) . "\n/* truncated */";
        $path = (string)($result['request_path'] ?? '');
        return "## File: `{$path}`\n\n```\n" . $body . "\n```";
    }
    if ($name === 'site_search') {
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
        $lines = ['## Search results', ''];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $lines[] = '- `' . (string)($row['path'] ?? '') . '` (' . (string)($row['match'] ?? '') . ')';
        }
        if (count($lines) === 2) $lines[] = '_No matches._';
        return implode("\n", $lines);
    }
    if (in_array($name, ['site_exists', 'site_info'], true)) {
        return "## Result\n\n```json\n" . json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n```";
    }
    return "## Tool result\n\n```json\n" . json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n```";
}

/* ---- ?api=unified : general assistant (Grok/GPT-style) with optional site tools ---- */
if ($isUnifiedRequest || $isChatRequest) {
    $input = ollama_read_input();
    $model = ai_force_beam_model(trim((string)($input['model'] ?? 'beam')));
    $messages = $input['messages'] ?? [];
    if (!is_array($messages) || !$messages) ollama_respond_error(400, 'At least one chat message is required.');
    $clean = [];
    foreach (array_slice($messages, -24) as $m) {
        if (!is_array($m)) continue;
        $role = (string)($m['role'] ?? '');
        $content = $m['content'] ?? '';
        if (!in_array($role, ['user','assistant'], true) || !is_string($content)) continue;
        $content = trim($content);
        if ($content !== '') $clean[] = ['role'=>$role, 'content'=>mb_substr($content, 0, 24000)];
    }
    if (!$clean || end($clean)['role'] !== 'user') ollama_respond_error(400, 'The latest chat message must be from the user.');
    $key = ollama_ensure_ready($OllamaKey ?? null);
    $toolsEnabled = !array_key_exists('tools_enabled', $input) || !empty($input['tools_enabled']);
    $skill = null;
    if ($toolsEnabled) {
        if (!class_exists('CfCbazarManagementSkill')) ollama_respond_error(500, 'Management API skill is unavailable.', [], 'SKILL_MISSING');
        $base = defined('SITE_URL') ? rtrim((string)SITE_URL, '/') : '';
        if ($base === '' && !empty($_SERVER['HTTP_HOST'])) $base = 'https://' . $_SERVER['HTTP_HOST'];
        try { $skill = new CfCbazarManagementSkill($base, ai_management_key()); }
        catch (Throwable $e) { ollama_respond_error(500, 'Management API skill configuration failed.', [], 'SKILL_CONFIG'); }
    }

    $pendingToken = trim((string)($input['approve_token'] ?? ''));
    if ($pendingToken !== '') {
        $pending = $_SESSION['ai_unified_pending'] ?? null;
        if (!is_array($pending) || !hash_equals((string)($pending['token'] ?? ''), $pendingToken) ||
            (int)($pending['expires'] ?? 0) < time() || !hash_equals((string)($pending['owner'] ?? ''), hash('sha256', session_id()))) {
            unset($_SESSION['ai_unified_pending']);
            ollama_respond_error(410, 'This approval has expired. Please ask the agent to prepare the operation again.', [], 'APPROVAL_EXPIRED');
        }
        if (!$toolsEnabled || !$skill) ollama_respond_error(403, 'Enable site access to approve this operation.', [], 'TOOLS_DISABLED');
        try { $toolResult = $skill->execute((string)$pending['tool'], (array)$pending['args'], true); }
        catch (Throwable $e) {
            error_log('Unified AI approved tool failed: '.$e->getMessage());
            unset($_SESSION['ai_unified_pending']);
            ollama_respond_error(500, 'The approved operation failed.', [], 'TOOL_EXECUTION_FAILED');
        }
        $clean = $pending['messages'];
        $clean[] = ['role'=>'assistant','content'=>'I executed the administrator-approved tool '.$pending['tool'].'.'];
        $clean[] = ['role'=>'user','content'=>"TOOL RESULT (verified server response):\n".ai_chunk_text(json_encode($toolResult, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}', 18000)."\nContinue the task. Prefer a normal markdown answer. Only emit a tool JSON object if another tool is required."];
        unset($_SESSION['ai_unified_pending']);
    }

    $manifest = $toolsEnabled ? CfCbazarManagementSkill::manifest() : ['tools'=>[]];
    $toolSchema = json_encode($manifest, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    $memoryContext = ai_memory_context(ai_memory_load($AI_MEMORY_FILE), (int)$AI_MEMORY_CONTEXT);

    $system = "You are CfCbazar AI — a capable general-purpose assistant for the site administrator, comparable in role to ChatGPT or Grok.\n"
        . "Primary uses: software engineering, PHP/MySQL, Docker/nginx on VPS, debugging, architecture, product strategy, DIY electronics content, and work on cfcbazar.cloud-ip.cc.\n"
        . "Answer thoroughly when the question needs depth. Use markdown (headings, lists, code fences). Give concrete steps, example code, and trade-offs.\n"
        . "If information is uncertain, say so. Do not invent live file contents or claim a site change succeeded unless a tool result confirms it.\n"
        . "Match the user's language. Stay focused on the request; avoid filler.\n";
    if ($toolsEnabled) {
        $system .= "\nSITE TOOLS:\n"
            . "When the user asks about live site structure, files, DIY pages, or wants an audit/review of the site, you MUST inspect with tools before answering.\n"
            . "Do not only describe the next step. If you need data, your entire reply must be ONE JSON object and nothing else:\n"
            . "{\"type\":\"tool_call\",\"tool\":\"site_list\",\"arguments\":{\"path\":\"diy\"},\"thought\":\"list DIY folder\"}\n"
            . "Valid tools:\n" . ($toolSchema ?: '{}') . "\n"
            . "After a TOOL RESULT is provided, complete the user's request in markdown using that data. You may call another tool the same way if more data is required.\n"
            . "Read-only tools (site_list, site_read, site_exists, site_info, site_search) run immediately. Mutations need approval.\n"
            . "Never invent directory listings. Never narrate \"I will list...\" without emitting the tool_call JSON.\n";
    } else {
        $system .= "\nSite file tools are disabled for this turn. Answer from general knowledge and the conversation.\n";
    }
    if ($memoryContext !== '') {
        $system .= "\nKnown facts from prior sessions (use only if relevant):\n" . $memoryContext;
    }

    $parseAssistant = static function (string $raw): array {
        $raw = trim($raw);
        if ($raw === '') return ['kind' => 'empty'];

        $why = null;
        $decision = ai_extract_json($raw, $why);
        if (!is_array($decision)) {
            // last-chance: find first { ... }
            if (preg_match('/\{[\s\S]*\}/', $raw, $mm)) {
                $decision = ai_extract_json($mm[0], $why);
            }
        }

        $normalizeTool = static function (array $decision) use ($raw): ?array {
            // {"type":"tool_call","tool":"site_list","arguments":{...}}
            if (($decision['type'] ?? '') === 'tool_call' && !empty($decision['tool'])) {
                $args = is_array($decision['arguments'] ?? null) ? $decision['arguments'] : [];
                return [
                    'kind' => 'tool',
                    'tool' => trim((string)$decision['tool']),
                    'args' => $args,
                    'thought' => (string)($decision['thought'] ?? ''),
                ];
            }
            // {"tool":"site_read","path":"diy/index.php"} or with arguments
            if (!empty($decision['tool']) && is_string($decision['tool']) && empty($decision['message'])) {
                $args = is_array($decision['arguments'] ?? null) ? $decision['arguments'] : [];
                foreach (['path','query','content','dest'] as $k) {
                    if (array_key_exists($k, $decision) && !array_key_exists($k, $args)) {
                        $args[$k] = $decision[$k];
                    }
                }
                return [
                    'kind' => 'tool',
                    'tool' => trim((string)$decision['tool']),
                    'args' => $args,
                    'thought' => (string)($decision['thought'] ?? 'shorthand tool'),
                ];
            }
            // {"tool_call":{"name":"site_read","arguments":{...}}}
            if (isset($decision['tool_call']) && is_array($decision['tool_call'])) {
                $tc = $decision['tool_call'];
                $name = (string)($tc['name'] ?? $tc['tool'] ?? '');
                if ($name !== '') {
                    $args = is_array($tc['arguments'] ?? null) ? $tc['arguments'] : [];
                    foreach (['path','query','content','dest'] as $k) {
                        if (array_key_exists($k, $tc) && !array_key_exists($k, $args)) $args[$k] = $tc[$k];
                    }
                    return [
                        'kind' => 'tool',
                        'tool' => trim($name),
                        'args' => $args,
                        'thought' => 'nested tool_call',
                    ];
                }
            }
            // {"name":"site_read","arguments":{...}}
            if (!empty($decision['name']) && is_string($decision['name']) && (isset($decision['arguments']) || isset($decision['path']))) {
                $name = trim((string)$decision['name']);
                if (str_starts_with($name, 'site_')) {
                    $args = is_array($decision['arguments'] ?? null) ? $decision['arguments'] : [];
                    if (isset($decision['path'])) $args['path'] = $decision['path'];
                    return [
                        'kind' => 'tool',
                        'tool' => $name,
                        'args' => $args,
                        'thought' => 'name/arguments tool',
                    ];
                }
            }
            return null;
        };

        if (is_array($decision)) {
            $tool = $normalizeTool($decision);
            if ($tool !== null) return $tool;

            if (($decision['type'] ?? '') === 'final') {
                $msg = trim((string)($decision['message'] ?? ''));
                return ['kind' => 'final', 'message' => $msg !== '' ? $msg : $raw];
            }
            if (isset($decision['message']) && is_string($decision['message']) && count($decision) <= 3 && empty($decision['tool'])) {
                $msg = trim($decision['message']);
                if ($msg !== '') return ['kind' => 'text', 'message' => $msg];
            }
        }
        return ['kind' => 'text', 'message' => $raw];
    };

    $looksLikeToolNarration = static function (string $text): bool {
        $text = trim($text);
        if ($text === '' || (isset($text[0]) && $text[0] === '{')) return false;
        return (bool) preg_match(
            '/\b(let me|i\'ll|i will|i am going to|i\'m going to|start by|first (?:i )?will|first list|first read|use the management|site_list|site_read|explore the|inspect the|check the (?:diy|site)|list the (?:diy|directory|folder)|read (?:the )?(?:relevant )?files?)\b/i',
            $text
        );
    };

    $userNeedsSiteData = static function (array $msgs): bool {
        $last = '';
        for ($i = count($msgs) - 1; $i >= 0; $i--) {
            if (($msgs[$i]['role'] ?? '') === 'user') {
                $cand = (string)$msgs[$i]['content'];
                if (stripos($cand, 'TOOL RESULT') !== false) continue;
                if (stripos($cand, 'Stop narrating') !== false) continue;
                $last = $cand;
                break;
            }
        }
        $last = trim($last);
        if ($last === '') return false;
        if (preg_match('/\b(ways to improve|suggest|ideas for|how (?:can|should|do) i|best practices|general advice)\b/i', $last)
            && !preg_match('/\b(live site|on (?:the )?server|actual files|directory listing|folder structure)\b/i', $last)) {
            return false;
        }
        return (bool) preg_match(
            '/\b((?:review|audit|inspect|list|map|show)\s+(?:the\s+)?(?:live\s+)?(?:diy|site|folder|directory|files)|site structure|folder structure|directory listing|list (?:the )?files|management api|live (?:site|files)|what(?:\'s| is) in \/diy|read (?:diy\/|\/diy))\b/i',
            $last
        );
    };

    // Run clear read-only intents immediately so tools manage the site without model hesitation.
    $autoBootstrapped = false;
    $directToolMarkdown = null;
    if ($toolsEnabled && $skill) {
        $lastUser = '';
        for ($i = count($clean) - 1; $i >= 0; $i--) {
            if (($clean[$i]['role'] ?? '') !== 'user') continue;
            $cand = (string)$clean[$i]['content'];
            if (stripos($cand, 'TOOL RESULT') !== false || stripos($cand, 'Stop narrating') !== false) continue;
            $lastUser = $cand;
            break;
        }
        $intent = ai_detect_site_intent($lastUser);
        if ($intent === null && $userNeedsSiteData($clean)) {
            $intent = ['tool' => 'site_list', 'args' => ['path' => 'diy']];
            if (preg_match('#\bdiy(/[a-z0-9._/-]*)?#i', $lastUser, $pm) && !empty($pm[0])) {
                $intent['args']['path'] = trim(strtolower($pm[0]), '/');
            }
        }
        if ($intent !== null) {
            try {
                $boot = $skill->execute((string)$intent['tool'], (array)$intent['args'], false);
            } catch (Throwable $e) {
                $boot = ['success' => false, 'error' => $e->getMessage(), 'tool' => $intent['tool']];
            }
            if (!empty($boot['requires_approval'])) {
                // Should not happen for read tools; surface to client
                ollama_json_send([
                    'approval_required' => true,
                    'tool' => $intent['tool'],
                    'arguments' => $intent['args'],
                    'message' => 'This operation needs approval before it can run.',
                ]);
            }
            $autoBootstrapped = true;
            $directToolMarkdown = ai_format_tool_result_markdown((string)$intent['tool'], is_array($boot) ? $boot : []);
            $clean[] = ['role' => 'assistant', 'content' => 'I ran tool ' . $intent['tool'] . ' on the live site.'];
            $clean[] = [
                'role' => 'user',
                'content' => "TOOL RESULT (verified server response):\n"
                    . ai_chunk_text(json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}', 22000)
                    . "\nPresent this result clearly to the user in markdown. Add brief observations if useful. Do not invent files that are not in the tool result.",
            ];
        }
    }

    $toolCount = $autoBootstrapped ? 1 : 0;
    $narrationNudgeUsed = 0;
    $lastRaw = '';
    $maxTools = 8;
    while ($toolCount < $maxTools) {
        $chatMessages = ai_build_chat_messages($system, $clean, 12);
        $flat = '';
        foreach ($chatMessages as $cm) {
            if (($cm['role'] ?? '') === 'system') continue;
            $flat .= strtoupper((string)$cm['role']) . ":\n" . (string)$cm['content'] . "\n\n";
        }
        if ($flat === '') {
            $flat = 'USER:\n' . (string)end($clean)['content'] . "\n\n";
        }

        $response = ollama_call_api($key, $model, $flat, $system, [
            'options' => [
                'temperature' => 0.3,
                'num_predict' => (int)$AI_MAX_OUTPUT_TOKENS,
            ],
            '_timeout' => 175,
            '_retries' => 3,
            '_messages' => $chatMessages,
        ]);
        $raw = ollama_extract_text($response);
        $lastRaw = $raw;

        if ($raw === '') {
            // Shorten context and try one more simplified pass (ollama_call_api already retried internally).
            $short = array_slice($clean, -6);
            $retrySystem = "You are CfCbazar AI. Answer the latest user message helpfully in markdown. Be concrete. If a site tool is required, output only tool_call JSON.";
            $shortMessages = ai_build_chat_messages($retrySystem, $short, 6);
            $shortTranscript = '';
            foreach ($shortMessages as $cm) {
                if (($cm['role'] ?? '') === 'system') continue;
                $shortTranscript .= strtoupper((string)$cm['role']) . ":\n" . (string)$cm['content'] . "\n\n";
            }
            $response = ollama_call_api($key, $model, $shortTranscript, $retrySystem, [
                'options' => [
                    'temperature' => 0.45,
                    'num_predict' => min(8192, (int)$AI_MAX_OUTPUT_TOKENS),
                ],
                '_timeout' => 175,
                '_retries' => 3,
                '_messages' => $shortMessages,
            ]);
            $raw = ollama_extract_text($response);
            $lastRaw = $raw;
            if ($raw === '') {
                // Last resort: plain chat with only the real user turns (no tool dumps, no huge system).
                $plainTurns = [];
                foreach ($clean as $m) {
                    if (!is_array($m)) continue;
                    $c = (string)($m['content'] ?? '');
                    if (stripos($c, 'TOOL RESULT') !== false) continue;
                    if (stripos($c, 'Stop narrating') !== false) continue;
                    if (stripos($c, 'I inspected path:') !== false) continue;
                    $plainTurns[] = $m;
                }
                $plainSystem = "You are CfCbazar AI. Answer the user clearly in markdown. Be concrete and helpful.";
                $plainMessages = ai_build_chat_messages($plainSystem, $plainTurns, 8);
                $plainFlat = '';
                foreach ($plainMessages as $cm) {
                    if (($cm['role'] ?? '') === 'system') continue;
                    $plainFlat .= strtoupper((string)$cm['role']) . ":\n" . (string)$cm['content'] . "\n\n";
                }
                $response = ollama_call_api($key, $model, $plainFlat, $plainSystem, [
                    'options' => ['temperature' => 0.5, 'num_predict' => min(4096, (int)$AI_MAX_OUTPUT_TOKENS)],
                    '_timeout' => 120,
                    '_retries' => 2,
                    '_messages' => $plainMessages,
                    '_allow_empty' => true,
                ]);
                $raw = ollama_extract_text($response);
                $lastRaw = $raw;
                if ($raw === '') {
                    if (is_string($directToolMarkdown) && $directToolMarkdown !== '') {
                        ollama_json_send([
                            'message' => $directToolMarkdown,
                            'tool_calls' => max(1, $toolCount),
                            'model' => $model,
                            'note' => 'Returned direct tool output because the model reply was empty.',
                        ]);
                    }
                    ollama_respond_error(502, 'The model returned an empty response after retry.', [
                        'hint' => 'Turn off Site access under Assistant settings for ordinary questions, or try a shorter prompt.',
                    ], 'AI_EMPTY');
                }
            }
        }

        $parsed = $parseAssistant($raw);
        if ($parsed['kind'] === 'empty') {
            ollama_respond_error(502, 'The model returned an empty response.', [], 'AI_EMPTY');
        }

        if (
            $toolsEnabled && $skill
            && ($parsed['kind'] === 'text' || $parsed['kind'] === 'final')
            && $narrationNudgeUsed < 2
            && ($looksLikeToolNarration($raw) || ($toolCount === 0 && $userNeedsSiteData($clean)))
        ) {
            $narrationNudgeUsed++;
            $clean[] = ['role' => 'assistant', 'content' => $raw];
            $clean[] = [
                'role' => 'user',
                'content' => 'Stop narrating. Emit ONLY a tool_call JSON object now so the server can run it. '
                    . 'Example for DIY review: {"type":"tool_call","tool":"site_list","arguments":{"path":"diy"},"thought":"list DIY section"}. '
                    . 'No markdown, no explanation.',
            ];
            continue;
        }

        if ($parsed['kind'] === 'text' || $parsed['kind'] === 'final') {
            $answer = trim((string)$parsed['message']);
            if ($answer === '') $answer = $raw;
            // Do not dump raw user text or full answers into memory (that polluted prompts).
            // Only keep a tiny topic marker when the user asked a concrete site question.
            $lastUser = '';
            for ($ui = count($clean) - 1; $ui >= 0; $ui--) {
                if (($clean[$ui]['role'] ?? '') === 'user' && stripos((string)$clean[$ui]['content'], 'TOOL RESULT') === false
                    && stripos((string)$clean[$ui]['content'], 'Stop narrating') === false) {
                    $lastUser = trim((string)$clean[$ui]['content']);
                    break;
                }
            }
            if ($lastUser !== '' && strlen($lastUser) < 120) {
                ai_memory_remember($AI_MEMORY_FILE, 'Topic: ' . $lastUser, (int)$AI_MEMORY_MAX_NOTES, (int)$AI_MEMORY_NOTE_CHARS);
            }

            ollama_json_send([
                'message' => $answer,
                'tool_calls' => $toolCount,
                'model' => $model,
                'narration_nudges' => $narrationNudgeUsed,
            ]);
        }

        // tool call path
        if ($parsed['kind'] !== 'tool') {
            ollama_json_send(['message' => $raw, 'tool_calls' => $toolCount, 'model' => $model]);
        }
        if (!$toolsEnabled || !$skill) {
            ollama_json_send(['message' => 'Site tools are disabled. Enable site access to inspect or change files. Here is the model output:\n\n' . $raw, 'tool_calls' => $toolCount]);
        }
        $tool = $parsed['tool'];
        $args = $parsed['args'];
        try { $result = $skill->execute($tool, $args, false); }
        catch (Throwable $e) { $result = ['success' => false, 'error' => 'Tool request rejected: ' . $e->getMessage()]; }

        if (!empty($result['requires_approval'])) {
            $approval = bin2hex(random_bytes(24));
            $_SESSION['ai_unified_pending'] = [
                'token' => $approval,
                'owner' => hash('sha256', session_id()),
                'expires' => time() + 300,
                'tool' => $tool,
                'args' => $args,
                'messages' => $clean,
            ];
            ollama_json_send([
                'approval_required' => true,
                'approval_token' => $approval,
                'tool' => $tool,
                'arguments' => $args,
                'message' => 'I prepared a site operation that needs your approval before it can run.',
                'thought' => $parsed['thought'] ?? '',
            ]);
        }

        $toolCount++;
        $clean[] = ['role' => 'assistant', 'content' => 'I am using tool ' . $tool . '.'];
        $clean[] = ['role' => 'user', 'content' => "TOOL RESULT (verified server response):\n" . ai_chunk_text(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}', 18000) . "\nUsing this tool result, finish the user request. If you need another tool, emit ONLY tool_call JSON. Otherwise give the full markdown answer with findings and concrete improvements."];
    }

    // Tool-call limit: one last free-form answer
    $transcript = '';
    foreach ($clean as $m) $transcript .= strtoupper($m['role']) . ":\n" . $m['content'] . "\n\n";
    $last = ollama_call_api(
        $key,
        $model,
        $transcript,
        "You are CfCbazar AI. The tool budget for this turn is finished. Give the best complete markdown answer from the information already gathered. Do not request more tools.",
        ['options' => ['num_predict' => (int)$AI_MAX_OUTPUT_TOKENS, 'temperature' => 0.35], '_timeout' => 175]
    );
    $lastRaw = trim((string)($last['response'] ?? ''));
    ollama_json_send([
        'message' => $lastRaw !== '' ? $lastRaw : 'I reached the tool-call limit for this turn. Please continue in a new message with a narrower request.',
        'tool_calls' => $toolCount,
        'tool_limit_reached' => true,
        'model' => $model,
    ]);
}

/* ---- ?api=1 : legacy chat (kept for backwards compatibility) ---- */
if ($isApiRequest) {
    $input  = ollama_read_input();
    $model  = $input['model']  ?? '';
    $prompt = $input['prompt'] ?? '';

    if (!is_string($model)  || trim($model) === '' ||
        !is_string($prompt) || trim($prompt) === '') {
        ollama_respond_error(400, 'A valid model and prompt are required.');
    }
    $model  = ai_force_beam_model(trim($model));
    $prompt = trim($prompt);
    if (strlen($prompt) > 100000) {
        ollama_respond_error(413, 'Prompt is too long.', ['length' => strlen($prompt)]);
    }

    $key = ollama_ensure_ready($OllamaKey ?? null);

    $memory     = ai_memory_load($AI_MEMORY_FILE);
    $memContext = ai_memory_context($memory, (int)$AI_MEMORY_CONTEXT);
    $promptChunk = ai_chunk_text($prompt, (int)$AI_BEAM_CHUNK_CHARS);

    $answerSystem = "You are the CfCbazar assistant. Use the memory notes only when they help. "
                  . "Do not invent site changes. Answer the user request.\n\nMEMORY:\n"
                  . ($memContext !== '' ? $memContext : '(empty)');

    $summarySystem = "You keep a short memory for a website assistant. "
                   . "Read the existing notes and the new user request. "
                   . "Return ONLY JSON: {\"summary\":\"one or two sentences of durable facts worth remembering, or empty if nothing new\"}. "
                   . "Do not repeat the full prompt. No markdown.";

    $summaryPrompt = "EXISTING NOTES:\n" . ($memContext !== '' ? $memContext : '(empty)')
                   . "\n\nNEW REQUEST:\n" . $promptChunk;

    $jobs = ollama_call_parallel($key, [
        'answer' => [
            'model'    => $model,
            'prompt'   => $promptChunk,
            'system'   => $answerSystem,
            'stream'   => false,
            'options'  => ['num_predict' => (int)$AI_MAX_OUTPUT_TOKENS, 'temperature' => 0.3],
            '_timeout' => 175,
        ],
        'memory' => [
            'model'    => $model,
            'prompt'   => $summaryPrompt,
            'system'   => $summarySystem,
            'stream'   => false,
            'format'   => 'json',
            'options'  => ['num_predict' => 1024, 'temperature' => 0.1],
            '_timeout' => 175,
        ],
    ]);

    $answer = $jobs['answer'] ?? ['ok' => false, 'error' => 'missing'];
    if (empty($answer['ok']) || !is_array($answer['result'])) {
        ollama_respond_error(502, 'The answer call to beam failed.', [
            'detail' => $answer['error'] ?? 'unknown',
        ], 'AI_UPSTREAM');
    }

    $memoryUpdated = false;
    $memoryError = null;
    $memJob = $jobs['memory'] ?? null;
    if (is_array($memJob) && !empty($memJob['ok'])) {
        $reason = null;
        $parsed = ai_extract_json((string)$memJob['result']['response'], $reason);
        $summary = is_array($parsed) ? trim((string)($parsed['summary'] ?? '')) : '';
        $summary = ai_chunk_text($summary, (int)$AI_MEMORY_NOTE_CHARS);
        $summary = str_replace("\n[chunk truncated]", '', $summary);
        if ($summary !== '') {
            $notes = is_array($memory['notes'] ?? null) ? $memory['notes'] : [];
            $notes[] = [
                'at' => gmdate('c'),
                'summary' => $summary,
            ];
            if (count($notes) > (int)$AI_MEMORY_MAX_NOTES) {
                $notes = array_slice($notes, -1 * (int)$AI_MEMORY_MAX_NOTES);
            }
            $memory['notes'] = array_values($notes);
            $memory['updated'] = gmdate('c');
            $memoryUpdated = ai_memory_save($AI_MEMORY_FILE, $memory);
            if (!$memoryUpdated) $memoryError = 'Could not write memory.json';
        }
    } else {
        $memoryError = is_array($memJob) ? ($memJob['error'] ?? 'memory call failed') : 'memory call failed';
    }

    $result = $answer['result'];
    $result['memory'] = [
        'file'    => 'diy/admin_ai/memory.json',
        'updated' => $memoryUpdated,
        'notes'   => count($memory['notes'] ?? []),
        'chunk'   => strlen($promptChunk),
        'error'   => $memoryError,
    ];
    ollama_json_send($result);
}

/* ---- ?api=rewrite : single URL rewriter ---- */
if ($isRewriteRequest) {
    $input       = ollama_read_input();
    $model       = $input['model']  ?? '';
    $targetUrl   = $input['url']    ?? '';
    $instruction = $input['prompt'] ?? '';

    if (!is_string($model)       || trim($model) === '')       ollama_respond_error(400, 'A valid model is required.');
    if (!is_string($targetUrl)   || trim($targetUrl) === '')   ollama_respond_error(400, 'A target URL is required.');
    if (!is_string($instruction) || trim($instruction) === '') ollama_respond_error(400, 'A rewrite instruction is required.');

    $model       = ai_force_beam_model(trim($model));
    $targetUrl   = trim($targetUrl);
    $instruction = trim($instruction);
    if (strlen($instruction) > 20000) ollama_respond_error(413, 'Instruction is too long.');

    $parsed = parse_url($targetUrl);
    if (!$parsed || !isset($parsed['scheme'], $parsed['host']) ||
        !in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
        ollama_respond_error(400, 'Invalid URL scheme.', ['url' => $targetUrl]);
    }
    $host = strtolower(trim($parsed['host'], '[]'));
    if (isset($parsed['user']) || isset($parsed['pass'])) {
        ollama_respond_error(400, 'URLs containing credentials are not allowed.');
    }
    $scheme = strtolower($parsed['scheme']);
    $port = (int)($parsed['port'] ?? ($scheme === 'https' ? 443 : 80));
    if (($scheme === 'https' && $port !== 443) || ($scheme === 'http' && $port !== 80)) {
        ollama_respond_error(400, 'Only standard HTTP and HTTPS ports are allowed.');
    }
    if (in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true)) {
        ollama_respond_error(400, 'Blocked host.', ['host' => $host]);
    }
    $resolvedIps = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $resolvedIps[] = $host;
    } else {
        foreach ((dns_get_record($host, DNS_A | DNS_AAAA) ?: []) as $record) {
            if (!empty($record['ip'])) $resolvedIps[] = $record['ip'];
            if (!empty($record['ipv6'])) $resolvedIps[] = $record['ipv6'];
        }
    }
    if (!$resolvedIps) ollama_respond_error(400, 'Target host could not be resolved.');
    foreach (array_unique($resolvedIps) as $resolvedIp) {
        if (filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            ollama_respond_error(400, 'Blocked IP range.', ['resolved_ip' => $resolvedIp]);
        }
    }

    $resolveOptions = [];
    if (!filter_var($host, FILTER_VALIDATE_IP)) {
        $pinIp = $resolvedIps[0];
        $pinAddress = str_contains($pinIp, ':') ? '[' . $pinIp . ']' : $pinIp;
        $resolveOptions[] = $host . ':' . $port . ':' . $pinAddress;
    }
    $ch = curl_init($targetUrl);
    curl_setopt_array($ch, [
        CURLOPT_RESOLVE        => $resolveOptions,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS      => 0,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; OllamaRewriter/1.0)',
        CURLOPT_ENCODING       => '',
    ]);
    $html = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($html === false || $code < 200 || $code >= 300) {
        ollama_respond_error(502, 'Could not fetch target page.', [
            'url'           => $targetUrl,
            'http_status'   => $code,
        ], 'FETCH_FAILED');
    }

    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    $body = $dom->getElementsByTagName('body')->item(0);
    if (!$body) ollama_respond_error(422, 'Target page has no <body>.', ['url' => $targetUrl]);

    $xpath = new DOMXPath($dom);
    $preserved = [];
    foreach ($xpath->query('.//script | .//style | .//noscript', $body) as $n) {
        $preserved[] = $dom->saveHTML($n);
        $n->parentNode->removeChild($n);
    }
    $bodyHtml = '';
    foreach ($body->childNodes as $c) $bodyHtml .= $dom->saveHTML($c);
    $bodyHtml = trim($bodyHtml);
    if ($bodyHtml === '') ollama_respond_error(422, 'Target page has no body content.', ['url' => $targetUrl]);
    if (strlen($bodyHtml) > 200000) $bodyHtml = substr($bodyHtml, 0, 200000);

    $system = "You are an expert web content rewriter. "
            . "You will receive the inner HTML of a <body> element and a rewrite instruction. "
            . "Rewrite ONLY the textual content. Preserve ALL tags, attributes, classes, IDs, links and structure. "
            . "Do not wrap output in markdown fences or add commentary. Return only the rewritten HTML fragment.";

    $key    = ollama_ensure_ready($OllamaKey ?? null);
    $result = ollama_call_api(
        $key, $model,
        "INSTRUCTION:\n" . $instruction . "\n\nHTML TO REWRITE:\n" . $bodyHtml,
        $system
    );

    while ($body->firstChild) $body->removeChild($body->firstChild);
    $tmp = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $tmp->loadHTML('<!DOCTYPE html><html><body>' . $result['response'] . '</body></html>');
    libxml_clear_errors();
    $tmpBody = $tmp->getElementsByTagName('body')->item(0);
    if ($tmpBody) foreach ($tmpBody->childNodes as $c) $body->appendChild($dom->importNode($c, true));
    foreach ($preserved as $frag) {
        $tf = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $tf->loadHTML('<!DOCTYPE html><html><body>' . $frag . '</body></html>');
        libxml_clear_errors();
        $tfBody = $tf->getElementsByTagName('body')->item(0);
        if ($tfBody) foreach ($tfBody->childNodes as $c) $body->appendChild($dom->importNode($c, true));
    }

    ollama_json_send([
        'rewritten_html' => $dom->saveHTML(),
        'model'          => $model,
        'target_url'     => $targetUrl,
    ]);
}

/* ---- ?api=agent : scan + plan + analyse ---- */
if ($isAgentRequest) {
    $input = ollama_read_input();
    $model = ai_force_beam_model(trim((string)($input['model'] ?? '')));
    $goal  = trim((string)($input['goal']  ?? ''));

    if ($model === '') ollama_respond_error(400, 'Model is required.');
    if ($goal  === '') ollama_respond_error(400, 'Goal is required.');
    if (strlen($goal) > 8000) ollama_respond_error(413, 'Goal is too long.', ['length' => strlen($goal)]);

    $step = (string)($input['step'] ?? 'plan');

    if ($step === 'analyse') {
        $token = trim((string)($input['token'] ?? ''));
        $batch = (int)($input['batch'] ?? 0);
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            ollama_respond_error(400, 'Invalid plan token.');
        }
        $pendingFile = $AI_PENDING_DIR . '/' . $token . '.json';
        $pending = is_file($pendingFile) ? json_decode((string)file_get_contents($pendingFile), true) : null;
        if (!is_array($pending) || !isset($pending['read_contents']) || !is_array($pending['read_contents'])) {
            ollama_respond_error(404, 'Plan not found. Run the plan step again.');
        }
        if (!hash_equals((string)($pending['owner'] ?? ''), hash('sha256', session_id()))) {
            ollama_respond_error(403, 'This plan belongs to another admin session.', [], 'PLAN_OWNER_MISMATCH');
        }
        if ((int)($pending['created'] ?? 0) < time() - 3600) {
            @unlink($pendingFile);
            ollama_respond_error(410, 'Plan expired. Run the analysis again.', [], 'PLAN_EXPIRED');
        }
        $chunkSize = max(1, (int)($pending['chunk_size'] ?? $AI_CHUNK_SIZE));
        $chunks = array_chunk($pending['read_contents'], $chunkSize, true);
        if ($batch < 0 || $batch >= count($chunks)) {
            ollama_respond_error(400, 'Batch is out of range.', ['batch' => $batch, 'batches' => count($chunks)]);
        }
        $chunkPages = $chunks[$batch];
        $key = ollama_ensure_ready($OllamaKey ?? null);
        $goalText = (string)($pending['goal'] ?? $goal);
        $analysisSystem = "You are a website editor agent. Given a user goal and page contents, "
                        . "produce the exact file changes needed to fulfil the goal.\n\n"
                        . "Respond with ONLY a JSON object of this exact shape:\n"
                        . '{"summary":"what you found","changes":[{"type":"modify","path":"/x.php","reasoning":"...","new_content":"FULL new file content"}]}' . "\n\n"
                        . "Rules:\n"
                        . "- new_content must be the COMPLETE file, not a diff.\n"
                        . "- Maximum {$AI_MAX_CHANGES} changes.\n"
                        . "- If no changes are needed, return {\"summary\":\"...\",\"changes\":[]}";
        $analysisPrompt = "USER GOAL:\n{$goalText}\n\nBATCH " . ($batch + 1) . " of " . count($chunks) . ".\nREAD PAGES:\n";
        foreach ($chunkPages as $rp => $c) {
            $analysisPrompt .= "\n--- BEGIN PAGE: {$rp} ---\n" . ai_chunk_text((string)$c, 20000) . "\n--- END PAGE: {$rp} ---\n";
        }
        $analysisRes = ai_call_json_with_retry(
            $key, $model, $analysisPrompt, $analysisSystem, 'analysis',
            function (array $p): ?string {
                if (!isset($p['changes']) || !is_array($p['changes'])) return 'missing changes array';
                return null;
            },
            1,
            (int)$AI_MAX_OUTPUT_TOKENS,
            175
        );
        $parsed = $analysisRes['parsed'];
        $batchChanges = array_slice(is_array($parsed['changes'] ?? null) ? $parsed['changes'] : [], 0, (int)$AI_MAX_CHANGES);
        $valid = [];
        foreach ($batchChanges as $ch) {
            if (!is_array($ch)) continue;
            $type = (string)($ch['type'] ?? '');
            $relPath = (string)($ch['path'] ?? '');
            $new = (string)($ch['new_content'] ?? '');
            if (!in_array($type, ['modify', 'create'], true) || $relPath === '' || $new === '') continue;
            try {
                $abs = ai_resolve_path($AI_SCAN_ROOT, ltrim($relPath, '/'), $type === 'create');
            } catch (Exception $e) {
                $valid[] = ['type' => $type, 'path' => $relPath, 'reasoning' => (string)($ch['reasoning'] ?? ''), 'error' => $e->getMessage()];
                continue;
            }
            $exists = is_file($abs);
            if ($type === 'modify' && !$exists) {
                $valid[] = ['type' => $type, 'path' => $relPath, 'reasoning' => (string)($ch['reasoning'] ?? ''), 'error' => 'Target file does not exist.'];
                continue;
            }
            if ($type === 'create' && $exists) {
                $valid[] = ['type' => $type, 'path' => $relPath, 'reasoning' => (string)($ch['reasoning'] ?? ''), 'error' => 'Target already exists.'];
                continue;
            }
            $oldContent = $exists ? @file_get_contents($abs) : null;
            $valid[] = [
                'type' => $type, 'path' => $relPath,
                'reasoning' => (string)($ch['reasoning'] ?? ''),
                'old_content' => $oldContent,
                'old_hash' => $oldContent !== null ? hash('sha256', $oldContent) : null,
                'new_content' => $new,
                'old_size' => $oldContent !== null ? strlen($oldContent) : 0,
                'new_size' => strlen($new),
            ];
        }
        $all = is_array($pending['changes'] ?? null) ? $pending['changes'] : [];
        foreach ($valid as $v) $all[] = $v;
        if (count($all) > (int)$AI_MAX_CHANGES) $all = array_slice($all, 0, (int)$AI_MAX_CHANGES);
        $pending['changes'] = $all;
        $summary = trim((string)($parsed['summary'] ?? ''));
        if ($summary !== '') {
            $pending['summaries'][] = $summary;
        }
        $encoded = json_encode($pending, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded !== false) @file_put_contents($pendingFile, $encoded, LOCK_EX);
        ollama_json_send([
            'step'     => 'analyse',
            'token'    => $token,
            'batch'    => $batch,
            'batches'  => count($chunks),
            'summary'  => $summary,
            'changes'  => $valid,
            'done'     => ($batch + 1) >= count($chunks),
        ]);
    }

    // ---- Scan ----
    $files = ai_scan_files($AI_SCAN_ROOT, $AI_ALLOWED_EXTS, $AI_SKIP_PATTERNS);
    if (!$files) {
        ollama_respond_error(422, 'No editable pages found.', [
            'scan_root' => $AI_SCAN_ROOT,
            'hint'      => 'Check $AI_SCAN_ROOT in settings_local.php and file permissions.',
        ], 'NO_FILES');
    }

    $manifest     = ai_build_manifest($files);
    $manifestText = ai_manifest_for_prompt($manifest, count($manifest) <= 200);

    $key = ollama_ensure_ready($OllamaKey ?? null);

    // ---- Phase 1: PLAN (JSON, retried) ----
    $planSystem = "You are a website audit agent. Given a site manifest and a user goal, "
                . "decide which pages must be read to accomplish the goal.\n\n"
                . "Respond with ONLY a JSON object of this exact shape:\n"
                . '{"reasoning":"1-3 sentences","actions":[{"type":"read","path":"/exact/path.php","reason":"..."}]}' . "\n\n"
                . "Rules:\n"
                . "- Choose 1 to {$AI_MAX_READ} pages maximum.\n"
                . "- Only use paths that appear EXACTLY in the manifest.\n"
                . "- Return an empty actions array if no reads are needed.";

    $planPrompt = "USER GOAL:\n{$goal}\n\nSITE MANIFEST (path | title | template | description | size):\n"
                . $manifestText;

    $planRes = ai_call_json_with_retry(
        $key, $model, $planPrompt, $planSystem, 'plan',
        function (array $p): ?string {
            if (!isset($p['actions'])) return 'missing "actions" key';
            if (!is_array($p['actions'])) return '"actions" must be an array';
            return null;
        },
        1,
        2048,
        175
    );

    $plan           = $planRes['parsed'];
    $manifestByPath = [];
    foreach ($manifest as $m) $manifestByPath[$m['path']] = $m;

    $readPaths = [];
    foreach ($plan['actions'] as $a) {
        if (($a['type'] ?? '') !== 'read') continue;
        $p = (string)($a['path'] ?? '');
        if (isset($manifestByPath[$p])) $readPaths[] = $p;
    }
    $readPaths = array_slice(array_values(array_unique($readPaths)), 0, $AI_MAX_READ);

    // ---- Phase 2: READ ----
    $readContents = [];
    $totalBytes   = 0;
    foreach ($readPaths as $p) {
        try { $abs = ai_resolve_path($AI_SCAN_ROOT, ltrim($p, '/'), false); }
        catch (Exception $e) { continue; }
        $c = @file_get_contents($abs);
        if ($c === false) continue;
        if ($totalBytes + strlen($c) > $AI_MAX_BYTES) {
            $remaining = max(0, $AI_MAX_BYTES - $totalBytes);
            $c = substr($c, 0, $remaining) . "\n[TRUNCATED — content limit reached]";
        }
        $readContents[$p] = $c;
        $totalBytes += strlen($c);
    }

    // One beam call per HTTP request so nginx (~60s) does not return a 504.
    try { ai_pending_dir($AI_PENDING_DIR); }
    catch (Exception $e) {
        ollama_respond_error(500, 'Could not prepare pending directory.', [
            'path' => $AI_PENDING_DIR, 'error' => $e->getMessage(),
        ], 'PENDING_DIR');
    }

    $token = bin2hex(random_bytes(16));
    $batches = max(1, (int) ceil(count($readContents) / max(1, (int) $AI_CHUNK_SIZE)));
    if (!$readContents) $batches = 0;
    $planPayload = [
        'token'          => $token,
        'created'        => time(),
        'owner'          => hash('sha256', session_id()),
        'scan_root'      => $AI_SCAN_ROOT,
        'goal'           => $goal,
        'model'          => $model,
        'manifest_count' => count($manifest),
        'read_paths'     => array_keys($readContents),
        'read_contents'  => $readContents,
        'changes'        => [],
        'summaries'      => [],
        'batches'        => $batches,
        'chunk_size'     => (int) $AI_CHUNK_SIZE,
    ];
    $planJson = json_encode($planPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $planFile = $AI_PENDING_DIR . '/' . $token . '.json';
    if ($planJson === false || @file_put_contents($planFile, $planJson, LOCK_EX) === false) {
        ollama_respond_error(500, 'Could not persist the plan.', [], 'PLAN_WRITE_FAILED');
    }
    @chmod($planFile, 0600);

    ollama_json_send([
        'step'           => 'plan',
        'token'          => $token,
        'summary'        => '',
        'plan'           => $plan,
        'manifest_count' => count($manifest),
        'read_paths'     => array_keys($readContents),
        'changes'        => [],
        'batches'        => $batches,
        'limits'         => [
            'max_read'          => $AI_MAX_READ,
            'chunk_size'        => $AI_CHUNK_SIZE,
            'call_timeout_sec'  => 175,
        ],
    ]);

    // ---- Phase 3 kept below for reference; plan response already exited ----
    // ---- Phase 3: ANALYSE in chunks (JSON, retried) ----
    // Smaller batches cut prompt size and keep each JSON response under the output budget.
    $analysisSystem = "You are a website editor agent. Given a user goal and page contents, "
                    . "produce the exact file changes needed to fulfil the goal.\n\n"
                    . "Respond with ONLY a JSON object of this exact shape:\n"
                    . '{"summary":"what you found and recommend","changes":['
                    . '{"type":"modify","path":"/x.php","reasoning":"...","new_content":"FULL new file content"},'
                    . '{"type":"create","path":"/new.php","reasoning":"...","new_content":"FULL new file content"}'
                    . "]}\n\n"
                    . "Rules:\n"
                    . "- 'modify': new_content must be the COMPLETE new file, not a diff. "
                    .   "Preserve all PHP code, template calls (render_header, cfc_footer, include_footer, close_database) and metadata variables.\n"
                    . "- 'create': path must NOT exist. Follow the same template conventions as existing pages.\n"
                    . "- All paths start with / and are relative to the site root. Never include .. in paths.\n"
                    . "- Maximum {$AI_MAX_CHANGES} changes in this response.\n"
                    . "- Only change pages included in this batch unless create is clearly required.\n"
                    . "- If no changes are needed, return {\"summary\":\"...\",\"changes\":[]}";

    $chunks = array_chunk($readContents, max(1, (int) $AI_CHUNK_SIZE), true);
    if (!$chunks) {
        $chunks = [[]];
    }

    $mergedChanges = [];
    $summaries     = [];
    $chunkMeta     = [];
    $validateChanges = function (array $p): ?string {
        if (!isset($p['changes'])) return 'missing "changes" key';
        if (!is_array($p['changes'])) return '"changes" must be an array';
        foreach ($p['changes'] as $i => $ch) {
            if (!is_array($ch)) return "\"changes[{$i}]\" is not an object";
            if (!isset($ch['path'], $ch['type'])) return "\"changes[{$i}]\" missing path/type";
        }
        return null;
    };

    foreach ($chunks as $chunkIndex => $chunkPages) {
        $analysisPrompt = "USER GOAL:\n{$goal}\n\n"
                        . "BATCH " . ($chunkIndex + 1) . " of " . count($chunks) . ".\n"
                        . "Only propose changes for the pages in this batch (plus optional new creates).\n\n"
                        . "READ PAGES:\n";
        if (!$chunkPages) {
            $analysisPrompt .= "\n(No page contents in this batch.)\n";
        } else {
            foreach ($chunkPages as $p => $c) {
                $analysisPrompt .= "\n--- BEGIN PAGE: {$p} ---\n{$c}\n--- END PAGE: {$p} ---\n";
            }
        }

        $analysisRes = ai_call_json_with_retry(
            $key, $model, $analysisPrompt, $analysisSystem, 'analysis',
            $validateChanges,
            $AI_JSON_RETRIES
        );
        $parsed = $analysisRes['parsed'];
        if (!empty($parsed['summary'])) {
            $summaries[] = (string) $parsed['summary'];
        }
        $batchChanges = is_array($parsed['changes'] ?? null) ? $parsed['changes'] : [];
        $batchChanges = array_slice($batchChanges, 0, $AI_MAX_CHANGES);
        foreach ($batchChanges as $ch) {
            $mergedChanges[] = $ch;
        }
        $chunkMeta[] = [
            'batch'    => $chunkIndex + 1,
            'pages'    => array_keys($chunkPages),
            'changes'  => count($batchChanges),
            'attempts' => $analysisRes['attempts'] ?? null,
        ];
        if (count($mergedChanges) >= $AI_MAX_CHANGES) {
            $mergedChanges = array_slice($mergedChanges, 0, $AI_MAX_CHANGES);
            break;
        }
    }

    $analysis = [
        'summary' => $summaries ? implode(' | ', $summaries) : 'No summary.',
        'changes' => $mergedChanges,
        'chunks'  => $chunkMeta,
    ];

    // ---- Validate changes ----
    $validChanges = [];
    foreach (array_slice($analysis['changes'], 0, $AI_MAX_CHANGES) as $ch) {
        $type    = (string)($ch['type'] ?? '');
        $relPath = (string)($ch['path'] ?? '');
        $new     = (string)($ch['new_content'] ?? '');

        if (!in_array($type, ['modify', 'create'], true) || $relPath === '' || $new === '') continue;

        try {
            $abs = ai_resolve_path($AI_SCAN_ROOT, ltrim($relPath, '/'), $type === 'create');
        } catch (Exception $e) {
            $validChanges[] = [
                'type' => $type, 'path' => $relPath,
                'reasoning' => (string)($ch['reasoning'] ?? ''),
                'error' => $e->getMessage(),
            ];
            continue;
        }

        $exists = is_file($abs);
        if ($exists === false && $type === 'modify') {
            $validChanges[] = [
                'type' => $type, 'path' => $relPath,
                'reasoning' => (string)($ch['reasoning'] ?? ''),
                'error' => 'Target file does not exist (modify requires existing file).',
            ];
            continue;
        }
        if ($exists === true && $type === 'create') {
            $validChanges[] = [
                'type' => $type, 'path' => $relPath,
                'reasoning' => (string)($ch['reasoning'] ?? ''),
                'error' => 'Target file already exists (create requires new path).',
            ];
            continue;
        }

        $oldContent = $exists ? @file_get_contents($abs) : null;

        $validChanges[] = [
            'type'        => $type,
            'path'        => $relPath,
            'reasoning'   => (string)($ch['reasoning'] ?? ''),
            'old_content' => $oldContent,
            'old_hash'    => $oldContent !== null ? hash('sha256', $oldContent) : null,
            'new_content' => $new,
            'old_size'    => $oldContent !== null ? strlen($oldContent) : 0,
            'new_size'    => strlen($new),
        ];
    }

    // ---- Persist pending plan ----
    try { ai_pending_dir($AI_PENDING_DIR); }
    catch (Exception $e) {
        ollama_respond_error(500, 'Could not prepare pending directory.', [
            'path'  => $AI_PENDING_DIR,
            'error' => $e->getMessage(),
        ], 'PENDING_DIR');
    }

    $token   = bin2hex(random_bytes(16));
    $payload = [
        'token'     => $token,
        'created'   => time(),
        'owner'     => hash('sha256', session_id()),
        'scan_root' => $AI_SCAN_ROOT,
        'changes'   => $validChanges,
    ];

    $encodedPayload = json_encode($payload,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($encodedPayload === false) {
        ollama_respond_error(500, 'Could not encode pending plan.', [
            'json_error' => json_last_error_msg(),
        ], 'PLAN_ENCODE_FAILED');
    }

    $written = @file_put_contents($AI_PENDING_DIR . '/' . $token . '.json',
                                  $encodedPayload, LOCK_EX);
    if ($written === false || $written === 0) {
        ollama_respond_error(500, 'Could not persist pending plan.', [
            'path'  => $AI_PENDING_DIR,
            'hint'  => 'Check write permissions on ' . $AI_PENDING_DIR,
        ], 'PLAN_WRITE_FAILED');
    }
    @chmod($AI_PENDING_DIR . '/' . $token . '.json', 0600);

    ollama_json_send([
        'token'          => $token,
        'summary'        => (string)($analysis['summary'] ?? ''),
        'plan'           => $plan,
        'manifest_count' => count($manifest),
        'read_paths'     => array_keys($readContents),
        'changes'        => $validChanges,
        'limits'         => [
            'max_read'           => $AI_MAX_READ,
            'max_bytes'          => $AI_MAX_BYTES,
            'max_changes'        => $AI_MAX_CHANGES,
            'max_output_tokens'  => $AI_MAX_OUTPUT_TOKENS,
            'chunk_size'         => $AI_CHUNK_SIZE,
        ],
        'ai_attempts'    => [
            'plan'     => $planRes['attempts'],
            'analysis' => $analysisRes['attempts'],
        ],
    ]);
}

/* ---- ?api=apply : apply pending plan ---- */
if ($isApplyRequest) {
    $input = ollama_read_input();
    $token = trim((string)($input['token'] ?? ''));
    $picks = $input['indices'] ?? [];

    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        ollama_respond_error(400, 'Invalid token format.', ['token' => $token]);
    }
    if (!is_array($picks) || !$picks) {
        ollama_respond_error(400, 'No changes selected.');
    }

    $pendingFile = $AI_PENDING_DIR . '/' . $token . '.json';
    if (!is_file($pendingFile)) {
        ollama_respond_error(404, 'Pending plan not found or expired.', [
            'token' => $token,
            'path'  => $pendingFile,
        ]);
    }
    $pending = json_decode((string)@file_get_contents($pendingFile), true);
    if (!is_array($pending) || !isset($pending['changes']) || !is_array($pending['changes'])) {
        ollama_respond_error(500, 'Corrupted pending plan.', ['token' => $token], 'PLAN_CORRUPT');
    }

    if (!hash_equals((string)($pending['owner'] ?? ''), hash('sha256', session_id()))) {
        ollama_respond_error(403, 'This plan belongs to another admin session.', [], 'PLAN_OWNER_MISMATCH');
    }
    if ((int)($pending['created'] ?? 0) < time() - 3600) {
        @unlink($pendingFile);
        ollama_respond_error(410, 'Plan expired. Run the analysis again.', [], 'PLAN_EXPIRED');
    }

    if (($pending['scan_root'] ?? '') !== $AI_SCAN_ROOT) {
        ollama_respond_error(409, 'Scan root changed since plan was created. Please re-analyse.', [
            'plan_scan_root' => $pending['scan_root'] ?? '',
            'current_scan_root' => $AI_SCAN_ROOT,
        ]);
    }

    $resolved = [];
    foreach ($picks as $i) {
        $i = (int)$i;
        if (isset($pending['changes'][$i])) $resolved[$i] = $pending['changes'][$i];
    }
    if (!$resolved) ollama_respond_error(400, 'No valid change indices.', ['requested' => $picks]);

    if (!is_dir($AI_BACKUP_DIR)) {
        if (!@mkdir($AI_BACKUP_DIR, 0755, true) && !is_dir($AI_BACKUP_DIR)) {
            ollama_respond_error(500, 'Could not create backup directory.', [
                'path' => $AI_BACKUP_DIR,
            ], 'BACKUP_DIR');
        }
    }
    @chmod($AI_BACKUP_DIR, 0700);

    $results = [];
    foreach ($resolved as $idx => $ch) {
        if (isset($ch['error'])) {
            $results[] = ['index' => $idx, 'path' => $ch['path'] ?? '',
                          'status' => 'skipped', 'reason' => $ch['error']];
            continue;
        }

        $relPath = (string)$ch['path'];
        $new     = (string)$ch['new_content'];
        $type    = (string)$ch['type'];

        try {
            $abs = ai_resolve_path($AI_SCAN_ROOT, ltrim($relPath, '/'), $type === 'create');
        } catch (Exception $e) {
            $results[] = ['index' => $idx, 'path' => $relPath,
                          'status' => 'error', 'reason' => $e->getMessage()];
            continue;
        }

        // Optimistic concurrency check: never overwrite a file changed after analysis.
        $expectedHash = $ch['old_hash'] ?? null;
        if ($type === 'modify') {
            if (!is_file($abs)) {
                $results[] = ['index'=>$idx,'path'=>$relPath,'status'=>'error','reason'=>'Target file disappeared after analysis.'];
                continue;
            }
            $currentHash = hash_file('sha256', $abs);
            if (!is_string($expectedHash) || !is_string($currentHash) || !hash_equals($expectedHash, $currentHash)) {
                $results[] = ['index'=>$idx,'path'=>$relPath,'status'=>'error','reason'=>'Target file changed after analysis. Re-analyse before applying.'];
                continue;
            }
        } elseif (file_exists($abs)) {
            $results[] = ['index'=>$idx,'path'=>$relPath,'status'=>'error','reason'=>'Create target now exists. Re-analyse before applying.'];
            continue;
        }

        $backupPath = null;
        if (is_file($abs)) {
            $stamp      = date('Ymd_His');
            $backupName = $stamp . '_' . bin2hex(random_bytes(3)) . '_' . ltrim(str_replace('/', '_', $relPath), '_');
            $backupPath = $AI_BACKUP_DIR . '/' . $backupName;
            if (!@copy($abs, $backupPath)) {
                $results[] = ['index' => $idx, 'path' => $relPath, 'status' => 'error',
                              'reason' => 'Could not create backup.'];
                continue;
            }
        }

        $mgmt = ai_management_write(ltrim(str_replace('\\', '/', $relPath), '/'), $new);
        if (empty($mgmt['ok'])) {
            $results[] = ['index' => $idx, 'path' => $relPath, 'status' => 'error',
                          'reason' => $mgmt['error'] ?? 'Management API write failed.'];
            continue;
        }

        $results[] = [
            'index'       => $idx,
            'path'        => $relPath,
            'type'        => $type,
            'status'      => 'ok',
            'bytes'       => strlen($new),
            'backup'      => $backupPath,
            'backup_name' => $backupPath ? basename($backupPath) : null,
            'via'         => 'management_api',
        ];
    }

    $hadError = false;
    foreach ($results as $r) if ($r['status'] === 'error') { $hadError = true; break; }
    if (!$hadError) @unlink($pendingFile);

    ollama_json_send([
        'applied'      => $results,
        'kept_pending' => $hadError,
    ]);
}

        if ($isManageRequest) {
            $input = ollama_read_input();
            $skillFile = is_readable(__DIR__ . '/management_skill.php') ? (__DIR__ . '/management_skill.php') : (__DIR__ . '/skills/management_api.php');
            if (!is_readable($skillFile) || !class_exists('CfCbazarManagementSkill')) {
                ollama_respond_error(500, 'Management API skill is not installed.', [], 'SKILL_MISSING');
            }
            $base = defined('SITE_URL') ? rtrim((string)SITE_URL, '/') : '';
            if ($base === '' && !empty($_SERVER['HTTP_HOST'])) $base = 'https://' . $_SERVER['HTTP_HOST'];
            try { $skill = new CfCbazarManagementSkill($base, ai_management_key()); }
            catch (Throwable $e) { ollama_respond_error(500, 'Management API skill configuration failed.', [], 'SKILL_CONFIG'); }

            $confirmToken = trim((string)($input['confirm_token'] ?? ''));
            if ($confirmToken !== '') {
                $staged = $_SESSION['ai_management_pending'] ?? null;
                if (!is_array($staged) || !hash_equals((string)($staged['token'] ?? ''), $confirmToken) ||
                    (int)($staged['expires'] ?? 0) < time()) {
                    unset($_SESSION['ai_management_pending']);
                    ollama_respond_error(410, 'Management approval expired. Stage the operation again.', [], 'APPROVAL_EXPIRED');
                }
                try { $result = $skill->execute((string)$staged['tool'], (array)$staged['args'], true); }
                catch (Throwable $e) { error_log('Management skill execution: '.$e->getMessage()); ollama_respond_error(500, 'Management operation failed.', [], 'MANAGEMENT_FAILED'); }
                unset($_SESSION['ai_management_pending']);
                ollama_json_send(['tool'=>$staged['tool'],'result'=>$result,'executed'=>true]);
            }

            $tool = trim((string)($input['tool'] ?? ''));
            if ($tool === 'skill_manifest') {
                ollama_json_send(['manifest'=>CfCbazarManagementSkill::manifest()]);
            }
            $args = is_array($input['arguments'] ?? null) ? $input['arguments'] : [];
            if (!$toolsEnabled || !$skill) ollama_json_send(['message'=>'Site tools are disabled in Assistant settings. Enable site access to inspect or manage site files.']);
        try { $result = $skill->execute($tool, $args, false); }
            catch (Throwable $e) { ollama_respond_error(400, $e->getMessage(), [], 'INVALID_TOOL_REQUEST'); }
            if (!empty($result['requires_approval'])) {
                $approval = bin2hex(random_bytes(24));
                $_SESSION['ai_management_pending'] = ['token'=>$approval,'tool'=>$tool,'args'=>$args,'expires'=>time()+300];
                ollama_json_send(['requires_approval'=>true,'approval_token'=>$approval,'tool'=>$tool,'path'=>$args['path']??null,'message'=>'Review this operation and confirm to execute it.']);
            }
            ollama_json_send(['tool'=>$tool,'result'=>$result,'executed'=>empty($result['requires_approval'])]);
        }

        ollama_respond_error(400, 'Unknown API action.', ['api' => $_GET['api'] ?? null]);

    } catch (Throwable $e) {
        error_log('API uncaught: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        ollama_respond_error(500, 'Unhandled server error. Check the server error log.', [], 'UNCAUGHT');
    }
}

/* =========================================================================
   HTML PAGE
   ========================================================================= */
$url        = "/diy/admin_ai/index.php";
$parent_url = NULL;
$title      = "Ollama Cloud Portal";
$template   = "Generic";
$meta_title = "Ollama Cloud Portal";
$meta_desc  = "AI chat, page rewriter and site agent powered by the Ollama Cloud API.";

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

setReturnUrl($url);

render_header($title);
?>
<main class="content">
<style>
    .ollama-portal {
        background-color: #0f172a; color: #f8fafc; border-radius: 12px;
        padding: 24px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        margin: 0 auto; max-width: 1100px;
    }
    .ollama-portal * { box-sizing: border-box; }
    .ollama-portal h1 { font-size: 1.5rem; margin: 0 0 6px; color: #38bdf8; text-align: center; }
    .ollama-portal .security-badge { font-size: 0.75rem; color: #34d399; text-align: right; margin-bottom: 16px; }
    .ollama-portal .tabs { display: flex; gap: 8px; border-bottom: 1px solid #334155; margin-bottom: 20px; flex-wrap: wrap; }
    .ollama-portal .tab {
        background: transparent; border: 1px solid transparent; border-bottom: none;
        color: #94a3b8; padding: 10px 18px; font-size: 0.95rem; font-weight: 600;
        border-radius: 8px 8px 0 0; cursor: pointer;
        transition: background-color 0.2s, color 0.2s;
    }
    .ollama-portal .tab:hover { color: #f8fafc; }
    .ollama-portal .tab.active { background-color: #1e293b; border-color: #334155; color: #38bdf8; }
    .ollama-portal .tab-panel[hidden] { display: none; }
    .ollama-portal .form-group { margin-bottom: 16px; }
    .ollama-portal label { display: block; font-size: 0.875rem; font-weight: 600; margin-bottom: 6px; color: #94a3b8; }
    .ollama-portal select,
    .ollama-portal textarea,
    .ollama-portal input[type="url"],
    .ollama-portal input[type="text"] {
        width: 100%; background-color: #0f172a; border: 1px solid #334155;
        border-radius: 8px; padding: 10px 14px; color: #f8fafc;
        font-size: 0.95rem; outline: none; font-family: inherit;
        transition: border-color 0.2s ease;
    }
    .ollama-portal select:focus,
    .ollama-portal textarea:focus,
    .ollama-portal input:focus { border-color: #38bdf8; }
    .ollama-portal textarea { resize: vertical; min-height: 100px; }
    .ollama-portal button.primary {
        width: 100%; background-color: #0284c7; color: white; border: none;
        border-radius: 8px; padding: 12px; font-size: 1rem; font-weight: 600;
        cursor: pointer; transition: background-color 0.2s ease;
    }
    .ollama-portal button.primary:hover { background-color: #0369a1; }
    .ollama-portal button.primary:disabled { background-color: #475569; cursor: not-allowed; }
    .ollama-portal .copy-btn {
        background-color: #334155; color: #cbd5e1; border: none;
        border-radius: 6px; padding: 4px 10px; font-size: 0.75rem;
        cursor: pointer; font-weight: 500; transition: background-color 0.2s;
    }
    .ollama-portal .copy-btn:hover { background-color: #475569; color: #fff; }
    .ollama-portal .danger-btn {
        background-color: #7f1d1d; color: #fee2e2; border: none;
        border-radius: 8px; padding: 12px; font-size: 1rem; font-weight: 600;
        cursor: pointer; width: 100%; transition: background-color 0.2s;
    }
    .ollama-portal .danger-btn:hover { background-color: #991b1b; }
    .ollama-portal .danger-btn:disabled { background-color: #475569; cursor: not-allowed; }
    .ollama-portal .response-header {
        display: flex; justify-content: space-between; align-items: center;
        gap: 12px; margin-bottom: 6px;
    }
    .ollama-portal .response-header label { margin-bottom: 0; }
    .ollama-portal .response-box {
        margin-top: 6px; background-color: #0f172a; border: 1px solid #334155;
        border-radius: 8px; padding: 16px; min-height: 120px;
        max-height: 450px; overflow-y: auto; font-size: 0.95rem;
        color: #e2e8f0; line-height: 1.6; overflow-wrap: anywhere;
    }
    .ollama-portal .response-box p { margin-bottom: 10px; }
    .ollama-portal .response-box ul,
    .ollama-portal .response-box ol { margin-left: 20px; margin-bottom: 10px; }
    .ollama-portal .response-box strong { color: #38bdf8; }
    .ollama-portal .code-block-wrapper {
        position: relative; margin: 14px 0; background-color: #090d16;
        border: 1px solid #334155; border-radius: 8px; overflow: hidden;
    }
    .ollama-portal .code-header {
        display: flex; justify-content: space-between; align-items: center;
        background-color: #1e293b; padding: 6px 12px; font-size: 0.75rem;
        color: #94a3b8; border-bottom: 1px solid #334155;
    }
    .ollama-portal .response-box pre {
        padding: 14px; overflow-x: auto;
        font-family: SFMono-Regular, Consolas, "Liberation Mono", Menlo, monospace;
        font-size: 0.875rem; color: #38bdf8; margin: 0;
    }
    .ollama-portal .error { color: #f87171; font-family: monospace; white-space: pre-wrap; }
    .ollama-portal .err-title { font-weight: 600; }
    .ollama-portal .err-details {
        background-color: #090d16; border: 1px solid #334155; border-radius: 6px;
        padding: 10px; margin-top: 8px; font-size: 0.75rem; color: #cbd5e1;
        white-space: pre-wrap; overflow-wrap: anywhere; max-height: 300px; overflow: auto;
    }
    .ollama-portal .plan-box {
        background-color: #0f172a; border: 1px solid #334155;
        border-radius: 8px; padding: 14px; margin-bottom: 16px;
        font-size: 0.9rem; color: #cbd5e1; line-height: 1.6;
    }
    .ollama-portal .plan-box h3 { color: #38bdf8; margin-bottom: 8px; font-size: 1rem; }
    .ollama-portal .plan-box ul { margin-left: 20px; }
    .ollama-portal .plan-box code { color: #a5f3fc; font-family: monospace; font-size: 0.85rem; }
    .ollama-portal .change-card {
        border: 1px solid #334155; border-radius: 8px;
        background-color: #0f172a; padding: 14px; margin-bottom: 12px;
    }
    .ollama-portal .change-card.has-error { border-color: #7f1d1d; }
    .ollama-portal .change-head {
        display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;
    }
    .ollama-portal .change-head input[type="checkbox"] {
        width: 18px; height: 18px; accent-color: #38bdf8; cursor: pointer;
    }
    .ollama-portal .change-path {
        font-family: monospace; font-size: 0.9rem; color: #a5f3fc; word-break: break-all;
    }
    .ollama-portal .badge {
        font-size: 0.7rem; font-weight: 700; padding: 2px 8px; border-radius: 4px;
        text-transform: uppercase; letter-spacing: 0.05em;
    }
    .ollama-portal .badge.modify { background-color: #1e40af; color: #dbeafe; }
    .ollama-portal .badge.create { background-color: #15803d; color: #dcfce7; }
    .ollama-portal .badge.error  { background-color: #7f1d1d; color: #fee2e2; }
    .ollama-portal .size-delta   { font-size: 0.75rem; color: #94a3b8; margin-left: auto; }
    .ollama-portal .reasoning    { font-size: 0.85rem; color: #cbd5e1; margin: 6px 0; }
    .ollama-portal .reasoning em { color: #fbbf24; font-style: normal; font-weight: 600; }
    .ollama-portal .change-error-msg { color: #fca5a5; font-family: monospace; font-size: 0.85rem; }
    .ollama-portal .toggle-details {
        background: none; border: none; color: #38bdf8; cursor: pointer;
        font-size: 0.8rem; padding: 0; margin-top: 4px; text-decoration: underline;
    }
    .ollama-portal .diff-view {
        display: none; margin-top: 10px; background-color: #090d16;
        border: 1px solid #334155; border-radius: 6px; max-height: 400px;
        overflow: auto; padding: 10px; font-family: monospace;
        font-size: 0.78rem; line-height: 1.4;
    }
    .ollama-portal .diff-line-add    { color: #86efac; white-space: pre-wrap; }
    .ollama-portal .diff-line-remove { color: #fca5a5; white-space: pre-wrap; text-decoration: line-through; }
    .ollama-portal .diff-line-ctx    { color: #64748b; white-space: pre-wrap; }
    .ollama-portal .progress-list { font-family: monospace; font-size: 0.8rem; color: #94a3b8; }
    .ollama-portal .progress-list .step::before { content: "▸ "; color: #38bdf8; }
    .ollama-portal .progress-list .step.done::before  { content: "✓ "; color: #34d399; }
    .ollama-portal .progress-list .step.error::before { content: "✗ "; color: #f87171; }
</style>

<div class="ollama-portal">
    <h1>CfCbazar AI Assistant</h1>
    <div class="security-badge">Beam model · Admin-only · Site tools available with approval</div>
    <section class="unified-chat" aria-label="CfCbazar AI chat">
        <div class="chat-toolbar">
            <div><strong>Chat</strong><span class="chat-subtitle">Ask questions, inspect the site, debug PHP, improve SEO, or request site changes.</span></div>
            <div class="chat-toolbar-actions"><span class="model-pill">beam</span><button type="button" id="clearChatBtn" class="copy-btn">New chat</button></div>
        </div>
        <div id="chatMessages" class="chat-messages" aria-live="polite">
            <div class="chat-welcome"><h2>What would you like to do?</h2><p>Ask anything — coding, Docker, PHP, debugging, product ideas, or site work. I can inspect permitted site files and prepare changes; writes always need your approval.</p><div class="chat-examples"><button type="button" data-prompt="Inspect the homepage and identify SEO problems.">Audit homepage SEO</button><button type="button" data-prompt="Find PHP files that include reusable.php incorrectly.">Find PHP issues</button><button type="button" data-prompt="Review the DIY section structure and suggest improvements.">Review site structure</button><button type="button" data-prompt="Read diy/index.php and explain how its links are generated.">Inspect a page</button></div></div>
        </div>
        <div id="chatStatus" class="chat-status" hidden></div>
        <form id="chatForm" class="chat-composer">
            <textarea id="chatInput" rows="3" maxlength="20000" placeholder="Message CfCbazar AI… (Enter to send, Shift+Enter for a new line)" required></textarea>
            <div class="composer-bottom"><span>Beam can use site tools. Changes require approval.</span><button type="submit" id="chatSendBtn" class="primary">Send</button></div>
        </form>
        <details class="chat-settings"><summary>Assistant settings</summary><div class="settings-content"><label><input id="chatToolsEnabled" type="checkbox"> Allow site access (read files and propose changes)</label><small>Model: beam. Read-only site tools can run automatically. Every file or directory modification requires your approval. Leave this off for ordinary questions. Enable only when you need live file inspection or edits.</small></div></details>
    </section>
</div>
<style>
.ollama-portal .tabs,.ollama-portal .tab-panel{display:none!important}
.unified-chat{max-width:1050px;margin:18px auto;background:#0f172a;border:1px solid #334155;border-radius:16px;overflow:hidden;color:#e2e8f0}
.chat-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;border-bottom:1px solid #334155;background:#111c30}
.chat-subtitle{display:block;color:#94a3b8;font-size:.82rem;margin-top:4px}.chat-toolbar-actions{display:flex;align-items:center;gap:10px}.model-pill{font-size:.75rem;padding:5px 10px;border-radius:999px;background:#123047;color:#7dd3fc}
.chat-messages{padding:20px;min-height:380px;max-height:65vh;overflow-y:auto;display:flex;flex-direction:column;gap:16px}
.chat-welcome{margin:auto;max-width:650px;text-align:center;color:#cbd5e1}.chat-welcome h2{font-size:1.3rem;color:#f8fafc}.chat-examples{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin-top:18px}.chat-examples button{background:#1e293b;border:1px solid #475569;color:#cbd5e1;padding:9px 12px;border-radius:10px;cursor:pointer}
.chat-message{max-width:90%;padding:13px 15px;border-radius:14px;line-height:1.55;overflow-wrap:anywhere}.chat-message.user{align-self:flex-end;background:#164e63;color:#ecfeff}.chat-message.assistant{align-self:flex-start;background:#1e293b;color:#e2e8f0}.chat-message .message-role{font-size:.7rem;text-transform:uppercase;letter-spacing:.06em;color:#94a3b8;margin-bottom:6px}.chat-message pre{white-space:pre-wrap;overflow:auto;background:#0b1220;padding:10px;border-radius:8px}.chat-message code{font-family:monospace}.chat-message p:first-child{margin-top:0}.chat-message p:last-child{margin-bottom:0}
.chat-approval{margin-top:12px;padding:12px;border:1px solid #f59e0b;border-radius:10px;background:#422006;color:#fef3c7}.chat-approval pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#291604;padding:8px;border-radius:6px}.chat-approval button{margin:8px 8px 0 0;padding:8px 12px;border-radius:8px;border:0;cursor:pointer}.chat-approve{background:#16a34a;color:white}.chat-cancel{background:#475569;color:white}
.chat-composer{padding:14px;border-top:1px solid #334155;background:#111c30}.chat-composer textarea{width:100%;resize:vertical;min-height:76px;max-height:240px;background:#0b1220;color:#f8fafc;border:1px solid #475569;border-radius:10px;padding:12px;font:inherit;box-sizing:border-box}.composer-bottom{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:10px}.composer-bottom span,.settings-content small{font-size:.75rem;color:#94a3b8}.chat-status{padding:8px 18px;color:#7dd3fc;font-size:.82rem}.chat-settings{padding:10px 18px;border-top:1px solid #334155;color:#94a3b8;font-size:.82rem}.settings-content{padding:12px 0;display:grid;gap:8px}.chat-settings summary{cursor:pointer}.chat-settings input{max-width:240px}
@media(max-width:640px){.chat-toolbar{align-items:flex-start}.chat-messages{padding:12px;min-height:330px}.chat-message{max-width:96%}.composer-bottom{align-items:flex-end}.composer-bottom span{max-width:65%}}
</style>
<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.2.6/dist/purify.min.js"></script>
<script>
"use strict";
const AI_CSRF_TOKEN = <?php echo json_encode($AI_CSRF_TOKEN, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const chatMessagesEl=document.getElementById('chatMessages');
const chatForm=document.getElementById('chatForm');
const chatInput=document.getElementById('chatInput');
const chatSendBtn=document.getElementById('chatSendBtn');
const chatStatus=document.getElementById('chatStatus');
let conversation=[];
let busy=false;
let waitingApproval=false;
const chatToolsEnabled=document.getElementById('chatToolsEnabled');
function scrollChat(){chatMessagesEl.scrollTop=chatMessagesEl.scrollHeight;}
function addMessage(role,content){
 const welcome=chatMessagesEl.querySelector('.chat-welcome');if(welcome)welcome.remove();
 const wrap=document.createElement('article');wrap.className='chat-message '+role;
 const label=document.createElement('div');label.className='message-role';label.textContent=role==='user'?'You':'CfCbazar AI';wrap.appendChild(label);
 const body=document.createElement('div');body.className='message-content';
 // Text is rendered as text, not executable HTML. Preserve code and line breaks safely.
 if(window.marked&&window.DOMPurify){body.innerHTML=window.DOMPurify.sanitize(window.marked.parse(content));}else{body.textContent=content;body.style.whiteSpace='pre-wrap';}wrap.appendChild(body);chatMessagesEl.appendChild(wrap);scrollChat();return wrap;
}
function setStatus(text){chatStatus.hidden=!text;chatStatus.textContent=text||'';}
async function sendUnified(payload){
 const res=await fetch('?api=unified',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-Token':AI_CSRF_TOKEN},body:JSON.stringify({...payload,tools_enabled:chatToolsEnabled.checked})});
 let data;try{data=await res.json();}catch{throw new Error('The server returned an invalid response (HTTP '+res.status+').');}
 if(!res.ok||data.ok===false||data.error)throw new Error(data.error?.message||data.error||'Request failed ('+res.status+').');return data;
}
function showApproval(data,card){
 const box=document.createElement('div');box.className='chat-approval';
 const title=document.createElement('strong');title.textContent='Administrator approval required';box.appendChild(title);
 const p=document.createElement('p');p.textContent=data.message||'Review this proposed operation before execution.';box.appendChild(p);
 const pre=document.createElement('pre');pre.textContent=JSON.stringify({tool:data.tool,arguments:data.arguments},null,2);box.appendChild(pre);
 const approve=document.createElement('button');approve.className='chat-approve';approve.type='button';approve.textContent='Approve and execute';
 const cancel=document.createElement('button');cancel.className='chat-cancel';cancel.type='button';cancel.textContent='Cancel';
 approve.addEventListener('click',async()=>{approve.disabled=true;cancel.disabled=true;setStatus('Executing approved operation…');try{const result=await sendUnified({model:'beam',messages:conversation,approve_token:data.approval_token});box.remove();if(result.approval_required){const nextCard=addMessage('assistant','Another operation needs your approval.');showApproval(result,nextCard);setStatus('Waiting for administrator approval.');return;}const answer=String(result.message||'Operation completed.');addMessage('assistant',answer);conversation.push({role:'assistant',content:answer});waitingApproval=false;chatSendBtn.disabled=false;chatInput.disabled=false;setStatus('');}catch(e){approve.disabled=false;cancel.disabled=false;setStatus(e.message);}});
 cancel.addEventListener('click',()=>{box.remove();waitingApproval=false;chatSendBtn.disabled=false;chatInput.disabled=false;setStatus('Approval cancelled. No change was made.');chatInput.focus();});
 box.append(approve,cancel);card.appendChild(box);scrollChat();
}
async function submitMessage(text){
 if(busy||waitingApproval||!text.trim())return;busy=true;chatSendBtn.disabled=true;chatInput.disabled=true;
 const userText=text.trim();addMessage('user',userText);conversation.push({role:'user',content:userText});
 setStatus('Beam is thinking…');
 try{
  const data=await sendUnified({model:'beam',messages:conversation});
  if(data.approval_required){waitingApproval=true;const card=addMessage('assistant','I prepared a site operation that needs your approval.');showApproval(data,card);setStatus('Waiting for administrator approval.');}
  else{const answer=String(data.message||'').trim()||'No text came back from the model. Try again or rephrase.';addMessage('assistant',answer);conversation.push({role:'assistant',content:answer});setStatus(data.tool_limit_reached?'Finished (tool-call limit reached).':'');}
 }catch(e){addMessage('assistant','Request failed: '+e.message+(String(e.message).includes('empty response')?' Try again — the model sometimes returns a blank reply under load.':''));setStatus('');}
 finally{busy=false;chatSendBtn.disabled=waitingApproval;chatInput.disabled=waitingApproval; if(!waitingApproval)chatInput.focus();}
}
chatForm.addEventListener('submit',e=>{e.preventDefault();const value=chatInput.value;chatInput.value='';submitMessage(value);});
chatInput.addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();chatForm.requestSubmit();}});
document.querySelectorAll('.chat-examples button').forEach(b=>b.addEventListener('click',()=>{chatInput.value=b.dataset.prompt||'';chatInput.focus();}));
document.getElementById('clearChatBtn').addEventListener('click',()=>{if(busy||waitingApproval)return;conversation=[];chatMessagesEl.innerHTML='<div class="chat-welcome"><h2>What would you like to do?</h2><p>Ask anything — coding, Docker, PHP, debugging, product ideas, or site work. I can inspect permitted site files and prepare changes; writes always need your approval.</p></div>';setStatus('New conversation started.');});
</script>
</main>
<?php

cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/ai/index.php",
    "Source Code"
);
include_footer();
close_database();
?>
