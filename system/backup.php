<?php
declare(strict_types=1);

// /system/backup.php

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');
error_reporting(E_ALL);
set_time_limit(0);

// ============================================================
// LOAD FRAMEWORK
// ============================================================

$reusablePath = dirname(__DIR__) . '/includes/reusable.php';

if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}

require_once $reusablePath;

$settingsPath = dirname(__DIR__) . '/includes/settings_global.php';

if (is_file($settingsPath)) {
    require_once $settingsPath;
}

$NEED_SESSION       = true;
$NEED_LOGIN         = true;
$NEED_ADMIN         = true;
$NEED_CART          = false;
$NEED_MODERATOR     = false;
$NEED_CONTRIBUTOR   = false;
$NEED_VIP           = false;
$NEED_STANDARD_USER = false;
$IS_FRONTEND        = false;
$IS_BACKEND         = true;

enforce_https();
checkSystemFlags();

if (bootstrap() !== 0) {
    exit(1);
}

// ============================================================
// CONFIGURATION
// ============================================================

define('PROJECT_ROOT', dirname(__DIR__));
define('BACKUP_DIR', PROJECT_ROOT . '/backups');

define('BACKUP_FORMAT', 'cfcbazar-backup-v2');

define('BACKUP_PROTECTED', [
    'system',
    'backups',
    '.git'
]);

define('BACKUP_EXCLUDED', [
    'backups'
]);

// ============================================================
// LOGGING
// ============================================================

function backupDebugPath(): string
{
    $dir = BACKUP_DIR . '/.debug';

    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    if (!is_dir($dir) || !is_writable($dir)) {
        return sys_get_temp_dir() . '/cfcbazar_backup.log';
    }

    $sid = substr(
        hash('sha256', session_id() ?: 'anonymous'),
        0,
        16
    );

    return $dir . '/' . $sid . '.log';
}

function backupLog(string $level, string $message): void
{
    $line = sprintf(
        "[%s] [%s] %s\n",
        date('Y-m-d H:i:s'),
        strtoupper($level),
        $message
    );

    @file_put_contents(
        backupDebugPath(),
        $line,
        FILE_APPEND | LOCK_EX
    );

    error_log('[backup.php] ' . $message);
}

set_error_handler(function (
    int $errno,
    string $errstr,
    string $errfile = '',
    int $errline = 0
): bool {
    if (!(error_reporting() & $errno)) {
        return false;
    }

    backupLog(
        'PHP',
        $errstr . ' (' . basename($errfile) . ':' . $errline . ')'
    );

    return false;
});

// ============================================================
// BACKUP DIRECTORY
// ============================================================

function backupEnsureDirectory(): void
{
    if (!is_dir(BACKUP_DIR)) {
        if (!mkdir(BACKUP_DIR, 0700, true)) {
            throw new RuntimeException(
                'Cannot create backup directory.'
            );
        }
    }

    if (!is_writable(BACKUP_DIR)) {
        throw new RuntimeException(
            'Backup directory is not writable.'
        );
    }
}

// ============================================================
// SECURITY / PATH VALIDATION
// ============================================================

function backupValidRelativePath(string $path): bool
{
    if ($path === '' || str_contains($path, "\0")) {
        return false;
    }

    if (
        str_starts_with($path, '/') ||
        str_starts_with($path, '\\') ||
        preg_match('/^[a-zA-Z]:/', $path)
    ) {
        return false;
    }

    $parts = explode('/', str_replace('\\', '/', $path));

    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            return false;
        }
    }

    return true;
}

function backupGetDirectory(string $id): string
{
    if (!preg_match('/^backup_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{6}_[a-f0-9]{8}$/', $id)) {
        throw new RuntimeException('Invalid backup identifier.');
    }

    $path = BACKUP_DIR . '/' . $id;

    $base = realpath(BACKUP_DIR);
    $real = realpath($path);

    if (
        $base === false ||
        $real === false ||
        !is_dir($real) ||
        !str_starts_with($real, $base . DIRECTORY_SEPARATOR)
    ) {
        throw new RuntimeException('Invalid backup directory.');
    }

    return $real;
}

function backupDestination(string $relative): string
{
    if (!backupValidRelativePath($relative)) {
        throw new RuntimeException('Unsafe destination path: ' . $relative);
    }

    $parts = explode('/', str_replace('\\', '/', $relative));

    if (in_array($parts[0], BACKUP_PROTECTED, true)) {
        throw new RuntimeException(
            'Protected root directory cannot be restored: ' . $parts[0]
        );
    }

    return PROJECT_ROOT . '/' . implode('/', $parts);
}

// ============================================================
// CHECKSUMS / FILE HELPERS
// ============================================================

function backupFileHash(string $path): string
{
    $hash = hash_file('sha256', $path);

    if ($hash === false) {
        throw new RuntimeException('Cannot calculate file checksum.');
    }

    return $hash;
}

