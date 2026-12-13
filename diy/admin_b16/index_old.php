<?php
declare(strict_types=1);

final class Tiny16To32ByteModel
{
    public const NUM_INPUT_BYTES = 2;
    public const NUM_INPUT_BITS  = 16;
    public const NUM_OUT_BYTES   = 32;
    public const TOTAL_OUT_BITS  = 256;
    public const STOP_BYTE       = 0xFF;

    /** @var array<int, array<int, float>> */
    private array $weights;

    /** @var array<int, float> */
    private array $biases;

    public function __construct(?string $weightsJsonPath = null)
    {
        $this->biases = array_fill(0, self::TOTAL_OUT_BITS, -2.0);
        $this->weights = array_fill(
            0,
            self::TOTAL_OUT_BITS,
            array_fill(0, self::NUM_INPUT_BITS, 0.0)
        );

        if ($weightsJsonPath === null || !is_file($weightsJsonPath)) {
            $seedByte0 = 0xEB;
            for ($bit = 0; $bit < 8; $bit++) {
                if ((($seedByte0 >> $bit) & 1) === 1) {
                    $this->biases[$bit] = 3.0;
                }
            }
        }

        if ($weightsJsonPath !== null && is_file($weightsJsonPath)) {
            $this->loadWeights($weightsJsonPath);
        }
    }

    /**
     * @return array{
     *   bytes: array<int,int>,
     *   stop_index: int,
     *   payload: array<int,int>,
     *   stopped: bool,
     *   payload_len: int
     * }
     */
    public function predict32Bytes(int $inputHi8, int $inputLo8): array
    {
        $inBits = $this->inputFeatures($inputHi8, $inputLo8);
        $out = array_fill(0, self::NUM_OUT_BYTES, 0x00);

        for ($slot = 0; $slot < self::NUM_OUT_BYTES; $slot++) {
            $byte = 0;
            $base = $slot * 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $idx = $base + $bit;
                $score = $this->biases[$idx];
                for ($i = 0; $i < self::NUM_INPUT_BITS; $i++) {
                    $score += $this->weights[$idx][$i] * $inBits[$i];
                }
                if ($score > 0.0) {
                    $byte |= (1 << $bit);
                }
            }
            $out[$slot] = $byte & 0xFF;
        }

        // First 0xFF = terminator; everything before it is the payload.
        $stopIndex = -1;
        for ($i = 0; $i < self::NUM_OUT_BYTES; $i++) {
            if ($out[$i] === self::STOP_BYTE) {
                $stopIndex = $i;
                break;
            }
        }

        $payload = ($stopIndex === -1)
            ? array_slice($out, 0, 31)
            : array_slice($out, 0, $stopIndex);

