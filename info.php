<?php
// /info.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ------------------------
// Load reusable functions
// ------------------------
$reusablePath = __DIR__ . '/includes/reusable.php';
if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

// ------------------------
// Settings
// ------------------------
require_once __DIR__ . '/includes/settings_global.php';

$NEED_SESSION       = false;
$NEED_LOGIN         = false;
$NEED_CART          = false;
$NEED_ADMIN         = false;
$NEED_MODERATOR     = false;
$NEED_CONTRIBUTOR   = false;
$NEED_VIP           = false;
$NEED_STANDARD_USER = false;

$IS_FRONTEND        = true;
$IS_BACKEND         = false;

// ------------------------

// --- Page metadata -----------------------------------------------------------
$url        = "/info.php";
$parent_url = null;
$title      = "Info page | " . SITE_NAME;
$template   = "Generic";
$meta_title = SITE_NAME . " system description, model and development plans.";
$meta_desc  = "CfCbazar is DIY-built. DIY Smart Deals, DIY tools, DIY games, and DIY-curated streams — designed and built in-house.";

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
// Load JSON data before header so we fail cleanly if the file is missing
$jsonPath = $_SERVER['DOCUMENT_ROOT'] . "/info.json";
$jsonData = [];
if (is_file($jsonPath)) {
    $jsonData = json_decode((string)file_get_contents($jsonPath), true) ?? [];
}

render_header($title);
?>
<style>
.info-page h1 {
    text-align: center;
    margin-bottom: 28px;
}
.info-page .card h2 {
    margin-bottom: 14px;
    padding-bottom: 8px;
    border-bottom: 2px solid var(--success-bg);
}
.info-page .card h3 {
    margin: 18px 0 8px;
    color: var(--primary-dark);
    font-size: 1.2rem;
}
.info-page .card h4 {
    margin: 14px 0 6px;
    color: var(--text);
    font-size: 1.05rem;
}
.info-page .muted {
    color: var(--text-light);
    font-size: 0.95rem;
}
.info-page ul {
    padding-left: 22px;
    margin-bottom: 12px;
}
.info-page li {
    margin-bottom: 6px;
}
.info-page hr {
    border: none;
    border-top: 1px solid var(--border);
    margin: 22px 0;
}
.info-page a {
    word-break: break-all;
}
.info-page code {
    background: #f3f5f7;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 0.9em;
}
</style>