function backupRemoveRecursive(string $path): void
{
    if (is_link($path) || is_file($path)) {
        if (!@unlink($path)) {
            throw new RuntimeException('Cannot delete: ' . $path);
        }

        return;
    }

    if (!is_dir($path)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $path,
            FilesystemIterator::SKIP_DOTS
        ),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        $itemPath = $item->getPathname();

        if ($item->isDir() && !$item->isLink()) {
            if (!@rmdir($itemPath)) {
                throw new RuntimeException(
                    'Cannot remove directory: ' . $itemPath
                );
            }
        } else {
            if (!@unlink($itemPath)) {
                throw new RuntimeException(
                    'Cannot remove file: ' . $itemPath
                );
            }
        }
    }

    if (!@rmdir($path)) {
        throw new RuntimeException('Cannot remove directory: ' . $path);
    }
}

// ============================================================
// ROOT DIRECTORY SCAN
// ============================================================

function backupScanRoot(): array
{
    $directories = [];
    $files = [];

    $root = realpath(PROJECT_ROOT);

    if ($root === false) {
        throw new RuntimeException('Project root unavailable.');
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $root,
            FilesystemIterator::SKIP_DOTS
        ),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iterator as $item) {
        $absolute = $item->getPathname();

        $relative = substr(
            $absolute,
            strlen($root) + 1
        );

        $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);

        $parts = explode('/', $relative);

        // Exclude protected root directories.
        if (in_array($parts[0], BACKUP_EXCLUDED, true)) {
            continue;
        }

        if (in_array($parts[0], BACKUP_PROTECTED, true)) {
            continue;
        }

        // Never follow symbolic links.
        if ($item->isLink()) {
            continue;
        }

        if ($item->isDir()) {
            $directories[] = $relative;
        } elseif ($item->isFile()) {
            $files[] = [
                'path' => $relative,
                'size' => $item->getSize(),
                'permissions' => fileperms($absolute) & 0777,
                'sha256' => backupFileHash($absolute)
            ];
        }
    }

    sort($directories, SORT_STRING);

    usort($files, function ($a, $b) {
        return strcmp($a['path'], $b['path']);
    });

    return [
        'root_files' => array_values(array_filter(
            $files,
            fn($f) => !str_contains($f['path'], '/')
        )),
        'directories' => $directories,
        'files' => $files
    ];
}

// ============================================================
// FILE BACKUP
// ============================================================

function backupCopyFiles(string $backupPath): array
{
    backupLog('STEP', 'Starting file backup.');

    $structure = backupScanRoot();

    $filesDir = $backupPath . '/files';

    if (!mkdir($filesDir, 0700, true)) {
        throw new RuntimeException('Cannot create files backup directory.');
    }

    $saved = [];

    foreach ($structure['files'] as $file) {
        $relative = $file['path'];

        $source = PROJECT_ROOT . '/' . $relative;
        $destination = $filesDir . '/' . $relative;

        if (!is_file($source) || is_link($source)) {
            throw new RuntimeException(
                'Source file disappeared or is a symlink: ' . $relative
            );
        }

        $destinationDir = dirname($destination);

        if (
            !is_dir($destinationDir) &&
            !mkdir($destinationDir, 0700, true)
        ) {
            throw new RuntimeException(
                'Cannot create backup directory for: ' . $relative
            );
        }

        // Copy each file individually.
        if (!copy($source, $destination)) {
            throw new RuntimeException(
                'Cannot backup file: ' . $relative
            );
        }

        chmod($destination, 0600);

        $saved[] = $relative;

        backupLog('OK', 'File backed up: ' . $relative);
    }

    return [
        'root_files' => $structure['root_files'],
        'directories' => $structure['directories'],
        'files' => $structure['files'],
        'file_count' => count($saved)
    ];
}

// ============================================================
// DATABASE CONNECTION
// ============================================================

function backupDatabaseConnection(): mysqli
{
    if (
        !defined('DB_HOST') ||
        !defined('DB_USER') ||
        !defined('DB_PASS') ||
        !defined('DB_NAME')
    ) {
        throw new RuntimeException('Database configuration missing.');
    }

    $mysqli = new mysqli(
        DB_HOST,
        DB_USER,
        DB_PASS,
        DB_NAME
    );

    if ($mysqli->connect_errno) {
        throw new RuntimeException(
            'Database connection failed: ' . $mysqli->connect_error
        );
    }

    if (!$mysqli->set_charset('utf8mb4')) {
        $mysqli->close();

        throw new RuntimeException('Cannot set database charset.');
    }

    return $mysqli;
}

