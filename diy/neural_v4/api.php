<?php
/**
 * Neural API — variable-length token sequences (1..MAX_SEQ).
 *
 * GET  ?action=ping|stats
 * POST ?action=predict  {"input":[ids...], "out_len":N?}
 * POST ?action=learn    {"pairs":[{input,output},...], "epochs":N?}
 *                       or {"input":[...],"output":[...]}
 * POST ?action=retrain  {"epochs":N?}
 * POST ?action=reset    {"wipe_data":true?}
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
ini_set('memory_limit', '256M');
set_time_limit(120);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require __DIR__ . '/model.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

$body = [];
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
}

/** Validate 1..MAX_SEQ integer IDs. */
function api_validate_ids(array $arr, ?string &$err = null): bool {
    $n = count($arr);
    if ($n < 1 || $n > MAX_SEQ) {
        $err = "must have 1.." . MAX_SEQ . " integers (got {$n})";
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

// ping
if ($action === 'ping') {
    $modelOk = is_file(MODEL_PATH) && filesize(MODEL_PATH) > 10;
    $trained = false;
    if ($modelOk) {
        $m = json_decode((string)file_get_contents(MODEL_PATH), true);
        $trained = is_array($m) && !empty($m['trained_at']);
    }
    $pairs = is_file(__DIR__ . '/training_data.jsonl')
        ? count(file(__DIR__ . '/training_data.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
        : 0;
    echo json_encode([
        'ok' => true, 'model' => $modelOk, 'trained' => $trained, 'pairs' => $pairs,
        'max_seq' => MAX_SEQ, 'vocab' => VOCAB_SIZE,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// predict
if ($action === 'predict' && $method === 'POST') {
    $input = $body['input'] ?? null;
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'input must be an array of 1..' . MAX_SEQ . ' integers']);
        exit;
    }
    $err = null;
    if (!api_validate_ids($input, $err)) {
        http_response_code(400);
        echo json_encode(['error' => 'input: ' . $err]);
        exit;
    }
    $outLen = isset($body['out_len']) ? (int)$body['out_len'] : count($input);
    $m    = model_load();
    $pred = model_predict($m, array_map('intval', $input), $outLen);
    echo json_encode([
        'ok'        => true,
        'input'     => array_map('intval', $input),
        'predicted' => $pred,
        'out_len'   => count($pred),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// learn
if ($action === 'learn' && $method === 'POST') {
    $pairs = $body['pairs'] ?? null;
    if ($pairs === null && isset($body['input'], $body['output'])) {
        $pairs = [['input' => $body['input'], 'output' => $body['output']]];
    }
    if (!is_array($pairs) || empty($pairs)) {
        http_response_code(400);
        echo json_encode(['error' => 'Provide pairs:[{input,output},...] or input+output']);
        exit;
    }
    $valid = [];
    foreach ($pairs as $p) {
        if (!is_array($p) || !isset($p['input'], $p['output'])) continue;
        $e1 = $e2 = null;
        if (!api_validate_ids($p['input'], $e1)) continue;
        if (!api_validate_ids($p['output'], $e2)) continue;
        $valid[] = $p;
    }
    if (empty($valid)) {
        http_response_code(400);
        echo json_encode(['error' => 'No valid pairs (each input/output: 1..' . MAX_SEQ . ' ints)']);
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
    echo json_encode(['ok' => true, 'added' => $added, 'train' => $stats], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// retrain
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

// reset
if ($action === 'reset' && $method === 'POST') {
    @unlink(MODEL_PATH);
    @unlink(MODEL_PATH . '.tmp');
    $wipe = !empty($body['wipe_data']);
    if ($wipe) @unlink(__DIR__ . '/training_data.jsonl');
    echo json_encode([
        'ok'         => true,
        'model_gone' => !is_file(MODEL_PATH),
        'data_gone'  => $wipe ? !is_file(__DIR__ . '/training_data.jsonl') : false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// stats
if ($action === 'stats') {
    $rows = is_file(__DIR__ . '/training_data.jsonl')
        ? count(file(__DIR__ . '/training_data.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
        : 0;
    $model = (is_file(MODEL_PATH) && filesize(MODEL_PATH) > 10)
        ? json_decode((string)file_get_contents(MODEL_PATH), true) : null;
    echo json_encode([
        'ok'            => true,
        'training_rows' => $rows,
        'epochs_total'  => is_array($model) ? ($model['epochs'] ?? 0) : 0,
        'trained_at'    => is_array($model) ? ($model['trained_at'] ?? null) : null,
        'model_exists'  => is_array($model),
        'max_seq'       => MAX_SEQ,
        'vocab_size'    => VOCAB_SIZE,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Unknown action. Use: ping, predict, learn, retrain, reset, stats']);
