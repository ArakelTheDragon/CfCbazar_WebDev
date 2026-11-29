<?php
// /diy/admin_b4/index.php
// 4-bit -> 4-bit "LLM" with a web UI.

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../includes/reusable.php';
enforce_https();

// ---------- Config ----------
const D_INPUT  = 4;
const D_OUTPUT = 4;
const N_IN     = 16;
const N_OUT    = 16;
const EMBED    = 32;
const LR       = 0.05;

$STATE_FILE  = __DIR__ . '/state.json';
$LABELS_FILE = __DIR__ . '/labels.json';

// ---------- Helpers ----------
function hex4(int $v): string { return strtoupper(dechex($v & 0xF)); }

function parse_hex4(string $s): int {
    $s = trim(str_replace([' ', '_'], '', $s));
    if ($s === '') throw new InvalidArgumentException('Empty hex value.');
    if (stripos($s, '0x') === 0) $s = substr($s, 2);
    if (strlen($s) !== 1 || !ctype_xdigit($s)) {
        throw new InvalidArgumentException("Expected a single hex digit (0..F), got '$s'.");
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
    @file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// ---------- Model ----------
class Bit4LLM {
    public array $E = [];
    public array $W = [];
    public array $b = [];

    public function __construct(string $stateFile, bool $reset = false) {
        if ($reset || !is_file($stateFile)) {
            $this->randomInit();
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
            for ($i = 0; $i < N_IN; $i++)  $this->events[$i]  = 'event_' . dechex($i);
            for ($i = 0; $i < N_OUT; $i++) $this->actions[$i] = 'action_' . dechex($i);
            $this->save();
        } else {
            $data = jload($file, []);
            $this->events  = $data['events']  ?? [];
            $this->actions = $data['actions'] ?? [];
            for ($i = 0; $i < N_IN; $i++)  $this->events[$i]  ??= 'event_' . dechex($i);
            for ($i = 0; $i < N_OUT; $i++) $this->actions[$i] ??= 'action_' . dechex($i);
        }
    }

    public function save(): void {
        jsave($this->file, ['events' => $this->events, 'actions' => $this->actions]);
    }

    public function setEvent(int $x, string $name): void  { $this->events[$x]  = $name; $this->save(); }
    public function setAction(int $y, string $name): void { $this->actions[$y] = $name; $this->save(); }
}

// ---------- Instantiate ----------
$message  = '';
$msgClass = 'ok';
$reset    = isset($_GET['reset']) && $_GET['reset'] === '1';

$model  = new Bit4LLM($STATE_FILE, $reset);
$labels = new Labels($LABELS_FILE, $reset);

// ---------- Handle POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'ask') {
            $x = parse_hex4($_POST['in'] ?? '');
            $pred = $model->predict($x);
            $probs = $model->probabilities($x);
            $conf = $probs[$pred] * 100;
            $message = sprintf('Prediction: 0x%s → 0x%s   (confidence %.2f%%)',
                hex4($x), hex4($pred), $conf);
        } elseif ($action === 'train') {
            $x = parse_hex4($_POST['in']  ?? '');
            $y = parse_hex4($_POST['out'] ?? '');
            $loss = $model->learn($x, $y);
            $model->save($STATE_FILE);
            $message = sprintf('Trained 0x%s → 0x%s   loss=%.4f', hex4($x), hex4($y), $loss);
        } elseif ($action === 'accept') {
            $x = parse_hex4($_POST['in'] ?? '');
            $pred = $model->predict($x);
            $loss = $model->learn($x, $pred);
            $model->save($STATE_FILE);
            $message = sprintf('Accepted 0x%s → 0x%s   loss=%.4f', hex4($x), hex4($pred), $loss);
        } elseif ($action === 'save_event') {
            $x = parse_hex4($_POST['in'] ?? '');
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new InvalidArgumentException('Name cannot be empty.');
            if (mb_strlen($name) > 32) throw new InvalidArgumentException('Name must be 32 characters or fewer.');
            $labels->setEvent($x, $name);
            $message = sprintf('Event 0x%s = %s', hex4($x), $name);
        } elseif ($action === 'save_action') {
            $y = parse_hex4($_POST['out'] ?? '');
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new InvalidArgumentException('Name cannot be empty.');
            if (mb_strlen($name) > 32) throw new InvalidArgumentException('Name must be 32 characters or fewer.');
            $labels->setAction($y, $name);
            $message = sprintf('Action 0x%s = %s', hex4($y), $name);
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
    } catch (Throwable $e) {
        $message = '⚠️ ' . $e->getMessage();
        $msgClass = 'err';
    }
}

