<?php
// /diy/search/state.php
declare(strict_types=1);

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/model.php';

$statePath = __DIR__ . '/state.json';
$action    = $_POST['action'] ?? $_GET['action'] ?? 'tick';

$model = model_load();
$state = file_exists($statePath)
    ? (json_decode((string)file_get_contents($statePath), true) ?: null)
    : null;

// Default / upgrade state
if (!is_array($state) || (int)($state['version'] ?? 0) < 3) {
    $state = [
        'input'       => array_fill(0, SEQ_LEN, 0),
        'proposal'    => array_fill(0, SEQ_LEN, 0),
        'user_output' => array_fill(0, SEQ_LEN, 0),
        'created_at'  => time(),
        'corrected'   => false,
        'version'     => 3,
    ];
}

function random_id(): int {
    return random_int(0, VOCAB_SIZE - 1);
}

if ($action === 'tick' && (time() - ($state['created_at'] ?? 0)) >= 30) {
    $input = [];
    for ($i = 0; $i < SEQ_LEN; $i++) $input[] = random_id();
    $proposal = model_predict($model, $input);

    $state = [
        'input'       => $input,
        'proposal'    => $proposal,
        'user_output' => $proposal,
        'created_at'  => time(),
        'corrected'   => false,
        'version'     => 3,
    ];
    file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

if ($action === 'force_new') {
    $input = [];
    for ($i = 0; $i < SEQ_LEN; $i++) $input[] = random_id();
    $proposal = model_predict($model, $input);

    $state = [
        'input'       => $input,
        'proposal'    => $proposal,
        'user_output' => $proposal,
        'created_at'  => time(),
        'corrected'   => false,
        'version'     => 3,
    ];
    file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

if ($action === 'correct') {
    $userOutput = [];
    for ($i = 0; $i < SEQ_LEN; $i++) {
        $raw = $_POST["out$i"] ?? ($state['user_output'][$i] ?? 0);
        $userOutput[] = clamp_id((int)$raw);
    }

    $state['user_output'] = $userOutput;
    $state['corrected']   = true;

    $dataPath = __DIR__ . '/training_data.jsonl';
    $row = json_encode([
        'input'  => $state['input'],
        'output' => $userOutput,
        'at'     => date('c'),
        'source' => 'state',
    ], JSON_UNESCAPED_SLASHES);
    file_put_contents($dataPath, $row . "\n", FILE_APPEND | LOCK_EX);
    file_put_contents($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $trained = model_train_from_log($dataPath, 1);

    echo json_encode([
        'ok'          => true,
        'state'       => $state,
        'train_stats' => $trained,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode(['ok' => true, 'state' => $state], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
