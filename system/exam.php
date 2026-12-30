<?php
// Database: require reusable.php (opens $conn). close_database() at the bottom (closes it).
// /system/exam.php — place blocks, save the sequence, publish a page.

$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

cfc_page_init([
    'url' => '/system/exam.php',
    'parent_url' => '/system',
    'title' => 'EXAM',
    'template' => 'Generic',
    'meta_title' => 'EXAM | CfCbazar',
    'meta_desc' => 'Build a page from blocks and publish it.',
    'need_admin' => true,
    'need_session' => true,
    'main_site' => false,
    'additional_file' => true,
    'to_be_backuped' => true,
    'to_be_synced_with_git' => true,
]);

if (!function_exists('exam_h')) {
    function exam_h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('exam_valid_slug')) {
    function exam_valid_slug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
    }
}

if (!function_exists('exam_model_dir')) {
    function exam_model_dir(): string
    {
        return __DIR__ . '/exam/models';
    }
}

if (!function_exists('exam_publish_root')) {
    function exam_publish_root(): string
    {
        return dirname(__DIR__) . '/built';
    }
}

if (!function_exists('exam_blank_block')) {
    function exam_blank_block(string $type): array
    {
        if (!in_array($type, ['text', 'cards', 'deals'], true)) {
            $type = 'text';
        }
        return [
            'type' => $type,
            'title' => '',
            'desc' => '',
            'body' => '',
            'cards' => '',
            'limit' => '8',
            'rotate' => '8',
        ];
    }
}

if (!function_exists('exam_safe_url')) {
    function exam_safe_url(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '#';
        }
        if (preg_match('#^/[A-Za-z0-9_./?=&%+\\-]*$#', $url) === 1) {
            return $url;
        }
        if (preg_match('#^https?://#i', $url) === 1 && !preg_match('/[\s<>"\']/', $url)) {
            return $url;
        }
        return '#';
    }
}

