<?php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url'        => '/about.php',
    'parent_url' => '/',
    'title'      => 'About CfCbazar — DIY tools, guides, games & eGuides',
    'template'   => 'Generic',
    'meta_desc'  => 'CfCbazar is a DIY-built hub for free open-source tools, electronics guides, browser games, Free TV, and paid eBooks on eBay and Amazon KDP.',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

$gameCount = count(glob(__DIR__ . '/games/*', GLOB_ONLYDIR) ?: []);
$diyCount  = count(glob(__DIR__ . '/diy/*', GLOB_ONLYDIR) ?: []);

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

<p><strong>CfCbazar is DIY-built.</strong> We design and maintain free tools, electronics guides, browser games, and media in-house. The main entry point is the unified <a href="/diy/">DIY catalog</a> — not a reseller storefront.</p>

<p><strong>CfCbazar</strong> (short for <strong>“CfC Bazar”</strong>) publishes open-source DIY tools, project guides, Sky fix articles, Free TV, browser games, and paid eBooks. “Bazar” uses the Czech spelling of “bazaar” for a distinct search identity.</p>

<div class="about-stats">
  <div class="about-stat"><strong><?php echo (int) $diyCount; ?>+</strong> DIY projects</div>
  <div class="about-stat"><strong><?php echo (int) $gameCount; ?>+</strong> browser games</div>
  <div class="about-stat"><strong>2</strong> active book stores</div>
</div>

<h2>Primary hubs</h2>
<p class="about-links">
  <a href="/diy/">DIY catalog</a>
  <a href="/games/">Games</a>
  <a href="/diy/cfc-free-tv/">Free TV</a>
  <a href="/diy/sky-fix/">Sky fix guides</a>
  <a href="/help/">Help Center</a>
  <a href="/info.php">System info</a>
  <a href="https://github.com/ArakelTheDragon/CfCbazar_WebDev" target="_blank" rel="noopener">GitHub</a>
</p>

<h2>What you can use today</h2>
<ul class="about-list">
  <li><strong>DIY tools:</strong> calculators, speed and ping tests, photo tools, organizers, and more under <a href="/diy/">/diy</a>.</li>
  <li><strong>Electronics &amp; PIC guides:</strong> ESP8266 projects, power supplies, BJT motor control, and assembler tutorials.</li>
  <li><strong>Sky fix articles:</strong> broadband, Glass/Stream, and tariff notes in <a href="/diy/sky-fix/">sky-fix</a>.</li>
  <li><strong>Browser games:</strong> free playable games in the <a href="/games/">Games hub</a>.</li>
  <li><strong>Free TV &amp; playlists:</strong> on-site Free TV plus <a href="https://www.youtube.com/@cfcbazar/playlists" target="_blank" rel="noopener">@cfcbazar on YouTube</a>.</li>
  <li><strong>Help &amp; news:</strong> <a href="/help/">Help Center</a> and <a href="/diy/news/">News</a>.</li>
</ul>

<h2>Paid eBooks</h2>
<p>Paid editions of books we write are sold only on these active storefronts:</p>
<ul class="about-list">
  <li><strong>eBay:</strong> <a href="https://ebay.us/m/DM1tRs" target="_blank" rel="noopener">CfCbazar eBay store</a></li>
  <li><strong>Amazon KDP:</strong> <a href="https://www.amazon.com/stores/CfCbazar-Group/author/B0HJF163J2" target="_blank" rel="noopener">CfCbazar Group on Amazon</a></li>
</ul>
<p>Free versions of many guides stay on the site; paid editions support packaging and distribution.</p>

<h2>Media &amp; source code</h2>
<ul class="about-list">
  <li><strong>GitHub:</strong> <a href="https://github.com/ArakelTheDragon/CfCbazar_WebDev" target="_blank" rel="noopener">CfCbazar_WebDev</a> — public page sources and examples.</li>
  <li><strong>YouTube:</strong> <a href="https://www.youtube.com/@cfcbazar" target="_blank" rel="noopener">@cfcbazar</a>
    <ul>
      <li>Free TV / public-domain playlist: <a href="https://youtube.com/playlist?list=PLY4e42xsZig63V3ApQaBkjDLiBFB-C0eE" target="_blank" rel="noopener">watch</a></li>
      <li>More playlists: <a href="https://www.youtube.com/@cfcbazar/playlists" target="_blank" rel="noopener">browse</a></li>
    </ul>
  </li>
  <li><strong>Social:</strong>
    <a href="https://x.com/cfcbazargroup" target="_blank" rel="noopener">X</a>,
    <a href="https://www.facebook.com/share/1CshFfT6bG/" target="_blank" rel="noopener">Facebook</a>,
    <a href="https://www.tiktok.com/@cfcbazar" target="_blank" rel="noopener">TikTok</a>
  </li>
</ul>

<h2>Legacy note</h2>
<p>
  <span class="status-badge">Deprecated</span>
  An older WorkToken / platform-credit experiment (including token-tied games) is <strong>not active</strong> on this host and is not required to use any current tool, guide, or game.
</p>

<h2>Mission</h2>
<p>Practical skills, open tools, and accessible learning should be easy to find. CfCbazar puts calculators, circuit notes, fix articles, games, and eGuides in one place — built in-house, with “value for cents” as a guiding idea.</p>

<ul class="about-list">
  <li>Open-source style tools and browser games</li>
  <li>Electronics, PIC, and Sky fix guides under one catalog</li>
  <li>Free TV and curated playlists</li>
  <li>Independent project (not an LLC or SRO)</li>
</ul>

<p>Whether you are testing a circuit, checking ping, reading a Sky fix, or playing a short game, start at the <a href="/diy/">DIY catalog</a>.</p>

<br>
<a class="back-link" href="/help/">← Help Center</a>
 · <a class="back-link" href="/">Home</a>

<?php
echo '</main>';

cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/about.php",
    "Source Code"
);
