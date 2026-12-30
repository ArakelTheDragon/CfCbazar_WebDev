<?php
/**
 * /system/contributor.php
 * Registered users submit an article for approval into the pages table
 * and a copy under /users/{email}/submissions/.
 */
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    http_response_code(500);
    exit('Configuration unavailable.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

$NEED_SESSION = true;
$NEED_LOGIN   = true;

$url        = '/system/contributor.php';
$parent_url = '/system';
$title      = 'Submit an article | CfCbazar';
$template   = 'Generic';
$meta_title = $title;
$meta_desc  = 'Registered users can submit a DIY, games, or other article for approval on CfCbazar.';

$full_url = build_full_url($url);
setReturnUrl($url);

enforce_https();
checkSystemFlags();
if (bootstrap() !== 0) {
    exit(1);
}

if (function_exists('custom_edge_protection')) {
    custom_edge_protection($conn);
}

function cfc_pages_ensure_contributor_columns(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $needed = [
        'email'    => 'ALTER TABLE pages ADD COLUMN email VARCHAR(255) NULL DEFAULT NULL',
        'approved' => 'ALTER TABLE pages ADD COLUMN approved TINYINT(1) NOT NULL DEFAULT 0',
        'content'  => 'ALTER TABLE pages ADD COLUMN content MEDIUMTEXT NULL',
    ];
    $existing = [];
    $res = @$conn->query('SHOW COLUMNS FROM pages');
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $existing[strtolower((string) ($row['Field'] ?? ''))] = true;
        }
        $res->free();
    }
    foreach ($needed as $col => $sql) {
        if (!isset($existing[$col])) {
            @$conn->query($sql);
        }
    }
    $done = true;
}

function cfc_word_count(string $text): int
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    if ($text === '') {
        return 0;
    }
    $parts = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($parts) ? count($parts) : 0;
}

function cfc_slugify_title(string $title): string
{
    $s = strtolower(trim($title));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? $s;
    $s = trim($s, '-');
    $s = substr($s, 0, 60);
    return $s !== '' ? $s : 'article';
}

$errors  = [];
$success = '';
$userEmail = null;
if (!is_logged_in($userEmail) || !is_string($userEmail) || trim($userEmail) === '') {
    header('Location: /login.php', true, 302);
    exit;
}
$userEmail = trim($userEmail);

$categories = ['diy' => 'DIY', 'games' => 'Games', 'other' => 'Other'];
$formTitle = '';
$formCategory = 'diy';
$formBody = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = (string) ($_POST['csrf'] ?? '');
    $expected = csrf_token();
    if ($token === '' || !hash_equals($expected, $token)) {
        $errors[] = 'Invalid security token. Please reload and try again.';
    }

    $formTitle = trim((string) ($_POST['title'] ?? ''));
    $formCategory = strtolower(trim((string) ($_POST['category'] ?? 'diy')));
    $formBody = trim((string) ($_POST['body'] ?? ''));

    if ($formTitle === '' || mb_strlen($formTitle) > 200) {
        $errors[] = 'Title is required (max 200 characters).';
    }
    if (!isset($categories[$formCategory])) {
        $errors[] = 'Choose a valid category: DIY, Games, or Other.';
    }
    $words = cfc_word_count($formBody);
    if ($formBody === '') {
        $errors[] = 'Article body is required.';
    } elseif ($words > 10000) {
        $errors[] = 'Article body must be at most 10,000 words (currently ' . $words . ').';
    } elseif (mb_strlen($formBody) > 500000) {
        $errors[] = 'Article body is too large.';
    }

    if ($errors === []) {
        if (!($conn instanceof mysqli)) {
            $errors[] = 'Database unavailable.';
        } else {
            cfc_pages_ensure_contributor_columns($conn);

            $slug = 'contribution/' . cfc_slugify_title($formTitle) . '-' . bin2hex(random_bytes(4));
            $path = '/' . $slug;
            $parentId = match ($formCategory) {
                'diy' => '/diy',
                'games' => '/games',
                default => '/',
            };
            $metaTitle = mb_substr($formTitle, 0, 255);
            $metaDesc = mb_substr(preg_replace('/\s+/u', ' ', $formBody) ?? $formBody, 0, 300);
            $status = 'pending';
            $approved = 0;
            $tpl = $formCategory;
            $visits = 0;
            $referrer = '';

            $sql = 'INSERT INTO pages
                (title, slug, path, parent_id, template, meta_title, meta_desc, email, approved, content,
                 status, visits, last_referrer, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())';
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                $errors[] = 'Could not save submission (' . $conn->error . ').';
            } else {
                $stmt->bind_param(
                    'ssssssssissis',
                    $formTitle,
                    $slug,
                    $path,
                    $parentId,
                    $tpl,
                    $metaTitle,
                    $metaDesc,
                    $userEmail,
                    $approved,
                    $formBody,
                    $status,
                    $visits,
                    $referrer
                );
                if ($stmt->execute()) {
                    // Record under users/{email}/submissions/
                    $userFile = null;
                    if (function_exists('cfc_user_save_submission')) {
                        $userFile = cfc_user_save_submission($userEmail, [
                            'slug' => $slug,
                            'path' => $path,
                            'title' => $formTitle,
                            'category' => $formCategory,
                            'body' => $formBody,
                            'status' => $status,
                            'approved' => $approved,
                            'words' => $words,
                        ]);
                    }
                    $success = 'Your article was submitted for approval. An editor will review it before it goes live.';
                    if (is_string($userFile) && $userFile !== '') {
                        $success .= ' A copy was saved to your user folder.';
                    }
                    $formTitle = '';
                    $formCategory = 'diy';
                    $formBody = '';
                } else {
                    $errors[] = 'Could not save submission (' . $stmt->error . ').';
                }
                $stmt->close();
            }
        }
    }
}