if (!function_exists('exam_parse_cards')) {
    function exam_parse_cards(string $text): array
    {
        $cards = [];
        foreach (preg_split("/\r\n|\r|\n/", $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $emoji = '🔗';
            $title = 'Link';
            $subtitle = '';
            $url = '#';
            $count = count($parts);
            if ($count === 1) {
                $title = $parts[0];
            } elseif ($count === 2) {
                $emoji = $parts[0];
                $title = $parts[1];
            } elseif ($count === 3) {
                $emoji = $parts[0];
                $title = $parts[1];
                $url = $parts[2];
            } else {
                $emoji = $parts[0];
                $title = $parts[1];
                $subtitle = $parts[2];
                $url = $parts[3];
            }
            $emoji = trim(strip_tags($emoji));
            if ($emoji === '' || str_contains($emoji, '<') || strlen($emoji) > 16) {
                $emoji = '🔗';
            }
            $url = exam_safe_url($url);
            $cards[] = [
                'url' => $url,
                'emoji' => $emoji,
                'title' => mb_substr($title, 0, 120),
                'subtitle' => mb_substr($subtitle, 0, 160),
                'external' => preg_match('#^https?://#i', $url) === 1,
            ];
            if (count($cards) >= 40) {
                break;
            }
        }
        return $cards;
    }
}

if (!function_exists('exam_parse_body')) {
    function exam_parse_body(string $text): array
    {
        $paragraphs = [];
        $items = [];
        $buf = [];
        $flush = function () use (&$buf, &$paragraphs): void {
            $joined = trim(implode("\n", $buf));
            $buf = [];
            if ($joined !== '') {
                $paragraphs[] = mb_substr($joined, 0, 4000);
            }
        };
        foreach (preg_split("/\r\n|\r|\n/", $text) ?: [] as $line) {
            if (preg_match('/^\s*[-*]\s+(.+)$/', $line, $match) === 1) {
                $flush();
                $items[] = mb_substr(trim($match[1]), 0, 500);
                continue;
            }
            if (trim($line) === '') {
                $flush();
                continue;
            }
            $buf[] = $line;
        }
        $flush();
        return [
            'paragraphs' => array_slice($paragraphs, 0, 40),
            'items' => array_slice($items, 0, 40),
        ];
    }
}

if (!function_exists('exam_compile_block')) {
    function exam_compile_block(array $block): array
    {
        $type = (string) ($block['type'] ?? 'text');
        $base = [
            'class' => 'info-card',
            'id' => '',
            'title' => mb_substr(trim((string) ($block['title'] ?? '')), 0, 180),
            'desc' => mb_substr(trim((string) ($block['desc'] ?? '')), 0, 500),
        ];
        if ($type === 'cards') {
            $base['type'] = 'cards_grid';
            $base['data'] = exam_parse_cards((string) ($block['cards'] ?? ''));
            return $base;
        }
        if ($type === 'deals') {
            $limit = (int) ($block['limit'] ?? 8);
            $rotate = (int) ($block['rotate'] ?? 8);
            if ($limit < 1) {
                $limit = 1;
            }
            if ($limit > 40) {
                $limit = 40;
            }
            if ($rotate < 2) {
                $rotate = 2;
            }
            if ($rotate > 60) {
                $rotate = 60;
            }
            $base['type'] = 'mixed_catalog';
            $base['data'] = [
                'ebayLimit' => $limit,
                'rotateMs' => $rotate * 1000,
                'staticCards' => [],
                'categories' => exam_parse_cards((string) ($block['cards'] ?? '')),
            ];
            return $base;
        }
        $base['type'] = 'basic';
        $base['data'] = exam_parse_body((string) ($block['body'] ?? ''));
        return $base;
    }
}

if (!function_exists('exam_normalize_blocks')) {
    function exam_normalize_blocks(array $raw): array
    {
        $blocks = [];
        foreach ($raw as $block) {
            if (!is_array($block)) {
                continue;
            }
            $type = (string) ($block['type'] ?? 'text');
            if (!in_array($type, ['text', 'cards', 'deals'], true)) {
                $type = 'text';
            }
            $blocks[] = [
                'type' => $type,
                'title' => mb_substr(trim((string) ($block['title'] ?? '')), 0, 180),
                'desc' => mb_substr(trim((string) ($block['desc'] ?? '')), 0, 500),
                'body' => mb_substr((string) ($block['body'] ?? ''), 0, 20000),
                'cards' => mb_substr((string) ($block['cards'] ?? ''), 0, 8000),
                'limit' => (string) max(1, min(40, (int) ($block['limit'] ?? 8))),
                'rotate' => (string) max(2, min(60, (int) ($block['rotate'] ?? 8))),
            ];
            if (count($blocks) >= 24) {
                break;
            }
        }
        return $blocks;
    }
}

if (!function_exists('exam_slug_from')) {
    function exam_slug_from(string $slug, string $title): string
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            $slug = strtolower(trim($title));
        }
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }
}

