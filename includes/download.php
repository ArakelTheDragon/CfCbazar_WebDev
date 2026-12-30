<?php
/**
 * /includes/download.php
 * Email-gated file download backed by the `workers` table.
 *
 * Usage from any page:
 *   require_once __DIR__ . '/../../includes/reusable.php';
 *   require_once __DIR__ . '/../../includes/download.php';
 *   require_download('/assets/files/myfile.pdf');
 */

if (!function_exists('require_download')) {

    /**
     * GET  → show email form
     * POST → validate email, upsert into `workers`, stream file
     *
     * @param string $fileLink Web path relative to document root,
     *                         e.g. "/assets/files/ebook_secure_link.pdf"
     */
    function require_download(string $fileLink): void
    {
        // ---------- resolve web path → real filesystem path ----------
        $urlPath = parse_url($fileLink, PHP_URL_PATH) ?: $fileLink;
        $urlPath = '/' . ltrim($urlPath, '/');

        $docRoot  = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/\\');
        $realRoot = realpath($docRoot);
        $realFile = realpath($docRoot . $urlPath);

        $error = null;
        if (
            $realRoot === false
            || $realFile === false
            || strpos($realFile, $realRoot) !== 0
            || !is_file($realFile)
        ) {
            $error = 'The requested file is not available.';
        }

        // ---------- CSRF (uses reusable.php helper if available) ----------
        $csrf = function_exists('csrf_token') ? csrf_token() : null;

        // ---------- POST: validate → record in `workers` → stream ----------
        $formError = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {

            if ($csrf !== null) {
                $sent = (string)($_POST['csrf_token'] ?? '');
                if (!hash_equals((string)$csrf, $sent)) {
                    $formError = 'Security validation failed. Please try again.';
                }
            }

            $email = trim((string)($_POST['email'] ?? ''));
            if (!$formError && ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                $formError = 'Please enter a valid email address.';
            }

            if (!$formError) {
                $emailFrom = download_resolve_email_from();
                download_record_worker($email, $emailFrom);
                download_stream($realFile, basename($realFile));
                exit;
            }
        }

        // ---------- render form ----------
        if (function_exists('include_menu'))       include_menu();
        if (function_exists('include_header'))     include_header();
        if (function_exists('render_top_userbar')) render_top_userbar();

        download_render_form([
            'fileName'  => basename($urlPath),
            'error'     => $error,
            'formError' => $formError,
            'csrf'      => $csrf,
        ]);

        if (function_exists('include_footer'))     include_footer();
    }
}

if (!function_exists('download_resolve_email_from')) {
    /**
     * Resolves the current page URL from page metadata globals/functions,
     * falling back to REQUEST_URI if metadata is not set.
     */
    function download_resolve_email_from(): string
    {
        if (!empty($GLOBALS['full_url']) && is_string($GLOBALS['full_url'])) {
            return $GLOBALS['full_url'];
        }

        if (!empty($GLOBALS['url']) && is_string($GLOBALS['url'])) {
            $slug = ltrim($GLOBALS['url'], '/');
            if (function_exists('build_full_url')) {
                return (string)build_full_url($slug);
            }
            return '/' . $slug;
        }

        return (string)($_SERVER['REQUEST_URI'] ?? '');
    }
}

if (!function_exists('download_get_db')) {
    /**
     * Attempts to obtain an active mysqli connection from common globals or helpers.
     */
    function download_get_db(): ?mysqli
    {
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
            return $GLOBALS['conn'];
        }
        if (isset($GLOBALS['mysqli']) && $GLOBALS['mysqli'] instanceof mysqli) {
            return $GLOBALS['mysqli'];
        }
        if (isset($GLOBALS['db']) && $GLOBALS['db'] instanceof mysqli) {
            return $GLOBALS['db'];
        }
        if (function_exists('get_db_connection')) {
            $db = get_db_connection();
            if ($db instanceof mysqli) {
                return $db;
            }
        }
        if (function_exists('db_connect')) {
            $db = db_connect();
            if ($db instanceof mysqli) {
                return $db;
            }
        }
        return null;
    }
}

