<?php
// help/photo_converter/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/help/photo_converter/index.php',
    'parent_url' => '/help/photo_converter',
    'title' => 'Photo Converter | CfCbazar Help Center',
    'template' => 'Generic',
    'meta_title' => 'Photo Converter | CfCbazar Help Center',
    'meta_desc' => 'Photo Converter | CfCbazar Help Center',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);
render_header($title, $meta_desc);
?>

<style>
    body { font-family: Arial, sans-serif; margin: 0; background: #f7f9fc; padding: 20px; }
    .container { max-width: 800px; margin: 0 auto; background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); }
    h1 { color: #0077cc; margin-top: 0; }
    a.back { display: inline-block; margin-bottom: 20px; color: #0077cc; }
    .content { line-height: 1.65; color: #333; }
    .content a { color: #0077cc; text-decoration: underline; word-break: break-word; }
    .content a:hover { color: #005fa3; }
    .content strong { color: #222; }
  </style>
<main class="content cfc-embed">
<div class="container">
    <a class="back" href="../index.php">← Back to Help Center</a>
    <h1>Photo Converter</h1>
    <div class="content">- Free to use<br />
- No registration required<br />
- Converts between JPG, PNG, WEBP<br />
- Open Source<br />
<br />
Link: <a href="https://cfcbazar.cloud-ip.cc/diy/photo-converter/" target="_blank" rel="noopener">https://cfcbazar.cloud-ip.cc/diy/photo-converter/</a></div>
  </div>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/help/photo_converter/index.php',
    'Source Code'
);
