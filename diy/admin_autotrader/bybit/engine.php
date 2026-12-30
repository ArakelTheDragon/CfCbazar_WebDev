<?php
/**
 * /diy/admin_autotrader/bybit/engine.php
 * Admin-only controller and one-cycle worker for Bybit Spot AutoTrader.
 *
 * Requires the site's reusable.php bootstrap, which supplies the shared mysqli
 * connection as $conn and performs session/authentication initialization.
 * This endpoint is deliberately web-admin-only. It never uses a live Bybit URL.
 */

declare(strict_types=1);

$rootPath = dirname(__DIR__, 3);
$reusablePath = $rootPath . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once $rootPath . '/includes/settings_global.php';
require_once __DIR__ . '/bybit.php';

if (!defined('AT_INCLUDE_ONLY')) {
    cfc_page_init([
        'url' => '/diy/admin_autotrader/bybit/engine.php',
        'parent_url' => '/diy/admin_autotrader/bybit/',
        'title' => 'AutoTrader Engine',
        'template' => 'Generic',
        'meta_title' => 'Bybit AutoTrader Engine',
        'meta_desc' => 'Admin controls for the Bybit Spot AutoTrader.',
        'need_login' => true,
        'need_admin' => true,
        'main_site' => true,
        'to_be_backuped' => true,
        'additional_file' => false,
        'to_be_synced_with_git' => true,
    ]);
}

global $conn;
if (!isset($conn) || !($conn instanceof mysqli)) {
    if (defined('AT_INCLUDE_ONLY')) return;
    http_response_code(500);
    exit('Shared database connection is unavailable.');
}

const AT_DEFAULT_PAIRS = [
    'BTCUSDC', 'ETHUSDC', 'SOLUSDC', 'XRPUSDC', 'ADAUSDC',
    'DOGEUSDC', 'LINKUSDC', 'LTCUSDC', 'AVAXUSDC', 'BNBUSDC',
];

function at_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function at_redirect(string $query = ''): never
{
    $url = '/diy/admin_autotrader/bybit/' . ($query !== '' ? '?' . $query : '');
    header('Location: ' . $url, true, 303);
    exit;
}

function at_require_csrf(): void
{
    $sent = (string)($_POST['csrf_token'] ?? '');
    $stored = (string)($_SESSION['csrf_token'] ?? '');
    if ($sent === '' || $stored === '' || !hash_equals($stored, $sent)) {
        throw new RuntimeException('Invalid or expired CSRF token. Reload the dashboard and try again.');
    }
}

