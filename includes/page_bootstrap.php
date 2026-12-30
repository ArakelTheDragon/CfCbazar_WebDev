<?php
declare(strict_types=1);

/**
 * Standard page prologue and epilogue.
 * Call after reusable.php and settings_global.php.
 *
 * Flags already set by settings_global.php can be overridden in $meta:
 *   need_session, need_login, need_cart, need_admin, need_moderator,
 *   need_contributor, need_vip, need_standard_user,
 *   is_frontend, is_backend,
 *   to_be_backuped, main_site, additional_file, to_be_synced_with_git
 *   set_return_url (default true), track (default true)
 */

if (!function_exists('cfc_apply_page_flags')) {
    function cfc_apply_page_flags(array $meta): void
    {
        $map = [
            'need_session' => 'NEED_SESSION',
            'need_login' => 'NEED_LOGIN',
            'need_cart' => 'NEED_CART',
            'need_admin' => 'NEED_ADMIN',
            'need_moderator' => 'NEED_MODERATOR',
            'need_contributor' => 'NEED_CONTRIBUTOR',
            'need_vip' => 'NEED_VIP',
            'need_standard_user' => 'NEED_STANDARD_USER',
            'is_frontend' => 'IS_FRONTEND',
            'is_backend' => 'IS_BACKEND',
            'to_be_backuped' => 'TO_BE_BACKUPED',
            'main_site' => 'MAIN_SITE',
            'additional_file' => 'ADDITIONAL_FILE',
            'to_be_synced_with_git' => 'TO_BE_SYNCED_WITH_GIT',
        ];
        foreach ($map as $key => $global) {
            if (array_key_exists($key, $meta)) {
                $GLOBALS[$global] = (bool) $meta[$key];
            }
        }
    }
}

if (!function_exists('cfc_page_init')) {
    /**
     * Metadata, return URL, HTTPS, system flags, bootstrap, edge protection,
     * visit tracking, and hex-mode early exit. Does not print the header.
     * Returns 0. Exits on bootstrap failure or hex mode.
     */
    function cfc_page_init(array $meta): int
    {
        global $url, $parent_url, $title, $template, $meta_title, $meta_desc, $full_url, $conn;
        global $PAGE_HEX_STATUS, $PAGE_DB_ID, $PAGE_HEX_ID;

        if (function_exists('cfc_configure_errors')) {
            cfc_configure_errors();
        }

        cfc_apply_page_flags($meta);

        $url = (string) ($meta['url'] ?? '/');
        $parent_url = $meta['parent_url'] ?? null;
        $title = (string) ($meta['title'] ?? (defined('SITE_NAME') ? SITE_NAME : 'CfCbazar'));
        $template = (string) ($meta['template'] ?? ($GLOBALS['DEFAULT_TEMPLATE'] ?? 'Generic'));
        $meta_title = (string) ($meta['meta_title'] ?? $title);
        $meta_desc = (string) ($meta['meta_desc'] ?? '');
        $full_url = function_exists('build_full_url') ? build_full_url($url) : $url;

        $setReturn = !array_key_exists('set_return_url', $meta) || !empty($meta['set_return_url']);
        if ($setReturn && function_exists('setReturnUrl')) {
            setReturnUrl($url);
        }
        if (function_exists('enforce_https')) {
            enforce_https();
        }
        if (function_exists('checkSystemFlags')) {
            checkSystemFlags();
        }
        if (function_exists('bootstrap') && bootstrap() !== 0) {
            exit(1);
        }
        if (function_exists('custom_edge_protection')) {
            custom_edge_protection($conn ?? null);
        }

        $pageDbId = 0;
        $doTrack = !array_key_exists('track', $meta) || !empty($meta['track']);
        if ($doTrack && function_exists('trackVisit')) {
            $pageDbId = trackVisit(
                slug: $url,
                parentUrl: $parent_url,
                title: $title,
                template: $template,
                metaTitle: $meta_title,
                metaDesc: $meta_desc
            );
        }
        if (is_int($pageDbId) && $pageDbId > 0) {
            $PAGE_DB_ID = $pageDbId;
            $PAGE_HEX_ID = function_exists('cfc_hex16') ? cfc_hex16($pageDbId) : null;
            if (!isset($PAGE_HEX_STATUS)) {
                $PAGE_HEX_STATUS = 0x0000;
            }
        } elseif (function_exists('cfc_bind_page_hex')) {
            cfc_bind_page_hex($url);
        }
        if (function_exists('cfc_hex_mode_requested') && cfc_hex_mode_requested()) {
            cfc_emit_hex_result();
            if (function_exists('close_database')) {
                close_database();
            }
            exit;
        }

        return 0;
    }
}

if (!function_exists('cfc_page_end')) {
    function cfc_page_end(string $githubUrl = '', string $sourceLabel = 'Source Code'): void
    {
        if ($githubUrl !== '' && function_exists('cfc_footer')) {
            cfc_footer($githubUrl, $sourceLabel);
        }
        if (function_exists('include_footer')) {
            include_footer();
        }
        if (function_exists('close_database')) {
            close_database();
        }
    }
}
