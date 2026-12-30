<?php
declare(strict_types=1);

$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url'        => '/diy/ebook-guides/',
    'parent_url' => '/diy',
    'title'      => 'CfCbazar eBook & digital guide catalog (SKU)',
    'template'   => 'Generic',
    'meta_title' => 'CfCbazar eBook & digital guide catalog',
    'meta_desc'  => 'On-site product cards for CfCbazar digital guides and eBooks.',
    'main_site'  => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

// --- B16 search ---
require_once __DIR__ . '/../../includes/tiny_model.php';
$modelFile = __DIR__ . '/../admin_b16/associations_b16_v5.json';

function b16_text_to_bytes(string $text, int $max = 32): array {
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

function b16_bytes_to_text(array $bytes): string {
    $s = '';
    foreach ($bytes as $b) {
        $b = (int)$b;
        if ($b < 1 || $b > 254) {
            break;
        }
        $s .= chr($b);
    }
    return $s;
}

if (($_POST['action'] ?? '') === 'train_click') {
    header('Content-Type: application/json');
    $q = trim((string)($_POST['q'] ?? ''));
    $title = trim((string)($_POST['title'] ?? ''));
    if ($q !== '' && $title !== '') {
        $model = is_file($modelFile)
            ? TinyContextToBytesModel::fromJson(file_get_contents($modelFile))
            : new TinyContextToBytesModel();
        try {
            $model->train(b16_text_to_bytes($q), b16_text_to_bytes($title));
            file_put_contents(
                $modelFile,
                json_encode($model->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        } catch (Throwable $e) {
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

if (($_POST['action'] ?? '') === 'predict_search') {
    header('Content-Type: application/json');
    $q = trim((string)($_POST['q'] ?? ''));
    $suggestedTitle = null;
    if ($q !== '' && is_file($modelFile)) {
        try {
            $model = TinyContextToBytesModel::fromJson(file_get_contents($modelFile));
            $pred = $model->predict(b16_text_to_bytes($q));
            $suggestedTitle = b16_bytes_to_text($pred['output'] ?? []) ?: null;
        } catch (Throwable $e) {
        }
    }
    echo json_encode(['title' => $suggestedTitle]);
    exit;
}

$root = realpath(__DIR__ . '/../..') ?: dirname(__DIR__, 2);
$map = json_decode((string)@file_get_contents($root . '/assets/files/sku_map.json'), true) ?: [];
$links = json_decode((string)@file_get_contents(__DIR__ . '/sku_ebay.json'), true) ?: [];
$ebay = $links['ebay'] ?? [];
$folders = $links['folders'] ?? [];

$rows = [];
foreach ($map as $sku => $item) {
    if ($sku === 'DEFAULT' || !is_array($item)) {
        continue;
    }
    $rows[] = [
        'sku'  => (string)$sku,
        'name' => (string)($item['name'] ?? $sku),
    ];
}
usort($rows, static fn($a, $b) => strcasecmp($a['name'], $b['name']));

render_header($title, $meta_desc);
?>

<main class="content">
<div class="container">
    <h1><?= htmlspecialchars($title) ?></h1>

    <div style="margin:16px 0;">
        <input type="text" id="searchInput" placeholder="Search guides..."
               style="width:100%;max-width:480px;padding:10px;border-radius:6px;border:1px solid #ccc;font-size:1rem;">
    </div>
    <div id="b16-status" style="margin:8px 0;font-size:0.9em;color:#555;"></div>

    <ul id="guide-list">
        <?php foreach ($rows as $row): ?>
            <?php
            $sku = $row['sku'];
            $folder = $folders[$sku] ?? ('sku-' . $sku);
            $href = '/diy/' . rawurlencode($folder) . '/';
            $shop = $ebay[$sku] ?? '';
            ?>
            <li class="guide-item">
                <a href="<?= htmlspecialchars($href) ?>"><?= htmlspecialchars($row['name']) ?></a>
                <span class="muted">SKU <?= htmlspecialchars($sku) ?></span>
                <?php if ($shop !== ''): ?>
                    · <a href="<?= htmlspecialchars($shop) ?>" target="_blank" rel="noopener">eBay</a>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <p><a href="/diy/">DIY catalog</a></p>
</div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchBox = document.getElementById('searchInput');
    const status = document.getElementById('b16-status');
    const list = document.getElementById('guide-list');
    if (!searchBox || !list) return;

    const items = Array.from(list.querySelectorAll('.guide-item'));
    const index = items.map((li, i) => ({
        li,
        originalIndex: i,
        title: (li.querySelector('a')?.textContent || '').toLowerCase(),
        text: (li.textContent || '').toLowerCase()
    }));

    function reset() {
        index.sort((a, b) => a.originalIndex - b.originalIndex).forEach(item => {
            item.li.style.display = '';
            item.li.style.outline = '';
            const b = item.li.querySelector('.b16-badge');
            if (b) b.remove();
        });
        if (status) status.textContent = '';
    }

    let timer = null;
    searchBox.addEventListener('input', () => {
        const raw = searchBox.value.trim();
        const words = [...new Set(raw.toLowerCase().split(/\s+/).filter(Boolean))];
        if (!words.length) { reset(); return; }

        const scored = index.map(item => {
            let score = 0;
            for (const w of words) {
                if (item.title.includes(w)) score += 2;
                else if (item.text.includes(w)) score += 1;
            }
            return { ...item, score };
        });
        let matches = scored.filter(i => i.score > 0)
            .sort((a, b) => b.score - a.score || a.originalIndex - b.originalIndex);

        scored.forEach(i => { i.li.style.display = 'none'; });
        matches.forEach(i => { i.li.style.display = ''; list.appendChild(i.li); });
        if (status) {
            status.textContent = matches.length
                ? matches.length + ' by matching keywords.'
                : 'No matches.';
        }

        clearTimeout(timer);
        timer = setTimeout(async () => {
            let data = {};
            try {
                const body = new FormData();
                body.append('action', 'predict_search');
                body.append('q', raw);
                const res = await fetch('', { method: 'POST', body });
                data = await res.json();
            } catch (e) {}

            if (data.title) {
                let sug = null;
                for (const item of index) {
                    if (item.title.includes(data.title.toLowerCase()) ||
                        data.title.toLowerCase().includes(item.title)) {
                        sug = item.li;
                        break;
                    }
                }
                if (sug) {
                    const existing = matches.find(m => m.li === sug);
                    if (!existing) {
                        matches.unshift({ li: sug, score: 999, originalIndex: -1 });
                    } else {
                        matches = matches.filter(m => m.li !== sug);
                        matches.unshift(existing);
                    }
                    sug.style.outline = '2px solid #4caf50';
                    let badge = sug.querySelector('.b16-badge');
                    if (!badge) {
                        badge = document.createElement('span');
                        badge.className = 'b16-badge';
                        badge.textContent = ' B16 suggested';
                        badge.style.cssText = 'background:#4caf50;color:#fff;font-size:0.75em;padding:1px 6px;border-radius:4px;margin-left:8px;font-weight:bold;';
                        const a = sug.querySelector('a');
                        if (a) a.after(badge);
                    }
                    matches.forEach(m => list.appendChild(m.li));
                    if (status) {
                        status.textContent = 'B16 suggested first, then ' +
                            Math.max(0, matches.length - 1) + ' by matching keywords.';
                    }
                }
            }
        }, 250);
    });

    list.addEventListener('click', async (e) => {
        const a = e.target.closest('a');
        if (!a || !a.closest('.guide-item')) return;
        const li = a.closest('.guide-item');
        const title = (li.querySelector('a')?.textContent || '').trim();
        const q = searchBox.value.trim();
        if (!q || !title) return;
        e.preventDefault();
        try {
            const body = new FormData();
            body.append('action', 'train_click');
            body.append('q', q);
            body.append('title', title);
            await fetch('', { method: 'POST', body });
        } catch (e) {}
        location.href = a.href;
    });
});
</script>

<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/ebook-guides',
    'Source Code'
);