        return [
            'bytes'       => $out,
            'stop_index'  => $stopIndex,
            'payload'     => $payload,
            'stopped'     => $stopIndex !== -1,
            'payload_len' => count($payload),
        ];
    }

    /** @param array<int, int> $target32Bytes */
    public function trainStep(int $hi, int $lo, array $target32Bytes, float $lr = 0.35): int
    {
        $inBits = $this->inputFeatures($hi, $lo);
        $changed = 0;

        for ($slot = 0; $slot < self::NUM_OUT_BYTES; $slot++) {
            $target = (int)($target32Bytes[$slot] ?? 0) & 0xFF;
            $base = $slot * 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $idx = $base + $bit;
                $t = (float)(($target >> $bit) & 1);
                $score = $this->biases[$idx];
                for ($i = 0; $i < self::NUM_INPUT_BITS; $i++) {
                    $score += $this->weights[$idx][$i] * $inBits[$i];
                }
                $p = ($score > 0.0) ? 1.0 : 0.0;
                $err = $t - $p;
                if ($err !== 0.0) {
                    $changed++;
                    $this->biases[$idx] += $lr * $err;
                    for ($i = 0; $i < self::NUM_INPUT_BITS; $i++) {
                        $this->weights[$idx][$i] += $lr * $err * $inBits[$i];
                    }
                }
            }
        }
        return $changed;
    }

    /**
     * Train until no bits change, epochs exhausted, or exact match.
     * @return array{epochs:int, changed:int, matched:bool, stop_index:int, stopped:bool, payload_len:int}
     */
    public function trainUntilMatch(
        int $hi,
        int $lo,
        array $target32Bytes,
        int $epochs = 40,
        float $lr = 0.35
    ): array {
        $used = 0;
        $lastChanged = 0;
        for ($e = 0; $e < $epochs; $e++) {
            $used++;
            $lastChanged = $this->trainStep($hi, $lo, $target32Bytes, $lr);
            if ($lastChanged === 0) {
                break;
            }
        }

        $pred = $this->predict32Bytes($hi, $lo);
        $matched = $pred['bytes'] === $this->normalize32($target32Bytes);

        return [
            'epochs'      => $used,
            'changed'     => $lastChanged,
            'matched'     => $matched,
            'stop_index'  => $pred['stop_index'],
            'stopped'     => $pred['stopped'],
            'payload_len' => $pred['payload_len'],
        ];
    }

    /** @param array<int, int> $a */
    private function normalize32(array $a): array
    {
        $out = array_fill(0, self::NUM_OUT_BYTES, 0);
        for ($i = 0; $i < self::NUM_OUT_BYTES; $i++) {
            $out[$i] = (int)($a[$i] ?? 0) & 0xFF;
        }
        return $out;
    }

    /** @return array<int, float> length 16 */
    private function inputFeatures(int $hi8, int $lo8): array
    {
        $hi8 &= 0xFF;
        $lo8 &= 0xFF;
        $f = [];
        for ($b = 0; $b < 8; $b++) {
            $f[$b]     = (float)(($lo8 >> $b) & 1);
            $f[$b + 8] = (float)(($hi8 >> $b) & 1);
        }
        return $f;
    }

    public function saveWeights(string $path): void
    {
        $data = [
            'num_input_bits' => self::NUM_INPUT_BITS,
            'num_out_bytes'  => self::NUM_OUT_BYTES,
            'biases'         => $this->biases,
            'weights'        => $this->weights,
        ];
        file_put_contents(
            $path,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL,
            LOCK_EX
        );
    }

    public function loadWeights(string $path): void
    {
        $decoded = json_decode((string)file_get_contents($path), true);
        if (!is_array($decoded)) {
            return;
        }
        if (isset($decoded['biases']) && is_array($decoded['biases'])
            && count($decoded['biases']) === self::TOTAL_OUT_BITS) {
            $this->biases = array_map('floatval', $decoded['biases']);
        }
        if (isset($decoded['weights']) && is_array($decoded['weights'])
            && count($decoded['weights']) === self::TOTAL_OUT_BITS) {
            foreach ($decoded['weights'] as $i => $row) {
                if (is_array($row) && count($row) === self::NUM_INPUT_BITS) {
                    $this->weights[$i] = array_map('floatval', $row);
                }
            }
        }
    }
}

// ---------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------

$parseUint8 = static function (string $raw): int {
    $t = trim($raw);
    if ($t === '') return 0;
    if (str_starts_with(strtolower($t), '0x')) {
        return (int)(hexdec(substr($t, 2)) & 0xFF);
    }
    if (ctype_xdigit($t) && preg_match('/[a-fA-F]/', $t)) {
        return (int)(hexdec($t) & 0xFF);
    }
    return ((int)$t) & 0xFF;
};

/**
 * Parses a target of up to 31 payload bytes plus an optional 'stop' terminator.
 *   "0xAA stop"            -> [0xAA, 0xFF, 0x00, ...]   (1 data byte + stop)
 *   "0xAA 0xAE stop"       -> [0xAA, 0xAE, 0xFF, ...]   (2 data bytes + stop)
 *   "0xAA 0xAE 0xFF"       -> same, explicit 0xFF
 *   "0xAA 0xAE"            -> [0xAA, 0xAE, 0x00, ...]   (no stop; "continue")
 *   exactly 32 hex tokens  -> last token is taken as slot 31
 *
 * @return array<int, int> 32 bytes
 */