function at_tables(mysqli $db): void
{
    $sql = [
        "CREATE TABLE IF NOT EXISTS autotrader_settings (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS autotrader_trades (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            symbol VARCHAR(20) NOT NULL,
            side ENUM('BUY','SELL') NOT NULL,
            order_id BIGINT NULL,
            client_order_id VARCHAR(80) NULL,
            quantity DECIMAL(30,12) NOT NULL DEFAULT 0,
            quote_amount DECIMAL(30,12) NOT NULL DEFAULT 0,
            average_price DECIMAL(30,12) NOT NULL DEFAULT 0,
            commission_total DECIMAL(30,12) NOT NULL DEFAULT 0,
            commission_asset VARCHAR(20) NULL,
            realised_pnl DECIMAL(30,12) NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL,
            response_json LONGTEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_autotrader_symbol_time (symbol, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS autotrader_control (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            running TINYINT(1) NOT NULL DEFAULT 0,
            last_run_at DATETIME NULL,
            last_error TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($sql as $statement) {
        if (!$db->query($statement)) {
            throw new RuntimeException('Could not initialise AutoTrader storage: ' . $db->error);
        }

    }
    if (!$db->query("INSERT IGNORE INTO autotrader_control (id, running) VALUES (1, 0)")) {
        throw new RuntimeException('Could not initialise AutoTrader control state.');
    }
}

function at_prepare(mysqli $db, string $sql): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Database statement failed: ' . $db->error);
    }
    return $stmt;
}

function at_get_settings(mysqli $db): array
{
    $result = $db->query('SELECT * FROM autotrader_settings ORDER BY symbol');
    if (!$result) throw new RuntimeException('Could not read AutoTrader settings.');
    $rows = [];
    while ($row = $result->fetch_assoc()) $rows[$row['symbol']] = $row;
    return $rows;
}

function at_save_settings(mysqli $db, array $input): void
{
    if (!is_array($input)) throw new RuntimeException('Invalid settings payload.');
    $clean = [];
    foreach (array_slice($input, 0, 10) as $item) {
        if (!is_array($item)) continue;
        $symbol = strtoupper(trim((string)($item['symbol'] ?? '')));
        if (!preg_match('/^[A-Z0-9]{5,20}$/', $symbol)) throw new RuntimeException('Invalid trading pair symbol.');
        if (isset($clean[$symbol])) throw new RuntimeException('Duplicate trading pair: ' . $symbol);
        $sell = filter_var($item['sell_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $rebuy = filter_var($item['rebuy_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $budget = filter_var($item['budget_usdt'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($sell === false || $sell < 0.10 || $sell > 100) throw new RuntimeException($symbol . ': sell percentage must be between 0.10 and 100.');
        if ($rebuy === false || $rebuy < 0.10 || $rebuy > 100) throw new RuntimeException($symbol . ': rebuy percentage must be between 0.10 and 100.');
        if ($budget === false || $budget < 5 || $budget > 100000) throw new RuntimeException($symbol . ': budget must be between 5 and 100000 USDC.');
        $clean[$symbol] = [
            'enabled' => !empty($item['enabled']) ? 1 : 0,
            'sell' => (float)$sell,
            'rebuy' => (float)$rebuy,
            'budget' => (float)$budget,
        ];
    }
    if (!$clean) throw new RuntimeException('At least one trading pair must be supplied.');
    $enabledCount = count(array_filter($clean, static fn($v) => $v['enabled'] === 1));
    if ($enabledCount > 10) throw new RuntimeException('A maximum of 10 pairs can be enabled.');

    if (!$db->query('UPDATE autotrader_settings SET enabled=0')) {
        throw new RuntimeException('Could not disable previously unselected pairs.');
    }
    $stmt = at_prepare($db, "INSERT INTO autotrader_settings
        (symbol, enabled, sell_percent, rebuy_percent, budget_usdt)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE enabled=VALUES(enabled), sell_percent=VALUES(sell_percent),
        rebuy_percent=VALUES(rebuy_percent), budget_usdt=VALUES(budget_usdt), last_error=NULL");
    foreach ($clean as $symbol => $v) {
        $stmt->bind_param('siddd', $symbol, $v['enabled'], $v['sell'], $v['rebuy'], $v['budget']);
        if (!$stmt->execute()) throw new RuntimeException('Could not save settings for ' . $symbol . '.');
    }
    $stmt->close();
}

function at_asset_filters(array $info): array
{
    $filters = [];
    foreach (($info['filters'] ?? []) as $filter) {
        if (isset($filter['filterType'])) $filters[$filter['filterType']] = $filter;
    }
    $lot = $filters['MARKET_LOT_SIZE'] ?? $filters['LOT_SIZE'] ?? [];
    $notional = $filters['NOTIONAL'] ?? $filters['MIN_NOTIONAL'] ?? [];
    return [
        'step' => (string)($lot['stepSize'] ?? '0.00000001'),
        'min_qty' => (float)($lot['minQty'] ?? 0),
        'min_notional' => (float)($notional['minNotional'] ?? 0),
        'base' => (string)($info['baseAsset'] ?? ''),
        'quote' => (string)($info['quoteAsset'] ?? ''),
    ];
}

function at_floor_step(float $quantity, string $step): string
{
    $stepFloat = (float)$step;
    if ($stepFloat <= 0) throw new RuntimeException('Exchange returned an invalid quantity step.');
    $precision = 0;
    if (str_contains($step, '.')) $precision = strlen(rtrim(substr(strrchr($step, '.') ?: '', 1), '0'));
    $floored = floor(($quantity + 1e-14) / $stepFloat) * $stepFloat;
    return number_format($floored, min(12, $precision), '.', '');
}

function at_fill_summary(array $order): array
{
    $qty = (float)($order['executedQty'] ?? 0);
    $quote = (float)($order['cummulativeQuoteQty'] ?? 0);
    $commission = 0.0;
    $commissionAsset = '';
    foreach (($order['fills'] ?? []) as $fill) {
        $fee = (float)($fill['commission'] ?? 0);
        $asset = (string)($fill['commissionAsset'] ?? '');
        $commission += $fee;
        if ($asset !== '') $commissionAsset = $asset;
    }
    if ($qty <= 0 || $quote <= 0) throw new RuntimeException('Bybit returned an order without a completed fill.');
    return [
        'qty' => $qty,
        'quote' => $quote,
        'price' => $quote / $qty,
        'commission' => $commission,
        'commission_asset' => $commissionAsset,
    ];
}

function at_record_trade(mysqli $db, string $symbol, string $side, array $order, array $fill, float $pnl = 0.0): void
{
    $orderId = isset($order['orderId']) ? (int)$order['orderId'] : null;
    $clientId = (string)($order['clientOrderId'] ?? '');
    $qty = $fill['qty'];
    $quote = $fill['quote'];
    $price = $fill['price'];
    $commission = $fill['commission'];
    $commissionAsset = $fill['commission_asset'];
    $status = (string)($order['status'] ?? 'UNKNOWN');
    // Calculated fee (Bybit EU ~0.92–1%) from quote amount
    $calcFee = round($quote * 0.01, 8);
    $feeInfo = [
        'api_commission' => $commission,
        'api_commission_asset' => $commissionAsset,
        'calc_fee_usdc_1pct' => $calcFee,
        'quote_amount' => $quote,
    ];
    $order['_fee_info'] = $feeInfo;
    $json = json_encode($order, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $stmt = at_prepare($db, "INSERT INTO autotrader_trades
        (symbol, side, order_id, client_order_id, quantity, quote_amount, average_price,
         commission_total, commission_asset, realised_pnl, status, response_json)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssisddddsdss', $symbol, $side, $orderId, $clientId, $qty, $quote, $price,
        $commission, $commissionAsset, $pnl, $status, $json);
    if (!$stmt->execute()) throw new RuntimeException('Could not save trade record.');
    $stmt->close();
}

function at_set_row_error(mysqli $db, string $symbol, string $message): void
{
    $stmt = at_prepare($db, 'UPDATE autotrader_settings SET last_error=? WHERE symbol=?');
    $stmt->bind_param('ss', $message, $symbol);
    $stmt->execute();
    $stmt->close();
}

function at_run_pair(mysqli $db, BybitClient $api, array $row): string
{
    $symbol = (string)$row['symbol'];
    $lockName = 'at_' . substr(hash('sha256', $symbol), 0, 48);
    $lock = at_prepare($db, 'SELECT GET_LOCK(?, 0) AS got_lock');
    $lock->bind_param('s', $lockName);
    $lock->execute();
    $gotLock = (int)($lock->get_result()->fetch_assoc()['got_lock'] ?? 0);
    $lock->close();
    if ($gotLock !== 1) return $symbol . ': skipped (another cycle is running)';

    try {
        $stmt = at_prepare($db, 'SELECT * FROM autotrader_settings WHERE symbol=? FOR UPDATE');
        $stmt->bind_param('s', $symbol);
        $stmt->execute();
        $current = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$current || (int)$current['enabled'] !== 1) return $symbol . ': disabled';

        $ticker = $api->tickerPrice($symbol);
        $price = (float)($ticker['price'] ?? 0);
        if ($price <= 0) throw new RuntimeException('Invalid market price.');
        $exchange = $api->exchangeInfo($symbol);
        $symbolInfo = $exchange['symbols'][0] ?? null;
        if (!$symbolInfo || ($symbolInfo['status'] ?? '') !== 'TRADING') throw new RuntimeException('Pair is not currently tradable.');
        $filters = at_asset_filters($symbolInfo);
        if ($filters['quote'] !== 'USDC' || $filters['base'] === '') throw new RuntimeException('Only USDC-quoted spot pairs are supported.');

        $budget = (float)$current['budget_usdt'];
        $stepDown = max(0.1, (float)$current['rebuy_percent']); // % drop to buy more
        $stepUp = max(0.1, (float)$current['sell_percent']);    // % rise to sell more
        $qty = (float)$current['position_qty'];
        $lastBuy = (float)$current['entry_price'];
        $cost = (float)$current['entry_quote_cost'];

        // First buy if flat
        if ($qty <= 0) {
            return at_scale_buy($db, $api, $current, $filters, $price, $budget, $symbol, 'first buy');
        }

        $dropTarget = $lastBuy * (1 - $stepDown / 100);
        $riseTarget = $lastBuy * (1 + $stepUp / 100);

        if ($price <= $dropTarget + 1e-12) {
            return at_scale_buy($db, $api, $current, $filters, $price, $budget, $symbol, 'scale-in');
        }
        if ($price >= $riseTarget - 1e-12) {
            return at_scale_sell($db, $api, $current, $filters, $price, $budget, $symbol, 'scale-out');
        }
        return $symbol . ': holding; buy more at or below ' . number_format($dropTarget, 8, '.', '')
            . ', sell more at or above ' . number_format($riseTarget, 8, '.', '');
    } catch (Throwable $e) {
        at_set_row_error($db, $symbol, mb_substr($e->getMessage(), 0, 1000));
        throw $e;
    } finally {
        $release = at_prepare($db, 'SELECT RELEASE_LOCK(?)');
        $release->bind_param('s', $lockName);
        $release->execute(); $release->close();
    }
}

function at_scale_buy(mysqli $db, BybitClient $api, array $current, array $filters, float $price, float $budget, string $symbol, string $why): string
{
    if ($filters['min_notional'] > 0 && $budget < $filters['min_notional']) {
        throw new RuntimeException('Configured budget is below the exchange minimum notional.');
    }
    $account = $api->account();
    $freeUsdt = 0.0;
    foreach (($account['balances'] ?? []) as $balance) {
        if (($balance['asset'] ?? '') === 'USDC') { $freeUsdt = (float)($balance['free'] ?? 0); break; }
    }
    if ($freeUsdt + 1e-8 < $budget) throw new RuntimeException('Insufficient free USDC.');
    $order = $api->placeMarketOrder($symbol, 'BUY', null, number_format($budget, 8, '.', ''));
    if (($order['status'] ?? '') !== 'FILLED') throw new RuntimeException('Buy order was not fully filled.');
    $fill = at_fill_summary($order);
    $netQty = $fill['qty'];
    if ($fill['commission_asset'] === $filters['base']) $netQty -= $fill['commission'];
    $thisCost = $fill['quote'] + (($fill['commission_asset'] === 'USDC') ? $fill['commission'] : 0.0);
    if ($netQty <= 0) throw new RuntimeException('Net bought quantity is zero after commission.');
    at_record_trade($db, $symbol, 'BUY', $order, $fill);
    $newQty = (float)$current['position_qty'] + $netQty;
    $newCost = (float)$current['entry_quote_cost'] + $thisCost;
    $avg = $newCost / $newQty;
    $stmt = at_prepare($db, "UPDATE autotrader_settings SET cycle_state='WAIT_SELL', position_qty=?, entry_price=?, entry_quote_cost=?, last_action='BUY', last_error=NULL WHERE symbol=?");
    $stmt->bind_param('ddds', $newQty, $fill['price'], $newCost, $symbol);
    $stmt->execute(); $stmt->close();
    return $symbol . ': ' . $why . ' bought ' . rtrim(rtrim(number_format($netQty, 8, '.', ''), '0'), '.')
        . ' at ' . number_format($fill['price'], 8, '.', '') . ' (avg cost ' . number_format($avg, 8, '.', '') . ')';
}

function at_scale_sell(mysqli $db, BybitClient $api, array $current, array $filters, float $price, float $budget, string $symbol, string $why): string
{
    $sellQuote = min($budget, (float)$current['position_qty'] * $price);
    $sellQty = $sellQuote / $price;
    $account = $api->account();
    $freeBase = 0.0;
    foreach (($account['balances'] ?? []) as $balance) {
        if (($balance['asset'] ?? '') === $filters['base']) { $freeBase = (float)($balance['free'] ?? 0); break; }
    }
    $sellQty = min($sellQty, $freeBase, (float)$current['position_qty']);
    $qtyText = at_floor_step($sellQty, $filters['step']);
    if ((float)$qtyText < $filters['min_qty'] || (float)$qtyText * $price < $filters['min_notional']) {
        throw new RuntimeException('Sell quantity below exchange minimum.');
    }
    $order = $api->placeMarketOrder($symbol, 'SELL', $qtyText, null);
    if (($order['status'] ?? '') !== 'FILLED') throw new RuntimeException('Sell order was not fully filled.');
    $fill = at_fill_summary($order);
    $gross = $fill['quote'];
    if ($fill['commission_asset'] === 'USDC') $gross -= $fill['commission'];
    $costBasis = (float)$current['entry_quote_cost'] * min(1.0, $fill['qty'] / max(1e-18, (float)$current['position_qty']));
    $pnl = $gross - $costBasis;
    at_record_trade($db, $symbol, 'SELL', $order, $fill, $pnl);
    $newQty = max(0.0, (float)$current['position_qty'] - $fill['qty']);
    $newCost = max(0.0, (float)$current['entry_quote_cost'] - $costBasis);
    $newEntry = $newQty > 0 ? $fill['price'] : 0.0; // reference becomes last sell so next 5% is measured from here
    $state = $newQty > 0 ? 'WAIT_SELL' : 'BUY';
    $stmt = at_prepare($db, "UPDATE autotrader_settings SET cycle_state=?, position_qty=?, entry_price=?, entry_quote_cost=?, last_sell_price=?, last_sell_qty=?, realised_pnl=realised_pnl+?, last_action='SELL', last_error=NULL WHERE symbol=?");
    $stmt->bind_param('sdddddds', $state, $newQty, $newEntry, $newCost, $fill['price'], $fill['qty'], $pnl, $symbol);
    $stmt->execute(); $stmt->close();
    return $symbol . ': ' . $why . ' sold ' . rtrim(rtrim(number_format($fill['qty'], 8, '.', ''), '0'), '.')
        . ' at ' . number_format($fill['price'], 8, '.', '') . '; P/L ' . number_format($pnl, 4, '.', '') . ' USDC';
}



function at_control(mysqli $db): array
{
    @$result = $db->query('SELECT running, last_run_at, last_error FROM autotrader_control WHERE id=1');
    if (!$result) throw new RuntimeException('Could not read engine status.');
    return $result->fetch_assoc() ?: ['running' => 0, 'last_run_at' => null, 'last_error' => null];
}

if (defined('AT_INCLUDE_ONLY')) {
    return;
}

try {
    at_tables($conn);
    $action = (string)($_POST['action'] ?? $_GET['action'] ?? 'status');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') at_require_csrf();

    if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        at_save_settings($conn, $_POST['coins'] ?? []);
        at_redirect('saved=1');
    }

    if ($action === 'start' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $count = (int)($conn->query("SELECT COUNT(*) AS n FROM autotrader_settings WHERE enabled=1")->fetch_assoc()['n'] ?? 0);
        if ($count < 1) throw new RuntimeException('Enable at least one pair before starting the engine.');
        $conn->query('UPDATE autotrader_control SET running=1, last_error=NULL WHERE id=1');
        at_redirect('started=1');
    }

    if ($action === 'stop' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $conn->query('UPDATE autotrader_control SET running=0 WHERE id=1');
        at_redirect('stopped=1');
    }

    

    if ($action === 'run_cycle' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $control = at_control($conn);
        if ((int)$control['running'] !== 1) throw new RuntimeException('Engine is stopped. Start it before running a cycle.');
        $api = new BybitClient();
        $api->ping();
        $settings = at_get_settings($conn);
        $messages = [];
        foreach ($settings as $row) {
            if ((int)$row['enabled'] !== 1) continue;
            try {
                $messages[] = at_run_pair($conn, $api, $row);
            } catch (Throwable $e) {
                $messages[] = $row['symbol'] . ': ERROR — ' . $e->getMessage();
            }
        }
        $lastError = '';
        foreach ($messages as $message) if (str_contains($message, 'ERROR')) $lastError .= $message . "\n";
        $stmt = at_prepare($conn, 'UPDATE autotrader_control SET last_run_at=NOW(), last_error=? WHERE id=1');
        $stmt->bind_param('s', $lastError); $stmt->execute(); $stmt->close();
        at_json(['ok' => true, 'messages' => $messages, 'last_run_at' => date('Y-m-d H:i:s')]);
    }

    if ($action === 'status') {
        $status = at_control($conn);
        $settings = at_get_settings($conn);
        $trades = [];
        $result = $conn->query('SELECT symbol, side, quantity, average_price, quote_amount, commission_total, commission_asset, realised_pnl, status, created_at FROM autotrader_trades ORDER BY id DESC LIMIT 50');
        if ($result) while ($trade = $result->fetch_assoc()) $trades[] = $trade;
        at_json(['ok' => true, 'control' => $status, 'settings' => array_values($settings), 'trades' => $trades]);
    }

    throw new RuntimeException('Unsupported action or HTTP method.');
} catch (Throwable $e) {
    error_log('AutoTrader engine: ' . $e->getMessage());
    if (($_POST['action'] ?? '') === 'run_cycle' || ($_GET['format'] ?? '') === 'json' || $_SERVER['REQUEST_METHOD'] === 'GET') {
        at_json(['ok' => false, 'error' => $e->getMessage()], 400);
    }
    at_redirect('error=' . rawurlencode($e->getMessage()));
}
