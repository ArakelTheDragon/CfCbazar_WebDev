<?php
// /path-to-page/pagename.php
// Standard page. Copy this file, then set the path depth and the metadata.
// cfc_page_init() runs return URL, HTTPS, system flags, bootstrap, edge protection, and visit tracking.
// cfc_page_end() prints the source link, the footer, and close_database().

$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url'        => '/pagename.php',
    'parent_url' => null, // parent folder path, or null
    'title'      => 'Page Title',
    'template'   => 'Generic',
    'meta_title' => 'Meta Title',
    'meta_desc'  => 'Meta description',
    // 'need_session' => false,
    // 'need_login' => false,
    // 'need_cart' => false,
    // 'need_admin' => false,
    // 'need_moderator' => false,
    // 'need_contributor' => false,
    // 'need_vip' => false,
    // 'need_standard_user' => false,
    // 'is_frontend' => true,
    // 'is_backend' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

render_header($title, $meta_desc);
?>

<main class="content">
<div class="container">
<h1><?= htmlspecialchars($title) ?></h1>
<?php if (!empty($PAGE_HEX_ID)): ?>
<!-- cfc-page <?= htmlspecialchars((string) $PAGE_HEX_ID, ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars(sprintf('0x%04X', (int) ($PAGE_HEX_STATUS ?? 0)), ENT_QUOTES, 'UTF-8') ?> -->
<?php endif; ?>

<div class="info-card">
    <p><strong>Author:</strong> CfCbazar Group</p>
    <p>Brief summary of the project, tool, or guide goes here.</p>
</div>

<h2>1. Overview</h2>
<p>Main explanation, specifications, or instructions go here.</p>
</div>
</main>

<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/pagename.php',
    'Source Code'
);