$parse32Bytes = static function (string $raw) use ($parseUint8): array {
    $tokens = preg_split('/[\s,;]+/', trim($raw)) ?: [];
    $out = array_fill(0, 32, 0x00);
    $i = 0;

    foreach ($tokens as $tok) {
        if ($tok === '') continue;

        // 'stop' keyword -> 0xFF goes at the current slot
        if (strcasecmp($tok, 'stop') === 0) {
            if ($i < 32) $out[$i] = Tiny16To32ByteModel::STOP_BYTE;
            break;
        }

        if ($i >= 32) break;
        $out[$i++] = $parseUint8($tok);
    }

    return $out;
};

// ---------------------------------------------------------------
// Request handling
// ---------------------------------------------------------------

$weightsFile = __DIR__ . '/weights_b16.json';
$model = new Tiny16To32ByteModel($weightsFile);

$rawHi  = trim((string)($_POST['input_hi'] ?? $_GET['input_hi'] ?? '0x00'));
$rawLo  = trim((string)($_POST['input_lo'] ?? $_GET['input_lo'] ?? '0xFE'));
$action = (string)($_POST['action'] ?? 'run');

$inputHi = $parseUint8($rawHi);
$inputLo = $parseUint8($rawLo);

$trainInfo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'train') {
    $rawTarget = (string)($_POST['output_32'] ?? '');
    $targets = $parse32Bytes($rawTarget);

    $epochs = max(1, min(5000, (int)($_POST['epochs'] ?? 40)));
    $lr = max(0.0001, min(5.0, (float)($_POST['lr'] ?? 0.35)));

    $trainInfo = $model->trainUntilMatch($inputHi, $inputLo, $targets, $epochs, $lr);
    $trainInfo['targets'] = $targets;

    $model->saveWeights($weightsFile);
}

$pred        = $model->predict32Bytes($inputHi, $inputLo);
$outputs     = $pred['bytes'];
$stopIndex   = $pred['stop_index'];
$stopped     = $pred['stopped'];
$payloadLen  = $pred['payload_len'];

$outputText = implode(' ', array_map(
    static fn(int $b): string => sprintf('0x%02X', $b),
    $outputs
));

