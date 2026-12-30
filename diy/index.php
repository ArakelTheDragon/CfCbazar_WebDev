<?php
// /diy/index.php
$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

cfc_page_init([
    'url'        => '/diy/index.php',
    'parent_url' => '/diy',
    'title'      => 'Main Web Tools Page',
    'template'   => 'Generic',
    'meta_title' => 'Open-source tools and circuits we built. DIY-made.',
    'meta_desc'  => 'Budget calculators, goal trackers, ping test, internet download speed test, AI systems, ESP8266, PCBs and tutorials',
    'need_session' => true,
    'need_login' => false,
    'need_cart' => false,
    'need_admin' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);


// --- B16 search (shared model) ---
require_once __DIR__ . '/../includes/tiny_model.php';
$modelFile = __DIR__ . '/admin_b16/associations_b16_v5.json';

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

// ------------------------
// Tool cards
// ------------------------
$cards = [
    ['🎮 Games',                       'Want to play instead?',                                                         '/games/',                                                          'Go to Games'],
    ['Circuit Simulator',               'Wire ESP32, Arduino, and Pico circuits and run the firmware in the browser.',  '/diy/simulator/index.php',                                         'Read more'],
    ['CfCbazar AI',                     'Use our free AI agent, no signup, no image generation or file gen but it\'s open source, still just a RAG not a full LLM.', '/diy/ai/index.php',                            'Read more'],
    ['Nutritions Calculator',           'Calculate the fats, carbs and etc in ingredients and meals.',                   '/diy/nutritions/index.php',                                        'Read more'],
    ['Free Goal Tracker',               'Track your daily goals, export as PNG, PDF or CSV, up to 7 days history',       '/diy/goal-tracker/index.php',                                      'Read more'],
    ['🔗 URL Shortener',                'Share links, pay with tokens based on traffic.',                                '/diy/r/index.php',                                                 'Read more'],
    ['🔌 Power Calculator',             'Check the power consumption of your devices & how much it costs you.',           '/diy/power/',                                                      'Read more'],
    ['💲 Survival Tool',                'Check your expenses for basic survival.',                                       '/diy/survival/',                                                   'Read more'],
    ['💼 Work Value Table',             'Check the value of work in different regions.',                                 '/diy/work_value/',                                                 'Read more'],
    ['📞 Numbers Lookup',               'Check who called you.',                                                         '/diy/numbers-lookup/',                                             'Read more'],
    ['🛠️ UDS CAN Simulator',            'Learn UDS CAN diagnostics.',                                                    '/diy/autodiag/',                                                   'Read more'],
    ['OPAMP Voltage Regulator',         'Check the circuit and project.',                                                '/diy/opamp-voltage-reg-zener/',                                    'Read more'],
    ['ESP8266 Flying Fish GLCD',        'A motion detection system with a display.',                                     '/diy/esp8266-flyingfish-glcd/',                                    'Read more'],
    ['ESP8266 Repeater',                'Mesh repeater with ESP8266.',                                                   '/diy/esp8266-repeater/',                                           'Read more'],
    ['Python Alarm on WiFi Drop',       'Sound an alarm if your internet goes down.',                                    '/diy/python-alarm-wifi/',                                          'Read more'],
    ['JS HTML Internet Speed Test',     'Test your download speed.',                                                     '/diy/js-html-internetspeedtest/',                                  'Read more'],
    ['DIY Streams',                     'DIY streams we curated. DIY-made.',                                             '/diy/cfc-free-tv/',                                                'Read more'],
    ['ESP8266 LCD',                     'An ESP8266 with an I2C LCD 16x2.',                                              '/diy/esp8266-lcd/',                                                'Read more'],
    ['Ping and Latency Monitor',        'Check your ping and latency.',                                                  '/diy/pinglatency/',                                                'Read more'],
    ['Monitor Internet Dropouts',       'Check if your internet drops.',                                                 '/diy/internetdrop/',                                               'Read more'],
    ['Online Photo Converter',          'Convert images to different formats.',                                          '/diy/photo-converter/',                                            'Read more'],
    ['Online Photo Upload Tool',        'Upload a photo that can viewed by someone else like a support agent.',          '/diy/photo/',                                                      'Read more'],
    ['Online Message Tool 32 chars max','Send a small message to someone you can\'t text.',                              '/diy/mtool/',                                                      'Read more'],
    ['LM2576 adjustable switching power supply', '1.2V to 55V adjustable switching power supply.',                       '/diy/lm2576-adjustable/index.php',                                 'Read more'],
    ['LM317 adjustable linear power supply',     '1.5V to 37V adjustable linear power supply.',                          '/diy/lm317-basic/index.php',                                       'Read more'],
    ['BTC mining profit calc',          'Check how much you would make on the various platforms for mining and cloud mining.', '/diy/btc-profit-calculator/index.php',                        'Read more'],
    ['Simple motor power',              'Simple motor power project.',                                                   '/diy/bjt-motor-control-simple/index.php',                          'Read more'],
    ['ESP8266 DS18B20 Temp Sensor',     'Circuit and code, easy and fast.',                                              '/diy/esp8266-ds18b20/index.php',                                   'Read more'],
    ['Organizer',                       'Create an issue, then add tasks under it. Double-click to edit. Drag tasks to reorder. Summary is editable before copy.', '/diy/organizer/index.php',                    'Read more'],
    ['LM2596 5V Adjustable',            'Generic Template LM2596 5V circuit, PCB and KiCad files based on the adjustable IC.', '/diy/generic-template-kicad-lm2596-5V-circuit-and-pcb/index.php', 'Read more'],
    ['KiCad Generic Template for CfCbazar Projects', 'Has a 5V LM2596 power, 3.3V LM2596 power, ESP8266, Display: OLED; 0.91"; 128x32; 33x20mm.', '/diy/generic-template-kicad-lm2596-5V-circuit-and-pcb/index.php', 'Read more'],
    ['Pic Assembler Light a LED',       'Tutorial for PIC MCUs how to Light a LED in Assembler with souce code for download.',  '/diy/pic-assembler-light-a-led/index.php',                    'Read more'],
    ['Pic Assembler Flash a LED',       'Tutorial for PIC MCUs how to Flash a LED in Assembler with souce code for download.',  '/diy/pic-assembler-flash-a-led/index.php',                    'Read more'],
    ['Pic Assembler Modular Code',      'Tutorial for PIC MCUs how to build a modular code with souce code for download.',      '/diy/pic-assembler-modular-code/index.php',                   'Read more'],
    ['Pic Assembler Reading Switches & Debouncing', 'Tutorial for PIC MCUs how to read switches with souce code and circuit for download.', '/diy/pic-assembler-reading-switches/index.php',        'Read more'],
    ['Pic Assembler Timer 0',           'Tutorial for PIC MCUs how to use Timer 0 with souce code and circuit for download.',   '/diy/pic_assembler_timer_zero/index.php',                     'Read more'],

    // Formerly "Related reads" — now regular cards
    ['Sky Stream Puck connection notes',             'Connection notes for the Sky Stream Puck.',                      '/diy/sky-puck/index.php',                                  'Read more'],
    ['Sky TV and broadband fix articles',            'Fixes and articles for Sky TV and broadband.',                   '/diy/sky-fix/index.php',                                   'Read more'],
    ['Sky Stream and Sky Glass troubleshooting notes','Troubleshooting notes for Sky Stream and Sky Glass.',            '/diy/ebook-glass-stream-ts/index.php',                     'Read more'],
    ['MHR-style customer record notes',              'Notes on MHR-style customer records.',                           '/diy/mhr/index.php',                                       'Read more'],
    ['eBooks on our store for $0.99-$2.99s',              'Check our ebooks and eguides, see what you get.',                           '/diy/ebook-guides/index.php',                                       'Read more'],
    ['XC8 Simple IDE — Cross-Platform PIC Compile Front-End',              'For those who do not want to start MPLABX on their old PC.',                           '/diy/xc8_ide/index.php',                                       'Read more'],
    ['Experimental Card Game Play vs CPU GHL',              'Try out our card game, pick the best cards, max 8 on the table.',                           '/diy/glh/',                                       'Read more'],
];
?>

<main class="container">
    <div class="header">
        <h1>🔍 Search Tools & Features</h1>
    </div>

    <h2 class="page-title"><?= htmlspecialchars($meta_title) ?></h2>

    <?php if (function_exists('render_card_word_count_search')): ?>
        <?= render_card_word_count_search('searchInput', '.card', 'Search tools...', 'search-box', 'block', true) ?>
    <?php endif; ?>

    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const firstCard = document.querySelector(".card");
            const cardsContainer = firstCard ? firstCard.parentElement : null;
            if (!cardsContainer) return;

            cardsContainer.addEventListener("searchResultsUpdated", (event) => {
                event.detail.cards.forEach(card => {
                    card.style.display = "block";
                    cardsContainer.appendChild(card);
                });
            });
        });
    </script>

    <div><a href="/index.php">🏠 Go to Home</a></div>

    <div style="margin: 15px 0;">
        <a href="/diy/diy-form.php" style="display: inline-block; padding: 10px 16px; background-color: #007bff; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold;">➕ Add New Item</a>
    </div>

    <?php foreach ($cards as [$heading, $desc, $href, $cta]): ?>
        <div class="card">
            <h2><?= htmlspecialchars($heading) ?></h2>
            <p><?= htmlspecialchars($desc) ?></p>
            <a href="<?= htmlspecialchars($href) ?>"><?= htmlspecialchars($cta) ?></a>
        </div>
    <?php endforeach; ?>

    <div class="card">
        <h2>🧠 Quizzes & Tasks</h2>
        <p>Participate and get rewarded. (Coming soon!)</p>
        <a href="#">Coming Soon</a>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function(){
    const searchBox = document.getElementById('searchInput');
    if (!searchBox) return;
    const cards = Array.from(document.querySelectorAll('.card'));
    const status = document.createElement('div');
    status.id = 'b16-status';
    status.style.cssText = 'margin:10px 0;font-size:0.9em;color:#555;';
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
                    // re-append in order
                    matches.forEach(m => sug.parentNode.appendChild(m.card));
                    status.textContent = `B16 suggested first, then ${matches.length-1} by matching keywords.`;
                }
            }
        }, 250);
    });

    // Train on click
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
});
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/index.php",
    "DIY Tools Source Code"
);
?>
