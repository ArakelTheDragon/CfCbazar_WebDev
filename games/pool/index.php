<?php
// games/pool/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/games/pool/index.php',
    'parent_url' => '/games/pool',
    'title' => 'Pool',
    'template' => 'Generic',
    'meta_title' => 'Pool',
    'meta_desc' => 'Pool',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
render_header($title, $meta_desc);
?>

<style>
    #game-container {
        width: 100%;
        max-width: 1100px;
        margin: 0 auto;
        padding: 20px;
        text-align: center;
    }

    #pool-canvas {
        background: #0b5e2a;
        border: 4px solid #3b2a1a;
        border-radius: 8px;
        display: block;
        margin: 0 auto;
    }
</style>
<main class="content cfc-embed">
<style>
    #game-container {
        width: 100%;
        max-width: 1100px;
        margin: 0 auto;
        padding: 20px;
        text-align: center;
    }

    #pool-canvas {
        background: #0b5e2a;
        border: 4px solid #3b2a1a;
        border-radius: 8px;
        display: block;
        margin: 0 auto;
    }
</style>

<div id="game-container">
    <h1>Pool Billiard – Prototype</h1>
    <canvas id="pool-canvas" width="1000" height="500"></canvas>
</div>

<script src="js/game.js"></script>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games/pool/index.php',
    'Source Code'
);
