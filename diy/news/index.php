<?php
// /diy/news/index.php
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

$NEED_SESSION       = true;   // needed for getUserStatus() admin check
// $NEED_LOGIN       = false;
// $NEED_CART        = false;
// $NEED_ADMIN         = false;   // 1 — not enforced; page shows admin UI conditionally
// $NEED_MODERATOR     = false;   // 2
// $NEED_CONTRIBUTOR   = false;   // 3
// $NEED_VIP           = false;   // 4
// $NEED_STANDARD_USER = false;   // 5
// $IS_FRONTEND        = true;
// $IS_BACKEND         = false;

// ------------------------

// --- Page metadata -----------------------------------------------------------
$url        = "/diy/news/";
$parent_url = "/diy";
$title      = SITE_NAME . " News & Updates";
$template   = "Generic";
$meta_title = SITE_NAME . " News & Updates — WorkToken, WorkTHR & platform changes";
$meta_desc  = "Latest news and updates from " . SITE_NAME . " including WorkToken and WorkTHR announcements, platform changes, and mining tips.";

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
$full_url   = build_full_url($url);

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);// --------------------------------------------------------------------------
// Article Data Handling
// --------------------------------------------------------------------------
$jsonPath = __DIR__ . '/news.json';
$articles = [];
$feedbackMessage = '';

// Load articles from JSON
if (file_exists($jsonPath)) {
    $jsonData = file_get_contents($jsonPath);
    $data = json_decode($jsonData, true);

    if (json_last_error() === JSON_ERROR_NONE) {
        $articles = $data['articles'] ?? [];
    } else {
        $feedbackMessage = '<div class="error">❌ JSON format error: ' . htmlspecialchars(json_last_error_msg()) . '</div>';
    }
} else {
    $feedbackMessage = '<div class="error">❌ news.json not found at ' . htmlspecialchars($jsonPath) . '</div>';
}

// Admin check (uses active session email)
$status  = getUserStatus();
$isAdmin = ($status === 1);

// Handle Admin POST Actions
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Edit existing article
    if (isset($_POST['article_id'], $_POST['edited_content'])) {
        $id = (int)$_POST['article_id'];
        $editedContent = trim($_POST['edited_content']);

        foreach ($articles as &$article) {
            if ((int)$article['id'] === $id) {
                $article['content'] = $editedContent;
                break;
            }
        }
        unset($article);

        file_put_contents($jsonPath, json_encode(['articles' => $articles], JSON_PRETTY_PRINT));
        $feedbackMessage = '<div class="success">✅ Article updated successfully.</div>';
    }

    // Add new article
    if (isset($_POST['new_title'], $_POST['new_content'])) {
        $newTitle = trim($_POST['new_title']);
        $newContent = trim($_POST['new_content']);

        if ($newTitle !== '' && $newContent !== '') {
            $newId = empty($articles) ? 1 : max(array_column($articles, 'id')) + 1;
            $newArticle = [
                'id'      => $newId,
                'title'   => $newTitle,
                'content' => $newContent
            ];

            array_unshift($articles, $newArticle);
            file_put_contents($jsonPath, json_encode(['articles' => $articles], JSON_PRETTY_PRINT));
            $feedbackMessage = '<div class="success">✅ New article published successfully.</div>';
        }
    }
}

// --- render --------------------------------------------------------------
$safeSiteName = htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8');
$safeSiteUrl  = htmlspecialchars(SITE_URL,  ENT_QUOTES, 'UTF-8');

render_header($title);
?>

<main class="content">
    <div class="container" style="max-width: 900px; margin-top: 20px;">
        <h1 class="page-title">📰 <?= $safeSiteName ?> News &amp; Updates</h1>

        <?= $feedbackMessage ?>

        <div class="card" style="margin-bottom: 1.5em;">
            <input type="text" id="searchBox" placeholder="🔍 Search articles..." oninput="filterArticles()" style="width: 100%; padding: 0.6em; font-size: 1em; box-sizing: border-box;">
        </div>

        <?php if ($isAdmin): ?>
            <div class="card" style="margin-bottom: 2em; padding: 1.2em;">
                <h2>➕ Add New Article</h2>
                <form method="post">
                    <div class="input-group" style="margin-bottom: 0.8em;">
                        <input type="text" name="new_title" placeholder="Title" required style="width: 100%; padding: 0.5em; box-sizing: border-box;">
                    </div>
                    <div class="input-group" style="margin-bottom: 0.8em;">
                        <textarea name="new_content" rows="6" placeholder="Content (HTML allowed)" required style="width: 100%; padding: 0.5em; box-sizing: border-box;"></textarea>
                    </div>
                    <button type="submit" class="btn">📝 Publish Article</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (empty($articles)): ?>
            <div class="card">
                <p>No articles found.</p>
            </div>
        <?php else: ?>
            <?php foreach ($articles as $article): ?>
                <?php
                    $anchor   = 'article-' . (int)$article['id'];
                    $shareUrl = SITE_URL . '/diy/news/#' . $anchor;
                ?>
                <div class="news-item card article-block" style="margin-bottom: 1.5em; padding: 1.2em;">
                    <a id="<?= htmlspecialchars($anchor) ?>"></a>
                    <h2><?= htmlspecialchars($article['title']) ?></h2>

                    <div class="article-content" style="margin: 1em 0;">
                        <?= $article['content'] ?>
                    </div>

                    <div class="share-buttons" style="margin-top: 1em; font-size: 0.9em; opacity: 0.9;">
                        <span>🔗 Share:</span>
                        <a href="https://x.com/intent/tweet?url=<?= urlencode($shareUrl) ?>&text=<?= urlencode($article['title']) ?>" target="_blank" rel="noopener noreferrer">🐦 X</a> |
                        <a href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($shareUrl) ?>" target="_blank" rel="noopener noreferrer">📘 Facebook</a> |
                        <a href="https://t.me/share/url?url=<?= urlencode($shareUrl) ?>&text=<?= urlencode($article['title']) ?>" target="_blank" rel="noopener noreferrer">📨 Telegram</a>
                    </div>

                    <?php if ($isAdmin): ?>
                        <hr style="margin: 1.5em 0; border: 0; border-top: 1px solid #ccc;">
                        <details>
                            <summary style="cursor: pointer; font-weight: bold; color: #007bff;">✏️ Edit Article Content</summary>
                            <form method="post" style="margin-top: 1em;">
                                <input type="hidden" name="article_id" value="<?= (int)$article['id'] ?>">
                                <textarea name="edited_content" rows="5" style="width: 100%; padding: 0.5em; box-sizing: border-box;"><?= htmlspecialchars($article['content']) ?></textarea>
                                <button type="submit" class="btn" style="margin-top: 0.5em;">💾 Save Changes</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <h2>Need Help?</h2>
        <div class="contact card" style="margin-bottom: 2em;">
            <p>Email: <a href="mailto:CfCbazar@gmail.com">CfCbazar@gmail.com</a></p>
            <p>Website: <a href="<?= $safeSiteUrl ?>"><?= $safeSiteUrl ?></a></p>
        </div>
    </div>
</main>

<script>
function filterArticles() {
    const query = document.getElementById('searchBox').value.toLowerCase();
    const articles = document.querySelectorAll('.article-block');

    articles.forEach(article => {
        const text = article.innerText.toLowerCase();
        article.style.display = text.includes(query) ? '' : 'none';
    });
}
</script>

<?php
cfc_footer(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/news/index.php",
    "Source Code"
);
include_footer();
close_database();
?>