if (!function_exists('exam_read_model')) {
    function exam_read_model(string $slug): ?array
    {
        if (!exam_valid_slug($slug)) {
            return null;
        }
        $path = exam_model_dir() . '/' . $slug . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('exam_write_model')) {
    function exam_write_model(array $model): bool
    {
        $dir = exam_model_dir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $path = $dir . '/' . $model['slug'] . '.json';
        $json = json_encode($model, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return false;
        }
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        return rename($tmp, $path);
    }
}

if (!function_exists('exam_page_source')) {
    function exam_page_source(array $model, array $compiled): string
    {
        $slug = $model['slug'];
        $init = var_export([
            'url' => '/built/' . $slug . '/index.php',
            'parent_url' => '/built',
            'title' => $model['title'],
            'template' => 'Generic',
            'meta_title' => $model['title'] . ' | CfCbazar',
            'meta_desc' => $model['meta_desc'],
            'main_site' => true,
            'to_be_backuped' => true,
            'to_be_synced_with_git' => true,
            'additional_file' => false,
        ], true);
        $blocks = var_export($compiled, true);
        $github = var_export(
            'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/built/' . $slug . '/index.php',
            true
        );
        $src = "<?php\n";
        $src .= "// Database: require reusable.php (opens \$conn). close_database() at the bottom (closes it).\n";
        $src .= '// exam-published: ' . $slug . "\n\n";
        $src .= "\$reusablePath = __DIR__ . '/../../includes/reusable.php';\n";
        $src .= "if (!is_file(\$reusablePath)) {\n";
        $src .= "    http_response_code(500);\n";
        $src .= "    exit('Error: /includes/reusable.php library missing.');\n";
        $src .= "}\n";
        $src .= "require_once \$reusablePath;\n";
        $src .= "require_once __DIR__ . '/../../includes/settings_global.php';\n\n";
        $src .= 'cfc_page_init(' . $init . ");\n\n";
        $src .= '$blocks = ' . $blocks . ";\n\n";
        $src .= "render_header(\$title, \$meta_desc);\n";
        $src .= "echo '<main class=\"content\">';\n";
        $src .= "echo '<div class=\"container\">';\n";
        $src .= "echo '<h1>' . htmlspecialchars(\$title) . '</h1>';\n";
        $src .= "if (!empty(\$PAGE_HEX_ID)) {\n";
        $src .= "    echo '<!-- cfc-page ' . htmlspecialchars((string) \$PAGE_HEX_ID, ENT_QUOTES, 'UTF-8')\n";
        $src .= "        . ' ' . htmlspecialchars(sprintf('0x%04X', (int) (\$PAGE_HEX_STATUS ?? 0)), ENT_QUOTES, 'UTF-8')\n";
        $src .= "        . ' -->';\n";
        $src .= "}\n";
        $src .= "foreach (\$blocks as \$block) {\n";
        $src .= "    if (is_array(\$block)) {\n";
        $src .= "        render_section(\$block);\n";
        $src .= "    }\n";
        $src .= "}\n";
        $src .= "echo '</div>';\n";
        $src .= "echo '</main>';\n\n";
        $src .= "cfc_footer(\n    " . $github . ",\n    'Source Code'\n);\n";
        $src .= "include_footer();\n";
        $src .= "close_database();\n";
        $src .= "?>\n";
        return $src;
    }
}

if (!function_exists('exam_publish')) {
    function exam_publish(array $model, array $compiled): string
    {
        $dir = exam_publish_root() . '/' . $model['slug'];
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return 'Could not create the publish folder.';
        }
        $target = $dir . '/index.php';
        if (is_file($target)) {
            $head = (string) file_get_contents($target, false, null, 0, 400);
            if (!str_contains($head, 'exam-published:')) {
                return 'Refusing to overwrite a page that EXAM did not publish.';
            }
        }
        $source = exam_page_source($model, $compiled);
        $tmp = $target . '.tmp';
        if (file_put_contents($tmp, $source, LOCK_EX) === false) {
            return 'Could not write the page.';
        }
        if (!rename($tmp, $target)) {
            return 'Could not move the page into place.';
        }
        return '';
    }
}

if (!function_exists('exam_list_models')) {
    function exam_list_models(): array
    {
        $dir = exam_model_dir();
        if (!is_dir($dir)) {
            return [];
        }
        $slugs = [];
        foreach (scandir($dir) ?: [] as $name) {
            if (preg_match('/^([a-z0-9]+(?:-[a-z0-9]+)*)\.json$/', $name, $match) === 1) {
                $slugs[] = $match[1];
            }
        }
        sort($slugs);
        return $slugs;
    }
}

if (empty($_SESSION['exam_csrf'])) {
    $_SESSION['exam_csrf'] = bin2hex(random_bytes(16));
}

