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
    'url' => '/diy/sku-1234-poster-a4-daily-planner-printable-to-do/',
    'parent_url' => '/diy',
    'title' => "Poster A4 Daily Planner: Printable To-Do List, Notes | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Poster A4 Daily Planner: Printable To-Do List, Notes. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1234";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Poster A4 Daily Planner: Printable To-Do List, Notes",
  'description' => "Digital eGuide: Poster A4 Daily Planner: Printable To-Do List, Notes. Instant download PDF/DOCX.",
  'category' => "Business & Productivity",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317638580497",
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
