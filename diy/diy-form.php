<?php
/**
 * DIY tools catalog editor.
 * File: /diy/diy-form.php
 * Add, edit, or remove cards on /diy/index.php (admin only).
 */
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

$NEED_SESSION = true;
$NEED_LOGIN   = true;
$NEED_ADMIN   = false;

$url        = '/diy/diy-form.php';
$parent_url = '/diy';
$title      = 'DIY Tools Editor';
$template   = 'Generic';
$meta_title = 'DIY Tools Editor';
$meta_desc  = 'Add or edit tools listed on the DIY tools page.';

$full_url = function_exists('build_full_url') ? build_full_url($url) : (SITE_URL . $url);

setReturnUrl($url);

// ------------------------
// System
// ------------------------
enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {
    exit(1);
}

trackVisit(
    slug:      $url,
    parentUrl: $parent_url,
    title:     $title,
    template:  $template,
    metaTitle: $meta_title,
    metaDesc:  $meta_desc
);

if (function_exists('setReturnUrl')) {}

$status  = getUserStatus();
$isAdmin = ((int) $status === 1);
if (!$isAdmin) {
    http_response_code(403);
    render_header($title);
    echo '<main class="container"><div class="card"><p>Admin access required.</p><p><a href="/diy/">Back to DIY tools</a></p></div></main>';
    include_footer();
    close_database();
    exit;
}

$indexPath = __DIR__ . '/index.php';
$feedback  = '';
$error     = '';

