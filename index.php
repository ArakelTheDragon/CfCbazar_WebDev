<?php
// /index.php

// -----------------------------------------------------------------------------
// Diagnostic switch (kept for compatibility, but debug output is removed)
// -----------------------------------------------------------------------------
defined('HOME_DIAGNOSTICS') || define('HOME_DIAGNOSTICS', false);

ini_set('display_errors', HOME_DIAGNOSTICS ? '1' : '0');
ini_set('display_startup_errors', HOME_DIAGNOSTICS ? '1' : '0');
error_reporting(E_ALL);

// Buffer output so sessions and headers can still work.
ob_start();

// =============================================================
// LOAD REUSABLE FUNCTIONS
// =============================================================

$reusablePath = __DIR__ . '/includes/reusable.php';

if (file_exists($reusablePath)) {
    require_once $reusablePath;
} else {
    die("Error: /includes/reusable.php library missing.");
}

// =============================================================
// SETTINGS
// =============================================================

require_once __DIR__ . '/includes/settings_global.php';

// =============================================================
// PAGE METADATA (before bootstrap so return URL is available)
// =============================================================

$url        = "/index.php";
$parent_url = NULL;
$title      = "Main home page";
$template   = "Generic";

$meta_title = "CfCbazar — DIY-made deals, tools, games & media";

$meta_desc = "CfCbazar is DIY-built. DIY Smart Deals, DIY tools, DIY games, and DIY-curated streams — designed and built in-house.";

$full_url   = build_full_url($url);

setReturnUrl($url);

// =============================================================
// SYSTEM
// =============================================================

enforce_https();
checkSystemFlags();

if (bootstrap() !== 0) {
    exit(1);
}

// =============================================================
// VISIT TRACKING
// =============================================================

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

// =============================================================
// HEADER
// =============================================================

render_header($title);

// =============================================================
// PAGE BODY
// =============================================================

echo '<main class="container home-container">';

// =============================================================
// WELCOME
// =============================================================
?>

<h1 class="page-title">CfCbazar</h1>

<section class="welcome-card">
    <h2>CfCbazar — DIY-made deals, tools, games & media.</h2>
    <p>
        Everything here is <strong>DIY-built</strong> in-house:
        DIY Smart Deals, DIY tools, DIY games, and DIY-curated streams.
    </p>
</section>

<?php
// =============================================================
// LATEST NEWS
// =============================================================
?>

<section class="card" id="latest-news">
    <h2>Latest News</h2>
    <p>We are depreciating our WorkToken and may come back to this in the future.</p>
    <p>Read the latest updates on the News page.</p>
    <p><a href="/news.php">View News</a></p>
</section>

<?php
// =============================================================
// EXPLORE CFCBAZAR
// =============================================================
?>

