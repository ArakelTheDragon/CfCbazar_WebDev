<?php
/**
 * CfCbazar Neural — Word ↔ int64 Sender + Learner + Retrainer
 * Location: /diy/search/index.php  (or admin_neural)
 *
 * data.json: {"0":"the","1":"of",...}  — 10 000 most-common words
 * Each word maps 1:1 to a signed int64 key.
 */
declare(strict_types=1);

$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

const API_BASE     = 'https://cfcbazar.42web.io/diy/search/api.php';
const API_SEND     = API_BASE . '?action=predict';
const API_LEARN    = API_BASE . '?action=learn';
const API_RETRAIN  = API_BASE . '?action=retrain';
const MAX_WORDS    = 16;
const PAD_VALUE    = 0;                 // padding int64 (usually "the")
const DATA_FILE    = __DIR__ . '/data.json';
const DEFAULT_EPOCHS = 20;

/* ------------------------------------------------------------------------ */
/* Load data.json  (any number of int64 → word entries)                     */
/* ------------------------------------------------------------------------ */
function loadWordList(string $path, ?string &$err = null): ?array
{
    if (!is_file($path)) {
        $err = 'data.json not found at: ' . $path;
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        $err = 'Could not read data.json — check permissions.';
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        $err = 'data.json is not valid JSON: ' . json_last_error_msg();
        return null;
    }

    $list = [];
    foreach ($decoded as $k => $v) {
        if (!is_string($v) && !is_numeric($v)) continue;
        $kInt = is_int($k) ? $k : (int)$k;   // keys may arrive as strings
        $list[] = ['id' => $kInt, 'word' => strtolower((string)$v)];
    }
    if (count($list) < 1) {
        $err = 'data.json contains no usable entries.';
        return null;
    }
    // optional uniqueness check
    $words = array_column($list, 'word');
    if (count($words) !== count(array_unique($words))) {
        $err = 'data.json contains duplicate words.';
        return null;
    }
    usort($list, static fn($a, $b) => $a['id'] <=> $b['id']);
    return $list;
}

$loadErr      = null;
$WORD_LIST    = loadWordList(DATA_FILE, $loadErr);
$WORD_TO_ID   = [];
$ID_TO_WORD   = [];
$dataMtime    = null;

if ($WORD_LIST !== null) {
    foreach ($WORD_LIST as $row) {
        $WORD_TO_ID[$row['word']] = $row['id'];
        $ID_TO_WORD[$row['id']]   = $row['word'];
    }
    $dataMtime = @filemtime(DATA_FILE) ?: null;
}

/* ------------------------------------------------------------------------ */
/* Helpers                                                                   */
/* ------------------------------------------------------------------------ */
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function parseWords(string $raw): array {
    $parts = preg_split('/[\s,;]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
    return array_map(static fn($w) => strtolower(trim((string)$w)), $parts ?: []);
}

function humanize(string $body): string {
    $decoded = json_decode($body, true);
    if ($decoded !== null) {
        return (string)json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    if (preg_match('//u', $body) !== 1) return 'HEX: ' . bin2hex($body);
    return $body;
}

function postJson(string $url, array $payload, ?int &$code = null, ?string &$curlErr = null)
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 300,
    ]);
    $resp    = curl_exec($ch);
    $code    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch) ?: '';
    curl_close($ch);
    return $resp;
}

function normalizeInt64Length(array $values): array {
    $values = array_slice(array_map('intval', $values), 0, MAX_WORDS);
    while (count($values) < MAX_WORDS) $values[] = PAD_VALUE;
    return $values;
}

function int64ToDisplay(int $v, array $idToWord): string {
    return $idToWord[$v] ?? ('[' . $v . ']');
}

function int64sToWords(array $int64s, array $idToWord): string {
    return implode(' ', array_map(fn($v) => int64ToDisplay((int)$v, $idToWord), $int64s));
}