// ---------- View state ----------
$gridMap = $model->learnedMap();
$gridProbs = [];
for ($x = 0; $x < N_IN; $x++) $gridProbs[$x] = $model->probabilities($x);

$inputHex = $_POST['in'] ?? '';
$currentX = null;
$currentPred = null;
$currentConf = 0.0;
if ($inputHex !== '') {
    try {
        $currentX = parse_hex4($inputHex);
        $currentPred = $model->predict($currentX);
        $currentConf = $gridProbs[$currentX][$currentPred] * 100;
    } catch (Throwable $e) { /* ignore */ }
}

$title = '4-bit LLM Trainer — CfCbazar';
$meta_desc = 'Tiny 4-bit to 4-bit learned lookup table with editable events and actions.';
$url = '/diy/admin_b4/index.php';
$parent_url = '/diy/admin_b4';
trackVisit(
    slug: $url, parentUrl: $parent_url, title: $title,
    template: 'Generic', metaTitle: $title, metaDesc: $meta_desc
);
setReturnUrl($url);
render_header($title, $meta_desc);
?>
<style>
  .b4-wrap { max-width: 1100px; margin: 0 auto; padding: 20px; }
  .b4-title { text-align: center; color: #333; }
  .b4-grid { display: grid; grid-template-columns: 340px 1fr; gap: 20px; }
  .b4-panel { background: #fff; border-radius: 12px; padding: 16px;
              box-shadow: 0 2px 6px rgba(0,0,0,.08); }
  .b4-panel h3 { margin: 0 0 10px; color: #0077cc; font-size: 1.05rem; }
  .b4-panel label { display: block; font-size: .85rem; color: #555; margin-top: 6px; }
  .b4-panel input[type=text] { width: 100%; padding: 8px; margin-top: 2px;
    border: 1px solid #ccc; border-radius: 6px; box-sizing: border-box;
    font-family: Consolas, monospace; font-size: 1rem; }
  .b4-panel button { padding: 9px; margin-top: 8px;
    border: none; border-radius: 6px; background: #0077cc; color: #fff;
    font-size: .95rem; cursor: pointer; }
  .b4-panel button:hover { background: #005fa3; }
  .b4-panel button.secondary { background: #eef; color: #005fa3; border: 1px solid #99b; }
  .b4-panel button.secondary:hover { background: #dde; }
  .b4-btn-row { display: flex; gap: 8px; }
  .b4-btn-row > button { flex: 1; }
  .b4-msg { text-align: center; font-weight: bold; margin: 12px 0; }
  .b4-msg.ok { color: #1a7a1a; }
  .b4-msg.err { color: #c00; }
  .b4-conf { margin-top: 6px; }
  .b4-bar { height: 10px; background: #eee; border-radius: 6px; overflow: hidden; }
  .b4-bar > div { height: 100%; background: #28a745; transition: width .2s; }
  .b4-gridmap { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
  .b4-cell { border-radius: 8px; padding: 8px; text-align: center;
             cursor: pointer; border: 1px solid #ddd;
             display: flex; flex-direction: column; justify-content: space-between;
             min-height: 84px; transition: transform .1s; }
  .b4-cell:hover { transform: scale(1.03); }
  .b4-cell .ev { font-size: .7rem; color: #555; font-family: Consolas, monospace;
                 overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .b4-cell .ac { font-weight: bold; font-family: Consolas, monospace;
                 font-size: .95rem; margin-top: 4px; }
  .b4-hover { text-align: center; font-family: Consolas, monospace;
              font-size: .85rem; color: #555; margin-top: 10px; }
  .b4-hint { font-size: .75rem; color: #777; margin-top: 4px; }
  .b4-cell.current { outline: 3px solid #ffb400; }
</style>

<div class="b4-wrap">
  <h1 class="b4-title">🛠️ 4-bit LLM Trainer</h1>
  <p style="text-align:center;color:#666;">Events → Actions · 32-dim embedding · editable labels · SGD on cross-entropy</p>

  <?php if ($message): ?>
    <p class="b4-msg <?= $msgClass ?>"><?= htmlspecialchars($message) ?></p>
  <?php endif; ?>

  <div class="b4-grid">
    <div>
      <div class="b4-panel">
        <h3>Ask / Train</h3>
        <form method="post">
          <input type="hidden" name="action" id="b4-action" value="ask">
          <label>Input (hex, 0–F)</label>
          <input type="text" name="in" id="b4-in" maxlength="3"
                 placeholder="e.g. 3 or 0x3"
                 value="<?= htmlspecialchars($inputHex) ?>">
          <label>Output (hex, 0–F)</label>
          <input type="text" name="out" maxlength="3" placeholder="e.g. A or 0xA">

          <div class="b4-btn-row">
            <button type="submit" class="secondary"
                    onclick="document.getElementById('b4-action').value='ask';">
              🔍 Ask
            </button>
            <button type="submit" class="secondary"
                    onclick="document.getElementById('b4-action').value='ask'; document.getElementById('b4-in').value = Math.floor(Math.random()*16).toString(16).toUpperCase();">
              🎲 Random
            </button>
          </div>

          <button type="submit" style="width:100%;"
                  onclick="document.getElementById('b4-action').value='train';">
            ✎ Train
          </button>
          <button type="submit" class="secondary" style="width:100%;"
                  onclick="document.getElementById('b4-action').value='accept';">
            ✓ Accept current prediction
          </button>
        </form>

        <?php if ($currentX !== null): ?>
          <div class="b4-conf">
            <strong>Prediction:</strong> 0x<?= hex4($currentX) ?> → 0x<?= hex4($currentPred) ?>
            <div class="b4-bar"><div style="width: <?= number_format($currentConf, 2, '.', '') ?>%"></div></div>
            <div class="b4-hint">confidence <?= number_format($currentConf, 2) ?>%</div>
          </div>
        <?php endif; ?>
      </div>

      <div class="b4-panel" style="margin-top:12px;">
        <h3>Edit event label</h3>
        <form method="post">
          <input type="hidden" name="action" value="save_event">
          <label>Input (hex)</label>
          <input type="text" name="in" maxlength="3" placeholder="e.g. 3" value="<?= htmlspecialchars($inputHex) ?>">
          <label>Name</label>
          <input type="text" name="name" maxlength="32" placeholder="e.g. doorbell"
                 value="<?= $currentX !== null ? htmlspecialchars($labels->events[$currentX]) : '' ?>">
          <button type="submit" style="width:100%;">Save event</button>
        </form>
      </div>

      <div class="b4-panel" style="margin-top:12px;">
        <h3>Edit action label</h3>
        <form method="post">
          <input type="hidden" name="action" value="save_action">
          <label>Output (hex)</label>
          <input type="text" name="out" maxlength="3" placeholder="e.g. A"
                 value="<?= $currentPred !== null ? hex4($currentPred) : '' ?>">
          <label>Name</label>
          <input type="text" name="name" maxlength="32" placeholder="e.g. play_chime"
                 value="<?= $currentPred !== null ? htmlspecialchars($labels->actions[$currentPred]) : '' ?>">
          <button type="submit" style="width:100%;">Save action</button>
        </form>
      </div>
    </div>

    <div class="b4-panel">
      <h3>Learned map — click a cell to load it</h3>
      <div class="b4-gridmap">
        <?php for ($x = 0; $x < N_IN; $x++):
            $out  = $gridMap[$x];
            $conf = $gridProbs[$x][$out];
            $t    = max(0.0, min(1.0, ($conf - 1/N_OUT) / (1 - 1/N_OUT)));
            $r = (int)(0xfd + (0x8e - 0xfd) * $t);
            $g = (int)(0xf7 + (0xe7 - 0xf7) * $t);
            $b = (int)(0xc4 + (0x9a - 0xc4) * $t);
            $bg = sprintf('#%02x%02x%02x', $r, $g, $b);
            $ev = $labels->events[$x];
            $ac = $labels->actions[$out];
            $cur = ($currentX === $x) ? 'b4-cell current' : 'b4-cell';
        ?>
          <form method="post" style="margin:0;">
            <input type="hidden" name="action" value="ask">
            <button type="submit" name="in" value="<?= hex4($x) ?>"
                    class="<?= $cur ?>"
                    style="background: <?= $bg ?>; width:100%; border:1px solid #ddd;"
                    title="in 0x<?= hex4($x) ?> = <?= htmlspecialchars($ev) ?> → out 0x<?= hex4($out) ?> = <?= htmlspecialchars($ac) ?> (conf <?= number_format($conf * 100, 2) ?>%)">
              <span class="ev">0x<?= hex4($x) ?> <?= htmlspecialchars(short($ev, 10)) ?></span>
              <span class="ac"><?= htmlspecialchars(short($ac, 12)) ?></span>
            </button>
          </form>
        <?php endfor; ?>
      </div>
      <p class="b4-hint">Colors: pale yellow = near-random, strong green = well learned.</p>
      <?php if ($currentX !== null): ?>
        <p class="b4-hover">
          in 0x<?= hex4($currentX) ?> = '<?= htmlspecialchars($labels->events[$currentX]) ?>'
          → out 0x<?= hex4($currentPred) ?> = '<?= htmlspecialchars($labels->actions[$currentPred]) ?>'
          (conf <?= number_format($currentConf, 2) ?>%)
        </p>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_b4',
    '4-bit LLM Trainer source'
);
include_footer();
close_database();
?>
