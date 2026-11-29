<?php
// /help/speed-test.php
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
$url        = "how-our-speed-test-works";
$parent_url = "/help/how-our-speed-test-works/";
$title      = "How the Speed Test Works";
$template   = "Generic";
$meta_title = "CfCbazar Speed Test – How It Works";
$meta_desc  = "Explanation of the CfCbazar parallel-stream internet speed test, results and torrent estimate.";

$full_url   = build_full_url($parent_url);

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
render_header($title, $meta_desc);

echo '<main class="content">';
echo '<h1>How the Speed Test Works</h1>';

echo '<p>The CfCbazar Speed Test is a parallel-stream download benchmark. It measures real download capacity under multiple concurrent connections.</p>';

echo '<h2>How the test runs</h2>';
echo '<ol>';
echo '<li>Starts with 2 parallel streams and increases up to 8.</li>';
echo '<li>Each group downloads different sized files (1 MB – 1.5 GB) for a fixed short timeout (2 seconds).</li>';
echo '<li>Speed of every stream is measured in real time and summed for that group.</li>';
echo '<li>A live chart shows the total speed for each parallel-stream count.</li>';
echo '</ol>';

echo '<h2>Results explained</h2>';
echo '<ul>';
echo '<li><strong>Max Achievable</strong> – highest speed recorded across the groups (after dropping the lowest outlier).</li>';
echo '<li><strong>This Device</strong> – average of the remaining group speeds. Reflects what this browser/device can sustain.</li>';
echo '<li><strong>Torrent Estimate</strong> – “This Device” speed multiplied by 35. Rough indication of potential multi-connection download performance (e.g. torrents).</li>';
echo '</ul>';

echo '<h2>Notes</h2>';
echo '<ul>';
echo '<li>Results depend on your connection, browser, device and current network conditions.</li>';
echo '<li>The test uses public image hosts and Cloudflare speed endpoints.</li>';
echo '<li>Debug console (collapsible) shows detailed per-stream logs.</li>';
echo '</ul>';

echo '<p>Try the live tool: <a href="/diy/speed/">/diy/speed/</a></p>';
echo '</main>';

cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/help/speed-test.php",
    "Source Code"
);
include_footer();
close_database();
?>