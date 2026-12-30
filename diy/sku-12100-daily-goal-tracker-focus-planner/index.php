<?php
declare(strict_types=1);
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';
require_once __DIR__ . '/../../includes/sku_article.php';
cfc_page_init([
    'url' => '/diy/sku-12100-daily-goal-tracker-focus-planner/',
    'parent_url' => '/diy',
    'title' => "Daily Goal Tracker Focus Planner | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Daily Goal Tracker Focus Planner. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "12100";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Daily Goal Tracker Focus Planner",
  'description' => "Digital eGuide: Daily Goal Tracker Focus Planner. Instant download PDF/DOCX.",
  'category' => "Business & Productivity",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/318772655827",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
