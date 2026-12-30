<?php
// /help/index.php
$reusablePath = __DIR__ . '/../includes/reusable.php';
if (!is_file($reusablePath)) {
    die('Error: /includes/reusable.php library missing.');
}
require_once $reusablePath;
require_once __DIR__ . '/../includes/settings_global.php';

cfc_page_init([
    'url'        => '/help/index.php',
    'parent_url' => '/help',
    'title'      => 'CfCbazar Help Center | Guides, Troubleshooting & FAQs',
    'template'   => 'Generic',
    'meta_title' => 'CfCbazar Help Center',
    'meta_desc'  => 'Find answers, guides, and troubleshooting tips for CfCbazar digital storefronts, mining dashboards, and modular assets.',
    'need_session' => true,
    'need_login' => false,
    'main_site' => true,
    'to_be_backuped' => true,
    'additional_file' => false,
    'to_be_synced_with_git' => true,
]);

$articles_file = __DIR__ . '/articles.json';
$articles = is_file($articles_file) ? json_decode((string) file_get_contents($articles_file), true) : [];
if (!is_array($articles)) {
    $articles = [];
}

render_header($title, $meta_desc);
?>
<style>
.help-center { max-width: 1100px; margin: 0 auto; }
.help-center h1 { text-align: center; }
.help-center .lead { text-align: center; max-width: 640px; margin: 0 auto 8px; }
.help-center .manage { text-align: center; margin: 8px 0 16px; }
#search-box { width: 100%; padding: 12px; font-size: 16px; margin: 12px auto; display: block; border: 1px solid #ccc; border-radius: 8px; max-width: 600px; }
#articles { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 20px; }
.help-center .card { background: #fff; padding: 16px; border-radius: 12px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); }
.help-center .card h3 { margin-top: 0; }
#status { text-align: center; font-weight: bold; margin-top: 10px; }
</style>
<main class="content help-center">
  <h1>CfCbazar Help Center</h1>
  <p class="lead">Explore guides, FAQs, and troubleshooting tips for CfCbazar storefronts, mining dashboards, and digital assets.</p>
  <p class="manage"><a href="articles_manager.php">Manage articles</a></p>
  <input type="search" id="search-box" placeholder="Search help articles..." aria-label="Search help articles" />
  <div id="status" role="status"></div>
<div id="articles" aria-live="polite">
  <?php foreach ($articles as $article): ?>
  <article class="card" id="article<?php echo htmlspecialchars($article['id'] ?? ''); ?>">
    <h3><?php echo htmlspecialchars($article['title']); ?></h3>
    <p><?php echo htmlspecialchars($article['content']); ?></p>
    <a href="<?php echo htmlspecialchars($article['link']); ?>" target="_blank" rel="noopener">Read more</a>
  </article>
  <?php endforeach; ?>
</div>
</main>
<script>
  const searchBox = document.getElementById('search-box');
  const articles = Array.from(document.querySelectorAll('#articles .card'));
  const status = document.getElementById('status');
  if (searchBox) {
    searchBox.addEventListener('input', () => {
      const term = searchBox.value.trim().toLowerCase();
      let visibleCount = 0;
      articles.forEach(card => {
        const titleEl = card.querySelector('h3');
        const contentEl = card.querySelector('p');
        const title = titleEl ? titleEl.textContent.toLowerCase() : '';
        const content = contentEl ? contentEl.textContent.toLowerCase() : '';
        const match = title.includes(term) || content.includes(term);
        card.style.display = match ? 'block' : 'none';
        if (match) visibleCount++;
      });
      status.textContent = term ? (visibleCount + ' article' + (visibleCount !== 1 ? 's' : '') + ' found.') : '';
    });
  }
</script>
<?php
cfc_page_end(
    'https://github.com/ArakelTheDragon/CfCbazar_WebDev/tree/main/help/index.php',
    'Help Center Source Code'
);