$matchedCount = 0;
if ($trainInfo !== null) {
    foreach ($outputs as $i => $b) {
        if ($b === $trainInfo['targets'][$i]) {
            $matchedCount++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>2-Byte → up to 32-Byte Model</title>
<style>
  :root {
    --bg: #0e1116;
    --card: #161b22;
    --card-2: #1c232c;
    --border: #2a3038;
    --text: #e6edf3;
    --muted: #8b949e;
    --accent: #58a6ff;
    --accent-2: #3fb950;
    --warn: #d29922;
    --err: #f85149;
    --mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    padding: 32px 16px 64px;
    font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
    background: radial-gradient(1200px 600px at 50% -20%, #1a2233 0%, var(--bg) 60%) fixed;
    color: var(--text);
    min-height: 100vh;
  }
  .wrap { max-width: 900px; margin: 0 auto; }
  header { text-align: center; margin-bottom: 24px; }
  header h1 { margin: 0 0 6px; font-size: 1.6rem; letter-spacing: .5px; }
  header p  { margin: 0; color: var(--muted); font-size: .9rem; }
  .card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 8px 24px rgba(0,0,0,.25);
  }
  .card h2 {
    margin: 0 0 14px;
    font-size: .78rem;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: var(--muted);
    font-weight: 600;
  }
  .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
  @media (max-width: 600px) {
    .grid-2, .grid-3 { grid-template-columns: 1fr; }
  }
  label { display: block; font-size: .75rem; color: var(--muted); margin-bottom: 6px; text-transform: uppercase; letter-spacing: .8px; }
  input[type="text"], input[type="number"], textarea {
    width: 100%;
    padding: 10px 12px;
    background: var(--card-2);
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text);
    font-family: var(--mono);
    font-size: .92rem;
    outline: none;
    transition: border-color .15s;
  }
  input:focus, textarea:focus { border-color: var(--accent); }
  textarea {
    min-height: 84px;
    resize: vertical;
    line-height: 1.5;
  }
  .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px; }
  button {
    padding: 10px 20px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--card-2);
    color: var(--text);
    font-weight: 600;
    font-size: .9rem;
    cursor: pointer;
    transition: background .15s, border-color .15s;
  }
  button:hover { background: #232b36; border-color: var(--accent); }
  button.primary {
    background: linear-gradient(180deg, #2f81f7, #1f6feb);
    border-color: #1f6feb;
  }
  button.primary:hover { background: #388bfd; }
  button.green {
    background: linear-gradient(180deg, #2ea043, #238636);
    border-color: #238636;
  }
  button.green:hover { background: #2ea043; }

  .bytes {
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    gap: 8px;
  }
  @media (max-width: 600px) {
    .bytes { grid-template-columns: repeat(4, 1fr); }
  }
  .byte {
    position: relative;
    background: var(--card-2);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 10px 6px 8px;
    text-align: center;
    font-family: var(--mono);
    font-size: .85rem;
    transition: opacity .15s, border-color .15s, background .15s;
  }
  .byte .idx {
    position: absolute;
    top: 4px;
    left: 6px;
    font-size: .6rem;
    color: var(--muted);
  }
  .byte .val { font-size: 1rem; font-weight: 600; letter-spacing: .4px; }
  .byte.faded { opacity: .35; }
  .byte.stop-here {
    border-color: var(--accent-2);
    background: #12241a;
  }
  .byte.stop-here .val { color: var(--accent-2); }
  .byte.seed { border-color: var(--warn); }
  .byte.seed::after {
    content: "seed";
    position: absolute;
    top: 4px;
    right: 6px;
    font-size: .55rem;
    color: var(--warn);
    text-transform: uppercase;
    letter-spacing: .5px;
  }
  .byte.match { border-color: var(--accent-2); background: #12241a; }
  .byte.mismatch { border-color: var(--err); background: #2a1416; }

  .status {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    font-size: .9rem;
  }
  .pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 999px;
    font-size: .78rem;
    font-weight: 600;
    border: 1px solid var(--border);
    background: var(--card-2);
  }
  .pill.ok  { border-color: var(--accent-2); color: var(--accent-2); }
  .pill.bad { border-color: var(--err);     color: var(--err); }
  .pill.warn{ border-color: var(--warn);    color: var(--warn); }
  .hint { color: var(--muted); font-size: .78rem; margin-top: 6px; }
  code { font-family: var(--mono); color: var(--accent); }
</style>
</head>
<body>
<div class="wrap">

  <header>
    <h1>2-Byte → up to 32-Byte Perceptron</h1>
    <p>first <code>0xFF</code> is the stop byte · 16 input features · 256 output bits</p>
  </header>

  <form method="post">

    <div class="card">
      <h2>Input (2 bytes)</h2>
      <div class="grid-2">
        <div>
          <label for="input_hi">input_hi (0x00–0xFF)</label>
          <input type="text" id="input_hi" name="input_hi"
                 value="<?= htmlspecialchars($rawHi, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="0x00" autocomplete="off">
        </div>
        <div>
          <label for="input_lo">input_lo (0x00–0xFF)</label>
          <input type="text" id="input_lo" name="input_lo"
                 value="<?= htmlspecialchars($rawLo, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="0xFE" autocomplete="off">
        </div>
      </div>
      <div class="hint">Parsed as hex if it starts with <code>0x</code> or contains A–F; otherwise decimal.</div>
    </div>

    <div class="card">
      <h2>Output / training target</h2>
      <textarea name="output_32" id="output_32"
                placeholder="0xAA 0xAE stop"><?= htmlspecialchars($outputText, ENT_QUOTES, 'UTF-8') ?></textarea>
      <div class="hint">
        Payload bytes 0–30 followed by <code>stop</code> (or explicit <code>0xFF</code>).
        Examples: <code>0xAA stop</code> = 1 data byte + stop ·
        <code>0xAA 0xAE stop</code> = 2 data bytes + stop ·
        omit <code>stop</code> for "continue" (no terminator).
      </div>
    </div>

    <div class="card">
      <h2>Training</h2>
      <div class="grid-3">
        <div>
          <label for="epochs">Epochs (max)</label>
          <input type="number" id="epochs" name="epochs" min="1" max="5000"
                 value="<?= (int)($_POST['epochs'] ?? 40) ?>">
        </div>
        <div>
          <label for="lr">Learning rate</label>
          <input type="number" id="lr" name="lr" min="0.0001" max="5" step="0.01"
                 value="<?= htmlspecialchars((string)($_POST['lr'] ?? '0.35'), ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div>
          <label>&nbsp;</label>
          <div class="hint" style="margin-top:0;">Stops early if the target is reached.</div>
        </div>
      </div>
      <div class="actions">
        <button class="primary" type="submit" name="action" value="run">Run</button>
        <button class="green"   type="submit" name="action" value="train">Train to target</button>
      </div>
    </div>

  </form>

  <div class="card">
    <h2>Prediction</h2>

    <div class="status" style="margin-bottom:12px;">
      <?php if ($stopped): ?>
        <span class="pill ok">■ STOP at slot <?= (int)$stopIndex ?> (0xFF)</span>
        <span class="pill"><?= (int)$payloadLen ?> data byte<?= $payloadLen === 1 ? '' : 's' ?></span>
      <?php else: ?>
        <span class="pill warn">▶ no stop byte (continue)</span>
        <span class="pill"><?= (int)$payloadLen ?> non-zero byte<?= $payloadLen === 1 ? '' : 's' ?></span>
      <?php endif; ?>
    </div>

    <div class="bytes">
      <?php foreach ($outputs as $i => $b): ?>
        <?php
          $cls = 'byte';
          if ($stopped && $i > $stopIndex)  $cls .= ' faded';
          if ($stopped && $i === $stopIndex) $cls .= ' stop-here';
          if ($i === 0 && $b === 0xEB && !$stopped) $cls .= ' seed';
          if ($trainInfo !== null) {
              $cls .= ($b === $trainInfo['targets'][$i]) ? ' match' : ' mismatch';
          }
        ?>
        <div class="<?= $cls ?>">
          <span class="idx"><?= $i ?></span>
          <div class="val"><?= sprintf('0x%02X', $b) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($trainInfo !== null): ?>
  <div class="card">
    <h2>Training result</h2>
    <div class="status">
      <?php if ($trainInfo['matched']): ?>
        <span class="pill ok">✓ Exact match</span>
      <?php else: ?>
        <span class="pill bad">✗ Not matched</span>
      <?php endif; ?>
      <span class="pill"><?= $matchedCount ?> / 32 bytes match</span>
      <span class="pill"><?= (int)$trainInfo['epochs'] ?> epochs used</span>
      <span class="pill"><?= (int)$trainInfo['changed'] ?> bits changed last epoch</span>
      <?php if ($trainInfo['stopped']): ?>
        <span class="pill">stop at slot <?= (int)$trainInfo['stop_index'] ?> · <?= (int)$trainInfo['payload_len'] ?> data byte<?= $trainInfo['payload_len'] === 1 ? '' : 's' ?></span>
      <?php else: ?>
        <span class="pill warn">no stop byte</span>
      <?php endif; ?>
    </div>
    <div class="hint">If it didn't converge, try more epochs or a higher learning rate. If it oscillates, lower the learning rate.</div>
  </div>
  <?php endif; ?>

</div>
</body>
</html>
