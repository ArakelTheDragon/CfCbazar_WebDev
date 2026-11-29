<?php
// /diy/admin_b8/index.php
// 8-bit -> 8-bit "LLM" with a web UI.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../includes/reusable.php';
enforce_https();

// ---------- Config ----------
const D_INPUT  = 8;
const D_OUTPUT = 8;
const N_IN     = 256;
const N_OUT    = 256;
const EMBED    = 64;
const LR       = 0.10;

$STATE_FILE  = __DIR__ . '/state.json';
$LABELS_FILE = __DIR__ . '/labels.json';

// ---------- Helpers ----------
function hex8(int $v): string {
    return strtoupper(str_pad(dechex($v & 0xFF), 2, '0', STR_PAD_LEFT));
}

function parse_hex8(string $s): int {
    $s = trim(str_replace([' ', '_'], '', $s));
    if ($s === '') throw new InvalidArgumentException('Empty hex value.');
    if (stripos($s, '0x') === 0) $s = substr($s, 2);
    if (strlen($s) < 1 || strlen($s) > 2 || !ctype_xdigit($s)) {
        throw new InvalidArgumentException("Expected 1-2 hex digits (00..FF), got '$s'.");
    }
    return hexdec($s);
}

function short(string $label, int $n): string {
    return mb_strlen($label) <= $n ? $label : mb_substr($label, 0, $n);
}

