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
    'url' => '/diy/sku-1282-fitness-psychology/',
    'parent_url' => '/diy',
    'title' => "Fitness Psychology | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Fitness Psychology. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1282";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Fitness Psychology",
  'description' => "Digital eGuide: Fitness Psychology. Instant download PDF/DOCX.",
  'category' => "Health & Wellness",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/318574878673",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
