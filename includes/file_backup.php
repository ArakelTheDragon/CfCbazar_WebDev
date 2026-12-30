<?php
declare(strict_types=1);

if (!function_exists('cfc_site_root')) {
    function cfc_site_root(): string
    {
        if (defined('CFC_ROOT') && is_string(CFC_ROOT) && CFC_ROOT !== '') {
            return rtrim(str_replace('\\', '/', CFC_ROOT), '/');
        }
        return str_replace('\\', '/', realpath(__DIR__ . '/..') ?: dirname(__DIR__));
    }
}

if (!function_exists('cfc_backups_root')) {
    function cfc_backups_root(): string
    {
        $dir = cfc_site_root() . '/backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }
}

if (!function_exists('cfc_backup_slot_name')) {
    function cfc_backup_slot_name(string $relativePath): string
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        $relativePath = ltrim($relativePath, '/');
        $relativePath = str_replace(['..', "\0"], '', $relativePath);
        $name = str_replace('/', '__', $relativePath);
        $name = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $name) ?? 'file';
        if ($name === '') {
            $name = 'file';
        }
        return $name . '.bak';
    }
}

if (!function_exists('cfc_backup_file')) {
    function cfc_backup_file(string $relativePath): bool
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return false;
        }
        $root = cfc_site_root();
        $src = $root . '/' . $relativePath;
        if (!is_file($src)) {
            return true;
        }
        $dest = cfc_backups_root() . '/' . cfc_backup_slot_name($relativePath);
        return @copy($src, $dest);
    }
}

if (!function_exists('cfc_write_with_backup')) {
    function cfc_write_with_backup(string $relativePath, string $contents): bool
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return false;
        }
        cfc_backup_file($relativePath);
        $abs = cfc_site_root() . '/' . $relativePath;
        $parent = dirname($abs);
        if (!is_dir($parent)) {
            @mkdir($parent, 0755, true);
        }
        return @file_put_contents($abs, $contents, LOCK_EX) !== false;
    }
}