function backupQuoteIdentifier(mysqli $mysqli, string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

// ============================================================
// DATABASE BACKUP
// ============================================================

function backupDatabase(string $targetPath): int
{
    backupLog('STEP', 'Starting database backup.');

    $mysqli = backupDatabaseConnection();

    try {
        $result = $mysqli->query('SHOW FULL TABLES');

        if (!$result) {
            throw new RuntimeException(
                'Cannot list database objects: ' . $mysqli->error
            );
        }

        $objects = [];

        while ($row = $result->fetch_array(MYSQLI_NUM)) {
            $objects[] = [
                'name' => $row[0],
                'type' => $row[1]
            ];
        }

        $result->free();

        $payload = [
            'meta' => [
                'format' => BACKUP_FORMAT,
                'created_at' => date('c'),
                'database' => DB_NAME,
                'server' => $mysqli->server_info
            ],
            'tables' => []
        ];

        foreach ($objects as $object) {
            $name = $object['name'];
            $type = $object['type'];

            $quoted = backupQuoteIdentifier($mysqli, $name);

            backupLog('STEP', 'Backing up database object: ' . $name);

            $createResult = $mysqli->query(
                'SHOW CREATE TABLE ' . $quoted
            );

            if (!$createResult) {
                throw new RuntimeException(
                    'SHOW CREATE failed for ' . $name . ': ' . $mysqli->error
                );
            }

            $createRow = $createResult->fetch_array(MYSQLI_NUM);
            $createResult->free();

            if (!$createRow || !isset($createRow[1])) {
                throw new RuntimeException(
                    'Cannot read CREATE statement for ' . $name
                );
            }

            $createSql = $createRow[1];

            $columns = [];
            $binaryColumns = [];

            if ($type === 'BASE TABLE') {
                $columnResult = $mysqli->query(
                    'SHOW COLUMNS FROM ' . $quoted
                );

                if (!$columnResult) {
                    throw new RuntimeException(
                        'Cannot read columns for ' . $name
                    );
                }

                while ($column = $columnResult->fetch_assoc()) {
                    $columns[] = $column['Field'];

                    $columnType = strtolower($column['Type']);

                    if (
                        preg_match(
                            '/\b(blob|binary|varbinary|bit)\b/',
                            $columnType
                        )
                    ) {
                        $binaryColumns[] = $column['Field'];
                    }
                }

                $columnResult->free();
            }

            $rows = [];

            if ($type === 'BASE TABLE') {
                $dataResult = $mysqli->query(
                    'SELECT * FROM ' . $quoted,
                    MYSQLI_STORE_RESULT
                );

                if (!$dataResult) {
                    throw new RuntimeException(
                        'Cannot read rows from ' . $name . ': ' . $mysqli->error
                    );
                }

                while ($row = $dataResult->fetch_assoc()) {
                    $encoded = [];

                    foreach ($columns as $column) {
                        $value = $row[$column];

                        if ($value === null) {
                            $encoded[] = null;
                        } elseif (
                            in_array($column, $binaryColumns, true) ||
                            !preg_match('//u', (string)$value)
                        ) {
                            $encoded[] = [
                                '__b64' => base64_encode((string)$value)
                            ];
                        } else {
                            $encoded[] = (string)$value;
                        }
                    }

                    $rows[] = $encoded;
                }

                $dataResult->free();
            }

            $payload['tables'][$name] = [
                'type' => $type,
                'create_sql' => $createSql,
                'columns' => $columns,
                'rows' => $rows
            ];

            backupLog(
                'OK',
                $name . ': ' . count($rows) . ' records backed up.'
            );
        }

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {
            throw new RuntimeException(
                'Database JSON encoding failed: ' . json_last_error_msg()
            );
        }

        $compressed = gzencode($json, 6);

        if ($compressed === false) {
            throw new RuntimeException('Database compression failed.');
        }

        if (file_put_contents($targetPath, $compressed, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write database backup.');
        }

        chmod($targetPath, 0600);

        backupLog(
            'OK',
            'Database backup completed: ' . basename($targetPath)
        );

        return count($objects);

    } finally {
        $mysqli->close();
    }
}

// ============================================================
// CREATE COMPLETE BACKUP
// ============================================================

function createBackup(bool $includeDatabase): string
{
    backupEnsureDirectory();

    $id = 'backup_' . date('Y-m-d_His') . '_' . bin2hex(random_bytes(4));

    $backupPath = BACKUP_DIR . '/' . $id;

    if (!mkdir($backupPath, 0700, true)) {
        throw new RuntimeException('Cannot create backup directory.');
    }

    try {
        backupLog('STEP', 'Creating backup: ' . $id);

        $structure = backupCopyFiles($backupPath);

        $databaseCount = 0;

        if ($includeDatabase) {
            $databaseCount = backupDatabase(
                $backupPath . '/database.json.gz'
            );
        }

        $manifest = [
            'meta' => [
                'format' => BACKUP_FORMAT,
                'backup_id' => $id,
                'created_at' => date('c'),
                'project_root' => basename(PROJECT_ROOT),
                'database_included' => $includeDatabase,
                'database_objects' => $databaseCount
            ],
            'structure' => $structure
        ];

        $json = json_encode(
            $manifest,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_SLASHES |
            JSON_UNESCAPED_UNICODE
        );

        if ($json === false) {
            throw new RuntimeException('Cannot encode manifest.');
        }

        if (
            file_put_contents(
                $backupPath . '/manifest.json',
                $json,
                LOCK_EX
            ) === false
        ) {
            throw new RuntimeException('Cannot save backup manifest.');
        }

        chmod($backupPath . '/manifest.json', 0600);

        file_put_contents(
            $backupPath . '/backup.complete',
            date('c')
        );

        chmod($backupPath . '/backup.complete', 0600);

        backupLog('OK', 'Backup completed: ' . $id);

        return $id;

    } catch (Throwable $e) {
        backupLog('ERROR', 'Backup failed: ' . $e->getMessage());

        // Keep incomplete backup for diagnosis.
        throw $e;
    }
}

// ============================================================
// READ AND VALIDATE MANIFEST
// ============================================================

function backupReadManifest(string $id): array
{
    $backupPath = backupGetDirectory($id);

    if (!is_file($backupPath . '/backup.complete')) {
        throw new RuntimeException('Backup is incomplete.');
    }

    $manifestPath = $backupPath . '/manifest.json';

    if (!is_file($manifestPath)) {
        throw new RuntimeException('Backup manifest missing.');
    }

    $json = file_get_contents($manifestPath);

    if ($json === false) {
        throw new RuntimeException('Cannot read manifest.');
    }

    $manifest = json_decode($json, true);

    if (!is_array($manifest)) {
        throw new RuntimeException('Invalid manifest JSON.');
    }

    if (($manifest['meta']['format'] ?? '') !== BACKUP_FORMAT) {
        throw new RuntimeException('Unsupported backup format.');
    }

    if (($manifest['meta']['backup_id'] ?? '') !== $id) {
        throw new RuntimeException('Backup identifier mismatch.');
    }

    if (
        !isset($manifest['structure']['directories']) ||
        !is_array($manifest['structure']['directories']) ||
        !isset($manifest['structure']['files']) ||
        !is_array($manifest['structure']['files'])
    ) {
        throw new RuntimeException('Invalid backup structure.');
    }

    return $manifest;
}

// ============================================================
// VALIDATE ALL FILES BEFORE RESTORE
// ============================================================

function backupValidateFiles(string $id, array $manifest): void
{
    $backupPath = backupGetDirectory($id);
    $filesDir = $backupPath . '/files';

    foreach ($manifest['structure']['directories'] as $relative) {
        if (
            !is_string($relative) ||
            !backupValidRelativePath($relative)
        ) {
            throw new RuntimeException('Invalid directory in manifest.');
        }

        backupDestination($relative);
    }

    foreach ($manifest['structure']['files'] as $file) {
        if (
            !is_array($file) ||
            !isset($file['path'], $file['sha256']) ||
            !is_string($file['path']) ||
            !is_string($file['sha256'])
        ) {
            throw new RuntimeException('Invalid file entry in manifest.');
        }

        $relative = $file['path'];

        $destination = backupDestination($relative);

        $source = $filesDir . '/' . $relative;

        if (
            !is_file($source) ||
            is_link($source)
        ) {
            throw new RuntimeException(
                'Backup file missing: ' . $relative
            );
        }

        if (!hash_equals(
            $file['sha256'],
            backupFileHash($source)
        )) {
            throw new RuntimeException(
                'Checksum mismatch: ' . $relative
            );
        }

        // Existing destination must not be a symlink.
        if (is_link($destination)) {
            throw new RuntimeException(
                'Destination is a symbolic link: ' . $relative
            );
        }
    }
}

// ============================================================
// DELETE ROOT CONTENTS EXCEPT PROTECTED DIRECTORIES
// ============================================================

function backupCleanProjectRoot(): void
{
    backupLog('STEP', 'Cleaning project root.');

    $entries = scandir(PROJECT_ROOT);

    if ($entries === false) {
        throw new RuntimeException('Cannot scan project root.');
    }

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        if (in_array($entry, BACKUP_PROTECTED, true)) {
            backupLog('INFO', 'Preserving: ' . $entry);
            continue;
        }

        $path = PROJECT_ROOT . '/' . $entry;

        backupRemoveRecursive($path);

        backupLog('OK', 'Removed: ' . $entry);
    }
}

// ============================================================
// RESTORE DIRECTORY STRUCTURE
// ============================================================

function backupRestoreDirectories(array $directories): void
{
    // Parent directories must be created before children.
    usort($directories, function ($a, $b) {
        return substr_count($a, '/') <=> substr_count($b, '/');
    });

    foreach ($directories as $relative) {
        $destination = backupDestination($relative);

        if (is_link($destination)) {
            throw new RuntimeException(
                'Destination is a symbolic link: ' . $relative
            );
        }

        if (!is_dir($destination)) {
            if (!mkdir($destination, 0755, true)) {
                throw new RuntimeException(
                    'Cannot create directory: ' . $relative
                );
            }
        }

        backupLog('OK', 'Directory created: ' . $relative);
    }
}

// ============================================================
// RESTORE FILES INDIVIDUALLY
// ============================================================

function backupRestoreFiles(string $id, array $files): int
{
    $backupPath = backupGetDirectory($id);
    $filesDir = $backupPath . '/files';

    $restored = 0;

    foreach ($files as $file) {
        $relative = $file['path'];

        $source = $filesDir . '/' . $relative;
        $destination = backupDestination($relative);

        $destinationDir = dirname($destination);

        if (!is_dir($destinationDir)) {
            if (!mkdir($destinationDir, 0755, true)) {
                throw new RuntimeException(
                    'Cannot create destination directory: ' . $relative
                );
            }
        }

        if (is_link($destination)) {
            throw new RuntimeException(
                'Refusing to overwrite symbolic link: ' . $relative
            );
        }

        // Restore one file at a time.
        if (!copy($source, $destination)) {
            throw new RuntimeException(
                'Cannot restore file: ' . $relative
            );
        }

        $permissions = (int)($file['permissions'] ?? 0644);

        // Do not restore executable or world-writable permissions blindly.
        $permissions &= 0777;

        if ($permissions & 0002) {
            $permissions &= ~0002;
        }

        @chmod($destination, $permissions);

        $restored++;

        backupLog('OK', 'File restored: ' . $relative);
    }

    return $restored;
}

// ============================================================
// DATABASE BACKUP VALIDATION
// ============================================================

function backupReadDatabase(string $id): array
{
    $backupPath = backupGetDirectory($id);

    $databaseFile = $backupPath . '/database.json.gz';

    if (!is_file($databaseFile)) {
        throw new RuntimeException('Database backup missing.');
    }

    $compressed = file_get_contents($databaseFile);

    if ($compressed === false) {
        throw new RuntimeException('Cannot read database backup.');
    }

    $json = gzdecode($compressed);

    if ($json === false) {
        throw new RuntimeException('Database decompression failed.');
    }

    $data = json_decode($json, true);

    unset($json, $compressed);

    if (
        !is_array($data) ||
        ($data['meta']['format'] ?? '') !== BACKUP_FORMAT ||
        !isset($data['tables']) ||
        !is_array($data['tables'])
    ) {
        throw new RuntimeException('Invalid database backup.');
    }

    foreach ($data['tables'] as $name => $table) {
        if (
            !is_string($name) ||
            !is_array($table) ||
            !isset($table['type'], $table['create_sql'])
        ) {
            throw new RuntimeException('Invalid database table definition.');
        }

        if (!in_array($table['type'], ['BASE TABLE', 'VIEW'], true)) {
            throw new RuntimeException('Unsupported database object type.');
        }

        if (
            !is_string($table['create_sql']) ||
            trim($table['create_sql']) === ''
        ) {
            throw new RuntimeException('Missing CREATE statement.');
        }

        if ($table['type'] === 'BASE TABLE') {
            if (
                !isset($table['columns'], $table['rows']) ||
                !is_array($table['columns']) ||
                !is_array($table['rows'])
            ) {
                throw new RuntimeException(
                    'Invalid table data: ' . $name
                );
            }

            foreach ($table['columns'] as $column) {
                if (!is_string($column)) {
                    throw new RuntimeException(
                        'Invalid column name in ' . $name
                    );
                }
            }

            foreach ($table['rows'] as $row) {
                if (
                    !is_array($row) ||
                    count($row) !== count($table['columns'])
                ) {
                    throw new RuntimeException(
                        'Invalid row structure in ' . $name
                    );
                }

                foreach ($row as $value) {
                    if (
                        is_array($value) &&
                        (
                            count($value) !== 1 ||
                            !isset($value['__b64']) ||
                            !is_string($value['__b64'])
                        )
                    ) {
                        throw new RuntimeException(
                            'Invalid binary value in ' . $name
                        );
                    }

                    if (
                        is_array($value) &&
                        base64_decode($value['__b64'], true) === false
                    ) {
                        throw new RuntimeException(
                            'Invalid Base64 value in ' . $name
                        );
                    }

                    if (
                        $value !== null &&
                        !is_string($value) &&
                        !is_array($value)
                    ) {
                        throw new RuntimeException(
                            'Invalid value in ' . $name
                        );
                    }
                }
            }
        }
    }

    return $data;
}

// ============================================================
// DATABASE RESTORE
// ============================================================

function backupRestoreDatabase(string $id): int
{
    backupLog('STEP', 'Reading database backup.');

    $data = backupReadDatabase($id);

    $mysqli = backupDatabaseConnection();

    try {
        $mysqli->query('SET FOREIGN_KEY_CHECKS=0');

        // Drop views first.
        $result = $mysqli->query('SHOW FULL TABLES');

        if (!$result) {
            throw new RuntimeException(
                'Cannot list existing database objects.'
            );
        }

        $existing = [];

        while ($row = $result->fetch_array(MYSQLI_NUM)) {
            $existing[] = [
                'name' => $row[0],
                'type' => $row[1]
            ];
        }

        $result->free();

        foreach ($existing as $object) {
            if ($object['type'] !== 'VIEW') {
                continue;
            }

            $name = backupQuoteIdentifier(
                $mysqli,
                $object['name']
            );

            if (!$mysqli->query('DROP VIEW IF EXISTS ' . $name)) {
                throw new RuntimeException(
                    'Cannot drop view: ' . $object['name']
                );
            }

            backupLog('OK', 'Dropped view: ' . $object['name']);
        }

        // Drop existing tables.
        foreach ($existing as $object) {
            if ($object['type'] !== 'BASE TABLE') {
                continue;
            }

            $name = backupQuoteIdentifier(
                $mysqli,
                $object['name']
            );

            if (!$mysqli->query('DROP TABLE IF EXISTS ' . $name)) {
                throw new RuntimeException(
                    'Cannot drop table: ' . $object['name']
                );
            }

            backupLog('OK', 'Dropped table: ' . $object['name']);
        }

        // Recreate tables.
        foreach ($data['tables'] as $name => $table) {
            if ($table['type'] !== 'BASE TABLE') {
                continue;
            }

            if (!$mysqli->query($table['create_sql'])) {
                throw new RuntimeException(
                    'CREATE TABLE failed: ' . $name . ': ' . $mysqli->error
                );
            }

            backupLog('OK', 'Created table: ' . $name);
        }

        // Restore records in manageable batches.
        foreach ($data['tables'] as $name => $table) {
            if ($table['type'] !== 'BASE TABLE') {
                continue;
            }

            $columns = $table['columns'];
            $rows = $table['rows'];

            if (empty($columns) || empty($rows)) {
                backupLog('INFO', 'No records: ' . $name);
                continue;
            }

            $quotedTable = backupQuoteIdentifier($mysqli, $name);

            $quotedColumns = [];

            foreach ($columns as $column) {
                $quotedColumns[] = backupQuoteIdentifier(
                    $mysqli,
                    $column
                );
            }

            $columnList = implode(',', $quotedColumns);

            $batchSize = 200;

            for ($offset = 0; $offset < count($rows); $offset += $batchSize) {
                $batch = array_slice($rows, $offset, $batchSize);

                $valuesSql = [];

                foreach ($batch as $row) {
                    $values = [];

                    foreach ($row as $value) {
                        if ($value === null) {
                            $values[] = 'NULL';
                        } elseif (
                            is_array($value) &&
                            isset($value['__b64'])
                        ) {
                            $binary = base64_decode(
                                $value['__b64'],
                                true
                            );

                            if ($binary === false) {
                                throw new RuntimeException(
                                    'Invalid binary data in ' . $name
                                );
                            }

                            $values[] = "'" .
                                $mysqli->real_escape_string($binary) .
                                "'";
                        } else {
                            $values[] = "'" .
                                $mysqli->real_escape_string((string)$value) .
                                "'";
                        }
                    }

                    $valuesSql[] = '(' . implode(',', $values) . ')';
                }

                $sql = 'INSERT INTO ' .
                    $quotedTable .
                    ' (' . $columnList . ') VALUES ' .
                    implode(',', $valuesSql);

                if (!$mysqli->query($sql)) {
                    throw new RuntimeException(
                        'INSERT failed in ' . $name . ': ' . $mysqli->error
                    );
                }
            }

            backupLog(
                'OK',
                'Restored ' . count($rows) . ' records into ' . $name
            );
        }

        // Recreate views after tables.
        foreach ($data['tables'] as $name => $table) {
            if ($table['type'] !== 'VIEW') {
                continue;
            }

            if (!$mysqli->query($table['create_sql'])) {
                throw new RuntimeException(
                    'CREATE VIEW failed: ' . $name . ': ' . $mysqli->error
                );
            }

            backupLog('OK', 'Created view: ' . $name);
        }

        if (!$mysqli->query('SET FOREIGN_KEY_CHECKS=1')) {
            throw new RuntimeException(
                'Cannot re-enable foreign key checks.'
            );
        }

        backupLog('OK', 'Database restoration completed.');

        return count($data['tables']);

    } catch (Throwable $e) {
        // Attempt to restore the connection setting.
        $mysqli->query('SET FOREIGN_KEY_CHECKS=1');

        throw $e;

    } finally {
        $mysqli->close();
    }
}

// ============================================================
// COMPLETE RESTORE
// ============================================================

function restoreBackup(string $id, bool $restoreDatabase): array
{
    backupLog('STEP', 'Starting restore: ' . $id);

    // Read and validate everything before deleting existing files.
    $manifest = backupReadManifest($id);

    backupValidateFiles($id, $manifest);

    $databaseData = null;

    if ($restoreDatabase) {
        if (empty($manifest['meta']['database_included'])) {
            throw new RuntimeException(
                'This backup does not contain a database backup.'
            );
        }

        // Validate database before deleting project files.
        $databaseData = backupReadDatabase($id);
        unset($databaseData);
    }

    // Prevent overlapping restore operations.
    $lockPath = BACKUP_DIR . '/.restore.lock';

    $lock = fopen($lockPath, 'c');

    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if (is_resource($lock)) {
            fclose($lock);
        }

        throw new RuntimeException(
            'Another restore operation is running.'
        );
    }

    try {
        // Step 1: Delete everything except protected root entries.
        backupCleanProjectRoot();

        // Step 2: Recreate directory structure.
        backupRestoreDirectories(
            $manifest['structure']['directories']
        );

        // Step 3: Restore every file individually.
        $fileCount = backupRestoreFiles(
            $id,
            $manifest['structure']['files']
        );

        // Step 4: Restore database if requested.
        $tableCount = 0;

        if ($restoreDatabase) {
            $tableCount = backupRestoreDatabase($id);
        }

        backupLog('OK', 'Complete restoration finished.');

        return [
            'files' => $fileCount,
            'tables' => $tableCount
        ];

    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
        @unlink($lockPath);
    }
}