function parseOutputToInt64(string $raw, array $wordToId, ?string &$err = null): ?array {
    $raw = trim($raw);
    if ($raw === '') { $err = 'Output box is empty.'; return null; }

    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $arr = $decoded['predicted'] ?? $decoded['output'] ?? $decoded['target'] ?? null;
        if (is_array($arr) && $arr) return array_map('intval', $arr);
    }

    $tokens = preg_split('/\s+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$tokens) { $err = 'Output box is empty.'; return null; }

    $values = [];
    foreach ($tokens as $i => $tok) {
        $tok = trim($tok);
        if (preg_match('/^\[(-?\d+)\]$/', $tok, $m)) {
            $values[] = (int)$m[1];
            continue;
        }
        if (preg_match('/^-?\d+$/', $tok)) {
            $values[] = (int)$tok;
            continue;
        }
        $w = strtolower($tok);
        if (!isset($wordToId[$w])) {
            $err = 'Unknown token at position ' . ($i + 1) . ': "' . $w
                 . '". Use a word from data.json, a bare integer, or [N].';
            return null;
        }
        $values[] = $wordToId[$w];
    }
    return $values;
}

/* ------------------------------------------------------------------------ */
/* Handle submission                                                         */
/* ------------------------------------------------------------------------ */
$input           = '';
$output          = '';
$epochs          = DEFAULT_EPOCHS;
$error           = $loadErr ?? '';
$successMessage  = '';
$inputMapping    = [];
$predMapping     = [];
$sentPayload     = null;
$learnPayload    = null;
$learnResponse   = null;
$retrainPayload  = null;
$retrainResponse = null;
$rawResponse     = null;
$lastEndpoint    = '';

if ($WORD_LIST !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $input  = (string)($_POST['input']  ?? '');
    $output = (string)($_POST['output'] ?? '');
    $action = (string)($_POST['action'] ?? 'send');
    $epochs = (int)($_POST['epochs'] ?? DEFAULT_EPOCHS);

    if ($action === 'retrain') {
        $lastEndpoint = API_RETRAIN;
        $epochs = max(1, min(999, $epochs));
        $retrainPayload = ['epochs' => $epochs];
        $resp = postJson(API_RETRAIN, $retrainPayload, $code, $curlErr);
        if ($resp === false) {
            $error = 'Could not reach retrain: ' . $curlErr;
        } elseif ($code < 200 || $code >= 300) {
            $error = "Retrain HTTP {$code}:\n" . substr(humanize((string)$resp), 0, 2000);
        } else {
            $successMessage  = "Retraining triggered (epochs={$epochs}).";
            $retrainResponse = humanize((string)$resp);
        }
    } else {
        $words = parseWords($input);
        if (!$words) {
            $error = 'Please enter at least one word.';
        } elseif (count($words) > MAX_WORDS) {
            $error = 'Too many words: ' . count($words) . ' (max ' . MAX_WORDS . ').';
        } else {
            $int64s = [];
            foreach ($words as $i => $w) {
                if (!isset($WORD_TO_ID[$w])) {
                    $error = 'Unknown word at position ' . ($i + 1) . ': "' . e($w) . '".';
                    break;
                }
                $int64s[] = $WORD_TO_ID[$w];
            }
            if ($error === '') {
                foreach ($words as $i => $w) {
                    $inputMapping[] = ['word' => $w, 'int64' => $int64s[$i]];
                }
            }
        }

        if ($error === '') {
            $inputArray = normalizeInt64Length($int64s);
            $wasPadded  = count($int64s) < MAX_WORDS;

            if ($action === 'learn') {
                $lastEndpoint = API_LEARN;
                $parseErr     = null;
                $outputInt64s = parseOutputToInt64($output, $WORD_TO_ID, $parseErr);
                if ($outputInt64s === null) {
                    $error = $parseErr;
                } else {
                    $outputArray  = normalizeInt64Length($outputInt64s);
                    $learnPayload = ['input' => $inputArray, 'output' => $outputArray];
                    $resp = postJson(API_LEARN, $learnPayload, $code, $curlErr);
                    if ($resp === false) {
                        $error = 'Could not reach learn: ' . $curlErr;
                    } elseif ($code < 200 || $code >= 300) {
                        $error = "Learn HTTP {$code}:\n" . substr(humanize((string)$resp), 0, 2000);
                    } else {
                        $successMessage = 'Learning submitted.';
                        $learnResponse  = humanize((string)$resp);
                    }
                }
            } else { // send / predict
                $lastEndpoint = API_SEND;
                $sentPayload  = ['input' => $inputArray];
                $resp = postJson(API_SEND, $sentPayload, $code, $curlErr);
                if ($resp === false) {
                    $error = 'Could not reach API: ' . $curlErr;
                } elseif ($code < 200 || $code >= 300) {
                    $error = "API HTTP {$code}:\n" . substr(humanize((string)$resp), 0, 2000);
                } else {
                    $rawResponse = (string)$resp;
                    $decoded     = json_decode($rawResponse, true);
                    if (is_array($decoded) && isset($decoded['predicted']) && is_array($decoded['predicted'])) {
                        $predInt64s  = normalizeInt64Length($decoded['predicted']);
                        $output      = int64sToWords($predInt64s, $ID_TO_WORD);
                        foreach ($predInt64s as $v) {
                            $predMapping[] = [
                                'int64' => $v,
                                'word'  => int64ToDisplay((int)$v, $ID_TO_WORD),
                            ];
                        }
                        $unknown = count(array_filter($predInt64s, fn($v) => !isset($ID_TO_WORD[$v])));
                        $successMessage = 'Prediction received'
                            . ($wasPadded ? " (padded to " . MAX_WORDS . " with " . PAD_VALUE . ")" : "")
                            . ($unknown ? " — {$unknown} value(s) outside vocabulary shown as [N]" : "")
                            . '. Edit and click Learn to train.';
                    } else {
                        $output = humanize($rawResponse);
                        $successMessage = 'Response received (no predicted array).';
                    }
                }
            }
        }
    }
}

