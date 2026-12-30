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
    'url' => '/diy/sku-1201-10-easy-recipes-for-everyday-cooking-a-b/',
    'parent_url' => '/diy',
    'title' => "10 Easy Recipes for Everyday Cooking A beginner’s guide to meals on a budget V1 | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: 10 Easy Recipes for Everyday Cooking A beginner’s guide to meals on a budget V1. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "1201";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "10 Easy Recipes for Everyday Cooking A beginner’s guide to meals on a budget V1",
  'description' => "Digital eGuide: 10 Easy Recipes for Everyday Cooking A beginner’s guide to meals on a budget V1. Instant download PDF/DOCX.",
  'category' => "Cookbooks & Food",
  'price' => 1.99,
  'ebay' => "https://www.ebay.com/itm/317400135188",
  'sample_html' => <<<'HTML'

<div class="info-card card">
  <h2 style="margin-top:0">Sample preview</h2>
  <p>Whether you are cooking for the first time or want simple, affordable meals, this guide is built to help you succeed — no stress and no fancy tools.</p>
  <h3>What’s inside</h3>
  <ul>
    <li>10 beginner-friendly recipes</li>
    <li>Budget ingredients from any grocery store</li>
    <li>Prep times under 30 minutes</li>
    <li>Step-by-step instructions</li>
    <li>Categories: soup, salad, breakfast, cereal, eggs, and more</li>
  </ul>
  <h3>Table of contents</h3>
  <ol>
    <li>Simple Chicken Noodle Soup — 25 min — Soup</li>
    <li>Potato Egg Salad — 20 min — Salad</li>
    <li>Muffin Tin Baked Eggs — 15 min — Breakfast</li>
    <li>Cinnamon Crunch Cereal — 5 min — Cereal</li>
    <li>Hashbrown Breakfast Pizza — 15 min — Breakfast</li>
    <li>Shakshuka (Eggs in Tomato Sauce) — 20 min — Eggs</li>
    <li>Cheese Potato Pancakes — 20 min — Savory snack</li>
    <li>Baked Banana Oatmeal — 30 min — Sweet bake</li>
    <li>Tortilla Egg Wrap — 10 min — Wrap</li>
    <li>Budget French Toast — 10 min — Breakfast</li>
  </ol>
  <h3>1. Simple Chicken Noodle Soup</h3>
  <p><strong>Prep time:</strong> 25 min</p>
  <p><strong>Ingredients:</strong> egg noodles, bouillon or broth, cream of mushroom soup. Optional: shredded chicken, frozen vegetables.</p>
  <ol>
    <li>Boil the noodles until soft.</li>
    <li>In a pot, mix the soup, broth, and noodles.</li>
    <li>Add vegetables or chicken. Simmer 10–15 minutes.</li>
    <li>Season with salt and pepper.</li>
  </ol>
  <p class="muted">The full guide includes the other nine recipes, ingredient lists, and beginner tips. Delivered as a digital download after purchase.</p>
</div>

HTML
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
