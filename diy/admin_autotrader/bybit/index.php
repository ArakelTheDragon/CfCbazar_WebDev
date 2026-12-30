<?php
/**
 * /diy/admin_autotrader/bybit/index.php
 * Bybit Spot Bybit AutoTrader monitoring dashboard.
 */

$rootPath = dirname(__DIR__, 3);
$reusablePath = $rootPath . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once $rootPath . '/includes/settings_global.php';
require_once __DIR__ . '/bybit.php';

cfc_page_init([
    'url'              => '/diy/admin_autotrader/bybit/',
    'parent_url'       => '/diy/admin_autotrader/',
    'title'            => 'Bybit AutoTrader',
    'template'         => 'Generic',
    'meta_title'       => 'Bybit Bybit AutoTrader',
    'meta_desc'        => 'Monitor and configure automated Bybit Spot Bybit trading cycles.',
    'need_login'       => true,
    'need_admin'       => true,
    'main_site'        => true,
    'to_be_backuped'   => true,
    'additional_file'  => false,
    'to_be_synced_with_git' => true,
]);

render_header($title, $meta_desc);

global $conn;

$defaultCoins = [
    'BTCUSDC', 'ETHUSDC', 'SOLUSDC', 'XRPUSDC', 'ADAUSDC',
    'DOGEUSDC', 'LINKUSDC', 'LTCUSDC', 'AVAXUSDC', 'BNBUSDC',
];

$notice = '';
if (isset($_GET['saved'])) $notice = 'Settings saved.';
if (isset($_GET['started'])) $notice = 'Engine started.';
if (isset($_GET['stopped'])) $notice = 'Engine paused.';
if (isset($_GET['error'])) $notice = 'Error: ' . $_GET['error'];

$engineRunning = 0;
$lastRun = null;
$lastError = null;
$usdtBalance = null;
$balanceError = null;
$positions = [];
$trades = [];
$totalRealised = 0.0;
$totalUnrealised = 0.0;