cfc_page_init([
    'url' => '/diy/search/index.php',
    'parent_url' => '/diy/search',
    'title' => 'Neural — Word ↔ int64 Sender',
    'template' => 'Generic',
    'meta_title' => 'Neural — Word ↔ int64 Sender',
    'meta_desc' => 'Send words, learn, and retrain the on-site int64 model.',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
render_header($title, $meta_desc);
?>

<main class="content cfc-embed">
<main class="card">
  <div class="brand">CfCbazar · Neural</div>
  <h1>Word ↔ int64 Sender, Learner &amp; Retrainer</h1>
  <p class="lead">
    Enter 1–<?= MAX_WORDS ?> words from <code class="inline">data.json</code>
    (<?= $WORD_LIST ? count($WORD_LIST) : '…' ?> words).  
    Each word → its int64 id. Shorter inputs are padded with <code class="inline"><?= PAD_VALUE ?></code>.
    Predictions outside the vocabulary appear as <code class="inline">[N]</code>.
  </p>

  <?php if ($WORD_LIST === null): ?>
    <div class="alert alert-error"><strong>Word list unavailable.</strong><br><?= e((string)$error) ?></div>
  <?php endif; ?>

  <form method="post">
    <div class="grid">
      <div>
        <label for="input">Input — up to <?= MAX_WORDS ?> words</label>
        <textarea id="input" name="input" maxlength="800"
          placeholder="e.g. the of and to a in"
          <?= $WORD_LIST === null ? 'disabled' : 'autofocus' ?>><?= e($input) ?></textarea>
        <div class="hint">Case-insensitive. Every word must exist in data.json.</div>
      </div>
      <div>
        <label for="output">Predicted values — editable before Learn</label>
        <textarea id="output" name="output"
          placeholder="Send a prediction first"
          <?= $WORD_LIST === null ? 'disabled' : '' ?>><?= e($output) ?></textarea>
        <div class="hint">Accepts words, bare integers, or <code class="inline">[N]</code>.</div>
      </div>
    </div>

    <div class="actions">
      <button type="submit" name="action" value="send"  <?= $WORD_LIST === null ? 'disabled' : '' ?>>Send to API</button>
      <button type="submit" name="action" value="learn" <?= $WORD_LIST === null ? 'disabled' : '' ?>>Learn from edit</button>
      <div class="epochs-group">
        <label for="epochs">Epochs</label>
        <input type="number" id="epochs" name="epochs" value="<?= (int)$epochs ?>" min="1" max="999"
               <?= $WORD_LIST === null ? 'disabled' : '' ?>>
        <button type="submit" name="action" value="retrain" formnovalidate
                <?= $WORD_LIST === null ? 'disabled' : '' ?>>Retrain</button>
      </div>
    </div>
  </form>

  <?php if ($WORD_LIST !== null && $error !== ''): ?>
    <div class="alert alert-error"><pre style="margin:0;border:0;background:transparent;padding:0;color:inherit;font:inherit;white-space:pre-wrap"><?= e($error) ?></pre></div>
  <?php elseif ($successMessage !== ''): ?>
    <div class="alert alert-ok"><?= e($successMessage) ?><?= $lastEndpoint ? ' — <code class="inline">'.e($lastEndpoint).'</code>' : '' ?></div>
  <?php endif; ?>

  <?php if ($retrainResponse !== null): ?>
    <details><summary>Retrain response</summary><pre><?= e($retrainResponse) ?></pre></details>
  <?php endif; ?>
  <?php if ($learnResponse !== null): ?>
    <details><summary>Learn response</summary><pre><?= e($learnResponse) ?></pre></details>
  <?php endif; ?>
  <?php if ($rawResponse !== null): ?>
    <details><summary>Raw prediction JSON</summary><pre><?= e(humanize($rawResponse)) ?></pre></details>
  <?php endif; ?>

  <?php if ($inputMapping): ?>
    <details>
      <summary>Mapping preview</summary>
      <table class="map-table">
        <thead><tr><th>#</th><th>Input word</th><th>Input id</th><th>Pred display</th><th>Pred id</th></tr></thead>
        <tbody>
        <?php for ($i = 0; $i < MAX_WORDS; $i++):
            $inW = $inputMapping[$i]['word']  ?? '—';
            $inB = $inputMapping[$i]['int64'] ?? null;
            $prW = $predMapping[$i]['word']   ?? '—';
            $prB = $predMapping[$i]['int64']  ?? null;
            $isOut = ($prB !== null && !isset($ID_TO_WORD[$prB]));
        ?>
          <tr>
            <td><?= $i+1 ?></td>
            <td><?= e((string)$inW) ?></td>
            <td><?= $inB === null ? '' : (int)$inB ?></td>
            <td<?= $isOut ? ' class="out-of-range"' : '' ?>><?= e((string)$prW) ?></td>
            <td<?= $isOut ? ' class="out-of-range"' : '' ?>><?= $prB === null ? '' : (int)$prB ?></td>
          </tr>
        <?php endfor; ?>
        </tbody>
      </table>
    </details>
  <?php endif; ?>

  <?php if ($sentPayload): ?>
    <details><summary>Predict payload</summary><pre><?= e(json_encode($sentPayload, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)) ?></pre></details>
  <?php endif; ?>
  <?php if ($learnPayload): ?>
    <details><summary>Learn payload</summary><pre><?= e(json_encode($learnPayload, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)) ?></pre></details>
  <?php endif; ?>
  <?php if ($retrainPayload): ?>
    <details><summary>Retrain payload</summary><pre><?= e(json_encode($retrainPayload, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)) ?></pre></details>
  <?php endif; ?>

  <div class="footer">
    <?php if ($WORD_LIST !== null): ?>
      <a href="data.json">data.json</a>
      <span class="badge"><?= count($WORD_LIST) ?> words</span>
      <?php if ($dataMtime): ?> · updated <?= e(date('Y-m-d H:i', $dataMtime)) ?><?php endif; ?>
    <?php else: ?>
      <span class="badge badge-err">data.json not loaded</span>
    <?php endif; ?>
  </div>
</main>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/search/index.php',
    'Source Code'
);
