<?php
// /system/admin.php
$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

$tables = [
    'achievements',
    'bus_schedule',
    'click_logs',
    'deposit_amounts',
    'devices',
    'miner',
    'pages',
    'quests',
    'scheduler',
    'settings',
    'short_links',
];

$current_table = $_GET['table'] ?? '';
$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;

cfc_page_init([
    'url' => '/system/admin.php',
    'parent_url' => '/system',
    'title' => 'Database Admin',
    'template' => 'Generic',
    'meta_title' => 'Database Admin | CfCbazar',
    'meta_desc' => 'Browse and edit CfCbazar database tables.',
    'need_session' => true,
    'need_login' => false,
    'main_site' => false,
    'additional_file' => true,
    'to_be_backuped' => true,
    'to_be_synced_with_git' => true,
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_record'])) {
    $table = $_POST['table'] ?? '';
    if (in_array($table, $tables, true)) {
        $record_id = $_POST['id'] ?? '';
        $fields = [];
        $types = '';
        $values = [];
        foreach ($_POST as $key => $value) {
            if ($key !== 'update_record' && $key !== 'table' && $key !== 'id') {
                $fields[] = "`$key` = ?";
                $types .= 's';
                $values[] = $value;
            }
        }
        if (!empty($fields) && $record_id !== '') {
            $values[] = $record_id;
            $types .= 's';
            $sql = "UPDATE `$table` SET " . implode(', ', $fields) . " WHERE `id` = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$values);
                $stmt->execute();
                $stmt->close();
                header("Location: admin.php?table=" . urlencode($table) . "&status=updated");
                exit;
            }
            $update_error = 'Prepare failed: ' . $conn->error;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_record'])) {
    $table = $_POST['table'] ?? '';
    $record_id = $_POST['id'] ?? '';
    if (in_array($table, $tables, true) && $record_id !== '') {
        $stmt = $conn->prepare("DELETE FROM `$table` WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param('s', $record_id);
            $stmt->execute();
            $stmt->close();
            header("Location: admin.php?table=" . urlencode($table) . "&status=deleted");
            exit;
        }
        $update_error = 'Delete prepare failed: ' . $conn->error;
    }
}

render_header($title, $meta_desc);
?>
<style>
.db-admin { max-width: 1100px; margin: 0 auto; }
.db-admin h1 { margin-bottom: 4px; }
.db-admin .db-sub { color: var(--muted, #6c757d); margin: 0 0 14px; }
.db-admin .db-panel {
    background: #fff;
    border: 1px solid var(--border, #dee2e6);
    border-radius: 12px;
    padding: 14px 16px;
    margin: 0 0 14px;
    box-shadow: 0 1px 2px rgba(0,0,0,.04);
}
.db-admin .db-nav { display: flex; flex-wrap: wrap; gap: 8px; }
.db-admin .db-nav a {
    text-decoration: none; font-weight: 650; font-size: .85rem;
    color: var(--text, #212529); background: #f8f9fa;
    border: 1px solid var(--border, #dee2e6);
    border-radius: 999px; padding: 6px 12px;
}
.db-admin .db-nav a.active,
.db-admin .db-nav a:hover {
    background: var(--primary, #28a745); border-color: var(--primary, #28a745); color: #fff;
}
.db-admin .db-alert, .db-admin .db-error {
    border-radius: 8px; padding: 10px 14px; margin: 0 0 12px;
}
.db-admin .db-alert { background: #eaf8ee; color: #155724; border: 1px solid rgba(40,167,69,.25); }
.db-admin .db-error { background: #fff3f3; color: #dc3545; border: 1px solid rgba(220,53,69,.25); }
.db-admin .db-toolbar {
    display: flex; flex-wrap: wrap; gap: 10px; align-items: center;
    margin: 0 0 12px;
}
.db-admin .db-toolbar input[type="search"],
.db-admin .db-toolbar select {
    width: auto; max-width: 100%; flex: 1 1 180px;
    padding: 8px 10px; border: 1px solid var(--border, #dee2e6); border-radius: 8px;
}
.db-admin .db-meta { color: var(--muted, #6c757d); font-size: .85rem; margin: 0; }
.db-admin .db-row {
    border: 1px solid var(--border, #e5e7eb);
    border-radius: 10px;
    padding: 10px 12px;
    margin: 0 0 10px;
    background: #fff;
}
.db-admin .db-row-head {
    display: flex; flex-wrap: wrap; gap: 8px; align-items: center;
    justify-content: space-between; margin-bottom: 8px;
}
.db-admin .db-id { font-weight: 700; }
.db-admin .db-actions { display: flex; gap: 8px; align-items: center; }
.db-admin form.inline { display: inline; margin: 0; }
.db-admin .db-btn {
    display: inline-block; width: auto; margin: 0; padding: 6px 12px;
    border-radius: 8px; font-size: .8rem; font-weight: 700;
    text-decoration: none; border: 1px solid transparent; cursor: pointer;
}
.db-admin .db-btn-edit { background: #0d6efd; color: #fff; }
.db-admin .db-btn-danger { background: #fff; color: #dc3545; border-color: rgba(220,53,69,.4); }
.db-admin .db-btn-muted { background: #fff; color: #212529; border-color: #dee2e6; }
.db-admin .db-btn-save { background: #28a745; color: #fff; padding: 10px 16px; font-size: .95rem; }
.db-admin .db-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 8px 12px;
    margin: 0;
}
.db-admin .db-field {
    min-width: 0;
    background: #f8f9fa;
    border-radius: 8px;
    padding: 6px 8px;
}
.db-admin .db-field dt {
    font-size: .72rem; font-weight: 700; letter-spacing: .03em;
    text-transform: uppercase; color: #6c757d; margin: 0 0 2px;
}
.db-admin .db-field dd {
    margin: 0; overflow-wrap: anywhere; white-space: pre-wrap;
    font-size: .9rem;
}
.db-admin .db-field details summary { cursor: pointer; }
.db-admin .db-full { margin-top: 6px; max-height: 240px; overflow: auto; }
.db-admin .edit-field { margin: 0 0 12px; }
.db-admin .edit-field label {
    display: block; font-weight: 700; font-size: .85rem; margin-bottom: 4px;
}
.db-admin .edit-field input[type="text"],
.db-admin .edit-field textarea {
    width: 100%; max-width: 100%; box-sizing: border-box;
}
.db-admin .edit-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
@media (max-width: 640px) {
    .db-admin .db-fields { grid-template-columns: 1fr; }
}
</style>
<main class="content">
<div class="container db-admin">
<?php if (!empty($PAGE_HEX_ID)): ?>
<!-- cfc-page <?php echo htmlspecialchars((string) $PAGE_HEX_ID, ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars(sprintf('0x%04X', (int) ($PAGE_HEX_STATUS ?? 0)), ENT_QUOTES, 'UTF-8'); ?> -->
<?php endif; ?>

<h1><?php echo htmlspecialchars($title); ?></h1>
<p class="db-sub">Each row is a card. Fields wrap so nothing sits off the side of the screen.</p>

<div class="db-panel">
    <div class="db-nav">
    <?php foreach ($tables as $t): ?>
        <a href="admin.php?table=<?php echo urlencode($t); ?>" class="<?php echo ($current_table === $t) ? 'active' : ''; ?>"><?php echo htmlspecialchars($t); ?></a>
    <?php endforeach; ?>
    </div>
</div>

<?php if (isset($_GET['status']) && $_GET['status'] === 'updated'): ?>
    <div class="db-alert">Record updated successfully.</div>
<?php endif; ?>
<?php if (isset($_GET['status']) && $_GET['status'] === 'deleted'): ?>
    <div class="db-alert">Record deleted successfully.</div>
<?php endif; ?>
<?php if (!empty($update_error)): ?>
    <div class="db-error"><?php echo htmlspecialchars($update_error); ?></div>
<?php endif; ?>

<?php if ($current_table && in_array($current_table, $tables, true)): ?>
    <?php if ($action === 'edit' && $id): ?>
        <div class="db-panel">
            <h2 style="margin-top:0">Edit record in <code><?php echo htmlspecialchars($current_table); ?></code></h2>
            <p class="db-meta">ID: <?php echo htmlspecialchars((string) $id); ?></p>
            <?php
            $stmt = $conn->prepare("SELECT * FROM `$current_table` WHERE id = ?");
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $record = $result->fetch_assoc();
            $stmt->close();
            if ($record):
            ?>
            <form method="POST" action="admin.php?table=<?php echo urlencode($current_table); ?>">
                <input type="hidden" name="table" value="<?php echo htmlspecialchars($current_table); ?>">
                <input type="hidden" name="id" value="<?php echo htmlspecialchars((string) $id); ?>">
                <?php foreach ($record as $column => $value): ?>
                    <div class="edit-field">
                        <label for="f-<?php echo htmlspecialchars((string) $column); ?>"><?php echo htmlspecialchars((string) $column); ?></label>
                        <?php if ($column === 'id'): ?>
                            <div><?php echo htmlspecialchars((string) $value); ?> <span class="db-meta">(primary key)</span></div>
                        <?php elseif (is_string($value) && (strlen($value) > 80 || strpos($value, "\n") !== false)): ?>
                            <textarea id="f-<?php echo htmlspecialchars((string) $column); ?>" name="<?php echo htmlspecialchars((string) $column); ?>" rows="5"><?php echo htmlspecialchars((string) $value); ?></textarea>
                        <?php else: ?>
                            <input id="f-<?php echo htmlspecialchars((string) $column); ?>" type="text" name="<?php echo htmlspecialchars((string) $column); ?>" value="<?php echo htmlspecialchars((string) $value); ?>">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="edit-actions">
                    <input type="submit" name="update_record" value="Save Changes" class="db-btn db-btn-save">
                    <a href="admin.php?table=<?php echo urlencode($current_table); ?>" class="db-btn db-btn-muted">Cancel</a>
                </div>
            </form>
            <?php else: ?>
                <p>Record not found.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="db-panel">
            <h2 style="margin-top:0">Table: <code><?php echo htmlspecialchars($current_table); ?></code></h2>
            <?php
            $columns = [];
            $colRes = $conn->query("SHOW COLUMNS FROM `$current_table`");
            if ($colRes) {
                while ($c = $colRes->fetch_assoc()) {
                    $columns[] = $c['Field'];
                }
            }
            $sort = $_GET['sort'] ?? '';
            $dir = (strtolower($_GET['dir'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
            if (!in_array($sort, $columns, true)) {
                $sort = '';
            }
            $sql = "SELECT * FROM `$current_table`";
            if ($sort !== '') {
                $sql .= " ORDER BY `$sort` $dir";
            }
            $sql .= ' LIMIT 100';
            $result = $conn->query($sql);
            if ($result && $result->num_rows > 0):
                $rows = $result->fetch_all(MYSQLI_ASSOC);
            ?>
            <div class="db-toolbar">
                <input type="search" id="dbFilter" placeholder="Filter these rows" aria-label="Filter rows">
                <form method="get" action="admin.php" class="inline" style="display:flex;gap:8px;flex:1 1 220px;flex-wrap:wrap;">
                    <input type="hidden" name="table" value="<?php echo htmlspecialchars($current_table); ?>">
                    <select name="sort" aria-label="Sort column">
                        <option value="">Sort by…</option>
                        <?php foreach ($columns as $col): ?>
                            <option value="<?php echo htmlspecialchars($col); ?>" <?php echo $sort === $col ? 'selected' : ''; ?>><?php echo htmlspecialchars($col); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="dir" aria-label="Sort direction">
                        <option value="asc" <?php echo $dir === 'ASC' ? 'selected' : ''; ?>>Ascending</option>
                        <option value="desc" <?php echo $dir === 'DESC' ? 'selected' : ''; ?>>Descending</option>
                    </select>
                    <button type="submit" class="db-btn db-btn-muted">Sort</button>
                </form>
            </div>
            <p class="db-meta"><?php echo count($rows); ?> row(s) shown (max 100)<?php
                if ($sort !== '') {
                    echo ' · sorted by <strong>' . htmlspecialchars($sort) . '</strong> ' . strtolower($dir);
                }
            ?>.</p>
            <div id="dbRows">
            <?php foreach ($rows as $row): ?>
                <article class="db-row">
                    <div class="db-row-head">
                        <span class="db-id"><?php echo isset($row['id']) ? '#' . htmlspecialchars((string) $row['id']) : 'Row'; ?></span>
                        <div class="db-actions">
                        <?php if (isset($row['id'])): ?>
                            <a class="db-btn db-btn-edit" href="admin.php?table=<?php echo urlencode($current_table); ?>&action=edit&id=<?php echo urlencode((string) $row['id']); ?>">Edit</a>
                            <form method="POST" action="admin.php?table=<?php echo urlencode($current_table); ?>" class="inline" onsubmit="return confirm('Delete this record permanently?');">
                                <input type="hidden" name="table" value="<?php echo htmlspecialchars($current_table); ?>">
                                <input type="hidden" name="id" value="<?php echo htmlspecialchars((string) $row['id']); ?>">
                                <button type="submit" name="delete_record" class="db-btn db-btn-danger">Delete</button>
                            </form>
                        <?php endif; ?>
                        </div>
                    </div>
                    <dl class="db-fields">
                    <?php foreach ($row as $col => $val):
                        $text = (string) $val;
                        $long = strlen($text) > 240;
                    ?>
                        <div class="db-field">
                            <dt><?php echo htmlspecialchars((string) $col); ?></dt>
                            <dd>
                            <?php if ($text === ''): ?>
                                <span class="db-meta">empty</span>
                            <?php elseif ($long): ?>
                                <details>
                                    <summary><?php echo htmlspecialchars(substr($text, 0, 240)); ?>…</summary>
                                    <div class="db-full"><?php echo htmlspecialchars($text); ?></div>
                                </details>
                            <?php else: ?>
                                <?php echo htmlspecialchars($text); ?>
                            <?php endif; ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                    </dl>
                </article>
            <?php endforeach; ?>
            </div>
            <script>
            (function () {
                var input = document.getElementById('dbFilter');
                var rows = document.querySelectorAll('#dbRows .db-row');
                if (!input) return;
                input.addEventListener('input', function () {
                    var q = input.value.trim().toLowerCase();
                    rows.forEach(function (row) {
                        row.style.display = !q || row.innerText.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
                    });
                });
            })();
            </script>
            <?php else: ?>
                <p>No records found in this table or the query failed.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div class="db-panel">
        <p>Select a table above to view its fields and records.</p>
    </div>
<?php endif; ?>
</div>
</main>
<?php
cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/system/admin.php',
    'Source Code'
);
include_footer();
close_database();
?>
