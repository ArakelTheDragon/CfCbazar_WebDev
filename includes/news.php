<?php
declare(strict_types=1);
/**
 * CfCbazar News Helper Library
 * File: /includes/news.php
 *
 * Reads /diy/news/news.json and exposes helpers to:
 *   - load all articles (normalized)
 *   - fetch the latest N articles
 *   - render the "latest news" card HTML
 */

if (!function_exists('news_json_path')) {
    /**
     * Absolute path to the news JSON file.
     */
    function news_json_path(): string
    {
        return dirname(__DIR__) . '/diy/news/news.json';
    }
}

if (!function_exists('news_load_articles')) {
    /**
     * Load and normalize all articles from news.json.
     *
     * Returns an array of:
     *   [
     *     'id'    => int,
     *     'title' => string,
     *     'url'   => string,   // built from id
     *     'desc'  => string,   // plain-text teaser (tags stripped)
     *     'raw'   => string,   // original content HTML
     *   ]
     *
     * Sorted newest-first by id. Returns [] on any failure.
     *
     * @param string|null $path Override the default JSON path (mainly for tests).
     * @return array<int, array{id:int,title:string,url:string,desc:string,raw:string}>
     */
    function news_load_articles(?string $path = null): array
    {
        $path = $path ?? news_json_path();

        if (!is_readable($path)) {
            return [];
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        // Support { "articles": [...] } or a flat array
        $items = $decoded['articles'] ?? $decoded;
        if (!is_array($items)) {
            return [];
        }

        $out = [];

        foreach ($items as $item) {
            if (!is_array($item) || empty($item['title'])) {
                continue;
            }

            $id      = isset($item['id']) ? (int)$item['id'] : 0;
            $content = (string)($item['content'] ?? '');

            // Turn <br> / </p> into spaces so words don't run together
            // before strip_tags removes them.
            $withBreaks = str_replace(
                ['<br>', '<br/>', '<br />', '<BR>', '<BR/>', '<BR />', '</p>', '</P>'],
                ' ',
                $content
            );
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags($withBreaks)));

            // Truncate teaser to ~140 chars (multibyte-safe)
            if (function_exists('mb_strlen') && mb_strlen($plain) > 140) {
                $plain = mb_substr($plain, 0, 140) . '…';
            } elseif (strlen($plain) > 140) {
                $plain = substr($plain, 0, 140) . '…';
            }

            $out[] = [
                'id'    => $id,
                'title' => (string)$item['title'],
                'url'   => '/diy/news/?id=' . $id,
                'desc'  => $plain,
                'raw'   => $content,
            ];
        }

        // Newest first (id desc); stable for equal ids
        usort($out, static function (array $a, array $b): int {
            return $b['id'] <=> $a['id'];
        });

        return $out;
    }
}

if (!function_exists('news_latest')) {
    /**
     * Return the latest $limit articles.
     *
     * @param int         $limit Number of articles to return (>= 0).
     * @param string|null $path  Override JSON path.
     * @return array<int, array{id:int,title:string,url:string,desc:string,raw:string}>
     */
    function news_latest(int $limit = 2, ?string $path = null): array
    {
        if ($limit <= 0) {
            return [];
        }
        $all = news_load_articles($path);
        return array_slice($all, 0, $limit);
    }
}

if (!function_exists('news_render_latest')) {
    /**
     * Render the "News Center" card HTML with the latest N articles.
     *
     * Echoes by default; pass $echo = false to return the HTML string.
     *
     * @param int         $limit       Number of articles to show (default 2).
     * @param string      $newsUrl     URL of the News Center index.
     * @param string|null $path        Override JSON path.
     * @param bool        $echo        Echo (true) or return (false).
     * @return string|null
     */
    function news_render_latest(
        int $limit = 2,
        string $newsUrl = '/diy/news/',
        ?string $path = null,
        bool $echo = true
    ): ?string {
        $articles = news_latest($limit, $path);

        $newsUrlEsc = htmlspecialchars($newsUrl, ENT_QUOTES, 'UTF-8');

        ob_start();
        ?>
<section class="card" id="latest-news">
    <h2>News Center</h2>

    <?php if (!empty($articles)): ?>
        <p>Latest from the News Center (built as a DIY project under <code>/diy/news/</code>):</p>

        <div class="news-latest-list">
            <?php foreach ($articles as $article): ?>
                <?php
                $urlEsc   = htmlspecialchars($article['url'], ENT_QUOTES, 'UTF-8');
                $titleEsc = htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8');
                $descEsc  = htmlspecialchars($article['desc'], ENT_QUOTES, 'UTF-8');
                ?>
                <div class="news-latest-item">
                    <a href="<?php echo $urlEsc; ?>">
                        <strong><?php echo $titleEsc; ?></strong>
                    </a>
                    <?php if ($descEsc !== ''): ?>
                        <p class="news-latest-desc"><?php echo $descEsc; ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <p><a href="<?php echo $newsUrlEsc; ?>">Open the News Center</a></p>
    <?php else: ?>
        <p>Updates, notices, and site news live in the News Center (built as a DIY project under <code>/diy/news/</code>).</p>
        <p><a href="<?php echo $newsUrlEsc; ?>">Open the News Center</a></p>
    <?php endif; ?>
</section>
        <?php
        $html = (string)ob_get_clean();

        if ($echo) {
            echo $html;
            return null;
        }

        return $html;
    }
}
