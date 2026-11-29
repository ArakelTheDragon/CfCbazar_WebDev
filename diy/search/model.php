<?php
// /diy/search/model.php
// Token-level model: 16 int IDs in → 16 int IDs out
declare(strict_types=1);

const MODEL_PATH  = __DIR__ . '/model.json';
const VOCAB_SIZE  = 10011;
const EMB_DIM     = 32;
const SEQ_LEN     = 16;
const HIDDEN_DIM  = 64;
const LR          = 0.01;
const GRAD_CLIP   = 5.0;

const SEQ_IN  = SEQ_LEN;
const SEQ_OUT = SEQ_LEN;

function clamp_id(int $v): int {
    $v = $v % VOCAB_SIZE;
    if ($v < 0) $v += VOCAB_SIZE;
    return $v;
}

function normalize_ids(array $arr): array {
    $out = [];
    foreach (array_slice($arr, 0, SEQ_LEN) as $v) {
        $out[] = clamp_id((int)$v);
    }
    while (count($out) < SEQ_LEN) $out[] = 0;
    return $out;
}

function clip(float $v, float $c = GRAD_CLIP): float {
    if (!is_finite($v)) return 0.0;
    if ($v > $c) return $c;
    if ($v < -$c) return -$c;
    return $v;
}

function model_init(): array {
    mt_srand(42);

    $emb = [];
    for ($i = 0; $i < VOCAB_SIZE; $i++) {
        $row = [];
        for ($k = 0; $k < EMB_DIM; $k++) {
            $row[] = (mt_rand() / mt_getrandmax() - 0.5) * 0.2;
        }
        $emb[] = $row;
    }

    $inDim = SEQ_LEN * EMB_DIM;
    $w1 = []; $b1 = [];
    for ($h = 0; $h < HIDDEN_DIM; $h++) {
        $row = [];
        for ($d = 0; $d < $inDim; $d++) {
            $row[] = (mt_rand() / mt_getrandmax() - 0.5) * (2.0 / sqrt($inDim));
        }
        $w1[] = $row;
        $b1[] = 0.0;
    }

    $w2 = []; $b2 = [];
    for ($o = 0; $o < SEQ_LEN; $o++) {
        $row = [];
        for ($h = 0; $h < HIDDEN_DIM; $h++) {
            $row[] = (mt_rand() / mt_getrandmax() - 0.5) * (2.0 / sqrt(HIDDEN_DIM));
        }
        $w2[] = $row;
        $b2[] = 0.0;
    }

    return [
        'version'    => 3,
        'created_at' => date('c'),
        'epochs'     => 0,
        'seq_len'    => SEQ_LEN,
        'vocab'      => VOCAB_SIZE,
        'emb'        => $emb,
        'w1'         => $w1,
        'b1'         => $b1,
        'w2'         => $w2,
        'b2'         => $b2,
    ];
}

function model_load(): array {
    if (!is_file(MODEL_PATH) || filesize(MODEL_PATH) < 10) {
        $m = model_init();
        model_save($m);
        return $m;
    }
    $raw = json_decode((string)file_get_contents(MODEL_PATH), true);
    if (!is_array($raw) || !isset($raw['emb'], $raw['w1'], $raw['w2'])
        || (int)($raw['version'] ?? 0) < 3) {
        $m = model_init();
        model_save($m);
        return $m;
    }
    return $raw;
}

function model_save(array $m): void {
    $tmp = MODEL_PATH . '.tmp';
    $json = json_encode($m, JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('json_encode failed: ' . json_last_error_msg());
    }
    if (file_put_contents($tmp, $json) === false) {
        throw new RuntimeException('Cannot write ' . $tmp);
    }
    if (!rename($tmp, MODEL_PATH)) {
        throw new RuntimeException('Cannot rename tmp to model.json');
    }
}

function model_encode(array $ids, array $emb): array {
    $ids = normalize_ids($ids);
    $vec = [];
    for ($i = 0; $i < SEQ_LEN; $i++) {
        $row = $emb[$ids[$i]];
        for ($k = 0; $k < EMB_DIM; $k++) {
            $vec[] = $row[$k];
        }
    }
    return $vec;
}

function model_forward(array $m, array $input): array {
    $x = model_encode($input, $m['emb']);
    $hPre = []; $h = [];
    $xLen = count($x);
    for ($j = 0; $j < HIDDEN_DIM; $j++) {
        $sum = $m['b1'][$j];
        $wj  = $m['w1'][$j];
        for ($d = 0; $d < $xLen; $d++) {
            $sum += $wj[$d] * $x[$d];
        }
        $hPre[] = $sum;
        $h[]    = $sum > 0 ? $sum : 0.0;
    }
    $yPre = [];
    for ($o = 0; $o < SEQ_LEN; $o++) {
        $sum = $m['b2'][$o];
        $wo  = $m['w2'][$o];
        for ($j = 0; $j < HIDDEN_DIM; $j++) {
            $sum += $wo[$j] * $h[$j];
        }
        $yPre[] = $sum;
    }
    return ['x' => $x, 'h_pre' => $hPre, 'h' => $h, 'y_pre' => $yPre, 'ids' => normalize_ids($input)];
}

function model_predict(array $m, array $input): array {
    $f = model_forward($m, $input);
    $out = [];
    foreach ($f['y_pre'] as $v) {
        $out[] = clamp_id((int)round($v));
    }
    return $out;
}