<main class="content">
<div class="container info-page">

    <div class="card">
        <h2>DIY-built</h2>
        <p><strong>CfCbazar is DIY-built.</strong> Deals, tools, games, and media on this site are designed and built in-house. Specs and categories below describe that work — they are not a reseller catalog.</p>
        <p>Everything here is designed & built in-house.</p>
    </div>

    <h1><?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?> Strategy Overview</h1>

    <!-- BRAND -->
    <div class="card">
        <h2>Brand Identity</h2>
        <p><strong><?php echo htmlspecialchars($jsonData['brand']['name'] ?? ''); ?></strong></p>
        <p class="muted"><?php echo htmlspecialchars($jsonData['brand']['description'] ?? ''); ?></p>
        <h3>Core Ecosystem</h3>
        <ul>
            <?php if (!empty($jsonData['brand']['ecosystem'])): ?>
                <?php foreach ($jsonData['brand']['ecosystem'] as $item): ?>
                    <li><?php echo htmlspecialchars($item); ?></li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </div>

    <!-- PLATFORMS -->
    <div class="card">
        <h2>Platforms</h2>
        <?php if (!empty($jsonData['platforms'])): ?>
            <?php foreach ($jsonData['platforms'] as $platformName => $platform): ?>
                <h3><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $platformName))); ?></h3>
                <?php if (!empty($platform['role'])): ?>
                    <p class="muted"><?php echo htmlspecialchars($platform['role']); ?></p>
                <?php endif; ?>
                <?php if (!empty($platform['url'])): ?>
                    <p><a href="<?php echo htmlspecialchars($platform['url']); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($platform['url']); ?></a></p>
                <?php endif; ?>
                <?php if (!empty($platform['search_url'])): ?>
                    <p><a href="<?php echo htmlspecialchars($platform['search_url']); ?>" target="_blank" rel="noopener">Amazon KDP Search</a></p>
                <?php endif; ?>
                <?php if (!empty($platform['features'])): ?>
                    <ul>
                        <?php foreach ($platform['features'] as $feature): ?>
                            <li><?php echo htmlspecialchars($feature); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($platform['strategy'])): ?>
                    <h4>Strategy</h4>
                    <ul>
                        <?php foreach ($platform['strategy'] as $step): ?>
                            <li><?php echo htmlspecialchars($step); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($platform['playlists'])): ?>
                    <h4>Playlists</h4>
                    <ul>
                        <?php foreach ($platform['playlists'] as $playlist): ?>
                            <li>
                                <strong><?php echo htmlspecialchars($playlist['name'] ?? ''); ?></strong><br>
                                <a href="<?php echo htmlspecialchars($playlist['url'] ?? '#'); ?>" target="_blank" rel="noopener">Open Playlist</a><br>
                                <span class="muted"><?php echo htmlspecialchars($playlist['description'] ?? ''); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <hr>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- PRODUCTS -->
    <div class="card">
        <h2>Products</h2>
        <?php if (!empty($jsonData['products']['guides'])): ?>
            <h3>DIY Guides</h3>
            <ul>
                <?php foreach ($jsonData['products']['guides'] as $guide): ?>
                    <li><?php echo htmlspecialchars($guide); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (!empty($jsonData['products']['tools'])): ?>
            <h3>Tools</h3>
            <ul>
                <?php foreach ($jsonData['products']['tools'] as $tool): ?>
                    <li><?php echo htmlspecialchars($tool); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (!empty($jsonData['products']['entertainment'])): ?>
            <h3>Entertainment</h3>
            <?php if (!empty($jsonData['products']['entertainment']['playlists'])): ?>
                <h4>Playlists</h4>
                <ul>
                    <?php foreach ($jsonData['products']['entertainment']['playlists'] as $ent): ?>
                        <li><?php echo htmlspecialchars($ent); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (!empty($jsonData['products']['entertainment']['games'])): ?>
                <h4>Games</h4>
                <ul>
                    <?php foreach ($jsonData['products']['entertainment']['games'] as $game): ?>
                        <li><?php echo htmlspecialchars($game); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- DIRECTORY STRUCTURE -->
    <?php if (!empty($jsonData['directory_structure']['structure'])): ?>
        <div class="card">
            <h2>Directory &amp; File Structure</h2>
            <ul>
                <?php
                if (!function_exists('renderDirectory')) {
                    function renderDirectory($items) {
                        foreach ($items as $key => $value) {
                            echo '<li>';
                            if (is_array($value)) {
                                echo '<strong>' . htmlspecialchars($key) . '</strong> — <em class="muted">'
                                   . htmlspecialchars($value['description'] ?? 'Directory') . '</em>';
                                if (!empty($value['contents'])) {
                                    echo '<ul>';
                                    renderDirectory($value['contents']);
                                    echo '</ul>';
                                }
                            } else {
                                echo '<code>' . htmlspecialchars($key) . '</code> — ' . htmlspecialchars($value);
                            }
                            echo '</li>';
                        }
                    }
                }
                renderDirectory($jsonData['directory_structure']['structure']);
                ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- MARKETING PLAN -->
    <?php if (!empty($jsonData['marketing_plan']['phases'])): ?>
        <div class="card">
            <h2>Marketing Plan</h2>
            <?php foreach ($jsonData['marketing_plan']['phases'] as $phase): ?>
                <h3><?php echo htmlspecialchars($phase['order'] ?? ''); ?>. <?php echo htmlspecialchars($phase['name'] ?? ''); ?></h3>
                <?php if (!empty($phase['actions'])): ?>
                    <ul>
                        <?php foreach ($phase['actions'] as $action): ?>
                            <li><?php echo htmlspecialchars($action); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>
</main>
<?php
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/info.php",
    "Source Code"
);
include_footer();
close_database();
?>
