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
    'url' => '/diy/sku-12118-12118-the-abyssal-lattice/',
    'parent_url' => '/diy',
    'title' => "12118 The Abyssal Lattice | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: 12118 The Abyssal Lattice. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "12118";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "12118 The Abyssal Lattice",
  'description' => "Digital eGuide: 12118 The Abyssal Lattice. Instant download PDF/DOCX.",
  'category' => "Fiction",
  'price' => 1.99,
  'ebay' => null,
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
