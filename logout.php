<?php
// /logout.php — process only, no HTML
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url' => '/logout.php',
    'parent_url' => '/',
    'title' => 'Logout | ' . SITE_NAME,
    'template' => 'Generic',
    'need_session' => true,
    'need_login' => false,
    'is_frontend' => false,
    'is_backend' => true,
    'set_return_url' => false,
    'track' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

logout_user();
close_database();
exit;