if (!function_exists('download_record_worker')) {
    /**
     * Checks if `email` exists in `workers`:
     * - If found: increments `download = download + 1` (and sets `email_from` if empty).
     * - If not found: inserts a new row with `email`, `email_from`, and `download = 1`.
     */
    function download_record_worker(string $email, string $emailFrom): void
    {
        $db = download_get_db();
        if (!$db) {
            error_log('download.php: No active mysqli database connection available for `workers` table.');
            return;
        }

        $checkSql = 'SELECT `id`, `email_from`, `download` FROM `workers` WHERE `email` = ? LIMIT 1';
        $checkStmt = $db->prepare($checkSql);
        if (!$checkStmt) {
            error_log('download.php prepare failed (SELECT workers): ' . $db->error);
            return;
        }

        $checkStmt->bind_param('s', $email);
        if (!$checkStmt->execute()) {
            error_log('download.php execute failed (SELECT workers): ' . $checkStmt->error);
            $checkStmt->close();
            return;
        }

        $result = $checkStmt->get_result();
        $existing = $result ? $result->fetch_assoc() : null;
        $checkStmt->close();

        if ($existing) {
            $nextDownload = ((int)($existing['download'] ?? 0)) + 1;
            $targetFrom   = !empty($existing['email_from']) ? (string)$existing['email_from'] : $emailFrom;
            $rowId        = (int)$existing['id'];

            $updateSql = 'UPDATE `workers` SET `email_from` = ?, `download` = ? WHERE `id` = ?';
            $updateStmt = $db->prepare($updateSql);
            if (!$updateStmt) {
                error_log('download.php prepare failed (UPDATE workers): ' . $db->error);
                return;
            }

            $updateStmt->bind_param('sii', $targetFrom, $nextDownload, $rowId);
            if (!$updateStmt->execute()) {
                error_log('download.php execute failed (UPDATE workers): ' . $updateStmt->error);
            }
            $updateStmt->close();
            return;
        }

        $initialDownload = 1;
        $insertSql = 'INSERT INTO `workers` (`email`, `email_from`, `download`) VALUES (?, ?, ?)';
        $insertStmt = $db->prepare($insertSql);
        if (!$insertStmt) {
            error_log('download.php prepare failed (INSERT workers): ' . $db->error);
            return;
        }

        $insertStmt->bind_param('ssi', $email, $emailFrom, $initialDownload);
        if (!$insertStmt->execute()) {
            error_log('download.php execute failed (INSERT workers): ' . $insertStmt->error);
        }
        $insertStmt->close();
    }
}

if (!function_exists('download_stream')) {
    function download_stream(string $filePath, string $name): void
    {
        $ext  = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $type = match ($ext) {
            'pdf'  => 'application/pdf',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'zip'  => 'application/zip',
            'epub' => 'application/epub+zip',
            default => mime_content_type($filePath) ?: 'application/octet-stream',
        };

        // strip header-injection characters from filename
        $name = preg_replace('/[\r\n"\\\\]+/', '', $name) ?: 'download';

        while (ob_get_level() > 0) ob_end_clean();

        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        header('Expires: 0');

        readfile($filePath);
    }
}

if (!function_exists('download_render_form')) {
    function download_render_form(array $ctx): void
    {
        $fileName  = htmlspecialchars($ctx['fileName']  ?? 'download');
        $error     = $ctx['error']     ?? null;
        $formError = $ctx['formError'] ?? null;
        $csrf      = $ctx['csrf']      ?? null;
        ?>
        <div class="container">
            <div style="max-width:460px;margin:40px auto;padding:24px;
                        background:#fff;border:1px solid #e3e8ef;border-radius:12px;
                        font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;">
                <h1 style="font-size:20px;margin:0 0 4px;">📥 Download file</h1>
                <p style="color:#6b7a90;margin:0 0 20px;font-size:13px;"><?= $fileName ?></p>

                <?php if ($error): ?>
                    <div style="background:#f8d7da;color:#721c24;padding:12px;border-radius:6px;
                                margin-bottom:16px;font-size:14px;">
                        <strong>Error:</strong> <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>

                <?php if ($formError): ?>
                    <div style="background:#f8d7da;color:#721c24;padding:12px;border-radius:6px;
                                margin-bottom:16px;font-size:14px;">
                        <strong>Error:</strong> <?= htmlspecialchars($formError) ?>
                    </div>
                <?php endif; ?>

                <?php if (!$error): ?>
                    <form method="POST">
                        <?php if ($csrf !== null): ?>
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf) ?>">
                        <?php endif; ?>

                        <label for="email" style="display:block;font-weight:600;margin-bottom:6px;font-size:14px;">
                            Your email *
                        </label>
                        <input type="email" id="email" name="email" required
                               placeholder="your@email.com"
                               style="width:100%;padding:10px;border:1px solid #d0d7e2;
                                      border-radius:8px;font-size:15px;box-sizing:border-box;">

                        <button type="submit"
                                style="width:100%;margin-top:14px;padding:11px;
                                       background:#2563eb;color:#fff;border:0;
                                       border-radius:8px;font-weight:600;
                                       font-size:15px;cursor:pointer;">
                            📥 Download
                        </button>

                        <p style="color:#6b7a90;font-size:12px;margin:12px 0 0;">
                            Your email is used for download tracking only. We never share it.
                        </p>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
