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
    'url' => '/diy/sku-12106-cute-animal-coloring-book-24-pages/',
    'parent_url' => '/diy',
    'title' => "Cute Animal Coloring Book 24 Pages | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Cute Animal Coloring Book 24 Pages. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "12106";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Cute Animal Coloring Book 24 Pages",
  'description' => "Digital eGuide: Cute Animal Coloring Book 24 Pages. Instant download PDF/DOCX.",
  'category' => "Education & Kids",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/318843133316",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
