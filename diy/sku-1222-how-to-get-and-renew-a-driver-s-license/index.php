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
    'url' => '/diy/sku-1222-how-to-get-and-renew-a-driver-s-license/',
    'parent_url' => '/diy',
    'title' => "How to Get and Renew a Driver\u2019s License in the United States | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: How to Get and Renew a Driver\u2019s License in the United States. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1222";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "How to Get and Renew a Driver\u2019s License in the United States",
  'description' => "Digital eGuide: How to Get and Renew a Driver\u2019s License in the United States. Instant download PDF/DOCX.",
  'category' => "Digital Guides",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317420028902",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
