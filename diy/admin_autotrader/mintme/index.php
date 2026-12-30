<?php
/**
 * /diy/admin_autotrader/mintme/index.php
 * MintMe token autotrader. Separate from the Bybit dashboard.
 */
declare(strict_types=1);

$rootPath = dirname(__DIR__, 3);
$reusablePath = $rootPath . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once $rootPath . '/includes/settings_global.php';
require_once __DIR__ . '/mintme_client.php';

cfc_page_init([
    'url' => '/diy/admin_autotrader/mintme/',
    'parent_url' => '/diy/admin_autotrader/index.php',
    'title' => 'MintMe AutoTrader',
    'template' => 'Generic',
    'meta_title' => 'MintMe AutoTrader',
    'meta_desc' => 'Buy low and sell high on MintMe TOKEN/MINTME markets.',
    'need_login' => true,
    'need_admin' => true,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

render_header($title, $meta_desc);

global $conn;

$notice = '';
if (isset($_GET['saved'])) $notice = 'Settings saved.';
if (isset($_GET['started'])) $notice = 'Engine started.';
if (isset($_GET['stopped'])) $notice = 'Engine paused.';
if (isset($_GET['error'])) $notice = 'Error: ' . $_GET['error'];

$engineRunning = 0;
$lastRun = null;
$lastError = '';
$mintmeFree = null;
$balanceError = '';
$accountName = '';
$balances = [];
$positions = [];
$trades = [];
$totalRealised = 0.0;
$totalUnrealised = 0.0;
$api = null;

if (isset($conn) && $conn instanceof mysqli) {
    $conn->query("CREATE TABLE IF NOT EXISTS mintme_control (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        running TINYINT(1) NOT NULL DEFAULT 0,
        last_run_at DATETIME NULL,
        last_error TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("INSERT IGNORE INTO mintme_control (id, running) VALUES (1, 0)");
    $conn->query("CREATE TABLE IF NOT EXISTS mintme_settings (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        symbol VARCHAR(80) NOT NULL UNIQUE,
        enabled TINYINT(1) NOT NULL DEFAULT 0,
        sell_percent DECIMAL(10,4) NOT NULL DEFAULT 5.0000,
        rebuy_percent DECIMAL(10,4) NOT NULL DEFAULT 3.0000,
        budget_mintme DECIMAL(20,8) NOT NULL DEFAULT 10.00000000,
        cycle_state ENUM('BUY','WAIT_SELL') NOT NULL DEFAULT 'BUY',
        position_qty DECIMAL(30,12) NOT NULL DEFAULT 0,
        entry_price DECIMAL(30,12) NOT NULL DEFAULT 0,
        entry_quote_cost DECIMAL(30,12) NOT NULL DEFAULT 0,
        last_sell_price DECIMAL(30,12) NOT NULL DEFAULT 0,
        last_sell_qty DECIMAL(30,12) NOT NULL DEFAULT 0,
        realised_pnl DECIMAL(30,12) NOT NULL DEFAULT 0,
        last_action VARCHAR(40) NULL,
        last_error TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $res = $conn->query('SELECT running, last_run_at, last_error FROM mintme_control WHERE id=1');
    if ($res && $row = $res->fetch_assoc()) {
        $engineRunning = (int)$row['running'];
        $lastRun = $row['last_run_at'];
        $lastError = (string)($row['last_error'] ?? '');
    }

    $saved = [];
    $res = $conn->query('SELECT * FROM mintme_settings ORDER BY id');
    if ($res) while ($r = $res->fetch_assoc()) $saved[$r['symbol']] = $r;

    $tickers = [];
    try {
        $api = mm_client();
        $balances = $api->balances();
        if (isset($balances['MINTME']['available'])) {
            $mintmeFree = (float)$balances['MINTME']['available'];
        }
        $me = $api->me();
        $accountName = (string)($me['nickname'] ?? '');
        $tickers = $api->ticker();
    } catch (Throwable $e) {
        $balanceError = $e->getMessage();
    }

    $slots = array_values($saved);
    if (!$slots) {
        $slots[] = [
            'symbol' => 'WorkTH_MINTME',
            'enabled' => 0,
            'sell_percent' => '5.00',
            'rebuy_percent' => '3.00',
            'budget_mintme' => '10.00',
            'cycle_state' => 'BUY',
            'position_qty' => 0,
            'entry_price' => 0,
            'entry_quote_cost' => 0,
            'last_sell_price' => 0,
            'realised_pnl' => 0,
            'last_action' => null,
            'last_error' => null,
        ];
    }
    while (count($slots) < 5) {
        $slots[] = [
            'symbol' => '',
            'enabled' => 0,
            'sell_percent' => '5.00',
            'rebuy_percent' => '3.00',
            'budget_mintme' => '10.00',
            'cycle_state' => 'BUY',
            'position_qty' => 0,
            'entry_price' => 0,
            'entry_quote_cost' => 0,
            'last_sell_price' => 0,
            'realised_pnl' => 0,
            'last_action' => null,
            'last_error' => null,
        ];
    }

    foreach ($slots as $row) {
        $symbol = (string)($row['symbol'] ?? '');
        $price = 0.0;
        if ($symbol !== '' && isset($tickers[$symbol]['last_price'])) {
            $price = (float)$tickers[$symbol]['last_price'];
        }
        $entry = (float)($row['entry_price'] ?? 0);
        $qty = (float)($row['position_qty'] ?? 0);
        $sellPct = (float)($row['sell_percent'] ?? 5);
        $rebuyPct = (float)($row['rebuy_percent'] ?? 3);
        $sellTarget = 0.0;
        $rebuyTarget = 0.0;
        $unrealised = 0.0;
        if ($qty > 0 && $entry > 0 && $price > 0) {
            $sellTarget = $entry * (1 + $sellPct / 100);
            $rebuyTarget = $entry * (1 - $rebuyPct / 100);
            $unrealised = ($price - $entry) * $qty;
        }
        $totalRealised += (float)($row['realised_pnl'] ?? 0);
        $totalUnrealised += $unrealised;
        $positions[] = array_merge($row, [
            'market_price' => $price,
            'unrealised' => $unrealised,
            'sell_target' => $sellTarget,
            'rebuy_target' => $rebuyTarget,
        ]);
    }

    $res = $conn->query('SELECT symbol, side, quantity, average_price, quote_amount, realised_pnl, status, created_at FROM mintme_trades ORDER BY id DESC LIMIT 30');
    if ($res) while ($t = $res->fetch_assoc()) $trades[] = $t;
}
?>

<main class="content">
<div class="container">
    <h1>MintMe AutoTrader</h1>
    <div class="info-card">
        <p><strong>Strategy:</strong> Buy → wait for sell target → sell → wait to buy more → repeat. TOKEN/MINTME markets only. Separate from Bybit.</p>
        <p><strong>Engine:</strong>
            <span style="font-weight:bold;color:<?= $engineRunning ? '#0a0' : '#888' ?>">
                <?= $engineRunning ? 'RUNNING' : 'STOPPED' ?>
            </span>
            <?php if ($lastRun): ?> · last cycle <?= htmlspecialchars((string)$lastRun) ?><?php endif; ?>
        </p>
        <?php if ($accountName !== ''): ?>
            <p><strong>Account:</strong> <?= htmlspecialchars($accountName) ?></p>
        <?php endif; ?>
        <p><strong>MINTME free:</strong> <?= $mintmeFree !== null ? number_format($mintmeFree, 4) : '—' ?>
            <?php if ($balanceError): ?><small style="color:red"> (<?= htmlspecialchars($balanceError) ?>)</small><?php endif; ?>
        </p>
        <?php if ($balances): ?>
            <table>
                <thead><tr><th>Asset</th><th>Available</th><th>Frozen</th></tr></thead>
                <tbody>
                <?php foreach ($balances as $sym => $b): ?>
                    <?php if (!is_array($b)) continue; ?>
                    <?php $avail = (float)($b['available'] ?? 0); $freeze = (float)($b['freeze'] ?? 0); ?>
                    <?php if ($avail <= 0 && $freeze <= 0 && $sym !== 'MINTME') continue; ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$sym) ?></td>
                        <td><?= number_format($avail, 4) ?></td>
                        <td><?= number_format($freeze, 4) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <p><strong>Realised P&L:</strong> <?= number_format($totalRealised, 4) ?> MINTME
           · <strong>Unrealised:</strong> <?= number_format($totalUnrealised, 4) ?> MINTME
        </p>
        <?php if ($lastError): ?>
            <p style="color:red"><strong>Last error:</strong> <?= nl2br(htmlspecialchars($lastError)) ?></p>
        <?php endif; ?>

        <form method="post" action="mintme_engine.php" style="display:inline">
            <input type="hidden" name="action" value="start">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Start</button>
        </form>
        <form method="post" action="mintme_engine.php" style="display:inline">
            <input type="hidden" name="action" value="stop">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Pause</button>
        </form>
        <form method="post" action="mintme_engine.php" style="display:inline">
            <input type="hidden" name="action" value="run_cycle">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Run cycle</button>
        </form>
        <a href="?" style="margin-left:1em">Refresh</a>
    </div>

    <?php if ($notice !== ''): ?>
        <div class="info-card" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <h2>Open positions & cycle state</h2>
    <div class="info-card" style="overflow-x:auto">
        <table>
            <thead>
                <tr>
                    <th>Pair</th>
                    <th>State</th>
                    <th>Qty</th>
                    <th>Entry</th>
                    <th>Market</th>
                    <th>Sell target</th>
                    <th>Buy more at</th>
                    <th>Unrealised</th>
                    <th>Realised</th>
                    <th>Last</th>
                </tr>
            </thead>
            <tbody>
            <?php $any = false; foreach ($positions as $p): ?>
                <?php if (empty($p['symbol']) || empty($p['enabled'])) continue; $any = true; ?>
                <tr>
                    <td><strong><?= htmlspecialchars((string)$p['symbol']) ?></strong></td>
                    <td><?= htmlspecialchars((string)($p['cycle_state'] ?? 'BUY')) ?></td>
                    <td><?= (float)$p['position_qty'] > 0 ? rtrim(rtrim(number_format((float)$p['position_qty'], 8, '.', ''), '0'), '.') : '—' ?></td>
                    <td><?= (float)$p['entry_price'] > 0 ? number_format((float)$p['entry_price'], 8, '.', '') : '—' ?></td>
                    <td><?= (float)$p['market_price'] > 0 ? number_format((float)$p['market_price'], 8, '.', '') : '—' ?></td>
                    <td><?= (float)$p['sell_target'] > 0 ? number_format((float)$p['sell_target'], 8, '.', '') : '—' ?></td>
                    <td><?= (float)$p['rebuy_target'] > 0 ? number_format((float)$p['rebuy_target'], 8, '.', '') : '—' ?></td>
                    <td style="color:<?= $p['unrealised'] >= 0 ? '#0a0' : '#c00' ?>"><?= number_format((float)$p['unrealised'], 4) ?></td>
                    <td><?= number_format((float)($p['realised_pnl'] ?? 0), 4) ?></td>
                    <td><?= htmlspecialchars((string)($p['last_action'] ?? '—')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$any): ?>
                <tr><td colspan="10">No pairs enabled. Enable a TOKEN_MINTME market below and save.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <h2>Strategy settings</h2>
    <form method="post" action="mintme_engine.php">
        <input type="hidden" name="action" value="save_settings">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <div class="info-card" style="overflow-x:auto">
            <table>
                <thead>
                    <tr>
                        <th>On</th>
                        <th>Pair (TOKEN_MINTME)</th>
                        <th>Price</th>
                        <th>Sell % above buy</th>
                        <th>Buy % below</th>
                        <th>Budget (MINTME)</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($positions as $i => $p): ?>
                    <tr>
                        <td><input type="checkbox" name="coins[<?= $i ?>][enabled]" value="1" <?= !empty($p['enabled']) ? 'checked' : '' ?>></td>
                        <td><input type="text" name="coins[<?= $i ?>][symbol]" value="<?= htmlspecialchars((string)$p['symbol'], ENT_QUOTES, 'UTF-8') ?>" maxlength="80" placeholder="WorkTH_MINTME" style="width:16em"></td>
                        <td><?= (float)$p['market_price'] > 0 ? number_format((float)$p['market_price'], 8, '.', '') : '—' ?></td>
                        <td><input type="number" name="coins[<?= $i ?>][sell_percent]" value="<?= htmlspecialchars((string)$p['sell_percent'], ENT_QUOTES, 'UTF-8') ?>" min="0.10" max="100" step="0.01" required style="width:6em"></td>
                        <td><input type="number" name="coins[<?= $i ?>][rebuy_percent]" value="<?= htmlspecialchars((string)$p['rebuy_percent'], ENT_QUOTES, 'UTF-8') ?>" min="0.10" max="100" step="0.01" required style="width:6em"></td>
                        <td><input type="number" name="coins[<?= $i ?>][budget_mintme]" value="<?= htmlspecialchars((string)$p['budget_mintme'], ENT_QUOTES, 'UTF-8') ?>" min="1" step="0.01" required style="width:7em"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="submit">Save settings</button></p>
        </div>
    </form>

    <h2>Recent trades</h2>
    <div class="info-card" style="overflow-x:auto">
        <?php if (!$trades): ?>
            <p>No trades yet.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Time</th><th>Pair</th><th>Side</th><th>Qty</th><th>Price</th><th>MINTME</th><th>P&L</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($trades as $t): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$t['created_at']) ?></td>
                        <td><?= htmlspecialchars((string)$t['symbol']) ?></td>
                        <td><?= htmlspecialchars((string)$t['side']) ?></td>
                        <td><?= htmlspecialchars((string)$t['quantity']) ?></td>
                        <td><?= htmlspecialchars((string)$t['average_price']) ?></td>
                        <td><?= htmlspecialchars((string)$t['quote_amount']) ?></td>
                        <td><?= htmlspecialchars((string)$t['realised_pnl']) ?></td>
                        <td><?= htmlspecialchars((string)$t['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
</main>