// ============================================================
// BACKUP LIST
// ============================================================

function backupList(): array
{
    backupEnsureDirectory();

    $items = [];

    foreach (scandir(BACKUP_DIR) ?: [] as $entry) {
        if (!preg_match(
            '/^backup_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{6}_[a-f0-9]{8}$/',
            $entry
        )) {
            continue;
        }

        $path = BACKUP_DIR . '/' . $entry;

        if (!is_dir($path) || is_link($path)) {
            continue;
        }

        $manifestPath = $path . '/manifest.json';

        if (!is_file($manifestPath)) {
            continue;
        }

        $manifest = json_decode(
            (string)file_get_contents($manifestPath),
            true
        );

        if (!is_array($manifest)) {
            continue;
        }

        $items[] = [
            'id' => $entry,
            'date' => $manifest['meta']['created_at'] ?? '',
            'files' => $manifest['structure']['file_count'] ?? 0,
            'database' => !empty(
                $manifest['meta']['database_included']
            ),
            'complete' => is_file($path . '/backup.complete'),
            'size' => backupDirectorySize($path)
        ];
    }

    usort($items, fn($a, $b) => strcmp($b['id'], $a['id']));

    return $items;
}

function backupDirectorySize(string $path): int
{
    $size = 0;

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $path,
            FilesystemIterator::SKIP_DOTS
        )
    );

    foreach ($iterator as $item) {
        if ($item->isFile()) {
            $size += $item->getSize();
        }
    }

    return $size;
}

