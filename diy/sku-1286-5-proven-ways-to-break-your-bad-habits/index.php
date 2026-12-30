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
    'url' => '/diy/sku-1286-5-proven-ways-to-break-your-bad-habits/',
    'parent_url' => '/diy',
    'title' => "5 Proven Ways to Break Your Bad Habits | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: 5 Proven Ways to Break Your Bad Habits. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1286";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "5 Proven Ways to Break Your Bad Habits",
  'description' => "Digital eGuide: 5 Proven Ways to Break Your Bad Habits. Instant download PDF/DOCX.",
  'category' => "Health & Wellness",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/318579531392",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
