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
    'url' => '/diy/sku-1290-beginner-s-guide-to-meditation-and-mindf/',
    'parent_url' => '/diy',
    'title' => "Beginner\u2019s Guide to Meditation and Mindfulness | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Beginner\u2019s Guide to Meditation and Mindfulness. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1290";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Beginner\u2019s Guide to Meditation and Mindfulness",
  'description' => "Digital eGuide: Beginner\u2019s Guide to Meditation and Mindfulness. Instant download PDF/DOCX.",
  'category' => "Health & Wellness",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317420023754",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