function backupFormatBytes(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];

    $i = 0;

    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }

    return number_format($bytes, 2) . ' ' . $units[$i];
}

// ============================================================
// DELETE BACKUP
// ============================================================

function backupDelete(string $id): void
{
    $path = backupGetDirectory($id);

    backupRemoveRecursive($path);

    backupLog('OK', 'Deleted backup: ' . $id);
}

// ============================================================
// CSRF
// ============================================================

function backupCsrfToken(): string
{
    if (empty($_SESSION['backup_csrf'])) {
        $_SESSION['backup_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['backup_csrf'];
}

function backupValidateCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['backup_csrf'] ?? '',
            $token
        )
    ) {
        throw new RuntimeException('Invalid CSRF token.');
    }
}

// ============================================================
// OUTPUT HELPERS
// ============================================================

function backupEscape(mixed $value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// ============================================================
// DEBUG ENDPOINT
// ============================================================

if (isset($_GET['debug_tail'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');

    $path = backupDebugPath();

    if (!is_file($path)) {
        exit;
    }

    $lines = file(
        $path,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    ) ?: [];

    echo implode("\n", array_slice($lines, -300));

    exit;
}

// ============================================================
// ACTION HANDLER
// ============================================================

$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        backupValidateCsrf();

        $action = $_POST['action'] ?? '';

        switch ($action) {

            case 'backup_files':
                $id = createBackup(false);

                $message = 'Files backup completed: ' . $id;
                $messageType = 'success';
                break;

            case 'backup_full':
                $id = createBackup(true);

                $message = 'Full backup completed: ' . $id;
                $messageType = 'success';
                break;

            case 'restore_files':
                $id = (string)($_POST['backup_id'] ?? '');

                $result = restoreBackup($id, false);

                $message = 'Files restored: ' . $result['files'];
                $messageType = 'success';
                break;

            case 'restore_full':
                $id = (string)($_POST['backup_id'] ?? '');

                $result = restoreBackup($id, true);

                $message =
                    'Full restore completed. Files: ' .
                    $result['files'] .
                    ', database objects: ' .
                    $result['tables'];

                $messageType = 'success';
                break;

            case 'delete_backup':
                $id = (string)($_POST['backup_id'] ?? '');

                backupDelete($id);

                $message = 'Backup deleted.';
                $messageType = 'success';
                break;

            default:
                throw new RuntimeException('Unknown action.');
        }

    } catch (Throwable $e) {
        $message = $e->getMessage();
        $messageType = 'error';

        backupLog('ERROR', $message);
    }
}

// ============================================================
// LOAD BACKUP LIST
// ============================================================

try {
    $backups = backupList();
} catch (Throwable $e) {
    $backups = [];

    $message = $e->getMessage();
    $messageType = 'error';

    backupLog('ERROR', $message);
}

$csrf = backupCsrfToken();

// ============================================================
// HTML
// ============================================================

include_header(
    'System Backup & Restore',
    'Create, manage and restore individual file and database backups.'
);

?>

<div class="container">

    <h1>System Backup & Restore</h1>

    <p>
        Individual file backups with directory structure preservation
        and separate database backups.
    </p>

    <?php if ($message !== ''): ?>

        <div class="alert alert-<?=
            backupEscape($messageType)
        ?>">
            <?= backupEscape($message) ?>
        </div>

    <?php endif; ?>

    <section class="backup-controls">

        <h2>Create Backup</h2>

        <form method="post">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= backupEscape($csrf) ?>"
            >

            <button
                type="submit"
                name="action"
                value="backup_full"
                onclick="return confirm('Create a complete files and database backup?');"
            >
                Create Full Backup
            </button>

            <button
                type="submit"
                name="action"
                value="backup_files"
                onclick="return confirm('Create a files-only backup?');"
            >
                Backup Files Only
            </button>

        </form>

    </section>

    <hr>

    <section>

        <h2>Available Backups</h2>

        <?php if (empty($backups)): ?>

            <p>No backups found.</p>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table">

                    <thead>
                        <tr>
                            <th>Backup</th>
                            <th>Date</th>
                            <th>Files</th>
                            <th>Database</th>
                            <th>Size</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($backups as $backup): ?>

                        <tr>

                            <td>
                                <?= backupEscape($backup['id']) ?>
                            </td>

                            <td>
                                <?= backupEscape($backup['date']) ?>
                            </td>

                            <td>
                                <?= (int)$backup['files'] ?>
                            </td>

                            <td>
                                <?= $backup['database'] ? 'Yes' : 'No' ?>
                            </td>

                            <td>
                                <?= backupEscape(
                                    backupFormatBytes($backup['size'])
                                ) ?>
                            </td>

                            <td>
                                <?php if ($backup['complete']): ?>
                                    Complete
                                <?php else: ?>
                                    Incomplete
                                <?php endif; ?>
                            </td>

                            <td>

                                <?php if ($backup['complete']): ?>

                                    <form method="post"
                                          style="display:inline"
                                          onsubmit="return confirm('This will delete existing project files and replace them with this backup. Continue?');">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= backupEscape($csrf) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="backup_id"
                                            value="<?= backupEscape($backup['id']) ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="action"
                                            value="restore_files"
                                        >
                                            Restore Files
                                        </button>

                                        <?php if ($backup['database']): ?>

                                            <button
                                                type="submit"
                                                name="action"
                                                value="restore_full"
                                                onclick="return confirm('WARNING: This will replace project files AND DROP ALL EXISTING DATABASE TABLES AND VIEWS. Continue?');"
                                            >
                                                Full Restore
                                            </button>

                                        <?php endif; ?>

                                    </form>

                                <?php endif; ?>

                                <form method="post"
                                      style="display:inline"
                                      onsubmit="return confirm('Permanently delete this backup?');">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= backupEscape($csrf) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="backup_id"
                                        value="<?= backupEscape($backup['id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="action"
                                        value="delete_backup"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

    <hr>

    <section>

        <h2>Backup Information</h2>

        <ul>
            <li>Files are stored individually.</li>
            <li>Directory structure is saved in manifest.json.</li>
            <li>SHA-256 checksums are used to validate files.</li>
            <li>Database data is stored separately in database.json.gz.</li>
            <li>System and backup directories are protected during restoration.</li>
            <li>Database restoration drops existing tables and views.</li>
        </ul>

        <p>
            <a href="?debug_tail=1" target="_blank">
                View backup debug log
            </a>
        </p>

    </section>

</div>

<?php

include_footer();
