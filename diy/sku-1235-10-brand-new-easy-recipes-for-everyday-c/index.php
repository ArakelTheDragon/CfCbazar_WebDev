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
    'url' => '/diy/sku-1235-10-brand-new-easy-recipes-for-everyday-c/',
    'parent_url' => '/diy',
    'title' => "10 Brand-New Easy Recipes for Everyday Cooking \u2013 Quick Affordable Meals | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: 10 Brand-New Easy Recipes for Everyday Cooking \u2013 Quick Affordable Meals. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1235";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "10 Brand-New Easy Recipes for Everyday Cooking \u2013 Quick Affordable Meals",
  'description' => "Digital eGuide: 10 Brand-New Easy Recipes for Everyday Cooking \u2013 Quick Affordable Meals. Instant download PDF/DOCX.",
  'category' => "Cookbooks & Food",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317606508848",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