if (isset($conn) && $conn instanceof mysqli) {
    $conn->query("CREATE TABLE IF NOT EXISTS autotrader_control (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        running TINYINT(1) NOT NULL DEFAULT 0,
        last_run_at DATETIME NULL,
        last_error TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("INSERT IGNORE INTO autotrader_control (id, running) VALUES (1, 0)");

    $conn->query("CREATE TABLE IF NOT EXISTS autotrader_settings (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        symbol VARCHAR(20) NOT NULL UNIQUE,
        enabled TINYINT(1) NOT NULL DEFAULT 0,
        sell_percent DECIMAL(10,4) NOT NULL DEFAULT 5.0000,
        rebuy_percent DECIMAL(10,4) NOT NULL DEFAULT 3.0000,
        budget_usdt DECIMAL(20,8) NOT NULL DEFAULT 25.00000000,
        cycle_state ENUM('BUY','WAIT_SELL','WAIT_REBUY','PAUSED') NOT NULL DEFAULT 'BUY',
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

    $res = $conn->query('SELECT running, last_run_at, last_error FROM autotrader_control WHERE id=1');
    if ($res && $row = $res->fetch_assoc()) {
        $engineRunning = (int)$row['running'];
        $lastRun = $row['last_run_at'];
        $lastError = $row['last_error'];
    }

    $res = $conn->query('SELECT * FROM autotrader_settings ORDER BY symbol');
    $saved = [];
    if ($res) while ($r = $res->fetch_assoc()) $saved[$r['symbol']] = $r;

    $api = null;
    try {
        $api = new BybitClient();
        $account = $api->account();
        foreach (($account['balances'] ?? []) as $b) {
            if (($b['asset'] ?? '') === 'USDC') {
                $usdtBalance = (float)($b['free'] ?? 0);
                break;
            }
        }
    } catch (Throwable $e) {
        $balanceError = $e->getMessage();
    }
    $fundingBalance = null;
    $allFunding = [];
    $fundingError = null;
    try {
        $fundingBalance = $api->fundingBalance('USDC');
        $allFunding = $api->allFundingBalances();
    } catch (Throwable $e) {
        $fundingError = $e->getMessage();
    }
    $unifiedBalances = $account['balances'] ?? [];
    if ($usdtBalance === null && !$balanceError && isset($account)) {
        $raw = $account['raw'] ?? $account;
        $balanceError = 'No USDC in Unified. Raw: ' . substr(json_encode($raw), 0, 300);
    }

    for ($i = 0; $i < 10; $i++) {
        $sym = $defaultCoins[$i];
        $row = $saved[$sym] ?? [
            'symbol' => $sym,
            'enabled' => 0,
            'sell_percent' => '5.00',
            'rebuy_percent' => '3.00',
            'budget_usdt' => '25.00',
            'cycle_state' => 'BUY',
            'position_qty' => 0,
            'entry_price' => 0,
            'entry_quote_cost' => 0,
            'last_sell_price' => 0,
            'realised_pnl' => 0,
            'last_action' => null,
        ];

        $price = 0.0;
        $unrealised = 0.0;
        $sellTarget = 0.0;
        $rebuyTarget = 0.0;

        if ($api && !empty($row['enabled'])) {
            try {
                $ticker = $api->tickerPrice($sym);
                $price = (float)($ticker['price'] ?? 0);
            } catch (Throwable $e) {
                $price = 0.0;
            }
        }

        $state = $row['cycle_state'] ?? 'BUY';
        $entry = (float)($row['entry_price'] ?? 0);
        $qty = (float)($row['position_qty'] ?? 0);
        $sellPct = (float)($row['sell_percent'] ?? 5);
        $rebuyPct = (float)($row['rebuy_percent'] ?? 3);
        $lastSell = (float)($row['last_sell_price'] ?? 0);

        if ($state === 'WAIT_SELL' && $entry > 0 && $price > 0 && $qty > 0) {
            $sellTarget = $entry * (1 + $sellPct / 100);
            $unrealised = ($price - $entry) * $qty;
        }
        if ($state === 'WAIT_REBUY' && $lastSell > 0) {
            $rebuyTarget = $lastSell * (1 - $rebuyPct / 100);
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

    $res = $conn->query('SELECT symbol, side, quantity, average_price, quote_amount, realised_pnl, status, created_at FROM autotrader_trades ORDER BY id DESC LIMIT 30');
    if ($res) while ($t = $res->fetch_assoc()) $trades[] = $t;
}
?>

<main class="content">
<div class="container">
    <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>

    <?php if (!empty($PAGE_HEX_ID)): ?>
        <!-- cfc-page <?= htmlspecialchars((string) $PAGE_HEX_ID, ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars(sprintf('0x%04X', (int) ($PAGE_HEX_STATUS ?? 0)), ENT_QUOTES, 'UTF-8') ?> -->
    <?php endif; ?>

    <div class="info-card">
        <p><strong>Strategy:</strong> Buy → wait for sell target → sell → wait for rebuy target → repeat. Bybit Spot.</p>
        <p><strong>Engine:</strong>
            <span style="font-weight:bold;color:<?= $engineRunning ? '#0a0' : '#888' ?>">
                <?= $engineRunning ? 'RUNNING' : 'STOPPED' ?>
            </span>
            <?php if ($lastRun): ?> · last cycle <?= htmlspecialchars($lastRun) ?><?php endif; ?>
        </p>
        <p><strong>USDC Unified:</strong> <?= $usdtBalance !== null ? number_format($usdtBalance, 2) : '—' ?>
            <?php if ($balanceError): ?><small style="color:red"> (<?= htmlspecialchars($balanceError) ?>)</small><?php endif; ?>
            · <strong>Funding:</strong> <?= isset($fundingBalance) && $fundingBalance !== null ? number_format($fundingBalance, 2) : '—' ?>
            <?php if (!empty($fundingError)): ?><small style="color:red"> (<?= htmlspecialchars($fundingError) ?>)</small><?php endif; ?></p>
        <p style="margin-top:0.5em"><strong>All balances:</strong><br>
            <small>
            Unified: <?php
                if (!empty($unifiedBalances)) {
                    $parts = [];
                    foreach ($unifiedBalances as $b) {
                        if ((float)$b['free'] > 0) $parts[] = htmlspecialchars($b['asset']) . ': ' . number_format((float)$b['free'], 4);
                    }
                    echo $parts ? implode(' · ', $parts) : '—';
                } else echo '—';
            ?>
            <br>
            Funding: <?php
                if (!empty($allFunding)) {
                    $parts = [];
                    foreach ($allFunding as $b) {
                        if ((float)$b['free'] > 0) $parts[] = htmlspecialchars($b['asset']) . ': ' . number_format((float)$b['free'], 4);
                    }
                    echo $parts ? implode(' · ', $parts) : '—';
                } else echo '—';
            ?>
            </small>
        </p>
        <?php if (!empty($balanceError) && isset($api) && $api instanceof BybitClient): ?>
            <details style="margin-top:0.5em;font-size:0.85em">
                <summary>Debug console (Bybit raw response)</summary>
                <pre style="white-space:pre-wrap;background:#111;color:#0f0;padding:0.5em;max-height:20em;overflow:auto">
HTTP <?= (int)$api->lastHttpCode ?> <?= htmlspecialchars($api->lastUrl) ?>

<?= htmlspecialchars($api->lastRawResponse ?: '(empty body)') ?>
                </pre>
            </details>
        <?php endif; ?>
        <p><strong>Realised P&L:</strong> <?= number_format($totalRealised, 4) ?> USDC
           · <strong>Unrealised:</strong> <?= number_format($totalUnrealised, 4) ?> USDC
        </p>
        <?php if ($lastError): ?>
            <p style="color:red"><strong>Last error:</strong> <?= htmlspecialchars($lastError) ?></p>
        <?php endif; ?>

        <form method="post" action="engine.php" style="display:inline">
            <input type="hidden" name="action" value="start">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Start</button>
        </form>
        <form method="post" action="engine.php" style="display:inline">
            <input type="hidden" name="action" value="stop">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Pause</button>
        </form>
        <form method="post" action="engine.php" style="display:inline">
            <input type="hidden" name="action" value="run_cycle">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit">Run cycle</button>
        </form>
        <a href="?" style="margin-left:1em">Refresh</a>
        <form method="post" action="engine.php" style="display:inline;margin-left:1em" onsubmit="return confirm('Switch to <?= ($mode ?? 'demo') === 'live' ? 'DEMO' : 'LIVE (REAL MONEY)' ?> mode? Positions stay separate.');">
            <input type="hidden" name="action" value="set_mode">
            <input type="hidden" name="mode" value="<?= ($mode ?? 'demo') === 'live' ? 'demo' : 'live' ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" style="background:<?= ($mode ?? 'demo') === 'live' ? '#08c' : '#c00' ?>;color:#fff">Switch to <?= ($mode ?? 'demo') === 'live' ? 'Bybit' : 'Live' ?></button>
        </form>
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
                    <th>Rebuy target</th>
                    <th>Unrealised</th>
                    <th>Realised</th>
                    <th>Last</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($positions as $p): ?>
                <?php if (empty($p['enabled'])) continue; ?>
                <tr>
                    <td><strong><?= htmlspecialchars($p['symbol']) ?></strong></td>
                    <td><?= htmlspecialchars($p['cycle_state'] ?? 'BUY') ?></td>
                    <td><?= $p['position_qty'] > 0 ? rtrim(rtrim(number_format((float)$p['position_qty'], 8, '.', ''), '0'), '.') : '—' ?></td>
                    <td><?= $p['entry_price'] > 0 ? number_format((float)$p['entry_price'], 8, '.', '') : '—' ?></td>
                    <td><?= $p['market_price'] > 0 ? number_format($p['market_price'], 8, '.', '') : '—' ?></td>
                    <td><?= $p['sell_target'] > 0 ? number_format($p['sell_target'], 8, '.', '') : '—' ?></td>
                    <td><?= $p['rebuy_target'] > 0 ? number_format($p['rebuy_target'], 8, '.', '') : '—' ?></td>
                    <td style="color:<?= $p['unrealised'] >= 0 ? '#0a0' : '#c00' ?>"><?= number_format($p['unrealised'], 4) ?></td>
                    <td><?= number_format((float)($p['realised_pnl'] ?? 0), 4) ?></td>
                    <td><?= htmlspecialchars($p['last_action'] ?? '—') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!array_filter($positions, fn($p) => !empty($p['enabled']))): ?>
                <tr><td colspan="10">No pairs enabled. Enable pairs below and save.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <h2>Strategy settings</h2>
    <form method="post" action="engine.php">
        <input type="hidden" name="action" value="save_settings">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <div class="info-card" style="overflow-x:auto">
            <table>
                <thead>
                    <tr>
                        <th>On</th>
                        <th>Pair</th>
                        <th>Sell % above buy</th>
                        <th>Rebuy % below sell</th>
                        <th>Budget (USDC)</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($positions as $i => $p): ?>
                    <tr>
                        <td><input type="checkbox" name="coins[<?= $i ?>][enabled]" value="1" <?= !empty($p['enabled']) ? 'checked' : '' ?>></td>
                        <td><input type="text" name="coins[<?= $i ?>][symbol]" value="<?= htmlspecialchars($p['symbol'], ENT_QUOTES, 'UTF-8') ?>" maxlength="20" pattern="[A-Za-z0-9]{5,20}" required style="width:9em"></td>
                        <td><input type="number" name="coins[<?= $i ?>][sell_percent]" value="<?= htmlspecialchars($p['sell_percent'], ENT_QUOTES, 'UTF-8') ?>" min="0.10" max="100" step="0.01" required style="width:6em"></td>
                        <td><input type="number" name="coins[<?= $i ?>][rebuy_percent]" value="<?= htmlspecialchars($p['rebuy_percent'], ENT_QUOTES, 'UTF-8') ?>" min="0.10" max="100" step="0.01" required style="width:6em"></td>
                        <td><input type="number" name="coins[<?= $i ?>][budget_usdt]" value="<?= htmlspecialchars($p['budget_usdt'], ENT_QUOTES, 'UTF-8') ?>" min="5" step="0.01" required style="width:7em"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="submit">Save settings</button></p>
        </div>
    </form>

    <h2>Recent trades</h2>
    <div class="info-card" style="overflow-x:auto">
        <?php if (empty($trades)): ?>
            <p>No trades yet.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Pair</th>
                        <th>Side</th>
                        <th>Qty</th>
                        <th>Price</th>
                        <th>Quote</th>
                        <th>P&L</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($trades as $t): ?>
                    <tr>
                        <td><?= htmlspecialchars($t['created_at']) ?></td>
                        <td><?= htmlspecialchars($t['symbol']) ?></td>
                        <td><?= htmlspecialchars($t['side']) ?></td>
                        <td><?= htmlspecialchars($t['quantity']) ?></td>
                        <td><?= htmlspecialchars($t['average_price']) ?></td>
                        <td><?= htmlspecialchars($t['quote_amount']) ?></td>
                        <td><?= htmlspecialchars($t['realised_pnl']) ?></td>
                        <td><?= htmlspecialchars($t['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
</main>

<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/admin_autotrader/bybit/index.php',
    'Source Code'
);
