<?php
// /diy/simulator/index.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/diy/simulator/index.php',
    'parent_url' => '/diy',
    'title' => 'Circuit Simulator',
    'template' => 'Generic',
    'meta_title' => 'Free ESP32 and Arduino Circuit Simulator',
    'meta_desc' => 'Wire a circuit, write firmware, and run ESP32, Arduino, and Pico boards in the browser.',
    'need_session' => true,
    'need_login' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

show_disabled_message('under development');
