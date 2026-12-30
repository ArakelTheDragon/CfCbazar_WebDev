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
    'url' => '/diy/sku-1243-undated-digital-budget-planner-full-50-6/',
    'parent_url' => '/diy',
    'title' => "Undated Digital Budget Planner Full 50-60 Page Layout Guide | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Undated Digital Budget Planner Full 50-60 Page Layout Guide. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1243";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Undated Digital Budget Planner Full 50-60 Page Layout Guide",
  'description' => "Digital eGuide: Undated Digital Budget Planner Full 50-60 Page Layout Guide. Instant download PDF/DOCX.",
  'category' => "Business & Productivity",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317783370783",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
