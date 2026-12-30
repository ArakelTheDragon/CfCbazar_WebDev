<?php
// games/squares/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/games/squares/index.php',
    'parent_url' => '/games/squares',
    'title' => 'Dice Board Game',
    'template' => 'Generic',
    'meta_title' => 'Dice Board Game',
    'meta_desc' => 'Dice Board Game',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'need_session' => true,
    'need_login' => false,
    'to_be_synced_with_git' => true,
]);

$BOARD_SIZE = 40;
$WIN_RATE = 0.20;
$WIN_AMOUNT = 5;
$LOSS_AMOUNT = -2;

if (!isset($_SESSION['pos'])) $_SESSION['pos'] = 0;
if (!isset($_SESSION['roll'])) $_SESSION['roll'] = null;
if (!isset($_SESSION['laps'])) $_SESSION['laps'] = 0;
if (!isset($_SESSION['workthr'])) $_SESSION['workthr'] = 10;

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add10') {
        $_SESSION['workthr'] += 10;
        $message = 'Added +10 WorkTHR.';
    }

    if ($action === 'roll') {
        if ($_SESSION['workthr'] <= 0) {
            $message = 'Not enough WorkTHR — press Add 10 WorkTHR.';
        } else {
            $roll = random_int(1, 6);
            $_SESSION['roll'] = $roll;
            $oldPos = (int) $_SESSION['pos'];
            $newPos = $oldPos + $roll;
            if ($newPos >= $BOARD_SIZE) {
                $newPos %= $BOARD_SIZE;
                $_SESSION['laps']++;
            }
            $_SESSION['pos'] = $newPos;
            $chance = mt_rand() / mt_getrandmax();
            if ($chance <= $WIN_RATE) {
                $_SESSION['workthr'] += $WIN_AMOUNT;
                $message = "You rolled $roll and WON +$WIN_AMOUNT WorkTHR!";
            } else {
                $_SESSION['workthr'] += $LOSS_AMOUNT;
                $message = 'You rolled ' . $roll . ' and lost ' . abs($LOSS_AMOUNT) . ' WorkTHR.';
            }
        }
    }

    if ($action === 'reset') {
        $_SESSION['pos'] = 0;
        $_SESSION['roll'] = null;
        $_SESSION['laps'] = 0;
        $_SESSION['workthr'] = 10;
        $message = 'Game reset.';
    }
}

$pos = (int) $_SESSION['pos'];
$roll = $_SESSION['roll'];
$laps = (int) $_SESSION['laps'];
$workthr = $_SESSION['workthr'];

render_header($title, $meta_desc);
?>

<style>
/* ============================================================
   BOARD GAME SPECIFIC CSS
   ============================================================ */

.board-container {
    width: 100%;
    max-width: 900px;
    margin: 0 auto;
    margin-top: 20px;
    padding: 20px;
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}

/* 4 rows × 10 columns grid */
.board-grid {
    display: grid;
    grid-template-columns: repeat(10, 1fr);
    gap: 6px;
    margin-bottom: 20px;
}
@media (max-width: 600px) {
  .board-grid { gap: 3px; }
  .square { font-size: 10px; }
  .pawn { width: 18px; height: 18px; }
}

.square {
    width: 100%;
    aspect-ratio: 1 / 1;
    background: #ffffff;
    border: 2px solid #28a745;
    border-radius: 10px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 14px;
    font-weight: bold;
    color: #28a745;
}

.pawn {
    width: 28px;
    height: 28px;
    background: #e53935;
    border-radius: 50%;
    box-shadow: 0 0 10px rgba(229,57,53,0.6);
}

/* Center UI */
.center-ui {
    margin-top: 20px;
    padding: 25px;
    background: #ffffff;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}

/* BIGGER readable results */
.results-box {
    margin-top: 20px;
    padding: 20px;
    background: #f1f8f4;
    border-left: 6px solid #28a745;
    border-radius: 10px;
    font-size: 1.3rem;
    line-height: 1.8rem;
}

/* Warning when WorkTHR <= 0 */
.warning {
    background: #ffe6e6;
    border-left: 6px solid #e53935;
    color: #c62828;
}

/* Footer notice */
.footer-note {
    margin-top: 40px;
    text-align: center;
    font-size: 0.9rem;
    color: #777;
}
</style>
<main class="content cfc-embed">
<div class="container">

<h1 class="page-title">🎲 Dice Board Game</h1>

<div class="board-container">

    <!-- BOARD GRID -->
    <div class="board-grid">
        <?php for ($i = 0; $i < 40; $i++): ?>
            <div class="square">
                <?= $pos == $i ? "<div class='pawn'></div>" : $i + 1 ?>
            </div>
        <?php endfor; ?>
    </div>

    <!-- CENTER UI -->
    <div class="center-ui">
        <h2>Game Controls</h2>

        <form method="post">
            <input type="hidden" name="action" value="roll">
            <button type="submit">Roll Dice</button>
        </form>

        <form method="post">
            <input type="hidden" name="action" value="add10">
            <button type="submit" style="background:#1e88e5;">Add +10 WorkTHR</button>
        </form>

        <form method="post">
            <input type="hidden" name="action" value="reset">
            <button type="submit" class="reset">Reset</button>
        </form>

        <!-- RESULTS BOX -->
        <div class="results-box <?= ($workthr <= 0 ? 'warning' : '') ?>">
            <strong><?= htmlspecialchars($message !== '' ? $message : '—') ?></strong><br>
            <strong>Square:</strong> <?= $pos + 1 ?><br>
            <strong>Last roll:</strong> <?= $roll ?: "—" ?><br>
            <strong>Laps:</strong> <?= $laps ?><br>
            <strong>WorkTHR:</strong> <?= $workthr ?>
        </div>

    </div>

</div>

<div class="footer-note">
    Simulated WorkTHR, can not be withdrawn!
</div>

</div>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games/squares/index.php',
    'Source Code'
);