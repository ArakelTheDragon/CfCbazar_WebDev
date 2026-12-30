<?php
/**
 * /diy/admin_autotrader/index.php
 * Chooser for the separate Bybit and MintMe autotraders.
 */
declare(strict_types=1);

$rootPath = dirname(__DIR__, 2);
$reusablePath = $rootPath . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once $rootPath . '/includes/settings_global.php';

cfc_page_init([
    'url' => '/diy/admin_autotrader/index.php',
    'parent_url' => '/diy/index.php',
    'title' => 'AutoTrader',
    'template' => 'Generic',
    'meta_title' => 'AutoTrader',
    'meta_desc' => 'Choose the Bybit or MintMe autotrader.',
    'need_login' => true,
    'need_admin' => true,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

render_header($title, $meta_desc);
?>
<main class="content">
<div class="container">
    <h1>AutoTrader</h1>
    <div class="info-card">
        <p>Two separate systems. Open positions stay in their own database and are not shared.</p>
        <p>
            <a href="/diy/admin_autotrader/bybit/"><button type="button">Bybit</button></a>
            <a href="/diy/admin_autotrader/mintme/" style="margin-left:1em"><button type="button">MintMe</button></a>
        </p>
        <p>Bybit trades USDC pairs. MintMe trades TOKEN/MINTME pairs, including WorkTH_MINTME.</p>
    </div>
</div>
</main>
