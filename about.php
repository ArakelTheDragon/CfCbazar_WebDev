<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$reusablePath = __DIR__ . '/includes/reusable.php';
if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

require_once __DIR__ . '/includes/settings_global.php';

$url = "about";
$parent_url = "/";
$title = "About CfCbazar";
$template = "Generic";
$meta_title = "About CfCbazar";
$meta_desc = "CfCbazar is DIY-built. We design and build deals, tools, games, and media in-house.";

$full_url = SITE_URL . $parent_url;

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
    slug: $url,
    parentUrl: $parent_url,
    title: $title,
    template: $template,
    metaTitle: $meta_title,
    metaDesc: $meta_desc
);
$gameCount = count(glob(__DIR__ . '/games/*', GLOB_ONLYDIR) ?: []);
$diyCount  = count(glob(__DIR__ . '/diy/*', GLOB_ONLYDIR) ?: []);
$assetPackCount = count(glob(__DIR__ . '/assets/files/*', GLOB_ONLYDIR) ?: []);

render_header($title, $meta_desc);

echo '<main class="content about-card">';
?>
<style>
.about-card { max-width: 900px; margin: 0 auto; }
.about-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin: 18px 0; }
.about-stat { border: 1px solid #ddd; border-radius: 10px; padding: 14px; text-align: center; }
.about-stat strong { display: block; font-size: 1.7rem; }
.status-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: .85rem; background: #f2f2f2; }
.about-list { line-height: 1.6; }
.about-links a { display: inline-block; margin: 4px 8px 4px 0; }
</style>

<h1>About CfCbazar</h1>

<p><strong>CfCbazar is DIY-built.</strong> We design and make our own deals, tools, games, and media. Everything here is designed & built in-house — not sourced from a reseller catalog.</p>

<p><strong>CfCbazar</strong> (short for <strong>“CfC Bazar”</strong>) publishes <strong>DIY games</strong>, <strong>DIY tools</strong>, DIY Smart Deals, DIY-curated streams, and our own eBooks.</p>

<p>“Bazar” uses the Czech spelling of “bazaar,” chosen for a distinct search identity and an international feel.</p>

<h2>Primary Hubs</h2>
<p class="about-links">
  <a href="https://cfcbazar.cloud-ip.cc/diy/index.php" target="_blank" rel="noopener">DIY Hub</a>
  <a href="https://cfcbazar.cloud-ip.cc/games/index.php" target="_blank" rel="noopener">Games Hub</a>
  <a href="https://cfcbazar.cloud-ip.cc/help/" target="_blank" rel="noopener">Help Center</a>
  <a href="https://www.youtube.com/@cfcbazar/playlists" target="_blank" rel="noopener">YouTube Playlists</a>
  <a href="https://github.com/ArakelTheDragon?tab=repositories" target="_blank" rel="noopener">GitHub Repositories</a>
</p>

<h2>What We Offer Today</h2>
<div class="about-stats">
  <div class="about-stat"><strong><?php echo $gameCount; ?>+</strong> DIY games</div>
  <div class="about-stat"><strong><?php echo $diyCount; ?>+</strong> DIY tools/guides</div>
  <div class="about-stat"><strong><?php echo $assetPackCount; ?>+</strong> free assets</div>
</div>

<ul class="about-list">
  <li><strong>Open-Source DIY Games:</strong> playable, educational, and maker-friendly browser games available in the <a href="https://cfcbazar.cloud-ip.cc/games/index.php" target="_blank" rel="noopener">Games Hub</a>.</li>
  <li><strong>Open-Source DIY Tools:</strong> calculators, simulators, generators, and electronics helpers (community use/adaptation) in the <a href="https://cfcbazar.cloud-ip.cc/diy/index.php" target="_blank" rel="noopener">DIY Hub</a>.</li>
  <li><strong>Free EGuides &amp; eBooks:</strong> recipes, tutorials, and structured how-to material published at no cost.</li>
  <li><strong>DIY Smart Deals:</strong> offers we put together ourselves.</li>
  <li><strong>Help &amp; News:</strong> searchable support articles, updates, and announcements via the <a href="https://cfcbazar.cloud-ip.cc/help/" target="_blank" rel="noopener">Help Center</a>.</li>
</ul>

<h2>Media &amp; Open-Source</h2>
<p>Media and code repositories for learning and reuse:</p>
<ul class="about-list">
  <li><strong>GitHub:</strong> <a href="https://github.com/ArakelTheDragon?tab=repositories" target="_blank" rel="noopener">ArakelTheDragon repositories</a> — open-source code, tools, and DIY projects.</li>
  <li><strong>YouTube:</strong> <a href="https://www.youtube.com/@cfcbazar/playlists" target="_blank" rel="noopener">@cfcbazar playlists</a>, including:
    <ul>
      <li>DIY TV stream (public domain movies): <a href="https://youtube.com/playlist?list=PLY4e42xsZig63V3ApQaBkjDLiBFB-C0eE&si=AQMngDzktg-JQerM" target="_blank" rel="noopener">watch</a></li>
      <li>Funny shorts: <a href="https://youtube.com/playlist?list=PLY4e42xsZig7EID6KrhCxpFWn8tzGLJm3&si=LfU7pQi94c5nDI4c" target="_blank" rel="noopener">watch</a></li>
      <li>DIY free music: <a href="https://youtube.com/playlist?list=PLY4e42xsZig5Yu7GZ6VN1OSn-0cy90yJu&si=bZgUchqo8bCTis4A" target="_blank" rel="noopener">listen</a></li>
    </ul>
  </li>
</ul>

<h2>DIY eBooks</h2>
<p>Paid editions of books we write, sold from our own storefronts:</p>
<ul class="about-list">
  <li><strong>eBay Store:</strong> <a href="https://ebay.us/m/DM1tRs" target="_blank" rel="noopener">CfCbazar eBay Store</a></li>
  <li><strong>Amazon KDP (Author Store):</strong> <a href="https://www.amazon.com/stores/CfCbazar-Group/author/B0HJF163J2?ref=ap_rdr&shoppingPortalEnabled=true&ccs_id=d10f1d56-3d37-42e0-a7e1-6a95400bfe72" target="_blank" rel="noopener">CfCbazar-Group on Amazon</a></li>
</ul>
<p><em>Note:</em> Free versions may remain available on CfCbazar; paid editions support expanded packaging/distribution.</p>

<h2>DIY rewards (paused)</h2>
<p>
  <span class="status-badge">Deprecated</span>
  CfCbazar previously operated a WorkToken model (blockchain-backed token + internal platform credits), including the token-dependent <strong>wtk-orpg</strong> game.
  This functionality is currently <strong>paused/deprecated</strong> and is not required for current platform use. We may revisit token rewards in the future.
</p>

<h2>Our Mission</h2>
<p>We believe creativity, practical skills, fair value, and accessible technology should be available to everyone. CfCbazar helps people build, learn, play, and access smart value, with “value for cents” as our core principle.</p>

<h3>Why CfCbazar?</h3>
<ul class="about-list">
  <li>Open-source DIY games and tools</li>
  <li>DIY guides and DIY Smart Deals</li>
  <li>DIY-curated streams</li>
  <li>Independent, community-focused development</li>
</ul>

<h2>Join the Movement</h2>
<p>Whether you are building circuits, writing code, playing DIY games, downloading templates, watching streams, or exploring DIY Smart Deals, CfCbazar puts practical tools, learning, and entertainment in one place.</p>
<p>CfCbazar is an independent project, not an LLC or SRO.</p>

<br>
<a class="back-link" href="/help/index.php">← Back to Help Center</a>

<div class="footer">
  © CfCbazar<br>
  <small>Updated dynamically from site structure.</small>
</div>
<?php
echo '</main>';

cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/about.php",
    "Source Code"
);
include_footer();
close_database();
?>
