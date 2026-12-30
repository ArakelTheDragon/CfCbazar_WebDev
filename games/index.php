<?php
// /games/index.php
$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

cfc_page_init([
    'url'        => '/games/index.php',
    'parent_url' => '/games',
    'title'      => 'CfCbazar Games - Play Free Browser Games',
    'template'   => 'Generic',
    'meta_title' => 'DIY games we built. DIY-made.',
    'meta_desc'  => 'Play free browser games on CfCbazar — Squares, Battle Fleet, Typing Speed, Memory Match, Slot Machine, Wheel of Fortune and more.',
    'need_session' => true,
    'need_login' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

$email = $_SESSION['email'] ?? '';


// --- B16 search (shared model) ---
require_once __DIR__ . '/../includes/tiny_model.php';
$modelFile = __DIR__ . '/../diy/admin_b16/associations_b16_v5.json';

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

render_header($title);
?>

<main class="content">
    <div class="container">

        <div class="header">
            <h1>DIY Games<?= $email ? ' — ' . htmlspecialchars($email) : '' ?></h1>
        </div>

        <h2 class="page-title">DIY games we built. DIY-made. Rewards are a paused extra.</h2>

        <div class="search-box" style="margin:20px 0;text-align:center;">
            <input type="text" id="searchInput" placeholder="Search games..."
                   style="width:100%;max-width:500px;padding:12px;border-radius:8px;border:1px solid #ccc;font-size:1.1rem;">
        </div>

        <div class="balance-box">Explore our games below.</div>
        <div><a href="/index.php">🏠 Go to Home</a></div>

        <section class="card">
            <h2>Platform Features</h2>
            <p>See all the exciting features we offer.</p>
            <a href="/diy/">Go to Features</a>
        </section>

        <section class="card"><h2>Squares</h2><p>Squares.</p><a href="/games/squares/">Play Squares</a></section>

        <section class="card"><h2>Battle Fleet</h2><p>Battle the enemy ships.</p><a href="/games/battle-fleet/">Play Battle Fleet</a></section>

        <section class="card"><h2>😁 Typing Speed Challenge</h2><p>Test your typing skills.</p><a href="/games/type/">Play Type</a></section>

        <section class="card"><h2>⭕ Circle Click Game</h2><p>Click the circle fast!</p><a href="/games/circle/">Play Circle</a></section>

        <section class="card"><h2>🧺 Basket Catch</h2><p>Catch items in your basket.</p><a href="/games/basket/">Play Basket</a></section>

        <section class="card"><h2>🎴 Memory Match</h2><p>Flip and match the cards.</p><a href="/games/memory-match/">Play Memory Match</a></section>

        <section class="card"><h2>🎰 Slot Machine</h2><p>Games we programmed · DIY-made</p><a href="/games/slot/index.php">Play Slot Machine</a></section>

        <section class="card"><h2>🎡 Wheel of Fortune</h2><p>Games we programmed · DIY-made</p><a href="/games/wheel/index.php">Spin the Wheel</a></section>

        <section class="card"><h2>☠️ Maze Escape</h2><p>Find your way out of the maze.</p><a href="/games/maze/">Play Maze</a></section>

        <section class="card"><h2>🆒 Word Guess</h2><p>Guess the word before time runs out.</p><a href="/games/word/">Play Word Guess</a></section>

        <section class="card"><h2>🔢 Math Puzzle</h2><p>Solve math challenges.</p><a href="/games/number/">Solve the Problem</a></section>

        <section class="card"><h2>🐥 Flop Game</h2><p>Flap through obstacles.</p><a href="/games/flop/">Play Flop</a></section>

        <section class="card"><h2>🦕 Dino Run</h2><p>Help the dinosaur survive.</p><a href="/games/dino/">Play Dino</a></section>

        <section class="card"><h2>🧠 Coming Soon</h2><p>New games and challenges coming soon!</p><a href="#">Coming Soon</a></section>

    </div>
</main>



<script>
(function(){
    const searchBox = document.getElementById('searchInput');
    if (!searchBox) return;
    const cards = Array.from(document.querySelectorAll('.card'));
    const status = document.createElement('div');
    status.id = 'b16-status';
    status.style.cssText = 'margin:10px 0;text-align:center;font-size:0.9em;color:#555;';
    searchBox.parentNode.insertBefore(status, searchBox.nextSibling);

    const index = cards.map((card, i) => ({
        card,
        originalIndex: i,
        title: (card.querySelector('h2')?.textContent || '').toLowerCase(),
        text: (card.textContent || '').toLowerCase()
    }));

    function reset() {
        index.sort((a,b)=>a.originalIndex-b.originalIndex).forEach(item => {
            item.card.style.display = '';
            item.card.style.outline = '';
            const b = item.card.querySelector('.b16-badge');
            if (b) b.remove();
        });
        status.textContent = '';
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
            return {...item, score};
        });
        let matches = scored.filter(i => i.score > 0).sort((a,b) => b.score - a.score || a.originalIndex - b.originalIndex);

        scored.forEach(i => i.card.style.display = 'none');
        matches.forEach(i => { i.card.style.display = ''; });
        status.textContent = matches.length ? `${matches.length} by matching keywords.` : 'No matches.';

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
                let sug = null;
                for (const item of index) {
                    if (item.title.includes(data.title.toLowerCase()) || data.title.toLowerCase().includes(item.title)) {
                        sug = item.card;
                        break;
                    }
                }
                if (sug) {
                    const existing = matches.find(m => m.card === sug);
                    if (!existing) matches.unshift({card:sug, score:999, originalIndex:-1});
                    else {
                        matches = matches.filter(m => m.card !== sug);
                        matches.unshift(existing);
                    }
                    sug.style.outline = '2px solid #4caf50';
                    let badge = sug.querySelector('.b16-badge');
                    if (!badge) {
                        badge = document.createElement('div');
                        badge.className = 'b16-badge';
                        badge.textContent = 'B16 suggested';
                        badge.style.cssText = 'background:#4caf50;color:#fff;font-size:0.75em;padding:2px 8px;border-radius:4px;display:inline-block;margin-bottom:6px;font-weight:bold;';
                        sug.insertBefore(badge, sug.firstChild);
                    }
                    matches.forEach(m => sug.parentNode.appendChild(m.card));
                    status.textContent = `B16 suggested first, then ${matches.length-1} by matching keywords.`;
                }
            }
        }, 250);
    });

    document.addEventListener('click', async (e) => {
        const a = e.target.closest('a');
        if (!a || !a.closest('.card')) return;
        const card = a.closest('.card');
        const title = (card.querySelector('h2')?.textContent || '').trim();
        const q = searchBox.value.trim();
        if (!q || !title) return;
        e.preventDefault();
        try {
            const body = new FormData();
            body.append('action', 'train_click');
            body.append('q', q);
            body.append('title', title);
            await fetch('', {method:'POST', body});
        } catch(e) {}
        location.href = a.href;
    });
})();
</script>
<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games",
    "Games Source Code"
);
?>