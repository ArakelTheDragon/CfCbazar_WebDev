<?php
// /diy/sky-fix/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';
cfc_page_init([
    'url' => "/diy/sky-fix/index.php",
    'parent_url' => "/help",
    'title' => "CfCbazar Sky Fix Center",
    'template' => "Generic",
    'meta_title' => "CfCbazar Sky Fix Help | Guides, Troubleshooting & FAQs",
    'meta_desc' => "Find answers, guides, and troubleshooting tips for Sky TV and BB.",
    'need_session' => true,
    'need_login' => false,
    'need_cart' => false,
    'need_admin' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
$NEED_SESSION = true;
$NEED_LOGIN   = false;
$NEED_CART    = false;
$NEED_ADMIN   = false;
if (!function_exists('sky_fix_summary')) {
    function sky_fix_summary(string $text, int $limit = 180): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return '';
        }
        $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        if ($len <= $limit) {
            return $text;
        }
        $cut = function_exists('mb_substr')
            ? mb_substr($text, 0, $limit, 'UTF-8')
            : substr($text, 0, $limit);
        $space = function_exists('mb_strrpos')
            ? mb_strrpos($cut, ' ', 0, 'UTF-8')
            : strrpos($cut, ' ');
        if ($space !== false && $space > (int)($limit * 0.55)) {
            $cut = function_exists('mb_substr')
                ? mb_substr($cut, 0, $space, 'UTF-8')
                : substr($cut, 0, $space);
        }
        return rtrim($cut, " \t\n\r\0\x0B.,;:!-") . '…';
    }
}
$articles_file = __DIR__ . '/articles.json';
$articles = file_exists($articles_file)
    ? json_decode(file_get_contents($articles_file), true)
    : [];
if (!is_array($articles)) {
    $articles = [];
}
$email = $_SESSION['email'] ?? null;
$is_admin = false;
if ($email) {
    $stmt = $conn->prepare("SELECT status FROM users WHERE email = ?");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            if ((int)$row['status'] === 1) {
                $is_admin = true;
            }
        }
        $stmt->close();
    }
}


// --- B16 32-byte model: char-bytes in → title-bytes out ---
require_once __DIR__ . '/../../includes/tiny_model.php';
$modelFile = __DIR__ . '/../admin_b16/associations_b16_v5.json';

function sky_text_to_bytes(string $text, int $max = 32): array {
    $bytes = [];
    $len = min(strlen($text), $max);
    for ($i = 0; $i < $len; $i++) {
        $b = ord($text[$i]);
        if ($b >= 1 && $b <= 254) {
            $bytes[] = $b;
        }
    }
    return array_pad($bytes, 32, 0);
}

function sky_bytes_to_text(array $bytes): string {
    $s = '';
    foreach ($bytes as $b) {
        $b = (int)$b;
        if ($b < 1 || $b > 254) break;
        $s .= chr($b);
    }
    return $s;
}

