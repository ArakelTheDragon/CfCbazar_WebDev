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
    'url' => '/diy/sku-12130-everyday-kitchen-mastery/',
    'parent_url' => '/diy',
    'title' => "Everyday Kitchen Mastery – 144 Recipes with Costs & Benefits | CfCbazar",
    'template' => 'Generic',
    'meta_desc' => "Digital eGuide: Everyday Kitchen Mastery. 144 unique recipes with costs and benefits. Instant download PDF/DOCX.",
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$sku = "12130";

render_header($title, $meta_desc);
cfc_sku_article_body([
  'sku' => $sku,
  'name' => "Everyday Kitchen Mastery – 144 Recipes with Costs & Benefits",
  'description' => "Digital eGuide: Everyday Kitchen Mastery. 144 unique recipes from the CfCbazar kitchen series. Costs and benefits on every dish. Instant download PDF/DOCX.",
  'category' => "Cookbooks & Food",
  'price' => 14.99,
  'ebay' => "",
  'sample_html' => <<<HTML
<h3>Sample recipes</h3>
<p>Three recipes from the 144 in the full cookbook — each with time, servings, cost, benefit, ingredients, and method.</p>

<h3>1. Simple Chicken Noodle Soup</h3>
<p><strong>Time:</strong> 25 min &middot; <strong>Servings:</strong> 2 &middot; <strong>Cost:</strong> $7.70 total ($3.85 per serving) <em>(Estimated)</em></p>
<p><strong>Benefit:</strong> Adds protein so the meal stays filling. Uses vegetables for fiber and volume. Kept to a small grocery bill.</p>
<p><strong>Ingredients</strong></p>
<ul>
  <li>1 packet egg noodles</li>
  <li>1 bouillon cube or broth</li>
  <li>1 can cream of mushroom soup</li>
  <li>Optional: shredded chicken, frozen veggies</li>
</ul>
<p><strong>Method</strong></p>
<ol>
  <li>Boil noodles until soft.</li>
  <li>In a pot, mix soup, broth, and noodles.</li>
  <li>Add veggies or chicken and simmer for 10–15 minutes.</li>
  <li>Season with salt and pepper before serving.</li>
</ol>

<h3>2. Potato Egg Salad</h3>
<p><strong>Time:</strong> 20 min &middot; <strong>Servings:</strong> 2 &middot; <strong>Cost:</strong> $3.90 total ($1.95 per serving) <em>(Estimated)</em></p>
<p><strong>Benefit:</strong> Adds protein so the meal stays filling. Uses vegetables for fiber and volume. Built on cheap pantry staples.</p>
<p><strong>Ingredients</strong></p>
<ul>
  <li>2 boiled potatoes</li>
  <li>3 boiled eggs</li>
  <li>1 onion</li>
  <li>1 green pepper</li>
  <li>2 tbsp mayonnaise</li>
  <li>Salt, pepper</li>
</ul>
<p><strong>Method</strong></p>
<ol>
  <li>Chop the boiled potatoes and eggs.</li>
  <li>Mix with chopped onion, green pepper, and mayonnaise.</li>
  <li>Season to taste and chill before serving.</li>
</ol>

<h3>3. Muffin Tin Baked Eggs</h3>
<p><strong>Time:</strong> 15 min &middot; <strong>Servings:</strong> 2 &middot; <strong>Cost:</strong> $4.50 total ($2.25 per serving) <em>(Estimated)</em></p>
<p><strong>Benefit:</strong> Adds protein so the meal stays filling. Uses vegetables for fiber and volume. Kept to a small grocery bill.</p>
<p><strong>Ingredients</strong></p>
<ul>
  <li>4 eggs</li>
  <li>Cheese</li>
  <li>Chopped veggies (optional)</li>
  <li>Salt, pepper</li>
</ul>
<p><strong>Method</strong></p>
<ol>
  <li>Preheat oven to 180°C.</li>
  <li>Grease a muffin tin and crack an egg into each section.</li>
  <li>Add cheese or vegetables if using.</li>
  <li>Bake for 10–12 minutes or until the eggs are set to your liking.</li>
</ol>

<p><strong>License:</strong> Master Resell Rights (MRR). You may sell this ebook, offer it as a paid bonus, or include it in a paid bundle. You may not give the file away for free or claim you are the author. Author of record: CfCbazar Group.</p>
<p>The full cookbook includes all 144 recipes with costs and benefits on every dish. Instant download PDF/DOCX.</p>
HTML,
]);
cfc_page_end('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
