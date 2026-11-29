<?php
/**
 * CfCbazar 8-Bit MCU Intelligence — Browser Loop Trainer
 * File path: /diy/admin_b8/trainer.php
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$projectRoot  = dirname(__DIR__, 2);
$reusablePath = $projectRoot . '/includes/reusable.php';
$settingsPath = $projectRoot . '/includes/settings_global.php';

if (!is_file($reusablePath)) {
    http_response_code(500);
    die('Error: /includes/reusable.php library missing.');
}

require_once $reusablePath;
if (is_file($settingsPath)) {
    require_once $settingsPath;
}

if (function_exists('enforce_https') && function_exists('checkSystemFlags') && function_exists('bootstrap')) {
    $NEED_SESSION = true;
    $NEED_LOGIN   = true;
    $NEED_ADMIN   = true;
    $NEED_CART    = false;
    $IS_FRONTEND  = false;
    $IS_BACKEND   = true;

    enforce_https();
    checkSystemFlags();
    if (bootstrap() !== 0) {
        exit(1);
    }
}

$defaultApiUrl = 'https://cfcbazar.cloud-ip.cc/diy/admin_b8/api.php';
$defaultApiKey = $APIMANAGEMENT ?? (defined('APIMANAGEMENT') ? APIMANAGEMENT : '');

$defaultSamples = [
    ['inputs' => '00000000', 'lcd' => ['SYSTEM READY', 'STATUS: OK']],
    ['inputs' => '00000001', 'lcd' => ['HELLO', 'NODE READY']],
    ['inputs' => '00000010', 'lcd' => ['LIGHT ON', 'RELAY 1: 1']],
    ['inputs' => '00000011', 'lcd' => ['LIGHT OFF', 'RELAY 1: 0']],
    ['inputs' => '00000100', 'lcd' => ['TEMP NORMAL', 'SENSOR OK']],
    ['inputs' => '00000101', 'lcd' => ['WARNING', 'CHECK INPUT']],
];

function b8_trainer_post(string $url, array $payload, string $apiKey = ''): array
{
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'User-Agent: CfCbazar-8Bit-TrainerUI',
    ];
    if ($apiKey !== '') {
        $headers[] = 'X-API-Key: ' . $apiKey;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ]);

    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'status' => 0, 'error' => $err ?: 'cURL error', 'data' => null];
    }

    $decoded = json_decode($raw, true);
    return [
        'ok'     => $status >= 200 && $status < 300 && is_array($decoded) && (($decoded['success'] ?? true) !== false),
        'status' => $status,
        'error'  => is_array($decoded) ? ($decoded['error'] ?? null) : null,
        'data'   => is_array($decoded) ? $decoded : $raw,
    ];
}

$apiUrl = trim((string)($_POST['api_url'] ?? $defaultApiUrl));
if ($apiUrl === '') {
    $apiUrl = $defaultApiUrl;
}
$apiKey = trim((string)($_POST['api_key'] ?? $defaultApiKey));
$epochs = max(1, min(25, (int)($_POST['epochs'] ?? 1)));

$logs = [];
$trainedCount = 0;
$errorCount = 0;
$didRun = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') && (($_POST['run_train'] ?? '') === '1');

if ($didRun) {
    for ($epoch = 1; $epoch <= $epochs; $epoch++) {
        $logs[] = "=== Epoch {$epoch}/{$epochs} ===";
        foreach ($defaultSamples as $sample) {
            $res = b8_trainer_post($apiUrl, [
                'action' => 'learn',
                'inputs' => $sample['inputs'],
                'lcd'    => $sample['lcd'],
            ], $apiKey);

            if ($res['ok']) {
                $trainedCount++;
                $logs[] = "[OK] {$sample['inputs']} -> {$sample['lcd'][0]} / {$sample['lcd'][1]}";
            } else {
                $errorCount++;
                $msg = $res['error'] ?? ('HTTP ' . $res['status']);
                $logs[] = "[ERR] {$sample['inputs']} -> {$msg}";
            }
        }
    }

    $statsRes = b8_trainer_post($apiUrl, ['action' => 'stats'], $apiKey);
    $logs[] = '';
    $logs[] = '=== Stats ===';
    $logs[] = is_array($statsRes['data'])
        ? json_encode($statsRes['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        : (string)$statsRes['data'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>8-Bit Model Trainer — CfCbazar</title>
<style>
  body {
    margin: 0;
    padding: 2rem 1rem;
    font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
    background: #0f172a;
    color: #f8fafc;
  }
  .box {
    max-width: 760px;
    margin: 0 auto;
    background: #1e293b;
    border: 1px solid #334155;
    border-radius: 14px;
    padding: 1.5rem;
  }
  h1 { margin: 0 0 0.4rem; font-size: 1.35rem; }
  .sub { color: #94a3b8; font-size: 0.9rem; margin-bottom: 1.25rem; }
  .row {
    display: grid;
    grid-template-columns: 2fr 1fr 0.7fr;
    gap: 0.75rem;
    margin-bottom: 1rem;
  }
  @media (max-width: 640px) {
    .row { grid-template-columns: 1fr; }
  }
  label { display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 0.3rem; }
  input {
    width: 100%;
    padding: 0.55rem 0.7rem;
    border-radius: 8px;
    border: 1px solid #334155;
    background: #0b1220;
    color: #f8fafc;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    box-sizing: border-box;
  }
  button {
    padding: 0.7rem 1.3rem;
    border: 0;
    border-radius: 9px;
    background: #38bdf8;
    color: #062033;
    font-weight: 700;
    font-size: 0.95rem;
    cursor: pointer;
  }
  .banner {
    margin-top: 1rem;
    padding: 0.75rem 1rem;
    border-radius: 9px;
    font-size: 0.9rem;
  }
  .ok { background: rgba(34, 197, 94, 0.15); border: 1px solid rgba(34, 197, 94, 0.4); color: #bbf7d0; }
  .err { background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #fecaca; }
  pre {
    margin-top: 1rem;
    background: #0b1220;
    border: 1px solid #334155;
    border-radius: 10px;
    padding: 0.9rem;
    font-size: 0.82rem;
    line-height: 1.45;
    overflow-x: auto;
    white-space: pre-wrap;
  }
</style>
</head>
<body>
<div class="box">
  <h1>8-Bit Model Trainer</h1>
  <div class="sub">Press the button to loop through test 8-bit states and train via <code>api.php</code>.</div>

  <form method="post">
    <div class="row">
      <div>
        <label for="api_url">API Endpoint</label>
        <input id="api_url" name="api_url" type="text" value="<?= htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div>
        <label for="api_key">API Key (optional)</label>
        <input id="api_key" name="api_key" type="password" value="<?= htmlspecialchars($apiKey, ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div>
        <label for="epochs">Epochs</label>
        <input id="epochs" name="epochs" type="number" min="1" max="25" value="<?= (int)$epochs ?>">
      </div>
    </div>
    <button type="submit" name="run_train" value="1">Train Model</button>
  </form>

  <?php if ($didRun): ?>
    <div class="banner <?= $errorCount === 0 ? 'ok' : 'err' ?>">
      Trained <?= (int)$trainedCount ?> sample step(s) with <?= (int)$errorCount ?> error(s).
    </div>
    <pre><?= htmlspecialchars(implode("\n", $logs), ENT_QUOTES, 'UTF-8') ?></pre>
  <?php endif; ?>
</div>
</body>
</html>
