<?php
// /profile.php
$reusablePath = __DIR__ . '/includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/includes/settings_global.php';

cfc_page_init([
    'url'        => '/profile.php',
    'parent_url' => '/',
    'title'      => 'My Profile | ' . SITE_NAME,
    'template'   => 'Generic',
    'meta_title' => 'My Profile | ' . SITE_NAME,
    'meta_desc'  => 'View your account information across the ' . SITE_NAME . ' platform.',
    'need_session' => true,
    'need_login' => true,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

// --- Cell renderer -----------------------------------------------------------
if (!function_exists('profile_render_cell')) {
    function profile_render_cell(mixed $value): string
    {
        if ($value === null) {
            return '<td class="cell-null">NULL</td>';
        }
        if (is_bool($value)) {
            return '<td>' . ($value ? 'TRUE' : 'FALSE') . '</td>';
        }

        $str = str_replace("\0", '', (string)$value);

        $wasTruncated = strlen($str) > 200;
        $display      = $wasTruncated ? substr($str, 0, 200) : $str;

        $attr = $wasTruncated
            ? ' title="' . htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            : '';

        $html = htmlspecialchars($display, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($wasTruncated) {
            $html .= ' <span class="cell-truncated" aria-hidden="true">…</span>';
        }

        return '<td' . $attr . '>' . $html . '</td>';
    }
}

// --- Elapsed time helper -----------------------------------------------------
if (!function_exists('profile_format_elapsed')) {
    function profile_format_elapsed(string $registeredAt): array
    {
        $raw = trim($registeredAt);
        if ($raw === '') {
            return ['text' => 'Not recorded', 'title' => ''];
        }

        try {
            $regDt = new DateTimeImmutable($raw);
            $nowDt = new DateTimeImmutable('now', $regDt->getTimezone());

            if ($regDt > $nowDt) {
                return [
                    'text'  => 'Just now',
                    'title' => $regDt->format('Y-m-d H:i:s'),
                ];
            }

            $diff  = $regDt->diff($nowDt);
            $parts = [];

            if ($diff->y > 0) {
                $parts[] = $diff->y . ' ' . ($diff->y === 1 ? 'year' : 'years');
            }
            if ($diff->m > 0) {
                $parts[] = $diff->m . ' ' . ($diff->m === 1 ? 'month' : 'months');
            }
            if ($diff->d > 0) {
                $parts[] = $diff->d . ' ' . ($diff->d === 1 ? 'day' : 'days');
            }
            if ($diff->h > 0) {
                $parts[] = $diff->h . ' ' . ($diff->h === 1 ? 'hour' : 'hours');
            }
            if ($diff->i > 0) {
                $parts[] = $diff->i . ' ' . ($diff->i === 1 ? 'minute' : 'minutes');
            }
            if (empty($parts)) {
                $secs    = max(0, $diff->s);
                $parts[] = $secs . ' ' . ($secs === 1 ? 'second' : 'seconds');
            }

            return [
                'text'  => implode(', ', array_slice($parts, 0, 3)),
                'title' => 'Registered: ' . $regDt->format('Y-m-d H:i:s'),
            ];
        } catch (Throwable) {
            return [
                'text'  => $raw,
                'title' => $raw,
            ];
        }
    }
}

// --- Fetch Data --------------------------------------------------------------
$email = $_SESSION['email'] ?? '';
if (!$email) {
    header('Location: ' . SITE_URL . '/login.php');
    exit;
}

// Avatar initial
$initial = '';
if ($email !== '') {
    $initial = function_exists('mb_substr')
        ? mb_strtoupper(mb_substr($email, 0, 1, 'UTF-8'), 'UTF-8')
        : strtoupper(substr($email, 0, 1));
}
if ($initial === '') {
    $initial = '?';
}

// User status
$userStatus = function_exists('getUserStatus') ? (int)getUserStatus() : 0;

$statusLabels = [
    1 => ['label' => 'Admin',         'color' => '#fff7d6', 'text' => '#7a5b00', 'border' => '#f1d873'],
    2 => ['label' => 'Moderator',     'color' => '#e0f2fe', 'text' => '#0369a1', 'border' => '#bae6fd'],
    3 => ['label' => 'Contributor',   'color' => '#f3e8ff', 'text' => '#6b21a8', 'border' => '#e9d5ff'],
    4 => ['label' => 'VIP',           'color' => '#fce7f3', 'text' => '#be185d', 'border' => '#fbcfe8'],
    5 => ['label' => 'Standard User', 'color' => '#f1f5f9', 'text' => '#475569', 'border' => '#cbd5e1'],
];
$currentStatus = $statusLabels[$userStatus]
    ?? ['label' => 'Guest', 'color' => '#f3f4f6', 'text' => '#374151', 'border' => '#d1d5db'];

// Fetch registered_at from users table and compute time since registration
$memberSinceInfo = ['text' => 'Not recorded', 'title' => ''];
$userColsRes = $conn->query("SHOW COLUMNS FROM `users` LIKE 'registered_at'");
if ($userColsRes && $userColsRes->num_rows > 0) {
    $regStmt = $conn->prepare("SELECT `registered_at` FROM `users` WHERE LOWER(`email`) = LOWER(?) LIMIT 1");
    if ($regStmt) {
        $regStmt->bind_param("s", $email);
        $regStmt->execute();
        $regStmt->bind_result($rawRegisteredAt);
        if ($regStmt->fetch() && !empty($rawRegisteredAt)) {
            $memberSinceInfo = profile_format_elapsed((string)$rawRegisteredAt);
        }
        $regStmt->close();
    }
}

$userData = [];

// Columns to hide for privacy/security
$sensitiveColumns = ['password', 'verify_code', 'verify_expires', 'csrf_token', 'token', 'api_key', 'secret'];

// Tables to ignore (system tables or cache)
$systemTables = ['information_schema', 'mysql', 'performance_schema', 'sys'];

// Get all tables in the database
$tablesResult = $conn->query("SHOW TABLES");
$tables = [];
if ($tablesResult) {
    while ($row = $tablesResult->fetch_row()) {
        $tables[] = $row[0];
    }
}

// Loop through each table to find user data
foreach ($tables as $table) {
    if (in_array(strtolower($table), $systemTables, true)) {
        continue;
    }
    if (str_starts_with(strtolower($table), 'cache_')
        || str_starts_with(strtolower($table), 'temp_')) {
        continue;
    }

    // Check if the table has an 'email' column
    $columnsResult = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
    $hasEmail = false;
    if ($columnsResult) {
        while ($col = $columnsResult->fetch_assoc()) {
            if (strtolower($col['Field']) === 'email') {
                $hasEmail = true;
                break;
            }
        }
    }
    if (!$hasEmail) {
        continue;
    }

    // Query up to 50 rows for this user
    $stmt = $conn->prepare("SELECT * FROM `" . $conn->real_escape_string($table) . "` WHERE email = ? LIMIT 50");
    if (!$stmt) {
        continue;
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        foreach ($row as $key => $val) {
            if (in_array(strtolower($key), $sensitiveColumns, true)
                && $val !== null && $val !== '') {
                $row[$key] = '*** hidden ***';
            }
        }
        $rows[] = $row;
    }

    if (!empty($rows)) {
        $userData[$table] = $rows;
    }

    $stmt->close();
}

render_header($title);
?>

<main class="content">
    <div class="container">

        <header class="profile-header">
            <div class="profile-avatar" aria-hidden="true"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="profile-identity">
                <h1>My Profile</h1>
                <p>
                    <strong><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></strong>
                    <span
                        class="status-badge"
                        style="background: <?= htmlspecialchars($currentStatus['color'], ENT_QUOTES, 'UTF-8') ?>;
                               color: <?= htmlspecialchars($currentStatus['text'], ENT_QUOTES, 'UTF-8') ?>;
                               border: 1px solid <?= htmlspecialchars($currentStatus['border'], ENT_QUOTES, 'UTF-8') ?>;"
                    ><?= htmlspecialchars($currentStatus['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </p>
                <p class="profile-registered"<?= $memberSinceInfo['title'] !== '' ? ' title="' . htmlspecialchars($memberSinceInfo['title'], ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
                    <strong>Time since registration:</strong> <?= htmlspecialchars($memberSinceInfo['text'], ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>
        </header>

        <?php if (empty($userData)): ?>
            <div class="profile-empty">
                <h3>No records found</h3>
                <p>Your email address is not associated with any data in our tables yet.</p>
            </div>
        <?php else: ?>
            <div class="profile-actions">
                <button type="button" id="profile-expand-all" class="profile-btn">Expand all</button>
                <button type="button" id="profile-collapse-all" class="profile-btn">Collapse all</button>
            </div>

            <?php $first = true; ?>
            <?php foreach ($userData as $tableName => $rows): ?>
                <?php
                $columns = array_keys($rows[0]);
                $rowCount = count($rows);
                $colCount = count($columns);
                ?>
                <details class="profile-table-card" <?= $first ? 'open' : '' ?>>
                    <summary>
                        <span class="profile-table-title">Table: <?= htmlspecialchars($tableName, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="profile-table-meta">
                            <?= $rowCount ?> row<?= $rowCount === 1 ? '' : 's' ?>
                            · <?= $colCount ?> col<?= $colCount === 1 ? '' : 's' ?>
                        </span>
                    </summary>
                    <div class="profile-table-wrap">
                        <table class="profile-table">
                            <thead>
                                <tr>
                                    <?php foreach ($columns as $colName): ?>
                                        <th><?= htmlspecialchars((string)$colName, ENT_QUOTES, 'UTF-8') ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <?php foreach ($row as $value): ?>
                                            <?= profile_render_cell($value) ?>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
                <?php $first = false; ?>
            <?php endforeach; ?>
        <?php endif; ?>

    </div>
</main>

<script>
(function () {
    'use strict';

    const expandBtn   = document.getElementById('profile-expand-all');
    const collapseBtn = document.getElementById('profile-collapse-all');
    const cards       = document.querySelectorAll('details.profile-table-card');

    if (!cards.length) return;

    if (expandBtn) {
        expandBtn.addEventListener('click', () => {
            cards.forEach(c => { c.open = true; });
        });
    }
    if (collapseBtn) {
        collapseBtn.addEventListener('click', () => {
            cards.forEach(c => { c.open = false; });
        });
    }
})();
</script>

<?php
cfc_page_end(
    "https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/profile.php",
    "Profile Page Source Code"
);
?>