$error = '';
$notice = '';
$form = [
    'slug' => '',
    'previous_slug' => '',
    'title' => '',
    'meta_desc' => '',
    'blocks' => [],
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals((string) $_SESSION['exam_csrf'], $token)) {
        $error = 'The form expired. Reload the page and try again.';
    } else {
        $postedBlocks = $_POST['blocks'] ?? [];
        if (!is_array($postedBlocks)) {
            $postedBlocks = [];
        }
        $form['blocks'] = exam_normalize_blocks($postedBlocks);
        $form['title'] = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 180);
        $form['meta_desc'] = mb_substr(trim((string) ($_POST['meta_desc'] ?? '')), 0, 300);
        $form['previous_slug'] = (string) ($_POST['previous_slug'] ?? '');
        $form['slug'] = exam_slug_from((string) ($_POST['slug'] ?? ''), $form['title']);

        if (isset($_POST['add'])) {
            $form['blocks'][] = exam_blank_block((string) $_POST['add']);
            $form['blocks'] = exam_normalize_blocks($form['blocks']);
        } elseif (isset($_POST['remove'])) {
            $index = (int) $_POST['remove'];
            if (isset($form['blocks'][$index])) {
                array_splice($form['blocks'], $index, 1);
            }
        } elseif (isset($_POST['move'])) {
            $parts = explode(':', (string) $_POST['move'], 2);
            $dir = $parts[0] ?? '';
            $index = (int) ($parts[1] ?? -1);
            $swap = $dir === 'up' ? $index - 1 : $index + 1;
            if (isset($form['blocks'][$index], $form['blocks'][$swap])) {
                $hold = $form['blocks'][$index];
                $form['blocks'][$index] = $form['blocks'][$swap];
                $form['blocks'][$swap] = $hold;
            }
        } elseif (isset($_POST['delete_model'])) {
            $kill = exam_slug_from((string) ($_POST['previous_slug'] ?? ''), '');
            if (exam_valid_slug($kill)) {
                $modelFile = exam_model_dir() . '/' . $kill . '.json';
                if (is_file($modelFile)) {
                    unlink($modelFile);
                }
                $page = exam_publish_root() . '/' . $kill . '/index.php';
                if (is_file($page)) {
                    $head = (string) file_get_contents($page, false, null, 0, 400);
                    if (str_contains($head, 'exam-published:')) {
                        unlink($page);
                        @rmdir(dirname($page));
                    }
                }
            }
            header('Location: /system/exam.php?status=deleted');
            exit;
        }

        if ($error === '' && !isset($_POST['delete_model'])) {
            if ($form['title'] === '') {
                $error = 'The page needs a title before it can be saved.';
            } elseif (!exam_valid_slug($form['slug']) || strlen($form['slug']) > 48) {
                $error = 'Use a short slug: lowercase letters, numbers, and dashes.';
            } else {
                $model = [
                    'slug' => $form['slug'],
                    'title' => $form['title'],
                    'meta_desc' => $form['meta_desc'],
                    'blocks' => $form['blocks'],
                ];
                if (!exam_write_model($model)) {
                    $error = 'Could not save the block sequence.';
                } else {
                    $previous = exam_slug_from($form['previous_slug'], '');
                    if ($previous !== '' && $previous !== $form['slug'] && exam_valid_slug($previous)) {
                        $old = exam_model_dir() . '/' . $previous . '.json';
                        if (is_file($old)) {
                            unlink($old);
                        }
                        $oldPage = exam_publish_root() . '/' . $previous . '/index.php';
                        if (is_file($oldPage)) {
                            $oldHead = (string) file_get_contents($oldPage, false, null, 0, 400);
                            if (str_contains($oldHead, 'exam-published:')) {
                                unlink($oldPage);
                                @rmdir(dirname($oldPage));
                            }
                        }
                    }
                    $status = 'saved';
                    if (isset($_POST['preview'])) {
                        $status = 'preview';
                    }
                    if (isset($_POST['publish'])) {
                        $compiled = [];
                        foreach ($form['blocks'] as $block) {
                            $compiled[] = exam_compile_block($block);
                        }
                        $publishError = exam_publish($model, $compiled);
                        if ($publishError !== '') {
                            $error = $publishError;
                        } else {
                            $status = 'published';
                        }
                    }
                    if ($error === '') {
                        header('Location: /system/exam.php?model=' . rawurlencode($form['slug']) . '&status=' . $status);
                        exit;
                    }
                }
            }
        }
    }
} else {
    $load = (string) ($_GET['model'] ?? '');
    $model = exam_read_model($load);
    if (is_array($model)) {
        $form['slug'] = (string) ($model['slug'] ?? $load);
        $form['previous_slug'] = $form['slug'];
        $form['title'] = (string) ($model['title'] ?? '');
        $form['meta_desc'] = (string) ($model['meta_desc'] ?? '');
        $form['blocks'] = exam_normalize_blocks(is_array($model['blocks'] ?? null) ? $model['blocks'] : []);
    }
    $status = (string) ($_GET['status'] ?? '');
    if ($status === 'saved') {
        $notice = 'Sequence saved.';
    } elseif ($status === 'preview') {
        $notice = 'Preview is under the form. Nothing is public until you publish.';
    } elseif ($status === 'published') {
        $notice = 'Published.';
    } elseif ($status === 'deleted') {
        $notice = 'Sequence deleted.';
    }
}

$compiledPreview = [];
if (($_GET['status'] ?? '') === 'preview' && $error === '') {
    foreach ($form['blocks'] as $block) {
        $compiledPreview[] = exam_compile_block($block);
    }
}

