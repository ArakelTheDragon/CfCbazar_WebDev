<?php
// /help/overview.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ------------------------
// Load reusable functions
// ------------------------
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

// ------------------------
// Settings
// ------------------------
require_once __DIR__ . '/../../includes/settings_global.php';

// ------------------------

// --- Page metadata -----------------------------------------------------------
$url        = "overview";
$parent_url = "/help/overview/";
$title      = "CfCbazar Overview & Help";
$template   = "Generic";
$meta_title = "CfCbazar Overview & Help Center";
$meta_desc  = "CfCbazar overview: DIY guides, open source web games, Free TV, music and Smart Deals.";

// Absolute URL for canonical / share links
$full_url   = build_full_url($url);

setReturnUrl($url);

// ------------------------
// System
// ------------------------
enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {
    exit(1);
}

// Absolute URL for canonical / share links
$full_url   = build_full_url($parent_url);

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);
// <head>, CSS/JS from /assets/, nav
render_header($title, $meta_desc);   

// --- page body ---
echo '<main class="content">';
echo '<h1>CfCbazar Overview & Help</h1>';

echo '<h2>What is CfCbazar?</h2>';
echo '<p>DIY digital brand with guides, open source web games, Free TV, music and Smart Deals.</p>';

echo '<h2>Core Sections</h2>';
echo '<ul>';
echo '<li>DIY Guides &amp; Tools – under /diy/</li>';
echo '<li>Open Source Web Games – under /games/</li>';
echo '<li>CfC Free TV – public-domain playlist</li>';
echo '<li>Music</li>';
echo '<li>Smart Deals</li>';
echo '</ul>';

echo '<p><strong>Note:</strong> WorkToken system and WTK ORPG are depreciated.</p>';

// --- mandatory footer ---
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/help/overview.php",
    "Source Code"
);
include_footer();
close_database();
?>