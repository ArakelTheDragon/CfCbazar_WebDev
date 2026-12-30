<?php
// Database: require reusable.php (opens $conn). close_database() at the bottom (closes it).

$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

cfc_page_init([
    'url' => '/built/index.php',
    'parent_url' => null,
    'title' => 'Built pages',
    'template' => 'Generic',
    'meta_title' => 'Built pages | CfCbazar',
    'meta_desc' => 'Pages published from EXAM blocks.',
    'main_site' => true,
    'to_be_backuped' => true,
    'to_be_synced_with_git' => true,
    'additional_file' => false,
]);

$cards = [];
foreach (scandir(__DIR__) ?: [] as $name) {
    if ($name === '.' || $name === '..') {
        continue;
    }
    $file = __DIR__ . '/' . $name . '/index.php';
    if (!is_file($file)) {
        continue;
    }
    $head = (string) file_get_contents($file, false, null, 0, 400);
    if (!str_contains($head, 'exam-published:')) {
        continue;
    }
    $cards[] = [
        'url' => '/built/' . rawurlencode($name) . '/',
        'emoji' => '📄',
        'title' => $name,
        'subtitle' => 'Published page',
        'external' => false,
    ];
}

render_header($title, $meta_desc);
echo '<main class="content">';
echo '<div class="container">';
echo '<h1>' . htmlspecialchars($title) . '</h1>';
if (!empty($PAGE_HEX_ID)) {
    echo '<!-- cfc-page ' . htmlspecialchars((string) $PAGE_HEX_ID, ENT_QUOTES, 'UTF-8')
        . ' ' . htmlspecialchars(sprintf('0x%04X', (int) ($PAGE_HEX_STATUS ?? 0)), ENT_QUOTES, 'UTF-8')
        . ' -->';
}
render_section([
    'type' => 'cards_grid',
    'class' => 'info-card',
    'title' => 'Published',
    'desc' => $cards === []
        ? 'No pages yet. Build one in EXAM, then publish it.'
        : 'Pages assembled from blocks.',
    'data' => $cards,
]);
echo '<p><a href="/system/exam.php">Open EXAM</a></p>';
echo '</div>';
echo '</main>';

cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/built/index.php',
    'Source Code'
);
include_footer();
close_database();
?>