$publishedHref = '';
if ($form['slug'] !== '' && is_file(exam_publish_root() . '/' . $form['slug'] . '/index.php')) {
    $publishedHref = '/built/' . rawurlencode($form['slug']) . '/';
}

render_header($title, $meta_desc);
?>
<style>
.exam { max-width: 820px; margin: 0 auto; }
.exam h1 { margin-bottom: 4px; }
.exam .exam-sub { color: var(--muted, #6c757d); margin: 0 0 14px; }
.exam .exam-panel {
    background: #fff; border: 1px solid var(--border, #dee2e6);
    border-radius: 12px; padding: 14px 16px; margin: 0 0 14px;
}
.exam .exam-nav { display: flex; flex-wrap: wrap; gap: 8px; }
.exam .exam-nav a, .exam .exam-btn {
    display: inline-block; width: auto; margin: 0;
    text-decoration: none; font-weight: 700; font-size: .85rem;
    color: var(--text, #212529); background: #f8f9fa;
    border: 1px solid var(--border, #dee2e6);
    border-radius: 999px; padding: 6px 12px; cursor: pointer;
}
.exam .exam-nav a.active, .exam .exam-btn-go {
    background: var(--primary, #28a745); border-color: var(--primary, #28a745); color: #fff;
}
.exam label { display: block; font-weight: 700; font-size: .85rem; margin: 10px 0 4px; }
.exam input[type="text"], .exam input[type="number"], .exam textarea {
    width: 100%; max-width: 100%; box-sizing: border-box;
    border: 1px solid var(--border, #dee2e6); border-radius: 8px; padding: 8px 10px;
}
.exam textarea { min-height: 90px; resize: vertical; }
.exam .exam-actions, .exam .exam-block-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.exam .exam-block { border: 1px solid var(--border, #e5e7eb); border-radius: 10px; padding: 10px 12px; margin: 0 0 10px; }
.exam .exam-block h2 { margin: 0; font-size: 1rem; }
.exam .exam-row { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; }
.exam .exam-note, .exam .exam-error {
    border-radius: 8px; padding: 10px 14px; margin: 0 0 12px;
}
.exam .exam-note { background: #eaf8ee; color: #155724; border: 1px solid rgba(40,167,69,.25); }
.exam .exam-error { background: #fff3f3; color: #dc3545; border: 1px solid rgba(220,53,69,.25); }
.exam .exam-help { color: var(--muted, #6c757d); font-size: .85rem; margin: 4px 0 0; }
.exam .exam-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media (max-width: 640px) { .exam .exam-pair { grid-template-columns: 1fr; } }
</style>
<main class="content">
<div class="container exam">
<?php if (!empty($PAGE_HEX_ID)): ?>
<!-- cfc-page <?php echo exam_h((string) $PAGE_HEX_ID); ?> <?php echo exam_h(sprintf('0x%04X', (int) ($PAGE_HEX_STATUS ?? 0))); ?> -->
<?php endif; ?>
<h1>EXAM</h1>
<p class="exam-sub">Add blocks, put them in order, then publish. The page is PHP that only calls those blocks.</p>

<div class="exam-panel">
    <div class="exam-nav">
        <a href="/system/exam.php">New page</a>
        <?php foreach (exam_list_models() as $slug): ?>
            <a href="/system/exam.php?model=<?php echo exam_h(rawurlencode($slug)); ?>"<?php echo $form['slug'] === $slug ? ' class="active"' : ''; ?>><?php echo exam_h($slug); ?></a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($notice !== ''): ?>
    <div class="exam-note"><?php echo exam_h($notice); ?>
        <?php if ($publishedHref !== ''): ?>
            <a href="<?php echo exam_h($publishedHref); ?>">Open the page</a>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <div class="exam-error"><?php echo exam_h($error); ?></div>
<?php endif; ?>

<form method="post" action="/system/exam.php">
    <input type="hidden" name="csrf" value="<?php echo exam_h((string) $_SESSION['exam_csrf']); ?>">
    <input type="hidden" name="previous_slug" value="<?php echo exam_h($form['previous_slug']); ?>">
    <button type="submit" name="save" value="1" hidden>Save</button>
    <div class="exam-panel">
        <label for="exam-title">Page title</label>
        <input id="exam-title" type="text" name="title" value="<?php echo exam_h($form['title']); ?>" required>
        <label for="exam-desc">Short description</label>
        <input id="exam-desc" type="text" name="meta_desc" value="<?php echo exam_h($form['meta_desc']); ?>">
        <label for="exam-slug">Slug</label>
        <input id="exam-slug" type="text" name="slug" value="<?php echo exam_h($form['slug']); ?>" placeholder="my-page">
        <p class="exam-help">Public address: /built/your-slug/</p>
    </div>

    <?php foreach ($form['blocks'] as $i => $block): ?>
        <div class="exam-panel exam-block">
            <div class="exam-row">
                <h2><?php echo exam_h($block['type'] === 'cards' ? 'Cards' : ($block['type'] === 'deals' ? 'Deals' : 'Text')); ?> <?php echo (int) $i + 1; ?></h2>
                <div class="exam-block-actions">
                    <button class="exam-btn" type="submit" name="move" value="up:<?php echo (int) $i; ?>">Up</button>
                    <button class="exam-btn" type="submit" name="move" value="down:<?php echo (int) $i; ?>">Down</button>
                    <button class="exam-btn" type="submit" name="remove" value="<?php echo (int) $i; ?>">Remove</button>
                </div>
            </div>
            <input type="hidden" name="blocks[<?php echo (int) $i; ?>][type]" value="<?php echo exam_h($block['type']); ?>">
            <label>Title</label>
            <input type="text" name="blocks[<?php echo (int) $i; ?>][title]" value="<?php echo exam_h($block['title']); ?>">
            <label>Lead</label>
            <input type="text" name="blocks[<?php echo (int) $i; ?>][desc]" value="<?php echo exam_h($block['desc']); ?>">
            <?php if ($block['type'] === 'text'): ?>
                <label>Body</label>
                <textarea name="blocks[<?php echo (int) $i; ?>][body]"><?php echo exam_h($block['body']); ?></textarea>
                <p class="exam-help">Blank line for a new paragraph. A line starting with - is a bullet.</p>
            <?php else: ?>
                <?php if ($block['type'] === 'deals'): ?>
                    <div class="exam-pair">
                        <div>
                            <label>How many deals</label>
                            <input type="number" min="1" max="40" name="blocks[<?php echo (int) $i; ?>][limit]" value="<?php echo exam_h($block['limit']); ?>">
                        </div>
                        <div>
                            <label>Rotate every (seconds)</label>
                            <input type="number" min="2" max="60" name="blocks[<?php echo (int) $i; ?>][rotate]" value="<?php echo exam_h($block['rotate']); ?>">
                        </div>
                    </div>
                <?php endif; ?>
                <label><?php echo $block['type'] === 'deals' ? 'Cards under the deals' : 'Cards'; ?></label>
                <textarea name="blocks[<?php echo (int) $i; ?>][cards]"><?php echo exam_h($block['cards']); ?></textarea>
                <p class="exam-help">One card per line: emoji | title | subtitle | /path-or-url</p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <div class="exam-panel">
        <div class="exam-actions">
            <button class="exam-btn" type="submit" name="add" value="text">Add text</button>
            <button class="exam-btn" type="submit" name="add" value="cards">Add cards</button>
            <button class="exam-btn" type="submit" name="add" value="deals">Add deals</button>
            <button class="exam-btn exam-btn-go" type="submit" name="save" value="1">Save</button>
            <button class="exam-btn" type="submit" name="preview" value="1">Preview</button>
            <button class="exam-btn exam-btn-go" type="submit" name="publish" value="1">Publish</button>
        </div>
    </div>
</form>

<?php if ($form['previous_slug'] !== ''): ?>
<form method="post" action="/system/exam.php" onsubmit="return confirm('Delete this sequence and its published page?');">
    <input type="hidden" name="csrf" value="<?php echo exam_h((string) $_SESSION['exam_csrf']); ?>">
    <input type="hidden" name="previous_slug" value="<?php echo exam_h($form['previous_slug']); ?>">
    <p><button class="exam-btn" type="submit" name="delete_model" value="1">Delete sequence</button></p>
</form>
<?php endif; ?>

<?php if ($compiledPreview !== []): ?>
    <h2>Preview</h2>
    <?php foreach ($compiledPreview as $block): ?>
        <?php render_section($block); ?>
    <?php endforeach; ?>
<?php endif; ?>
</div>
</main>
<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/system/exam.php',
    'Source Code'
);
include_footer();
close_database();
?>