function diy_parse_cards(string $html): array
{
    $cards = [];
    if (!preg_match_all(
        '#<div class="card">\s*<h2>(.*?)</h2>\s*<p>(.*?)</p>\s*<a href="([^"]*)">(.*?)</a>\s*</div>#su',
        $html,
        $matches,
        PREG_SET_ORDER
    )) {
        return $cards;
    }
    foreach ($matches as $m) {
        $cards[] = [
            'title' => trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'desc'  => trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'href'  => trim($m[3]),
            'label' => trim(html_entity_decode(strip_tags($m[4]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
        ];
    }
    return $cards;
}

function diy_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function diy_render_cards(array $cards): string
{
    $out = '';
    foreach ($cards as $card) {
        $out .= "  <div class=\"card\">\n"
            . '    <h2>' . diy_escape($card['title']) . "</h2>\n"
            . '    <p>' . diy_escape($card['desc']) . "</p>\n"
            . '    <a href="' . diy_escape($card['href']) . '">' . diy_escape($card['label']) . "</a>\n"
            . "  </div>\n\n";
    }
    return rtrim($out) . "\n";
}

function diy_write_index(string $path, array $cards): bool
{
    $html = file_get_contents($path);
    if ($html === false) {
        return false;
    }
    $replacement = diy_render_cards($cards);
    $pattern = '#(?:  <div class="card">\s*<h2>.*?</h2>\s*<p>.*?</p>\s*<a href="[^"]*">.*?</a>\s*</div>\s*)+#su';
    if (!preg_match($pattern, $html)) {
        return false;
    }
    $html = preg_replace($pattern, $replacement, $html, 1);
    return file_put_contents($path, $html) !== false;
}

function diy_validate_href(string $href): bool
{
    if ($href === '#') {
        return true;
    }
    if (preg_match('#^https?://#i', $href)) {
        return true;
    }
    return (bool) preg_match('#^/[\w./\-?#=&%]*$#', $href);
}

if (!is_readable($indexPath) || !is_writable($indexPath)) {
    $error = 'diy/index.php is not readable/writable.';
    $cards = [];
} else {
    $cards = diy_parse_cards((string) file_get_contents($indexPath));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $token = (string) ($_POST['csrf_token'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
        $error = 'Invalid CSRF token.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $title  = trim((string) ($_POST['title'] ?? ''));
        $desc   = trim((string) ($_POST['desc'] ?? ''));
        $href   = trim((string) ($_POST['href'] ?? ''));
        $label  = trim((string) ($_POST['label'] ?? ''));
        $index  = isset($_POST['index']) ? (int) $_POST['index'] : -1;

        if ($action === 'delete') {
            if ($index < 0 || $index >= count($cards)) {
                $error = 'Invalid card index.';
            } else {
                array_splice($cards, $index, 1);
                if (diy_write_index($indexPath, $cards)) {
                    $feedback = 'Card deleted.';
                } else {
                    $error = 'Failed to write diy/index.php.';
                }
            }
        } elseif (in_array($action, ['add', 'edit'], true)) {
            if ($title === '' || $desc === '' || $href === '' || $label === '') {
                $error = 'All fields are required.';
            } elseif (!diy_validate_href($href)) {
                $error = 'Href must be a site path starting with / or an http(s) URL.';
            } else {
                $row = [
                    'title' => $title,
                    'desc'  => $desc,
                    'href'  => $href,
                    'label' => $label,
                ];
                if ($action === 'add') {
                    $cards[] = $row;
                    $feedback = 'Card added.';
                } else {
                    if ($index < 0 || $index >= count($cards)) {
                        $error = 'Invalid card index.';
                    } else {
                        $cards[$index] = $row;
                        $feedback = 'Card updated.';
                    }
                }
                if ($error === '' && !diy_write_index($indexPath, $cards)) {
                    $error = 'Failed to write diy/index.php.';
                    $feedback = '';
                }
            }
        } else {
            $error = 'Unknown action.';
        }

        if ($error === '') {
            $cards = diy_parse_cards((string) file_get_contents($indexPath));
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

$editIndex = isset($_GET['edit']) ? (int) $_GET['edit'] : -1;
$editCard  = ($editIndex >= 0 && $editIndex < count($cards)) ? $cards[$editIndex] : null;

render_header($title, $meta_desc);
echo '<main class="container">';
?>
  <h1 class="page-title">DIY Tools Editor</h1>
  <p><a href="/diy/">← Back to DIY tools</a></p>

<?php if ($feedback !== ''): ?>
  <div class="card" style="border-color:#1b8a3a;"><?= diy_escape($feedback) ?></div>
<?php endif; ?>
<?php if ($error !== ''): ?>
  <div class="card" style="border-color:#c0392b;"><?= diy_escape($error) ?></div>
<?php endif; ?>

  <div class="card">
    <h2><?= $editCard ? 'Edit card #' . (int) $editIndex : 'Add new card' ?></h2>
    <form method="post" action="/diy/diy-form.php">
      <input type="hidden" name="csrf_token" value="<?= diy_escape($csrf) ?>">
      <input type="hidden" name="action" value="<?= $editCard ? 'edit' : 'add' ?>">
<?php if ($editCard): ?>
      <input type="hidden" name="index" value="<?= (int) $editIndex ?>">
<?php endif; ?>
      <p>
        <label>Title<br>
          <input type="text" name="title" required maxlength="120"
            value="<?= diy_escape($editCard['title'] ?? '') ?>" style="width:100%;">
        </label>
      </p>
      <p>
        <label>Description<br>
          <textarea name="desc" required maxlength="500" rows="3" style="width:100%;"><?= diy_escape($editCard['desc'] ?? '') ?></textarea>
        </label>
      </p>
      <p>
        <label>Link href (e.g. /diy/my-tool/)<br>
          <input type="text" name="href" required maxlength="255"
            value="<?= diy_escape($editCard['href'] ?? '/diy/') ?>" style="width:100%;">
        </label>
      </p>
      <p>
        <label>Link label<br>
          <input type="text" name="label" required maxlength="120"
            value="<?= diy_escape($editCard['label'] ?? '') ?>" style="width:100%;">
        </label>
      </p>
      <p>
        <button type="submit"><?= $editCard ? 'Save changes' : 'Add card' ?></button>
<?php if ($editCard): ?>
        <a href="/diy/diy-form.php">Cancel edit</a>
<?php endif; ?>
      </p>
    </form>
  </div>

  <div class="card">
    <h2>Current cards (<?= count($cards) ?>)</h2>
    <table style="width:100%; border-collapse:collapse;">
      <thead>
        <tr>
          <th style="text-align:left;">#</th>
          <th style="text-align:left;">Title</th>
          <th style="text-align:left;">Href</th>
          <th style="text-align:left;">Actions</th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($cards as $i => $card): ?>
        <tr>
          <td><?= (int) $i ?></td>
          <td><?= diy_escape($card['title']) ?></td>
          <td><code><?= diy_escape($card['href']) ?></code></td>
          <td>
            <a href="/diy/diy-form.php?edit=<?= (int) $i ?>">Edit</a>
            <form method="post" action="/diy/diy-form.php" style="display:inline;" onsubmit="return confirm('Delete this card?');">
              <input type="hidden" name="csrf_token" value="<?= diy_escape($csrf) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="index" value="<?= (int) $i ?>">
              <button type="submit">Delete</button>
            </form>
          </td>
        </tr>
<?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php
echo '</main>';

cfc_footer(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/diy/diy-form.php',
    'DIY Form Source'
);
include_footer();
close_database();
