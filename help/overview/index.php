<?php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url'        => 'overview',
    'parent_url' => '/help/overview/',
    'title'      => 'CfCbazar Overview & Help',
    'template'   => 'Generic',
    'meta_title' => 'CfCbazar Overview & Help Center',
    'meta_desc'  => 'CfCbazar overview: DIY guides, open source web games, Free TV, music and Smart Deals.',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

render_header($title, $meta_desc);   

// --- page body ---
echo '<main class="content">';
echo '<h1>CfCbazar Overview & Help</h1>';

echo '<h2>What is CfCbazar?</h2>';
echo '<p>DIY digital brand with guides, open source web games, Free TV, music and Smart Deals.</p>';

echo '<h2>Core Sections</h2>';
echo '<ul>';
echo '<li>DIY Guides &amp; Tools – under /diy/</li>';
echo '<li>Open Source Web Games – under /games/</li>';
echo '<li>CfC Free TV – public-domain playlist</li>';
echo '<li>Music</li>';
echo '<li>Smart Deals</li>';
echo '</ul>';

echo '<p><strong>Note:</strong> WorkToken system and WTK ORPG are deprecated.</p>';

// --- mandatory footer ---
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/help/overview.php",
    "Source Code"
);
?>