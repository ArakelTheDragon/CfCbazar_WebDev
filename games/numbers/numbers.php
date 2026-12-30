<?php
// games/numbers/numbers.php
$reusablePath = __DIR__ . '/../../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../../includes/settings_global.php';

cfc_page_init([
    'url' => '/games/numbers/numbers.php',
    'parent_url' => '/games/numbers',
    'title' => 'Numbers Directory',
    'template' => 'Generic',
    'meta_title' => 'Numbers Directory',
    'meta_desc' => 'Search and explore phone numbers and their associations. Add entries if you',
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'need_session' => true,
    'need_login' => false,
    'to_be_synced_with_git' => true,
]);

$userEmail = $_SESSION['email'] ?? null;
$isAdmin = false;
if ($userEmail && isset($conn) && $conn instanceof mysqli) {
    $stmt = $conn->prepare('SELECT status FROM users WHERE email = ?');
    if ($stmt) {
        $stmt->bind_param('s', $userEmail);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $isAdmin = ((int) $row['status'] === 1);
        }
        $stmt->close();
    }
}

$jsonFile = __DIR__ . '/numbers.json';
if (!is_file($jsonFile)) {
    file_put_contents($jsonFile, '[]');
}
$data = json_decode((string) file_get_contents($jsonFile), true);
if (!is_array($data)) {
    $data = [];
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['number'], $_POST['associated'], $_POST['csrf_token'])) {
    if (!hash_equals($_SESSION['csrf_token'], (string) $_POST['csrf_token'])) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
    $data[] = [
        'number' => trim((string) $_POST['number']),
        'associated_with' => trim((string) $_POST['associated']),
    ];
    file_put_contents($jsonFile, json_encode(array_values($data), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    header('Location: ' . strtok((string) ($_SERVER['REQUEST_URI'] ?? '/games/numbers/numbers.php'), '?'));
    exit;
}

$search = trim((string) ($_GET['search'] ?? ''));
$results = array_values(array_filter($data, function ($entry) use ($search) {
    if (!is_array($entry)) {
        return false;
    }
    $number = (string) ($entry['number'] ?? '');
    $who = (string) ($entry['associated_with'] ?? '');
    return $search === '' || stripos($number, $search) !== false || stripos($who, $search) !== false;
}));

render_header($title, $meta_desc);
?>

<style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        h1, h2, h3 { text-align: center; }
        table { width: 100%; border-collapse: collapse; background: white; margin-top: 20px; }
        th, td { padding: 10px; border: 1px solid #ccc; text-align: left; }
        th { background: #4CAF50; color: white; }
        input[type="text"] { padding: 8px; width: 250px; }
        button { padding: 8px 15px; background: #4CAF50; color: white; border: none; cursor: pointer; }
        .notice { background: #fff3cd; padding: 10px; border: 1px solid #ffeeba; margin-top: 20px; }
        form { margin-top: 20px; text-align: center; }
    </style>
<main class="content cfc-embed">
<h1>Numbers Directory</h1>

<div class="notice">
    <h2>Notice!</h2>
    <h3>We are not responsible for any harm, damage, or consequences from this page and the numbers on it. Numbers can change over time!</h3>
</div>

<form method="get">
    <input type="text" name="search" placeholder="Search..." value="<?= htmlspecialchars($search) ?>">
    <button type="submit">Search</button>
</form>

<?php if (count($results) > 0): ?>
    <table>
        <tr><th>Number</th><th>Associated With</th></tr>
        <?php foreach ($results as $row): ?>
        <tr>
            <td><?= htmlspecialchars((string) ($row['number'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string) ($row['associated_with'] ?? '')) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
<?php else: ?>
    <p style="text-align:center; margin-top:20px;">No results found.</p>
<?php endif; ?>

<?php if ($isAdmin): ?>
    <h2>Add Number</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($_SESSION['csrf_token'] ?? '')) ?>">
        <input type="text" name="number" placeholder="Number" required>
        <input type="text" name="associated" placeholder="Associated With" required>
        <button type="submit">Add</button>
    </form>
<?php endif; ?>
</main>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/games/numbers/numbers.php',
    'Source Code'
);
