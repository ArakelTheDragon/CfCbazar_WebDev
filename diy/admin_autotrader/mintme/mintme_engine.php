<?php
/**
 * /diy/admin_autotrader/mintme/mintme_engine.php
 * Separate MintMe scale-in/out engine. Does not touch Bybit tables.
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
require_once __DIR__ . '/mintme_client.php';

if (!defined('MM_INCLUDE_ONLY')) {
    cfc_page_init([
        'url' => '/diy/admin_autotrader/mintme/mintme_engine.php',
        'parent_url' => '/diy/admin_autotrader/mintme/',
        'title' => 'MintMe AutoTrader Engine',
        'template' => 'Generic',
        'meta_title' => 'MintMe AutoTrader Engine',
        'meta_desc' => 'Admin controls for the MintMe token autotrader.',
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
    if (defined('MM_INCLUDE_ONLY')) {
        return;
    }
    http_response_code(500);
    exit('Shared database connection is unavailable.');
}

const MM_DEFAULT_PAIRS = [
    'WorkTH_MINTME',
];

function mm_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function mm_redirect(string $query = ''): never
{
    $url = '/diy/admin_autotrader/mintme/' . ($query !== '' ? '?' . $query : '');
    header('Location: ' . $url, true, 303);
    exit;
}

function mm_require_csrf(): void
{
    $sent = (string)($_POST['csrf_token'] ?? '');
    $stored = (string)($_SESSION['csrf_token'] ?? '');
    if ($sent === '' || $stored === '' || !hash_equals($stored, $sent)) {
        throw new RuntimeException('Invalid or expired CSRF token. Reload the dashboard and try again.');
    }
}

function mm_tables(mysqli $db): void
{
    $sql = [
        "CREATE TABLE IF NOT EXISTS mintme_settings (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS mintme_trades (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            symbol VARCHAR(80) NOT NULL,
            side ENUM('BUY','SELL') NOT NULL,
            order_id BIGINT NULL,
            quantity DECIMAL(30,12) NOT NULL DEFAULT 0,
            quote_amount DECIMAL(30,12) NOT NULL DEFAULT 0,
            average_price DECIMAL(30,12) NOT NULL DEFAULT 0,
            commission_total DECIMAL(30,12) NOT NULL DEFAULT 0,
            commission_asset VARCHAR(40) NULL,
            realised_pnl DECIMAL(30,12) NOT NULL DEFAULT 0,
            status VARCHAR(30) NOT NULL,
            response_json LONGTEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_mintme_symbol_time (symbol, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS mintme_control (
            id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
            running TINYINT(1) NOT NULL DEFAULT 0,
            last_run_at DATETIME NULL,
            last_error TEXT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($sql as $statement) {
        if (!$db->query($statement)) {
            throw new RuntimeException('Could not initialise MintMe storage: ' . $db->error);
        }
    }
    if (!$db->query("INSERT IGNORE INTO mintme_control (id, running) VALUES (1, 0)")) {
        throw new RuntimeException('Could not initialise MintMe control state.');
    }
}

function mm_prepare(mysqli $db, string $sql): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('Database statement failed: ' . $db->error);
    }
    return $stmt;
}

function mm_control(mysqli $db): array
{
    $result = $db->query('SELECT running, last_run_at, last_error FROM mintme_control WHERE id=1');
    if (!$result) {
        throw new RuntimeException('Could not read MintMe engine status.');
    }
    return $result->fetch_assoc() ?: ['running' => 0, 'last_run_at' => null, 'last_error' => null];
}

function mm_get_settings(mysqli $db): array
{
    $result = $db->query('SELECT * FROM mintme_settings ORDER BY symbol');
    if (!$result) {
        throw new RuntimeException('Could not read MintMe settings.');
    }
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[$row['symbol']] = $row;
    }
    return $rows;
}

function mm_valid_symbol(string $symbol): bool
{
    return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]{0,60}_MINTME$/', $symbol);
}

function mm_save_settings(mysqli $db, array $input): void
{
    $clean = [];
    foreach (array_slice($input, 0, 10) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $symbol = trim((string)($item['symbol'] ?? ''));
        if ($symbol === '') {
            continue;
        }
        if (!mm_valid_symbol($symbol)) {
            throw new RuntimeException('Invalid market. Use TOKEN_MINTME, for example WorkTH_MINTME.');
        }
        if (isset($clean[$symbol])) {
            throw new RuntimeException('Duplicate market: ' . $symbol);
        }
        $sell = filter_var($item['sell_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $rebuy = filter_var($item['rebuy_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $budget = filter_var($item['budget_mintme'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($sell === false || $sell < 0.10 || $sell > 100) {
            throw new RuntimeException($symbol . ': sell percentage must be between 0.10 and 100.');
        }
        if ($rebuy === false || $rebuy < 0.10 || $rebuy > 100) {
            throw new RuntimeException($symbol . ': rebuy percentage must be between 0.10 and 100.');
        }
        if ($budget === false || $budget < 1 || $budget > 100000) {
            throw new RuntimeException($symbol . ': budget must be between 1 and 100000 MINTME.');
        }
        $clean[$symbol] = [
            'enabled' => !empty($item['enabled']) ? 1 : 0,
            'sell' => (float)$sell,
            'rebuy' => (float)$rebuy,
            'budget' => (float)$budget,
        ];
    }
    if (!$clean) {
        throw new RuntimeException('Enter at least one TOKEN_MINTME market.');
    }
    if (!$db->query('UPDATE mintme_settings SET enabled=0')) {
        throw new RuntimeException('Could not update MintMe settings.');
    }
    $stmt = mm_prepare($db, "INSERT INTO mintme_settings
        (symbol, enabled, sell_percent, rebuy_percent, budget_mintme)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE enabled=VALUES(enabled), sell_percent=VALUES(sell_percent),
        rebuy_percent=VALUES(rebuy_percent), budget_mintme=VALUES(budget_mintme), last_error=NULL");
    foreach ($clean as $symbol => $v) {
        $stmt->bind_param('siddd', $symbol, $v['enabled'], $v['sell'], $v['rebuy'], $v['budget']);
        if (!$stmt->execute()) {
            throw new RuntimeException('Could not save settings for ' . $symbol . '.');
        }
    }
    $stmt->close();
}

function mm_floor_amount(float $qty, int $precision): string
{
    $precision = max(0, min(8, $precision));
    $scale = 10 ** $precision;
    $floored = floor(($qty + 1e-12) * $scale) / $scale;
    return number_format($floored, $precision, '.', '');
}

function mm_set_row_error(mysqli $db, string $symbol, string $message): void
{
    $stmt = mm_prepare($db, 'UPDATE mintme_settings SET last_error=? WHERE symbol=?');
    $stmt->bind_param('ss', $message, $symbol);
    $stmt->execute();
    $stmt->close();
}

function mm_record_trade(mysqli $db, string $symbol, string $side, array $order, array $fill, float $pnl = 0.0): void
{
    $orderId = isset($order['orderId']) ? (int)$order['orderId'] : null;
    $qty = $fill['qty'];
    $quote = $fill['quote'];
    $price = $fill['price'];
    $commission = $fill['commission'];
    $commissionAsset = $fill['commission_asset'];
    $status = (string)($order['status'] ?? 'UNKNOWN');
    $order['_fee_info'] = [
        'api_commission' => $commission,
        'api_commission_asset' => $commissionAsset,
        'calc_fee_mintme_1pct' => round($quote * 0.01, 8),
        'quote_amount' => $quote,
    ];
    $json = json_encode($order, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $stmt = mm_prepare($db, "INSERT INTO mintme_trades
        (symbol, side, order_id, quantity, quote_amount, average_price,
         commission_total, commission_asset, realised_pnl, status, response_json)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssiddddsdss', $symbol, $side, $orderId, $qty, $quote, $price,
        $commission, $commissionAsset, $pnl, $status, $json);
    if (!$stmt->execute()) {
        throw new RuntimeException('Could not save MintMe trade.');
    }
    $stmt->close();
}

function mm_execute(MintMeClient $api, array $rules, string $action, string $amount, float $refPrice): array
{
    sleep(1);
    $base = (string)$rules['base'];
    $quote = (string)$rules['quote'];
    $placed = $api->placeMarket($base, $quote, $action, $amount);
    if ((int)($placed['result'] ?? 0) !== 1 || empty($placed['orderId'])) {
        $msg = (string)($placed['message'] ?? $placed['errorCode'] ?? 'Order was not placed');
        throw new RuntimeException($msg);
    }
    $id = (int)$placed['orderId'];
    $detail = $placed;
    try {
        $detail = $api->order($id, $base, $quote);
    } catch (Throwable $e) {
        $detail = $placed;
    }
    $status = (string)($detail['status'] ?? $placed['status'] ?? '');
    if ($status === 'open' || $status === 'partially_filled') {
        sleep(1);
        try {
            $api->cancel($id, $base, $quote);
        } catch (Throwable $e) {
            // The unfilled rest may already be gone.
        }
        try {
            $detail = $api->order($id, $base, $quote);
            $status = (string)($detail['status'] ?? $status);
        } catch (Throwable $e) {
        }
    }
    $filled = (float)($detail['filledAmount'] ?? $placed['filledAmount'] ?? 0);
    if ($filled <= 0) {
        throw new RuntimeException('Order was not filled.');
    }
    $avg = (float)($detail['averagePrice'] ?? 0);
    if ($avg <= 0) {
        $avg = $refPrice;
    }
    $fee = (float)($detail['fee'] ?? 0);
    $feeCur = (string)($detail['feeCurrency'] ?? $quote);
    return [
        'orderId' => $id,
        'status' => $status !== '' ? $status : 'filled',
        'qty' => $filled,
        'price' => $avg,
        'quote' => $filled * $avg,
        'commission' => $fee,
        'commission_asset' => $feeCur,
        'base' => $base,
        'raw' => $detail,
    ];
}

function mm_scale_buy(mysqli $db, MintMeClient $api, array $current, array $rules, float $price, float $budget, string $symbol, string $why): string
{
    $precision = (int)($rules['amount_precision'] ?? 4);
    $minAmount = (float)($rules['min_amount'] ?? 0);
    $minValue = (float)($rules['min_order_value'] ?? 0);
    $bonding = ($rules['type'] ?? '') === 'bonding_curve';
    $free = $api->free('MINTME');
    if ($free + 1e-8 < $budget) {
        throw new RuntimeException('Insufficient free MINTME.');
    }
    if ($bonding) {
        if ($minValue > 0 && $budget < $minValue) {
            throw new RuntimeException('Configured budget is below the exchange minimum.');
        }
        $amount = number_format($budget, 8, '.', '');
    } else {
        $qty = mm_floor_amount($budget / $price, $precision);
        if ((float)$qty <= 0 || ($minAmount > 0 && (float)$qty < $minAmount) || ($minValue > 0 && (float)$qty * $price < $minValue)) {
            throw new RuntimeException('Buy amount is below the exchange minimum.');
        }
        $amount = $qty;
    }
    $fill = mm_execute($api, $rules, 'buy', $amount, $price);
    $netQty = $fill['qty'];
    if ($fill['commission_asset'] === $rules['base']) {
        $netQty -= $fill['commission'];
    }
    $thisCost = $fill['quote'];
    if ($fill['commission_asset'] === 'MINTME') {
        $thisCost += $fill['commission'];
    }
    if ($netQty <= 0) {
        throw new RuntimeException('Net bought quantity is zero after commission.');
    }
    mm_record_trade($db, $symbol, 'BUY', ['orderId' => $fill['orderId'], 'status' => $fill['status'], 'detail' => $fill['raw']], $fill);
    $newQty = (float)$current['position_qty'] + $netQty;
    $newCost = (float)$current['entry_quote_cost'] + $thisCost;
    $avg = $newCost / $newQty;
    $stmt = mm_prepare($db, "UPDATE mintme_settings SET cycle_state='WAIT_SELL', position_qty=?, entry_price=?, entry_quote_cost=?, last_action='BUY', last_error=NULL WHERE symbol=?");
    $px = $fill['price'];
    $stmt->bind_param('ddds', $newQty, $px, $newCost, $symbol);
    $stmt->execute();
    $stmt->close();
    return $symbol . ': ' . $why . ' bought ' . rtrim(rtrim(number_format($netQty, 8, '.', ''), '0'), '.')
        . ' at ' . number_format($fill['price'], 8, '.', '') . ' (avg cost ' . number_format($avg, 8, '.', '') . ')';
}

function mm_scale_sell(mysqli $db, MintMeClient $api, array $current, array $rules, float $price, float $budget, string $symbol, string $why): string
{
    $precision = (int)($rules['amount_precision'] ?? 4);
    $minAmount = (float)($rules['min_amount'] ?? 0);
    $minValue = (float)($rules['min_order_value'] ?? 0);
    $sellQuote = min($budget, (float)$current['position_qty'] * $price);
    $sellQty = $sellQuote / $price;
    $freeBase = $api->free((string)$rules['base']);
    $sellQty = min($sellQty, $freeBase, (float)$current['position_qty']);
    $qtyText = mm_floor_amount($sellQty, $precision);
    if ((float)$qtyText <= 0 || ($minAmount > 0 && (float)$qtyText < $minAmount) || ($minValue > 0 && (float)$qtyText * $price < $minValue)) {
        throw new RuntimeException('Sell quantity below exchange minimum.');
    }
    $fill = mm_execute($api, $rules, 'sell', $qtyText, $price);
    $gross = $fill['quote'];
    if ($fill['commission_asset'] === 'MINTME') {
        $gross -= $fill['commission'];
    }
    $costBasis = (float)$current['entry_quote_cost'] * min(1.0, $fill['qty'] / max(1e-18, (float)$current['position_qty']));
    $pnl = $gross - $costBasis;
    mm_record_trade($db, $symbol, 'SELL', ['orderId' => $fill['orderId'], 'status' => $fill['status'], 'detail' => $fill['raw']], $fill, $pnl);
    $newQty = max(0.0, (float)$current['position_qty'] - $fill['qty']);
    $newCost = max(0.0, (float)$current['entry_quote_cost'] - $costBasis);
    $newEntry = $newQty > 0 ? $fill['price'] : 0.0;
    $state = $newQty > 0 ? 'WAIT_SELL' : 'BUY';
    $stmt = mm_prepare($db, "UPDATE mintme_settings SET cycle_state=?, position_qty=?, entry_price=?, entry_quote_cost=?, last_sell_price=?, last_sell_qty=?, realised_pnl=realised_pnl+?, last_action='SELL', last_error=NULL WHERE symbol=?");
    $px = $fill['price'];
    $fq = $fill['qty'];
    $stmt->bind_param('sdddddds', $state, $newQty, $newEntry, $newCost, $px, $fq, $pnl, $symbol);
    $stmt->execute();
    $stmt->close();
    return $symbol . ': ' . $why . ' sold ' . rtrim(rtrim(number_format($fill['qty'], 8, '.', ''), '0'), '.')
        . ' at ' . number_format($fill['price'], 8, '.', '') . '; P/L ' . number_format($pnl, 4, '.', '') . ' MINTME';
}

function mm_run_pair(mysqli $db, MintMeClient $api, array $row): string
{
    $symbol = (string)$row['symbol'];
    $lockName = 'mm_' . md5($symbol);
    $lock = mm_prepare($db, 'SELECT GET_LOCK(?, 0)');
    $lock->bind_param('s', $lockName);
    $lock->execute();
    $lock->bind_result($gotLock);
    $lock->fetch();
    $lock->close();
    if ((int)$gotLock !== 1) {
        return $symbol . ': skipped (another cycle is running)';
    }
    try {
        $safe = $db->real_escape_string($symbol);
        $res = $db->query("SELECT * FROM mintme_settings WHERE symbol='" . $safe . "'");
        $current = $res ? $res->fetch_assoc() : null;
        if (!$current || (int)$current['enabled'] !== 1) {
            return $symbol . ': disabled';
        }
        $price = $api->price($symbol);
        $rules = $api->marketRules($symbol);
        $budget = (float)$current['budget_mintme'];
        $stepDown = max(0.1, (float)$current['rebuy_percent']);
        $stepUp = max(0.1, (float)$current['sell_percent']);
        $qty = (float)$current['position_qty'];
        $lastBuy = (float)$current['entry_price'];
        if ($qty <= 0) {
            return mm_scale_buy($db, $api, $current, $rules, $price, $budget, $symbol, 'first buy');
        }
        $dropTarget = $lastBuy * (1 - $stepDown / 100);
        $riseTarget = $lastBuy * (1 + $stepUp / 100);
        if ($price <= $dropTarget + 1e-12) {
            return mm_scale_buy($db, $api, $current, $rules, $price, $budget, $symbol, 'scale-in');
        }
        if ($price >= $riseTarget - 1e-12) {
            return mm_scale_sell($db, $api, $current, $rules, $price, $budget, $symbol, 'scale-out');
        }
        return $symbol . ': holding; buy more at or below ' . number_format($dropTarget, 8, '.', '')
            . ', sell more at or above ' . number_format($riseTarget, 8, '.', '');
    } catch (Throwable $e) {
        mm_set_row_error($db, $symbol, mb_substr($e->getMessage(), 0, 1000));
        throw $e;
    } finally {
        $release = mm_prepare($db, 'SELECT RELEASE_LOCK(?)');
        $release->bind_param('s', $lockName);
        $release->execute();
        $release->close();
    }
}

function mm_run_cycle(mysqli $db): array
{
    $control = mm_control($db);
    if ((int)$control['running'] !== 1) {
        throw new RuntimeException('Engine is stopped. Start it before running a cycle.');
    }
    $api = mm_client();
    $settings = mm_get_settings($db);
    $messages = [];
    foreach ($settings as $row) {
        if ((int)$row['enabled'] !== 1) {
            continue;
        }
        try {
            $messages[] = mm_run_pair($db, $api, $row);
        } catch (Throwable $e) {
            $messages[] = $row['symbol'] . ': ERROR — ' . $e->getMessage();
        }
    }
    $lastError = '';
    foreach ($messages as $message) {
        if (str_contains($message, 'ERROR')) {
            $lastError .= $message . "\n";
        }
    }
    $stmt = mm_prepare($db, 'UPDATE mintme_control SET last_run_at=NOW(), last_error=? WHERE id=1');
    $stmt->bind_param('s', $lastError);
    $stmt->execute();
    $stmt->close();
    return $messages;
}

if (defined('MM_INCLUDE_ONLY')) {
    return;
}

try {
    mm_tables($conn);
    $action = (string)($_POST['action'] ?? $_GET['action'] ?? 'status');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        mm_require_csrf();
    }
    if ($action === 'save_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        mm_save_settings($conn, $_POST['coins'] ?? []);
        mm_redirect('saved=1');
    }
    if ($action === 'start' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $count = (int)($conn->query('SELECT COUNT(*) AS n FROM mintme_settings WHERE enabled=1')->fetch_assoc()['n'] ?? 0);
        if ($count < 1) {
            throw new RuntimeException('Enable at least one pair before starting the engine.');
        }
        $conn->query('UPDATE mintme_control SET running=1, last_error=NULL WHERE id=1');
        mm_redirect('started=1');
    }
    if ($action === 'stop' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $conn->query('UPDATE mintme_control SET running=0 WHERE id=1');
        mm_redirect('stopped=1');
    }
    if ($action === 'run_cycle' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $messages = mm_run_cycle($conn);
        mm_json(['ok' => true, 'messages' => $messages, 'last_run_at' => date('Y-m-d H:i:s')]);
    }
    if ($action === 'status') {
        mm_json(['ok' => true, 'control' => mm_control($conn), 'settings' => array_values(mm_get_settings($conn))]);
    }
    throw new RuntimeException('Unknown action.');
} catch (Throwable $e) {
    if (($_POST['action'] ?? '') === 'run_cycle') {
        mm_json(['ok' => false, 'error' => $e->getMessage()], 400);
    }
    mm_redirect('error=' . rawurlencode($e->getMessage()));
}
