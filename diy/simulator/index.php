<?php
// /diy/simulator/index.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

$NEED_SESSION = true;
$NEED_LOGIN   = false;

$url        = '/diy/simulator/index.php';
$parent_url = '/diy';
$title      = 'Circuit Simulator';
$template   = 'Generic';
$meta_title = 'Free ESP32 and Arduino Circuit Simulator';
$meta_desc  = 'Wire a circuit, write firmware, and run ESP32, Arduino, and Pico boards in the browser.';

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

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

if (function_exists('setReturnUrl')) {}

// Simulator not ready for public use yet
show_disabled_message('under development');
