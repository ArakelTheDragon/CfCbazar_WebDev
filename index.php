<?php
// /index.php
defined('HOME_DIAGNOSTICS') || define('HOME_DIAGNOSTICS', false);
ob_start();

$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url'        => '/index.php',
    'parent_url' => null,
    'title'      => 'CfCbazar — Free DIY Open Souce Tools, Circuits, Browser Games & paid eGuides',
    'template'   => 'Generic',
    'meta_title' => 'CfCbazar — Free DIY Open Souce Tools, Circuits, Browser Games & paid eGuides',
    'meta_desc'  => 'Free DIY tools, electronics guides, browser games, and eGuides from CfCbazar. Open-source calculators, Sky fix notes, and circuit projects.',
    'to_be_backuped' => true,
    'main_site' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);


// --- Unified B16 search across Sky Fix, DIY tools, Games, eBooks ---
require_once __DIR__ . '/includes/tiny_model.php';
$modelFile = __DIR__ . '/diy/admin_b16/associations_b16_v5.json';

function b16_text_to_bytes(string $text, int $max = 32): array {
    $bytes = [];
    $len = min(strlen($text), $max);
    for ($i = 0; $i < $len; $i++) {
        $b = ord($text[$i]);
        if ($b >= 1 && $b <= 254) $bytes[] = $b;
    }
    return array_pad($bytes, 32, 0);
}
function b16_bytes_to_text(array $bytes): string {
    $s = '';
    foreach ($bytes as $b) {
        $b = (int)$b;
        if ($b < 1 || $b > 254) break;
        $s .= chr($b);
    }
    return $s;
}