// Public train on click: query text → article title
if (($_POST['action'] ?? '') === 'train_click') {
    header('Content-Type: application/json; charset=utf-8');
    $query = trim((string)($_POST['q'] ?? ''));
    $title = trim((string)($_POST['title'] ?? ''));
    if ($query === '' || $title === '') {
        echo json_encode(['success' => false]);
        exit;
    }
    $model = is_file($modelFile)
        ? TinyContextToBytesModel::fromJson(file_get_contents($modelFile))
        : new TinyContextToBytesModel();
    try {
        $model->train(
            sky_text_to_bytes($query),
            sky_text_to_bytes($title)
        );
        file_put_contents(
            $modelFile,
            json_encode($model->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Predict: query bytes → title bytes → match article
if (($_POST['action'] ?? '') === 'predict_search') {
    header('Content-Type: application/json; charset=utf-8');
    $query = trim((string)($_POST['q'] ?? ''));
    $suggestedId = null;
    $suggestedTitle = null;
    if ($query !== '' && is_file($modelFile)) {
        try {
            $model = TinyContextToBytesModel::fromJson(file_get_contents($modelFile));
            $pred = $model->predict(sky_text_to_bytes($query));
            $outTitle = sky_bytes_to_text($pred['output'] ?? []);
            if ($outTitle !== '') {
                $suggestedTitle = $outTitle;
                $best = null;
                $bestScore = 0;
                foreach ($articles as $art) {
                    $t = (string)($art['title'] ?? '');
                    $score = 0;
                    if (strcasecmp($t, $outTitle) === 0) $score = 100;
                    elseif (stripos($t, $outTitle) !== false) $score = 80;
                    elseif (stripos($outTitle, $t) !== false) $score = 60;
                    else {
                        similar_text(strtolower($t), strtolower($outTitle), $pct);
                        $score = (int)$pct;
                    }
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $best = (string)($art['id'] ?? '');
                    }
                }
                if ($bestScore >= 40) {
                    $suggestedId = $best;
                }
            }
        } catch (Throwable $e) {}
    }
    echo json_encode([
        'suggested' => $suggestedId,
        'title' => $suggestedTitle
    ]);
    exit;
}

render_header($title);
?>

<main class="content">
    <div class="container">

        <div class="help-hero">
            <h1>📘 CfCbazar Sky Fix Center</h1>
            <p>Find answers, guides, and troubleshooting tips for Sky TV and BB.</p>
            <?php if (!empty($articles)): ?>
                <span class="help-count">
                    <?= count($articles) ?> article<?= count($articles) === 1 ? '' : 's' ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if ($is_admin): ?>
            <div class="help-admin-bar">
                <a href="/diy/sky-fix/sky-fix.php">✏️ Admin: manage articles</a>
            </div>
        <?php endif; ?>

        <input
            type="search"
            id="help-search"
            class="help-search"
            placeholder="Search Sky Fix articles…"
            aria-label="Search Sky Fix articles"
        />

        <div id="help-status" class="help-status" role="status"></div>



        <div id="help-articles" class="help-grid" aria-live="polite">
            <?php if (empty($articles)): ?>
                <p class="help-empty">No Sky Fix articles yet.</p>
            <?php else: ?>
                <?php foreach ($articles as $article):
                    $titleRaw   = (string)($article['title'] ?? '');
                    $contentRaw = (string)($article['content'] ?? '');
                    $link       = trim((string)($article['link'] ?? ''));

                    if ($link === '') {
                        $href = '';
                    } elseif (preg_match('#^https?://#i', $link)) {
                        $href = $link;
                    } else {
                        $href = '/' . ltrim($link, '/');
                    }

                    $hasLink = $href !== '';
                    $displayContent = $hasLink
                        ? sky_fix_summary($contentRaw, 180)
                        : $contentRaw;

                    $searchBlob = mb_strtolower($titleRaw . ' ' . $contentRaw, 'UTF-8');
                ?>
                    <article
                        class="help-card"
                        id="article<?= htmlspecialchars((string)($article['id'] ?? '')) ?>"
                        data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <h3><?= htmlspecialchars($titleRaw) ?></h3>

                        <?php if ($displayContent !== ''): ?>
                            <p class="help-card-summary"><?= htmlspecialchars($displayContent) ?></p>
                        <?php endif; ?>

                        <?php if ($hasLink): ?>
                            <a
                                href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
                                class="help-card-link"
                                target="_blank"
                                rel="noopener"
                            >
                                Read more <span class="arrow" aria-hidden="true">→</span>
                            </a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

    </div>
</main>

<script>
(function () {
    'use strict';

    const searchBox = document.getElementById('help-search');
    const container = document.getElementById('help-articles');
    const status    = document.getElementById('help-status');

    // Train on Read more click with current search text
    container.addEventListener('click', async (e) => {
        const link = e.target.closest('a.help-card-link');
        if (!link) return;
        const card = link.closest('.help-card');
        if (!card) return;
        const title = (card.querySelector('h3')?.textContent || '').trim();
        const q = searchBox.value.trim();
        if (!q || !title) return;

        e.preventDefault();
        try {
            const body = new FormData();
            body.append('action', 'train_click');
            body.append('q', q);
            body.append('title', title);
            await fetch('', { method: 'POST', body });
        } catch (err) {}
        window.location.href = link.href;
    });

    const cards     = Array.from(container.querySelectorAll('.help-card'));

    const index = cards.map((card, i) => ({
        card,
        originalIndex: i,
        title: (card.querySelector('h3')?.textContent || '').toLowerCase(),
        text:  (card.dataset.search
                    || card.textContent
                    || '').toLowerCase()
    }));

    function reset() {
        index
            .slice()
            .sort((a, b) => a.originalIndex - b.originalIndex)
            .forEach(item => {
                item.card.style.display = '';
                item.card.style.outline = '';
                const badge = item.card.querySelector('.b16-badge');
                if (badge) badge.remove();
                container.appendChild(item.card);
            });
        status.textContent = '';
    }

    let predictTimer = null;
    searchBox.addEventListener('input', () => {
        const raw = searchBox.value.trim();
        const words = [...new Set(
            raw.toLowerCase().split(/\s+/).filter(Boolean)
        )];

        if (words.length === 0) {
            reset();
            return;
        }

        const scored = index.map(item => {
            let score = 0;
            for (const w of words) {
                if (item.title.includes(w)) score += 2;
                else if (item.text.includes(w)) score += 1;
            }
            return { ...item, score };
        });

        let matches = scored
            .filter(item => item.score > 0)
            .sort((a, b) =>
                b.score - a.score ||
                a.originalIndex - b.originalIndex
            );

        // Show keyword matches immediately
        scored.forEach(item => { item.card.style.display = 'none'; });
        matches.forEach(item => {
            item.card.style.display = '';
            container.appendChild(item.card);
        });
        status.textContent = matches.length
            ? `${matches.length} article${matches.length === 1 ? '' : 's'} by matching keywords.`
            : 'No articles found.';

        // Then refine with B16 suggestion
        clearTimeout(predictTimer);
        predictTimer = setTimeout(async () => {
            let suggestedId = null;
            try {
                const body = new FormData();
                body.append('action', 'predict_search');
                body.append('q', raw);
                const res = await fetch('', { method: 'POST', body });
                const data = await res.json();
                suggestedId = data.suggested || null;
            } catch (e) {}

            if (suggestedId || data.title) {
                let sugCard = suggestedId ? document.getElementById('article' + suggestedId) : null;
                if (!sugCard && data.title) {
                    // fallback find by title text
                    for (const item of index) {
                        if (item.title.includes(data.title.toLowerCase()) || data.title.toLowerCase().includes(item.title)) {
                            sugCard = item.card;
                            break;
                        }
                    }
                }
                if (sugCard) {
                    // Ensure it's in matches or add it
                    const existing = matches.find(m => m.card === sugCard);
                    if (!existing) {
                        matches.unshift({ card: sugCard, score: 999, originalIndex: -1 });
                    } else {
                        matches = matches.filter(m => m.card !== sugCard);
                        matches.unshift(existing);
                    }
                    sugCard.style.outline = '2px solid #4caf50';
                    sugCard.style.order = '-1';

                    // Add visible badge
                    let badge = sugCard.querySelector('.b16-badge');
                    if (!badge) {
                        badge = document.createElement('div');
                        badge.className = 'b16-badge';
                        badge.textContent = 'B16 suggested';
                        badge.style.cssText = 'background:#4caf50;color:#fff;font-size:0.75em;padding:2px 8px;border-radius:4px;display:inline-block;margin-bottom:6px;font-weight:bold;';
                        sugCard.insertBefore(badge, sugCard.firstChild);
                    }
                }
            }

            matches.forEach(item => {
                item.card.style.display = '';
                container.appendChild(item.card);
            });

            const hasSug = !!(suggestedId && document.getElementById('article' + suggestedId));
            const kwCount = matches.length - (hasSug ? 1 : 0);
            status.textContent = matches.length
                ? (hasSug
                    ? `B16 suggested first, then ${kwCount} by matching keywords.`
                    : `${matches.length} article${matches.length === 1 ? '' : 's'} by matching keywords. (no B16 match)`)
                : 'No articles found.';
        }, 300);
    });
})();
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/sky-fix",
    "Sky Fix Center Source Code"
);
?>