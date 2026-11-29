<?php
/**
 * Neural – variable-length tokens UI
 * Uses the site‑wide template for header/footer.
 */
declare(strict_types=1);

// Load the common template utilities first
require __DIR__ . '/../../includes/template.php';
// Load the neural model implementation
require __DIR__ . '/model.php';

const API = 'api.php';

$WORD_TO_ID = [];
$ID_TO_WORD = [];
if (is_file(__DIR__ . '/data.json')) {
    $d = json_decode((string)file_get_contents(__DIR__ . '/data.json'), true) ?: [];
    foreach ($d as $k => $w) {
        $id = (int)$k;
        $WORD_TO_ID[strtolower((string)$w)] = $id;
        $ID_TO_WORD[$id] = (string)$w;
    }
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function parse_tokens(string $raw, array $wordToId): array {
    $parts = preg_split('/\s+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $ids = [];
    foreach ($parts as $t) {
        if (preg_match('/^-?\d+$/', $t)) { $ids[] = (int)$t; continue; }
        $w = strtolower($t);
        if (isset($wordToId[$w])) $ids[] = $wordToId[$w];
    }
    return $ids;
}

function ids_to_display(array $ids, array $idToWord): string {
    $parts = [];
    foreach ($ids as $id) {
        $parts[] = $idToWord[$id] ?? ('[' . $id . ']');
    }
    return implode(' ', $parts);
}

$input = $output = $msg = $err = '';
$pred = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'predict';
    $input  = (string)($_POST['input'] ?? '');
    $output = (string)($_POST['output'] ?? '');
    $inIds  = parse_tokens($input, $WORD_TO_ID);

    if ($action === 'predict') {
        if (!$inIds) {
            $err = 'Enter at least one word or ID.';
        } else {
            $m = model_load();
            $pred = model_predict($m, $inIds);
            $output = ids_to_display($pred, $ID_TO_WORD);
            $msg = 'Predicted ' . count($pred) . ' tokens.';
        }
    } elseif ($action === 'learn') {
        $outIds = parse_tokens($output, $WORD_TO_ID);
        if (!$inIds || !$outIds) {
            $err = 'Need input and output tokens.';
        } else {
            $payload = json_encode(['input' => $inIds, 'output' => $outIds, 'epochs' => 1]);
            $ch = curl_init(API . '?action=learn');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 120,
            ]);
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 200 && $code < 300 && $resp) {
                $msg = 'Learned. ' . $resp;
            } else {
                $err = "Learn failed HTTP {$code}: " . substr((string)$resp, 0, 300);
            }
        }
    }
}

// Render the page using the shared template
render_header('Neural — variable‑length tokens');
?>
<h1>Neural · variable‑length IDs (max <?= e((string)MAX_SEQ) ?>)</h1>
<p class="hint">Words from data.json or raw integer IDs. Sequences can be any length 1–<?= e((string)MAX_SEQ) ?>.</p>
<form method="post">
  <label>Input</label>
  <textarea name="input" placeholder="the cat sat on the mat"><?= e($input) ?></textarea>
  <label>Output (edit before Learn)</label>
  <textarea name="output" placeholder="prediction appears here"><?= e($output) ?></textarea>
  <button class="p" name="action" value="predict">Predict</button>
  <button class="l" name="action" value="learn">Learn</button>
</form>
<?php if ($msg): ?>
<div class="ok"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
<div class="err"><?= e($err) ?></div>
<?php endif; ?>
<?php
cfc_footer();
close_database();
?>