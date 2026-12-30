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
    'url' => '/diy/sku-1213-php-sql-practical-guide-for-beginners-in/',
    'parent_url' => '/diy',
    'title' => "PHP SQL Practical Guide For Beginners/Intermediate V2 | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: PHP SQL Practical Guide For Beginners/Intermediate V2. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1213";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "PHP SQL Practical Guide For Beginners/Intermediate V2",
  'description' => "Digital eGuide: PHP SQL Practical Guide For Beginners/Intermediate V2. Instant download PDF/DOCX.",
  'category' => "Digital Guides",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317458564351",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
