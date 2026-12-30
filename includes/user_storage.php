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

if (!function_exists('cfc_user_email_key')) {
    function cfc_user_email_key(string $email): string
    {
        $email = strtolower(trim($email));
        $email = str_replace(['@', '.'], ['_at_', '_'], $email);
        $email = preg_replace('/[^a-z0-9_+\-]/', '', $email) ?? '';
        return $email !== '' ? $email : 'unknown';
    }
}

if (!function_exists('cfc_users_root')) {
    function cfc_users_root(): string
    {
        return cfc_site_root() . '/users';
    }
}

if (!function_exists('cfc_user_dir')) {
    function cfc_user_dir(string $email, string $subdir = ''): string
    {
        $dir = cfc_users_root() . '/' . cfc_user_email_key($email);
        $subdir = trim(str_replace('\\', '/', $subdir), '/');
        if ($subdir !== '' && !str_contains($subdir, '..')) {
            $dir .= '/' . $subdir;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }
}

if (!function_exists('cfc_user_save_submission')) {
    function cfc_user_save_submission(string $email, array $payload): ?string
    {
        $dir = cfc_user_dir($email, 'submissions');
        $slug = (string) ($payload['slug'] ?? 'submission');
        $slug = preg_replace('/[^a-zA-Z0-9_\-\/]/', '-', $slug) ?? 'submission';
        $slug = str_replace('/', '-', trim($slug, '/'));
        $name = date('Ymd-His') . '-' . substr($slug, 0, 80) . '.json';
        $abs = $dir . '/' . $name;
        $payload['saved_at'] = $payload['saved_at'] ?? gmdate('c');
        $payload['email'] = $email;
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return null;
        }
        if (@file_put_contents($abs, $json, LOCK_EX) === false) {
            return null;
        }
        @chmod($abs, 0640);
        $root = cfc_site_root();
        return ltrim(substr(str_replace('\\', '/', $abs), strlen($root)), '/');
    }
}

if (!function_exists('cfc_user_save_file')) {
    function cfc_user_save_file(string $email, string $safeName, string $contents): ?string
    {
        $safeName = basename(str_replace(['\\', "\0"], ['/', ''], $safeName));
        $safeName = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $safeName) ?? 'file.dat';
        if ($safeName === '' || $safeName === '.' || $safeName === '..') {
            $safeName = 'file.dat';
        }
        $dir = cfc_user_dir($email, 'files');
        $abs = $dir . '/' . $safeName;
        if (@file_put_contents($abs, $contents, LOCK_EX) === false) {
            return null;
        }
        @chmod($abs, 0640);
        $root = cfc_site_root();
        return ltrim(substr(str_replace('\\', '/', $abs), strlen($root)), '/');
    }
}