function jload(string $path, array $default = []): array {
    if (!is_file($path)) return $default;
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') return $default;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}

function jsave(string $path, array $data): void {
    $dir = dirname($path);
    $tmp = @tempnam($dir, 'b8_');
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($tmp !== false && @file_put_contents($tmp, $json, LOCK_EX) !== false) {
        @chmod($tmp, 0664);
        @rename($tmp, $path);
    } else {
        @file_put_contents($path, $json, LOCK_EX);
    }
}

// ---------- Model ----------
class Bit8LLM {
    public array $E = [];
    public array $W = [];
    public array $b = [];

    public function __construct(string $stateFile, bool $reset = false) {
        if ($reset || !is_file($stateFile)) {
            $this->randomInit();
            if ($reset) $this->save($stateFile);
        } else {
            $data = jload($stateFile, []);
            $this->E = $data['E'] ?? [];
            $this->W = $data['W'] ?? [];
            $this->b = $data['b'] ?? array_fill(0, N_OUT, 0.0);
        }
        $this->ensureShape();
    }

    private function randomInit(): void {
        mt_srand(42);
        $this->E = [];
        for ($i = 0; $i < N_IN; $i++) {
            $row = [];
            for ($j = 0; $j < EMBED; $j++) $row[] = $this->gauss(0, 0.1);
            $this->E[$i] = $row;
        }
        mt_srand(43);
        $this->W = [];
        for ($j = 0; $j < EMBED; $j++) {
            $row = [];
            for ($k = 0; $k < N_OUT; $k++) $row[] = $this->gauss(0, 0.1);
            $this->W[$j] = $row;
        }
        $this->b = array_fill(0, N_OUT, 0.0);
    }

    private function gauss(float $mean, float $std): float {
        $u1 = mt_rand() / mt_getrandmax();
        $u2 = mt_rand() / mt_getrandmax();
        if ($u1 < 1e-12) $u1 = 1e-12;
        return $mean + $std * sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }

    private function ensureShape(): void {
        $ok = is_array($this->E) && count($this->E) === N_IN;
        if ($ok) foreach ($this->E as $row) {
            if (!is_array($row) || count($row) !== EMBED) { $ok = false; break; }
        }
        if (!$ok) { $this->randomInit(); return; }

        $ok = is_array($this->W) && count($this->W) === EMBED;
        if ($ok) foreach ($this->W as $row) {
            if (!is_array($row) || count($row) !== N_OUT) { $ok = false; break; }
        }
        if (!$ok) {
            mt_srand(43);
            $this->W = [];
            for ($j = 0; $j < EMBED; $j++) {
                $row = [];
                for ($k = 0; $k < N_OUT; $k++) $row[] = $this->gauss(0, 0.1);
                $this->W[$j] = $row;
            }
        }

        $ok = is_array($this->b) && count($this->b) === N_OUT;
        if (!$ok) $this->b = array_fill(0, N_OUT, 0.0);
    }

    public function logits(int $x): array {
        $e = $this->E[$x];
        $out = $this->b;
        for ($j = 0; $j < EMBED; $j++) {
            $ej = $e[$j];
            if ($ej == 0.0) continue;
            $wj = $this->W[$j];
            for ($k = 0; $k < N_OUT; $k++) $out[$k] += $ej * $wj[$k];
        }
        return $out;
    }

    public function predict(int $x): int {
        $lg = $this->logits($x);
        $best = 0; $bestV = $lg[0];
        for ($k = 1; $k < N_OUT; $k++) {
            if ($lg[$k] > $bestV) { $bestV = $lg[$k]; $best = $k; }
        }
        return $best;
    }

    public function probabilities(int $x): array {
        $lg = $this->logits($x);
        $m = max($lg);
        $ex = []; $s = 0.0;
        for ($k = 0; $k < N_OUT; $k++) { $ex[$k] = exp($lg[$k] - $m); $s += $ex[$k]; }
        for ($k = 0; $k < N_OUT; $k++) $ex[$k] /= $s;
        return $ex;
    }

    public function learn(int $x, int $target, float $lr = LR): float {
        $probs = $this->probabilities($x);
        $loss = -log(max($probs[$target], 1e-12));
        $grad = $probs;
        $grad[$target] -= 1.0;

        $e = $this->E[$x];
        for ($j = 0; $j < EMBED; $j++) {
            $ej = $e[$j];
            $dot = 0.0;
            for ($k = 0; $k < N_OUT; $k++) {
                $dot += $grad[$k] * $this->W[$j][$k];
            }
            for ($k = 0; $k < N_OUT; $k++) {
                $this->W[$j][$k] -= $lr * $grad[$k] * $ej;
            }
            $this->E[$x][$j] = $ej - $lr * $dot;
        }
        for ($k = 0; $k < N_OUT; $k++) $this->b[$k] -= $lr * $grad[$k];
        return $loss;
    }

    public function save(string $path): void {
        jsave($path, ['E' => $this->E, 'W' => $this->W, 'b' => $this->b]);
    }

    public function learnedMap(): array {
        $m = [];
        for ($x = 0; $x < N_IN; $x++) $m[$x] = $this->predict($x);
        return $m;
    }
}

// ---------- Labels ----------
class Labels {
    public array $events  = [];
    public array $actions = [];
    private string $file;

    public function __construct(string $file, bool $reset = false) {
        $this->file = $file;
        if ($reset || !is_file($file)) {
            for ($i = 0; $i < N_IN; $i++)  $this->events[$i]  = 'event_' . strtolower(hex8($i));
            for ($i = 0; $i < N_OUT; $i++) $this->actions[$i] = 'action_' . strtolower(hex8($i));
            $this->save();
        } else {
            $data = jload($file, []);
            $this->events  = $data['events']  ?? [];
            $this->actions = $data['actions'] ?? [];
            for ($i = 0; $i < N_IN; $i++)  $this->events[$i]  ??= 'event_' . strtolower(hex8($i));
            for ($i = 0; $i < N_OUT; $i++) $this->actions[$i] ??= 'action_' . strtolower(hex8($i));
        }
    }

    public function save(): void {
        jsave($this->file, ['events' => $this->events, 'actions' => $this->actions]);
    }

    public function setEvent(int $x, string $name): void  { $this->events[$x]  = $name; $this->save(); }
    public function setAction(int $y, string $name): void { $this->actions[$y] = $name; $this->save(); }
}

// ---------- Handle POST (PRG preserving form inputs) ----------
$isResetPost = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_all');
$model  = new Bit8LLM($STATE_FILE, $isResetPost);
$labels = new Labels($LABELS_FILE, $isResetPost);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $msg    = '';
    $cls    = 'ok';

    $kept = [
        'in'      => trim((string)($_POST['in'] ?? '')),
        'out'     => trim((string)($_POST['out'] ?? '')),
        'steps'   => max(1, min(500, (int)($_POST['steps'] ?? 25))),
        'ev_in'   => trim((string)($_POST['ev_in'] ?? ($_POST['in'] ?? ''))),
        'ev_name' => trim((string)($_POST['ev_name'] ?? '')),
        'ac_out'  => trim((string)($_POST['ac_out'] ?? ($_POST['out'] ?? ''))),
        'ac_name' => trim((string)($_POST['ac_name'] ?? '')),
    ];

    try {
        if ($action === 'ask') {
            $x = parse_hex8($kept['in']);
            $kept['in']    = hex8($x);
            $kept['ev_in'] = hex8($x);
            $pred  = $model->predict($x);
            $probs = $model->probabilities($x);
            $conf  = $probs[$pred] * 100;
            $kept['ac_out']  = hex8($pred);
            $kept['ev_name'] = $labels->events[$x];
            $kept['ac_name'] = $labels->actions[$pred];
            $msg = sprintf('Prediction: 0x%s → 0x%s   (confidence %.2f%%)',
                hex8($x), hex8($pred), $conf);
        } elseif ($action === 'train') {
            $x     = parse_hex8($kept['in']);
            $y     = parse_hex8($kept['out']);
            $steps = $kept['steps'];
            $kept['in']     = hex8($x);
            $kept['out']    = hex8($y);
            $kept['ev_in']  = hex8($x);
            $kept['ac_out'] = hex8($y);
            $loss = 0.0;
            for ($s = 0; $s < $steps; $s++) {
                $loss = $model->learn($x, $y);
            }
            $model->save($STATE_FILE);
            $msg = sprintf('Trained 0x%s → 0x%s (%d steps)   loss=%.4f',
                hex8($x), hex8($y), $steps, $loss);
        } elseif ($action === 'accept') {
            $x     = parse_hex8($kept['in']);
            $steps = $kept['steps'];
            $kept['in']    = hex8($x);
            $kept['ev_in'] = hex8($x);
            $pred  = $model->predict($x);
            $loss  = 0.0;
            for ($s = 0; $s < $steps; $s++) {
                $loss = $model->learn($x, $pred);
            }
            $model->save($STATE_FILE);
            $msg = sprintf('Accepted 0x%s → 0x%s (%d steps)   loss=%.4f',
                hex8($x), hex8($pred), $steps, $loss);
        } elseif ($action === 'save_event') {
            $x    = parse_hex8($kept['ev_in']);
            $name = $kept['ev_name'];
            if ($name === '') throw new InvalidArgumentException('Name cannot be empty.');
            if (mb_strlen($name) > 32) throw new InvalidArgumentException('Name must be 32 characters or fewer.');
            $labels->setEvent($x, $name);
            $kept['in']    = hex8($x);
            $kept['ev_in'] = hex8($x);
            $msg = sprintf('Event 0x%s = %s', hex8($x), $name);
        } elseif ($action === 'save_action') {
            $y    = parse_hex8($kept['ac_out']);
            $name = $kept['ac_name'];
            if ($name === '') throw new InvalidArgumentException('Name cannot be empty.');
            if (mb_strlen($name) > 32) throw new InvalidArgumentException('Name must be 32 characters or fewer.');
            $labels->setAction($y, $name);
            $kept['ac_out'] = hex8($y);
            $msg = sprintf('Action 0x%s = %s', hex8($y), $name);
        } elseif ($action === 'reset_all') {
            $kept = ['in' => '', 'out' => '', 'steps' => 25, 'ev_in' => '', 'ev_name' => '', 'ac_out' => '', 'ac_name' => ''];
            $msg  = 'Reset all 256 weights and labels.';
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
    } catch (Throwable $e) {
        $msg = '⚠️ ' . $e->getMessage();
        $cls = 'err';
    }

    $_SESSION['b8_flash'] = ['msg' => $msg, 'cls' => $cls, 'kept' => $kept];
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

$flash    = $_SESSION['b8_flash'] ?? null;
unset($_SESSION['b8_flash']);
$message  = $flash['msg'] ?? '';
$msgClass = $flash['cls'] ?? 'ok';
$kept     = $flash['kept'] ?? [
    'in'      => '',
    'out'     => '',
    'steps'   => 25,
    'ev_in'   => '',
    'ev_name' => '',
    'ac_out'  => '',
    'ac_name' => '',
];

// ---------- View state ----------
$gridMap   = $model->learnedMap();
$gridProbs = [];
for ($x = 0; $x < N_IN; $x++) $gridProbs[$x] = $model->probabilities($x);

$inputHex    = $kept['in'];
$currentX    = null;
$currentPred = null;
$currentConf = 0.0;
if ($inputHex !== '') {
    try {
        $currentX    = parse_hex8($inputHex);
        $currentPred = $model->predict($currentX);
        $currentConf = $gridProbs[$currentX][$currentPred] * 100;
    } catch (Throwable $e) { /* ignore */ }
}

$evInVal   = $kept['ev_in']   !== '' ? $kept['ev_in']   : $inputHex;
$evNameVal = $kept['ev_name'] !== '' ? $kept['ev_name'] : ($currentX !== null ? $labels->events[$currentX] : '');
$acOutVal  = $kept['ac_out']  !== '' ? $kept['ac_out']  : ($currentPred !== null ? hex8($currentPred) : '');
$acNameVal = $kept['ac_name'] !== '' ? $kept['ac_name'] : ($currentPred !== null ? $labels->actions[$currentPred] : '');

$title      = '8-bit LLM Trainer — CfCbazar';
$meta_desc  = '8-bit to 8-bit learned lookup table with editable events and actions.';
$url        = '/diy/admin_b8/index.php';
$parent_url = '/diy/admin_b8';
trackVisit(
    slug: $url, parentUrl: $parent_url, title: $title,
    template: 'Generic', metaTitle: $title, metaDesc: $meta_desc
);
setReturnUrl($url);
render_header($title, $meta_desc);
?>
<div class="container" style="max-width:1400px;">
  <section class="header" style="margin-bottom:24px;">
    <div style="max-width:850px;margin:0 auto;">
      <div style="display:inline-block;padding:5px 12px;margin-bottom:12px;border:1px solid rgba(255,255,255,.35);border-radius:999px;font-size:.78rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;">
        CfCbazar · Experimental AI
      </div>
      <h1 style="display:block;font-size:clamp(1.7rem,4vw,2.5rem);">8-bit LLM Trainer</h1>
      <p style="margin:10px 0 0;color:rgba(255,255,255,.9);">
        Train a compact event-to-action model, edit its labels and inspect all 256 learned mappings.
      </p>
    </div>
  </section>

  <div class="grid-3" style="margin-bottom:24px;">
    <div class="stat-box">
      <h2>256</h2>
      <p>Input events</p>
    </div>
    <div class="stat-box">
      <h2>256</h2>
      <p>Output actions</p>
    </div>
    <div class="stat-box">
      <h2>64</h2>
      <p>Embedding dimensions</p>
    </div>
  </div>

  <?php if ($message): ?>
    <div class="<?= $msgClass === 'err' ? 'error' : 'success' ?>" role="status">
      <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <div class="grid-2" style="align-items:start;">
    <div>
      <section class="card">
        <h2>Model workspace</h2>
        <p class="text-muted">Enter an input byte to get a prediction, or train the model with a target output.</p>

        <form method="post" class="b4-keep-scroll">
          <input type="hidden" name="action" id="b4-action" value="ask">

          <div class="form-group">
            <label for="b4-in">Input byte <small>(hexadecimal, 00–FF)</small></label>
            <input type="text" name="in" id="b4-in" maxlength="4"
                   placeholder="For example: 3F or 0x3F"
                   value="<?= htmlspecialchars($inputHex, ENT_QUOTES, 'UTF-8') ?>">
          </div>

          <div class="form-group">
            <label for="b4-out">Target output <small>(hexadecimal, 00–FF)</small></label>
            <input type="text" name="out" id="b4-out" maxlength="4"
                   placeholder="For example: A4 or 0xA4"
                   value="<?= htmlspecialchars($kept['out'], ENT_QUOTES, 'UTF-8') ?>">
          </div>

          <div class="form-group">
            <label for="b4-steps">Training steps <small>(1–500)</small></label>
            <input type="number" id="b4-steps" name="steps" min="1" max="500"
                   value="<?= (int)$kept['steps'] ?>">
          </div>

          <div class="grid-2" style="gap:10px;">
            <button type="submit"
                    onclick="document.getElementById('b4-action').value='ask';">
              Ask model
            </button>
            <button type="submit"
                    onclick="document.getElementById('b4-action').value='ask'; document.getElementById('b4-in').value = Math.floor(Math.random()*256).toString(16).toUpperCase().padStart(2,'0');">
              Random input
            </button>
          </div>

          <button type="submit" style="width:100%;margin-top:12px;"
                  onclick="document.getElementById('b4-action').value='train';">
            Train with target
          </button>
          <button type="submit" style="width:100%;margin-top:10px;background:#34495e;"
                  onclick="document.getElementById('b4-action').value='accept';">
            Accept current prediction
          </button>
        </form>

        <?php if ($currentX !== null): ?>
          <div class="info" style="margin-top:22px;margin-bottom:0;">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;">
              <strong>Current prediction</strong>
              <strong><?= number_format($currentConf, 2) ?>% confidence</strong>
            </div>
            <p style="margin:8px 0;font-family:Consolas,monospace;font-size:1.05rem;">
              0x<?= hex8($currentX) ?> <span aria-hidden="true">→</span> 0x<?= hex8($currentPred) ?>
            </p>
            <div style="height:10px;background:rgba(13,110,253,.14);border-radius:99px;overflow:hidden;">
              <div style="height:100%;width:<?= number_format($currentConf, 2, '.', '') ?>%;background:var(--primary);border-radius:99px;"></div>
            </div>
          </div>
        <?php else: ?>
          <div class="info" style="margin-top:20px;margin-bottom:0;">
            Enter an input byte and select <strong>Ask model</strong> to view its current prediction.
          </div>
        <?php endif; ?>
      </section>

      <section class="card">
        <h3>Event label</h3>
        <p class="text-muted">Give an input byte a meaningful event name.</p>
        <form method="post" class="b4-keep-scroll">
          <input type="hidden" name="action" value="save_event">
          <input type="hidden" name="in" value="<?= htmlspecialchars($inputHex, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="out" value="<?= htmlspecialchars($kept['out'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="steps" value="<?= (int)$kept['steps'] ?>">

          <div class="form-group">
            <label for="b4-ev-in">Input byte</label>
            <input type="text" id="b4-ev-in" name="ev_in" maxlength="4"
                   placeholder="For example: 3F"
                   value="<?= htmlspecialchars($evInVal, ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label for="b4-ev-name">Event name</label>
            <input type="text" id="b4-ev-name" name="ev_name" maxlength="32"
                   placeholder="For example: doorbell"
                   value="<?= htmlspecialchars($evNameVal, ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <button type="submit" style="width:100%;">Save event label</button>
        </form>
      </section>

      <section class="card">
        <h3>Action label</h3>
        <p class="text-muted">Name the output action selected by the model.</p>
        <form method="post" class="b4-keep-scroll">
          <input type="hidden" name="action" value="save_action">
          <input type="hidden" name="in" value="<?= htmlspecialchars($inputHex, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="out" value="<?= htmlspecialchars($kept['out'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="steps" value="<?= (int)$kept['steps'] ?>">

          <div class="form-group">
            <label for="b4-ac-out">Output byte</label>
            <input type="text" id="b4-ac-out" name="ac_out" maxlength="4"
                   placeholder="For example: A4"
                   value="<?= htmlspecialchars($acOutVal, ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="form-group">
            <label for="b4-ac-name">Action name</label>
            <input type="text" id="b4-ac-name" name="ac_name" maxlength="32"
                   placeholder="For example: play_chime"
                   value="<?= htmlspecialchars($acNameVal, ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <button type="submit" style="width:100%;">Save action label</button>
        </form>
      </section>
    </div>

    <section class="card" style="min-width:0;">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
        <div>
          <h2 style="margin-bottom:6px;">Learned map</h2>
          <p class="text-muted">Select any cell to load that input into the model workspace.</p>
        </div>
        <span class="badge badge-info">256 mappings</span>
      </div>

      <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin:12px 0 18px;font-size:.82rem;">
        <span><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#fde7c4;vertical-align:-1px;"></span> Lower confidence</span>
        <span><span style="display:inline-block;width:12px;height:12px;border-radius:3px;background:#8ee79a;vertical-align:-1px;"></span> Higher confidence</span>
        <span><span style="display:inline-block;width:12px;height:12px;border:2px solid #e0a800;border-radius:3px;vertical-align:-1px;"></span> Selected input</span>
      </div>

      <div style="width:100%;overflow-x:auto;padding:2px 2px 12px;">
        <div style="display:grid;grid-template-columns:repeat(16,minmax(42px,1fr));gap:5px;min-width:740px;">
          <?php for ($x = 0; $x < N_IN; $x++):
              $out  = $gridMap[$x];
              $conf = $gridProbs[$x][$out];
              $t = max(0.0, min(1.0, ($conf - 1/N_OUT) / (1 - 1/N_OUT)));
              $r = (int)(0xfd + (0x8e - 0xfd) * $t);
              $g = (int)(0xf7 + (0xe7 - 0xf7) * $t);
              $b = (int)(0xc4 + (0x9a - 0xc4) * $t);
              $bg = sprintf('#%02x%02x%02x', $r, $g, $b);
              $ev = $labels->events[$x];
              $ac = $labels->actions[$out];
              $cur = ($currentX === $x);
          ?>
            <form method="post" class="b4-keep-scroll" style="margin:0;">
              <input type="hidden" name="action" value="ask">
              <input type="hidden" name="out" value="<?= htmlspecialchars($kept['out'], ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="steps" value="<?= (int)$kept['steps'] ?>">
              <button type="submit" name="in" value="<?= hex8($x) ?>"
                      style="width:100%;min-height:76px;margin:0;padding:7px 3px;display:flex;flex-direction:column;justify-content:center;gap:5px;background:<?= $bg ?>;color:#263238;border:<?= $cur ? '3px solid #b58100' : '1px solid rgba(0,0,0,.12)' ?>;border-radius:8px;box-shadow:none;"
                      title="Input 0x<?= hex8($x) ?>: <?= htmlspecialchars($ev, ENT_QUOTES, 'UTF-8') ?> → output 0x<?= hex8($out) ?>: <?= htmlspecialchars($ac, ENT_QUOTES, 'UTF-8') ?> (<?= number_format($conf * 100, 2) ?>% confidence)">
                <span style="font-family:Consolas,monospace;font-size:.68rem;opacity:.8;white-space:nowrap;">0x<?= hex8($x) ?></span>
                <span style="font-family:Consolas,monospace;font-size:.76rem;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:100%;"><?= htmlspecialchars(hex8($out)) ?></span>
              </button>
            </form>
          <?php endfor; ?>
        </div>
      </div>

      <?php if ($currentX !== null): ?>
        <div class="success" style="margin-top:12px;margin-bottom:0;">
          <strong>Selected mapping</strong>
          <p style="margin:6px 0 0;font-family:Consolas,monospace;overflow-wrap:anywhere;">
            0x<?= hex8($currentX) ?> · <?= htmlspecialchars($labels->events[$currentX], ENT_QUOTES, 'UTF-8') ?>
            <span aria-hidden="true">→</span>
            0x<?= hex8($currentPred) ?> · <?= htmlspecialchars($labels->actions[$currentPred], ENT_QUOTES, 'UTF-8') ?>
          </p>
          <small>Model confidence: <?= number_format($currentConf, 2) ?>%</small>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <section class="card" style="margin-top:24px;">
    <h3>How to use the trainer</h3>
    <div class="grid-3">
      <div>
        <strong>1. Ask</strong>
        <p class="text-muted">Enter an input byte and inspect the model's predicted output.</p>
      </div>
      <div>
        <strong>2. Train</strong>
        <p class="text-muted">Provide the expected output and choose how many learning steps to run.</p>
      </div>
      <div>
        <strong>3. Label</strong>
        <p class="text-muted">Replace default event and action names with labels that are meaningful to your project.</p>
      </div>
    </div>
  </section>
</div>

<script>
(function () {
  const KEY = 'b8_scroll_y';
  const saved = sessionStorage.getItem(KEY);
  if (saved !== null) {
    sessionStorage.removeItem(KEY);
    const y = parseInt(saved, 10);
    if (!Number.isNaN(y)) {
      document.documentElement.style.scrollBehavior = 'auto';
      window.scrollTo(0, y);
      requestAnimationFrame(() => window.scrollTo(0, y));
    }
  }
  document.querySelectorAll('form.b4-keep-scroll').forEach(form => {
    form.addEventListener('submit', () => {
      sessionStorage.setItem(KEY, String(window.scrollY));
    });
  });
})();
</script>

<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_b8',
    '8-bit LLM Trainer source'
);
include_footer();
close_database();
?>