<section class="card" id="explore-cfcbazar">

    <h2>Explore CfCbazar</h2>

    <p>
        DIY-built sections only — tools, games, streams, and our own eBooks.
        Nothing on this page is a third-party catalog.
    </p>

    <!-- =====================================================
         ROTATING FEATURED CARDS (eBay + static, shuffled)
    ====================================================== -->

    <?php
    // 1) Live eBay listings (extract individual .ebay-card anchors)
    $featuredCards = [];

    if (function_exists('ebay_renderFeaturedCards')) {
        try {
            $rawHtml = ebay_renderFeaturedCards(
                wasPrice: 4.99,
                rotateMs: 8000,
                limit:    70,
                cacheTtl: 300
            );

            if (is_string($rawHtml) && $rawHtml !== ''
                && preg_match_all(
                    '~<a\b[^>]*class="[^"]*ebay-card[^"]*"[^>]*>.*?</a>~s',
                    $rawHtml,
                    $matches
                )
            ) {
                $featuredCards = $matches[0];
            }
        } catch (Throwable $e) {
            // Silently ignore API failures
        }
    }

    // 2) Static / curated cards (tools, games, TV, projects)
    $staticCardData = [
        [
            'title'    => 'DIY Tools',
            'subtitle' => 'Free open source tools',
            'url'      => '/diy/index.php',
            'emoji'    => '🛠️',
        ],
        [
            'title'    => 'DIY Games',
            'subtitle' => 'Free web games',
            'url'      => '/games/index.php',
            'emoji'    => '🎮',
        ],
        [
            'title'    => 'DIY Streams',
            'subtitle' => 'Playlists on YouTube',
            'url'      => 'https://www.youtube.com/@cfcbazar/playlists',
            'emoji'    => '📺',
        ],
        [
            'title'    => 'DIY Projects',
            'subtitle' => 'Open-source work we write ourselves',
            'url'      => 'https://github.com/ArakelTheDragon',
            'emoji'    => '🧪',
        ],
    ];

    if (function_exists('ebay_renderStaticCards')) {
        $staticHtml = ebay_renderStaticCards($staticCardData);

        if ($staticHtml !== ''
            && preg_match_all(
                '~<a\b[^>]*class="[^"]*ebay-card[^"]*"[^>]*>.*?</a>~s',
                $staticHtml,
                $sm
            )
        ) {
            $featuredCards = array_merge($featuredCards, $sm[0]);
        }
    }

    // 3) Shuffle for random start; clear baked-in .active; mark first card active
    if (!empty($featuredCards)) {
        shuffle($featuredCards);

        foreach ($featuredCards as $i => $card) {
            $card = preg_replace('/\s*\bactive\b/', '', $card);
            $card = preg_replace('/class="\s+/', 'class="', $card);
            $featuredCards[$i] = $card;
        }

        $featuredCards[0] = preg_replace(
            '~class="([^"]*?)ebay-card([^"]*?)"~',
            'class="$1ebay-card active$2"',
            $featuredCards[0],
            1
        );

        ?>
    <section class="ebay-rotator-container" aria-label="Featured Listings and Tools">
        <h2>DIY smart deals we put together. DIY-made.</h2>
        <div class="ebay-rotator" id="ebayRotator" data-rotate-ms="8000">
            <?php echo implode('', $featuredCards); ?>
        </div>
    </section>
        <?php
    }
    ?>

    <!-- =====================================================
         PERMANENT CATEGORY CARDS
    ====================================================== -->

    <h2>Explore by Category</h2>

    <div class="links-grid">

        <a href="https://ebay.us/m/DM1tRs"
           target="_blank" rel="noopener noreferrer" class="link-card">
            🚚
            <span>
                Visit our eBay Store<br>
                <small style="color:#b26a00;font-size:.78rem;font-weight:600;letter-spacing:.3px;">
                    Paid eBooks
                </small>
            </span>
        </a>

        <a href="https://www.amazon.com/stores/CfCbazar-Group/author/B0HJF163J2?ref=ap_rdr&shoppingPortalEnabled=true&ccs_id=d10f1d56-3d37-42e0-a7e1-6a95400bfe72"
           target="_blank" rel="noopener noreferrer" class="link-card">
            🚚
            <span>
                Visit our KDP Store<br>
                <small style="color:#b26a00;font-size:.78rem;font-weight:600;letter-spacing:.3px;">
                    Paid eBooks
                </small>
            </span>
        </a>

        <a href="/diy/index.php" class="link-card">
            🛠️
            <span>
                DIY Tools<br>
                <small style="color:#1b8a3a;font-size:.78rem;font-weight:600;letter-spacing:.3px;">
                    Free open source tools
                </small>
            </span>
        </a>

        <a href="/games/index.php" class="link-card">
            🎮
            <span>
                Games<br>
                <small style="color:#1b8a3a;font-size:.78rem;font-weight:600;letter-spacing:.3px;">
                    Free web games
                </small>
            </span>
        </a>

        <a href="https://www.youtube.com/@cfcbazar/playlists"
           target="_blank" rel="noopener noreferrer" class="link-card">
            📺
            <span>
                Free TV and Music<br>
                <small style="color:#1b8a3a;font-size:.78rem;font-weight:600;letter-spacing:.3px;">
                    Free on YouTube
                </small>
            </span>
        </a>

        <a href="/help/" class="link-card">
            ❓
            <span>
                Help Center<br>
                <small style="color:#1b8a3a;font-size:.78rem;font-weight:600;letter-spacing:.3px;">
                    Free System Tool
                </small>
            </span>
        </a>

    </div>

</section>

<?php

echo '</main>';

// =============================================================
// FOOTER
// =============================================================

cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/index.php",
    "Main Index Source Code"
);

include_footer();
close_database();
