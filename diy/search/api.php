<?php
// /diy/search/api.php
declare(strict_types=1);

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);
ini_set('memory_limit', '256M');
set_time_limit(120);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/model.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'POST') {
    $ctype = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($ctype === 'application/json') {
        $raw  = file_get_contents('php://input');
        $body = json_decode($raw === false ? '' : $raw, true);
        if (!is_array($body)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON body.']);
            exit;
        }
    } else {
        $body = $_POST;
    }
} else {
    $body = [];
}

function api_validate_int64(array $arr, ?string &$err = null): bool {
    if (count($arr) !== SEQ_LEN) {
        $err = 'must have ' . SEQ_LEN . ' integers (got ' . count($arr) . ')';
        return false;
    }
    foreach ($arr as $v) {
        if (is_int($v)) continue;
        if (is_float($v) && floor($v) === $v) continue;
        $err = 'every element must be an integer';
        return false;
    }
    return true;
}

function api_append_training(array $pairs): int {
    $path  = __DIR__ . '/training_data.jsonl';
    $lines = '';
    $count = 0;
    foreach ($pairs as $p) {
        $lines .= json_encode([
            'input'  => array_map('intval', $p['input']),
            'output' => array_map('intval', $p['output']),
            'at'     => $p['at'] ?? date('c'),
            'source' => $p['source'] ?? 'api',
        ], JSON_UNESCAPED_SLASHES) . "\n";
        $count++;
    }
    file_put_contents($path, $lines, FILE_APPEND | LOCK_EX);
    return $count;
}

// GET ?action=ping
if ($action === 'ping') {
    echo json_encode([
        'ok'      => true,
        'model'   => is_file(MODEL_PATH) && filesize(MODEL_PATH) > 10,
        'trained' => (function () {
            if (!is_file(MODEL_PATH) || filesize(MODEL_PATH) < 10) return false;
            $m = json_decode((string)file_get_contents(MODEL_PATH), true);
            return is_array($m) && !empty($m['trained_at']);
        })(),
        'pairs'   => is_file(__DIR__ . '/training_data.jsonl')
            ? count(file(__DIR__ . '/training_data.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
            : 0,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// POST ?action=predict
if ($action === 'predict' && $method === 'POST') {
    $input = $body['input'] ?? null;
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'input must be an array of ' . SEQ_LEN . ' integers']);
        exit;
    }
    $err = null;
    if (!api_validate_int64($input, $err)) {
        http_response_code(400);
        echo json_encode(['error' => 'input: ' . $err]);
        exit;
    }
    $m    = model_load();
    $pred = model_predict($m, array_map('intval', $input));
    echo json_encode([
        'ok'        => true,
        'input'     => array_map('intval', $input),
        'predicted' => $pred,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// POST ?action=learn
if ($action === 'learn' && $method === 'POST') {
    $pairs = $body['pairs'] ?? null;
    if ($pairs === null && isset($body['input'], $body['output'])) {
        $pairs = [['input' => $body['input'], 'output' => $body['output']]];
    }
    if (!is_array($pairs) || empty($pairs)) {
        http_response_code(400);
        echo json_encode(['error' => 'Provide "pairs": [{input,output}, …] or a single input/output']);
        exit;
    }

    $valid = [];
    foreach ($pairs as $p) {
        if (!is_array($p) || !isset($p['input'], $p['output'])) continue;
        $e1 = null; $e2 = null;
        if (!api_validate_int64($p['input'],  $e1)) continue;
        if (!api_validate_int64($p['output'], $e2)) continue;
        $valid[] = $p;
    }
    if (empty($valid)) {
        http_response_code(400);
        echo json_encode(['error' => 'No valid pairs. Each must have input:' . SEQ_LEN . ' and output:' . SEQ_LEN . ' integers.']);
        exit;
    }

    $added  = api_append_training($valid);
    $epochs = isset($body['epochs']) ? max(1, min(5, (int)$body['epochs'])) : 1;
    $lr     = isset($body['lr']) ? max(0.001, min(0.5, (float)$body['lr'])) : null;

    try {
        $stats = model_train_from_log(__DIR__ . '/training_data.jsonl', $epochs, $lr);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => 'train failed: ' . $e->getMessage()]);
        exit;
    }

    echo json_encode([
        'ok'    => true,
        'added' => $added,
        'train' => $stats,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// POST ?action=retrain
if ($action === 'retrain' && $method === 'POST') {
    $epochs = isset($body['epochs']) ? max(1, min(5, (int)$body['epochs'])) : 1;
    $lr     = isset($body['lr']) ? max(0.001, min(0.5, (float)$body['lr'])) : null;
    try {
        $stats = model_train_from_log(__DIR__ . '/training_data.jsonl', $epochs, $lr);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['error' => 'train failed: ' . $e->getMessage()]);
        exit;
    }
    echo json_encode(['ok' => true, 'train' => $stats], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// POST ?action=reset
if ($action === 'reset' && $method === 'POST') {
    @unlink(MODEL_PATH);
    @unlink(MODEL_PATH . '.tmp');
    $alsoData = !empty($body['wipe_data']);
    if ($alsoData) @unlink(__DIR__ . '/training_data.jsonl');
    echo json_encode([
        'ok'         => true,
        'model_gone' => !is_file(MODEL_PATH),
        'data_gone'  => $alsoData ? !is_file(__DIR__ . '/training_data.jsonl') : false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// GET ?action=stats
if ($action === 'stats') {
    $dataCount = is_file(__DIR__ . '/training_data.jsonl')
        ? count(file(__DIR__ . '/training_data.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
        : 0;
    $model = (is_file(MODEL_PATH) && filesize(MODEL_PATH) > 10)
        ? json_decode((string)file_get_contents(MODEL_PATH), true)
        : null;

    echo json_encode([
        'ok'            => true,
        'training_rows' => $dataCount,
        'epochs_total'  => is_array($model) ? ($model['epochs'] ?? 0) : 0,
        'trained_at'    => is_array($model) ? ($model['trained_at'] ?? null) : null,
        'model_exists'  => is_array($model),
        'seq_len'       => SEQ_LEN,
        'vocab_size'    => VOCAB_SIZE,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Unknown action. Use: ping, predict, learn, retrain, reset, stats']);