function model_train_pair(array $m, array $input, array $target, float $lr): array {
    $f   = model_forward($m, $input);
    $ids = $f['ids'];
    $tgt = normalize_ids($target);

    $dY = [];
    for ($o = 0; $o < SEQ_LEN; $o++) {
        $dY[] = 2.0 * ($f['y_pre'][$o] - (float)$tgt[$o]) / SEQ_LEN;
    }

    $gW2 = []; $gB2 = [];
    for ($o = 0; $o < SEQ_LEN; $o++) {
        $row = [];
        for ($j = 0; $j < HIDDEN_DIM; $j++) {
            $row[] = clip($dY[$o] * $f['h'][$j]);
        }
        $gW2[] = $row;
        $gB2[] = clip($dY[$o]);
    }

    $dH = [];
    for ($j = 0; $j < HIDDEN_DIM; $j++) {
        $sum = 0.0;
        for ($o = 0; $o < SEQ_LEN; $o++) {
            $sum += $dY[$o] * $m['w2'][$o][$j];
        }
        $dH[] = $f['h_pre'][$j] > 0 ? $sum : 0.0;
    }

    $gW1 = []; $gB1 = [];
    $xLen = count($f['x']);
    for ($j = 0; $j < HIDDEN_DIM; $j++) {
        $row = [];
        for ($d = 0; $d < $xLen; $d++) {
            $row[] = clip($dH[$j] * $f['x'][$d]);
        }
        $gW1[] = $row;
        $gB1[] = clip($dH[$j]);
    }

    $gEmb = [];
    for ($i = 0; $i < SEQ_LEN; $i++) {
        $id = $ids[$i];
        if (!isset($gEmb[$id])) {
            $gEmb[$id] = array_fill(0, EMB_DIM, 0.0);
        }
        for ($k = 0; $k < EMB_DIM; $k++) {
            $d = $i * EMB_DIM + $k;
            $sum = 0.0;
            for ($j = 0; $j < HIDDEN_DIM; $j++) {
                $sum += $dH[$j] * $m['w1'][$j][$d];
            }
            $gEmb[$id][$k] += $sum;
        }
    }
    foreach ($gEmb as $id => $row) {
        for ($k = 0; $k < EMB_DIM; $k++) {
            $gEmb[$id][$k] = clip($row[$k]);
        }
    }

    // SGD
    for ($o = 0; $o < SEQ_LEN; $o++) {
        $m['b2'][$o] = clip($m['b2'][$o] - $lr * $gB2[$o], 50.0);
        for ($j = 0; $j < HIDDEN_DIM; $j++) {
            $m['w2'][$o][$j] = clip($m['w2'][$o][$j] - $lr * $gW2[$o][$j], 50.0);
        }
    }
    for ($j = 0; $j < HIDDEN_DIM; $j++) {
        $m['b1'][$j] = clip($m['b1'][$j] - $lr * $gB1[$j], 50.0);
        for ($d = 0; $d < $xLen; $d++) {
            $m['w1'][$j][$d] = clip($m['w1'][$j][$d] - $lr * $gW1[$j][$d], 50.0);
        }
    }
    foreach ($gEmb as $id => $row) {
        for ($k = 0; $k < EMB_DIM; $k++) {
            $m['emb'][$id][$k] = clip($m['emb'][$id][$k] - $lr * $row[$k], 50.0);
        }
    }

    $loss = 0.0;
    for ($o = 0; $o < SEQ_LEN; $o++) {
        $diff = $f['y_pre'][$o] - (float)$tgt[$o];
        $loss += $diff * $diff;
    }
    $loss /= SEQ_LEN;
    if (!is_finite($loss)) $loss = 1e6;

    return [$m, $loss];
}

function model_train_from_log(string $logPath, int $epochs = 5, ?float $lr = null): array {
    if (!is_file($logPath)) {
        return ['pairs' => 0, 'epochs' => 0, 'loss' => null];
    }
    $lr = $lr ?? LR;

    $pairs = [];
    foreach (file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $row = json_decode($line, true);
        if (!is_array($row) || !isset($row['input'], $row['output'])) continue;
        if (count($row['input']) === SEQ_LEN && count($row['output']) === SEQ_LEN) {
            $pairs[] = $row;
        }
    }
    if (empty($pairs)) {
        return ['pairs' => 0, 'epochs' => 0, 'loss' => null];
    }

    if (count($pairs) > 80) {
        $pairs = array_slice($pairs, -80);
    }
    $epochs = max(1, min(5, $epochs));

    $m = model_load();
    $totalLoss = 0.0;
    $steps = 0;

    for ($e = 0; $e < $epochs; $e++) {
        shuffle($pairs);
        foreach ($pairs as $p) {
            [$m, $loss] = model_train_pair($m, $p['input'], $p['output'], $lr);
            $totalLoss += $loss;
            $steps++;
        }
    }

    $m['epochs']     = ($m['epochs'] ?? 0) + $epochs;
    $m['trained_at'] = date('c');
    model_save($m);

    return [
        'pairs'  => count($pairs),
        'epochs' => $epochs,
        'loss'   => $steps > 0 ? round($totalLoss / $steps, 4) : null,
        'steps'  => $steps,
    ];
}