if (($_POST['action'] ?? '') === 'train_click') {
    header('Content-Type: application/json');
    $q = trim((string)($_POST['q'] ?? ''));
    $title = trim((string)($_POST['title'] ?? ''));
    if ($q && $title) {
        $model = is_file($modelFile) ? TinyContextToBytesModel::fromJson(file_get_contents($modelFile)) : new TinyContextToBytesModel();
        try {
            $model->train(b16_text_to_bytes($q), b16_text_to_bytes($title));
            file_put_contents($modelFile, json_encode($model->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {}
    }
    echo json_encode(['success' => true]);
    exit;
}
if (($_POST['action'] ?? '') === 'predict_search') {
    header('Content-Type: application/json');
    $q = trim((string)($_POST['q'] ?? ''));
    $suggestedTitle = null;
    if ($q && is_file($modelFile)) {
        try {
            $model = TinyContextToBytesModel::fromJson(file_get_contents($modelFile));
            $pred = $model->predict(b16_text_to_bytes($q));
            $suggestedTitle = b16_bytes_to_text($pred['output'] ?? []) ?: null;
        } catch (Throwable $e) {}
    }
    echo json_encode(['title' => $suggestedTitle]);
    exit;
}

// Build searchable catalog
$searchItems = [];

// Sky Fix articles
$skyFile = __DIR__ . '/diy/sky-fix/articles.json';
if (is_file($skyFile)) {
    $arts = json_decode(file_get_contents($skyFile), true) ?: [];
    foreach ($arts as $a) {
        $searchItems[] = [
            'title' => (string)($a['title'] ?? ''),
            'url'   => (string)($a['link'] ?? '/diy/sky-fix/'),
            'source'=> 'Sky Fix',
            'text'  => (string)($a['title'] ?? '') . ' ' . substr((string)($a['content'] ?? ''), 0, 200),
        ];
    }
}

// eBooks
$skuFile = __DIR__ . '/assets/files/sku_map.json';
if (is_file($skuFile)) {
    $map = json_decode(file_get_contents($skuFile), true) ?: [];
    foreach ($map as $sku => $item) {
        if ($sku === 'DEFAULT' || !is_array($item)) continue;
        $searchItems[] = [
            'title' => (string)($item['name'] ?? $sku),
            'url'   => '/diy/ebook-guides/index.php',
            'source'=> 'eBook',
            'text'  => (string)($item['name'] ?? $sku),
        ];
    }
}

// Static DIY tools (key ones)
$diyTools = [
    ['Circuit Simulator', '/diy/simulator/index.php'],
    ['CfCbazar AI', '/diy/ai/index.php'],
    ['Nutritions Calculator', '/diy/nutritions/index.php'],
    ['Goal Tracker', '/diy/goal-tracker/index.php'],
    ['URL Shortener', '/diy/r/index.php'],
    ['Power Calculator', '/diy/power/'],
    ['Survival Tool', '/diy/survival/'],
    ['Numbers Lookup', '/diy/numbers-lookup/'],
    ['Photo Converter', '/diy/photo-converter/'],
    ['Ping Monitor', '/diy/pinglatency/'],
];
foreach ($diyTools as [$t, $u]) {
    $searchItems[] = ['title'=>$t, 'url'=>$u, 'source'=>'DIY Tool', 'text'=>$t];
}

// Games
$games = [
    ['Squares', '/games/squares/'],
    ['Battle Fleet', '/games/battle-fleet/'],
    ['Typing Speed', '/games/type/'],
    ['Memory Match', '/games/memory-match/'],
    ['Slot Machine', '/games/slot/index.php'],
    ['Wheel of Fortune', '/games/wheel/index.php'],
    ['Maze Escape', '/games/maze/'],
    ['Word Guess', '/games/word/'],
    ['Flop Game', '/games/flop/'],
    ['Dino Run', '/games/dino/'],
];
foreach ($games as [$t, $u]) {
    $searchItems[] = ['title'=>$t, 'url'=>$u, 'source'=>'Game', 'text'=>$t];
}


render_header($title, $meta_desc);

// =============================================================
// PAGE BODY
// =============================================================

echo '<main class="container home-container">';
?>

<h1 class="page-title">CfCbazar</h1>
<div class="unified-search" style="margin:20px 0 30px;text-align:center;">
    <input type="text" id="unifiedSearch" placeholder="Search Sky Fix, Tools, Games, eBooks..."
           style="width:100%;max-width:560px;padding:14px 16px;border-radius:8px;border:1px solid #ccc;font-size:1.1rem;">
    <div id="unified-status" style="margin-top:8px;font-size:0.9em;color:#555;"></div>
    <div id="unified-results" style="margin-top:16px;text-align:left;max-width:640px;margin-left:auto;margin-right:auto;"></div>
</div>


<section class="welcome-card">
    <h2>CfCbazar — DIY-made deals, tools, games & media.</h2>
    <p>
        <strong>Free</strong> DIY Open Source Tools, DIY Electronic Circuis, DIY MCU programming, DIY Browser Games, DIY TV and Music, <strong>Paid</strong> DIY Smart Deals and <strong>Paid</strong> eBooks.
    </p>
</section>

<?php
// =============================================================
// LATEST NEWS (rendered by /includes/news.php via reusable.php)
// =============================================================

news_render_latest(2);

// =============================================================
// EXPLORE CFCBAZAR (GENERIC SECTION RENDERER)
// =============================================================

$exploreSection = [
    'id'    => 'explore-cfcbazar',
    'class' => 'card',
    'title' => 'Explore CfCbazar',
    'desc'  => 'Check our catalog.',
    'type'  => 'cards_grid', // Changed to bypass the rotator completely
    'data'  => [
        'categories' => [
            [
                'title'    => 'Visit our eBay Store',
                'subtitle' => 'Paid eBooks',
                'url'      => 'https://ebay.us/m/DM1tRs',
                'emoji'    => '🚚',
                'subColor' => '#b26a00',
                'external' => true,
            ],
            [
                'title'    => 'Visit our KDP Store',
                'subtitle' => 'Paid eBooks',
                'url'      => 'https://www.amazon.com/stores/CfCbazar-Group/author/B0HJF163J2?ref=ap_rdr&shoppingPortalEnabled=true&ccs_id=d10f1d56-3d37-42e0-a7e1-6a95400bfe72',
                'emoji'    => '🚚',
                'subColor' => '#b26a00',
                'external' => true,
            ],
            [
                'title'    => 'Our eBooks List',
                'subtitle' => 'DIY',
                'url'      => '/diy/ebook-guides/index.php',
                'emoji'    => '📚',
                'external' => true,
            ], 
            [
                'title'    => 'Free Temu Gift Code "ald197870"',
                'subtitle' => 'Free Smart Deal',
                'url'      => 'https://temu.to/k/ebd1i4ehycb',
                'emoji'    => '🎁',
                'external' => true,
            ],            
            [
                'title'    => 'DIY Catalog',
                'subtitle' => 'DIY',
                'url'      => '/diy/',
                'emoji'    => '🛠️',
                'external' => false,
            ],
            [
                'title'    => 'Games',
                'subtitle' => 'Free web games',
                'url'      => '/games/index.php',
                'emoji'    => '🎮',
                'external' => false,
            ],
            [
                'title'    => 'Free TV and Music',
                'subtitle' => 'Free DIY TV & Music',
                'url'      => '/diy/cfc-free-tv/',
                'emoji'    => '📺',
                'external' => false,
            ],
            [
                'title'    => 'Help Center',
                'subtitle' => 'System Tool',
                'url'      => '/help/',
                'emoji'    => '❓',
                'external' => false,
            ],
            [
                'title'    => 'Our Smart Deals FB Group',
                'subtitle' => 'Smart Deal',
                'url'      => 'https://www.facebook.com/cfcbazarsmartdeals/',
                'emoji'    => '🛍️',
                'external' => true,
            ],  
            [
                'title'    => 'VIP',
                'subtitle' => 'System Tool',
                'url'      => '/profile.php',
                'emoji'    => '👑',
                'external' => true,
            ],
        ], 
    ],
];
render_section($exploreSection);

echo '</main>';
?>
<script>
document.addEventListener('DOMContentLoaded', function(){
    const input = document.getElementById('unifiedSearch');
    const status = document.getElementById('unified-status');
    const results = document.getElementById('unified-results');
    if (!input || !results) return;

    const items = <?= json_encode($searchItems, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

    function render(list, suggestedTitle) {
        results.innerHTML = '';
        if (!list.length) {
            status.textContent = 'No matches.';
            return;
        }
        list.forEach((item, idx) => {
            const div = document.createElement('div');
            div.style.cssText = 'padding:10px 12px;border-bottom:1px solid #eee;';
            if (suggestedTitle && (item.title.toLowerCase().includes(suggestedTitle.toLowerCase()) || suggestedTitle.toLowerCase().includes(item.title.toLowerCase()))) {
                div.style.outline = '2px solid #4caf50';
                div.style.background = '#f1f8e9';
                const badge = document.createElement('span');
                badge.textContent = 'B16 suggested ';
                badge.style.cssText = 'background:#4caf50;color:#fff;font-size:0.75em;padding:2px 6px;border-radius:4px;margin-right:8px;font-weight:bold;';
                div.appendChild(badge);
            }
            const a = document.createElement('a');
            a.href = item.url;
            a.textContent = item.title;
            a.style.fontWeight = 'bold';
            div.appendChild(a);
            const src = document.createElement('span');
            src.textContent = ' · ' + item.source;
            src.style.color = '#777';
            src.style.fontSize = '0.85em';
            div.appendChild(src);
            results.appendChild(div);

            a.addEventListener('click', async (e) => {
                const q = input.value.trim();
                if (!q) return;
                e.preventDefault();
                try {
                    const body = new FormData();
                    body.append('action', 'train_click');
                    body.append('q', q);
                    body.append('title', item.title);
                    await fetch('', {method:'POST', body});
                } catch(err) {}
                location.href = a.href;
            });
        });
        const hasSug = suggestedTitle && list.some(i => i.title.toLowerCase().includes(suggestedTitle.toLowerCase()));
        status.textContent = hasSug
            ? 'B16 suggested first, then ' + (list.length-1) + ' by matching keywords.'
            : list.length + ' by matching keywords.';
    }

    let timer = null;
    input.addEventListener('input', () => {
        const raw = input.value.trim();
        const words = [...new Set(raw.toLowerCase().split(/\s+/).filter(Boolean))];
        if (!words.length) {
            results.innerHTML = '';
            status.textContent = '';
            return;
        }
        const scored = items.map(item => {
            let score = 0;
            const t = (item.title||'').toLowerCase();
            const txt = (item.text||'').toLowerCase();
            for (const w of words) {
                if (t.includes(w)) score += 2;
                else if (txt.includes(w)) score += 1;
            }
            return {...item, score};
        }).filter(i => i.score > 0).sort((a,b) => b.score - a.score);

        render(scored.slice(0, 12));

        clearTimeout(timer);
        timer = setTimeout(async () => {
            let data = {};
            try {
                const body = new FormData();
                body.append('action', 'predict_search');
                body.append('q', raw);
                const res = await fetch('', {method:'POST', body});
                data = await res.json();
            } catch(e) {}
            if (data.title) {
                // move suggested to front if present
                const idx = scored.findIndex(i => i.title.toLowerCase().includes(data.title.toLowerCase()) || data.title.toLowerCase().includes(i.title.toLowerCase()));
                if (idx > 0) {
                    const [sug] = scored.splice(idx, 1);
                    scored.unshift(sug);
                }
                render(scored.slice(0, 12), data.title);
            }
        }, 280);
    });
});
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/index.php",
    "Main Index Source Code"
);
