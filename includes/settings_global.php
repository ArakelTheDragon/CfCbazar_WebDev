<?php
/**
 * includes/settings_global.php
 *
 * Site-wide constants and default $NEED_* flags.
 * Loaded after reusable.php.
 */

declare(strict_types=1);

// ── Default page flags ───────────────────────────────────────

$NEED_SESSION       = false;
$NEED_LOGIN         = false;
$NEED_CART          = false;
$NEED_ADMIN         = false;
$NEED_MODERATOR     = false;
$NEED_CONTRIBUTOR   = false;
$NEED_VIP           = false;
$NEED_STANDARD_USER = false;

// ── Page type ────────────────────────────────────────────────

$IS_FRONTEND = true;
$IS_BACKEND  = false;
$TO_BE_BACKUPED = true;
$MAIN_SITE = true;
$ADDITIONAL_FILE = false;
$TO_BE_SYNCED_WITH_GIT = true;


// ── Site constants ───────────────────────────────────────────

if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'CfCbazar');
}

if (!defined('SITE_URL')) {
    define('SITE_URL', 'https://cfcbazar.cloud-ip.cc');
}

if (!defined('ASSETS_CSS')) {
    define('ASSETS_CSS', '/assets/css');
}

if (!defined('ASSETS_JS')) {
    define('ASSETS_JS', '/assets/js');
}

$DEFAULT_TEMPLATE = 'Generic';

// ── Error display ────────────────────────────────────────────

if (!isset($GLOBAL_DISPLAY_ERRORS)) {
    $GLOBAL_DISPLAY_ERRORS = true;
}

// ── Maintenance state ────────────────────────────────────────

// Maintenance is controlled by the database.
// checkSystemFlags() in reusable.php handles maintenance
// redirection and registration restrictions.

$SITE_MAINTENANCE = false;

if (isset($conn) && $conn instanceof mysqli) {
    $result = @$conn->query(
        "SELECT maintenance
         FROM settings
         WHERE id = 1
         LIMIT 1"
    );

    if ($result && $result->num_rows > 0) {
        $settings = $result->fetch_assoc();
        $SITE_MAINTENANCE = ((int)($settings['maintenance'] ?? 0) === 1);
	$result->free();
    }
}