trackVisit(
    slug: $url,
    parentUrl: $parent_url,
    title: $title,
    template: $template,
    metaTitle: $meta_title,
    metaDesc: $meta_desc
);
render_header($title, $meta_desc);

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$csrf = csrf_token();
$wordHint = cfc_word_count($formBody);
?>
<style>
.contrib-card { max-width: 720px; margin: 0 auto; }
.contrib-card .input-group { margin-bottom: 14px; }
.contrib-card label { display: block; font-weight: 600; margin-bottom: 4px; }
.contrib-card input[type=text],
.contrib-card select,
.contrib-card textarea {
    width: 100%; max-width: 100%; box-sizing: border-box;
    padding: 8px 10px; border: 1px solid #ccc; border-radius: 6px;
}
.contrib-card textarea { min-height: 280px; font-family: inherit; line-height: 1.45; }
.contrib-msg { padding: 12px; border-radius: 8px; margin-bottom: 14px; }
.contrib-msg.ok { background: #d4f8d4; color: #0a7a0a; }
.contrib-msg.err { background: #ffd6d6; color: #a30000; }
.contrib-meta { color: #666; font-size: 0.92rem; }
</style>
<main class="content">
<div class="container contrib-card">
  <h1>Submit an article</h1>
  <p>Logged in as <strong><?= $h($userEmail) ?></strong>. Choose a category, add a title, and paste or write your article (up to 10,000 words). Submissions are stored as <em>pending</em> until approved, and a copy is kept under your user folder.</p>

  <?php if ($success !== ''): ?>
    <div class="contrib-msg ok"><?= $h($success) ?></div>
  <?php endif; ?>
  <?php if ($errors !== []): ?>
    <div class="contrib-msg err">
      <ul style="margin:0; padding-left:18px;">
        <?php foreach ($errors as $err): ?>
          <li><?= $h($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" action="/system/contributor.php" novalidate>
    <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">

    <div class="input-group">
      <label for="category">Category</label>
      <select name="category" id="category" required>
        <?php foreach ($categories as $val => $label): ?>
          <option value="<?= $h($val) ?>"<?= $formCategory === $val ? ' selected' : '' ?>><?= $h($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="input-group">
      <label for="title">Title</label>
      <input type="text" name="title" id="title" required maxlength="200"
             value="<?= $h($formTitle) ?>" placeholder="Article title">
    </div>

    <div class="input-group">
      <label for="body">Article body</label>
      <textarea name="body" id="body" required maxlength="500000"
                placeholder="Paste or write your article (max 10,000 words)"><?= $h($formBody) ?></textarea>
      <p class="contrib-meta">Word limit: 10,000. Current draft: <span id="wordCount"><?= (int) $wordHint ?></span> words.</p>
    </div>

    <button type="submit" class="btn">Submit for approval</button>
  </form>

  <p style="margin-top:18px;"><a href="/">Home</a> · <a href="/diy/">DIY catalog</a> · <a href="/contact.php">Contact</a></p>
</div>
</main>
<script>
(function () {
  var ta = document.getElementById('body');
  var out = document.getElementById('wordCount');
  if (!ta || !out) return;
  function count() {
    var t = (ta.value || '').trim().replace(/\s+/g, ' ');
    out.textContent = t ? t.split(' ').length : 0;
  }
  ta.addEventListener('input', count);
})();
</script>
<?php
cfc_footer('https://github.com/ArakelTheDragon/CfCbazar_WebDev', 'Source');
include_footer();
close_database();
