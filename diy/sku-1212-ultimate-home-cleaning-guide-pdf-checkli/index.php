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
    'url' => '/diy/sku-1212-ultimate-home-cleaning-guide-pdf-checkli/',
    'parent_url' => '/diy',
    'title' => "Ultimate Home Cleaning Guide PDF + Checklists & Templates | Digital Print | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Ultimate Home Cleaning Guide PDF + Checklists & Templates | Digital Print. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1212";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Ultimate Home Cleaning Guide PDF + Checklists & Templates | Digital Print",
  'description' => "Digital eGuide: Ultimate Home Cleaning Guide PDF + Checklists & Templates | Digital Print. Instant download PDF/DOCX.",
  'category' => "Digital Prints",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317400141930",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
