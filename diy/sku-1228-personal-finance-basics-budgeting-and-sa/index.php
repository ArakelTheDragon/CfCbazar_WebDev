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
    'url' => '/diy/sku-1228-personal-finance-basics-budgeting-and-sa/',
    'parent_url' => '/diy',
    'title' => "Personal Finance Basics: Budgeting and Saving | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Personal Finance Basics: Budgeting and Saving. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1228";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Personal Finance Basics: Budgeting and Saving",
  'description' => "Digital eGuide: Personal Finance Basics: Budgeting and Saving. Instant download PDF/DOCX.",
  'category' => "Business & Productivity",
  'price' => 1.99,
  'ebay' => null,
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
