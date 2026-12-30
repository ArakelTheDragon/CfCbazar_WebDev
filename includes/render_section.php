<?php
/**
 * /includes/render_section.php
 *
 * Generic section renderer. Takes a data array and outputs HTML.
 * Designed to be included by reusable.php.
 */

if (!function_exists('render_section')) {
    /**
     * Renders a generic UI section based on a config array.
     */
    function render_section(array $section): void
    {
        $id    = $section['id']    ?? '';
        $class = $section['class'] ?? 'card';
        $title = $section['title'] ?? '';
        $desc  = $section['desc']  ?? '';
        $type  = $section['type']  ?? 'basic';
        $data  = $section['data']  ?? [];

        // Open Section Wrapper
        echo '<section class="' . htmlspecialchars($class) . '"' . ($id ? ' id="' . htmlspecialchars($id) . '"' : '') . '>';
        
        if ($title !== '') {
            echo '<h2>' . htmlspecialchars($title) . '</h2>';
        }
        if ($desc !== '') {
            echo '<p>' . htmlspecialchars($desc) . '</p>';
        }

        // Render Internal Component
        switch ($type) {
            case 'basic':
            case 'text':
                _render_component_text($data);
                break;
            case 'mixed_catalog':
                _render_component_mixed_catalog($data);
                break;
            case 'cards_grid':
                // If data has a 'categories' key, use it. Otherwise, use the data array directly.
                $cards = $data['categories'] ?? $data;
                _render_component_cards_grid(is_array($cards) ? $cards : []);
                break;
            case 'ebay_rotator':
                _render_component_ebay_rotator($data);
                break;
            default:
                break;
        }

        // Close Section Wrapper
        echo '</section>';
    }
}

/**
 * Component: Mixed Catalog (Rotator + Category Grid)
 */
if (!function_exists('_render_component_mixed_catalog')) {
    function _render_component_mixed_catalog(array $data): void
    {
        $ebayLimit   = $data['ebayLimit'] ?? 70;
        $rotateMs    = $data['rotateMs'] ?? 8000;
        $staticCards = $data['staticCards'] ?? [];
        $categories  = $data['categories'] ?? [];

        $featuredCards = [];

        // 1. Fetch Live eBay Cards
        if (function_exists('ebay_renderFeaturedCards')) {
            try {
                $rawHtml = ebay_renderFeaturedCards(
                    wasPrice: 4.99,
                    rotateMs: $rotateMs,
                    limit:    $ebayLimit,
                    cacheTtl: 300
                );

                if (is_string($rawHtml) && $rawHtml !== '' && preg_match_all(
                    '~<a\b[^>]*class="[^"]*ebay-card[^"]*"[^>]*>.*?</a>~s',
                    $rawHtml, $matches
                )) {
                    $featuredCards = $matches[0];
                }
            } catch (Throwable $e) {
                // Ignore API failure
            }
        }

        // 2. Add Static Cards
        if (!empty($staticCards) && function_exists('ebay_renderStaticCards')) {
            $staticHtml = ebay_renderStaticCards($staticCards);
            if ($staticHtml !== '' && preg_match_all(
                '~<a\b[^>]*class="[^"]*ebay-card[^"]*"[^>]*>.*?</a>~s',
                $staticHtml, $sm
            )) {
                $featuredCards = array_merge($featuredCards, $sm[0]);
            }
        }

        // 3. Process & Render Rotator
        if (!empty($featuredCards)) {
            shuffle($featuredCards);
            foreach ($featuredCards as $i => $card) {
                $card = preg_replace('/\s*\bactive\b/', '', $card);
                $card = preg_replace('/class="\s+/', 'class="', $card);
                $featuredCards[$i] = $card;
            }
            $featuredCards[0] = preg_replace(
                '~class="([^"]*?)ebay-card([^"]*?)"~',
                'class="$1ebay-card active$2"',
                $featuredCards[0], 1
            );

            echo '<section class="ebay-rotator-container" aria-label="Featured Listings and Tools">';
            echo '<h2>Featured Deals</h2>';
            echo '<div class="ebay-rotator" id="ebayRotator" data-rotate-ms="' . (int)$rotateMs . '">';
            echo implode('', $featuredCards);
            echo '</div></section>';
        }

        // 4. Render Category Grid
        if (!empty($categories)) {
            _render_component_cards_grid($categories);
        }
    }
}

/**
 * Component: Cards Grid
 */
if (!function_exists('_render_component_cards_grid')) {
    function _render_component_cards_grid(array $cards): void
    {
        echo '<div class="links-grid">';
        
        foreach ($cards as $card) {
            $url      = $card['url'] ?? '#';
            $emoji    = $card['emoji'] ?? '🔗';
            $title    = $card['title'] ?? 'Link';
            $subtitle = $card['subtitle'] ?? '';
            $subColor = $card['subColor'] ?? '#1b8a3a'; // Default green
            $isExt    = $card['external'] ?? false;

            $target = $isExt ? ' target="_blank" rel="noopener noreferrer"' : '';

            echo '<a href="' . htmlspecialchars($url) . '"' . $target . ' class="link-card">';
            // Using the exact span structure from your original index.php
            echo htmlspecialchars((string) $emoji, ENT_QUOTES, 'UTF-8');
            echo '<span>';
            echo htmlspecialchars($title) . '<br>';
            if ($subtitle !== '') {
                echo '<small style="color:' . htmlspecialchars($subColor) . ';font-size:.78rem;font-weight:600;letter-spacing:.3px;">';
                echo htmlspecialchars($subtitle);
                echo '</small>';
            }
            echo '</span>';
            echo '</a>';
        }
        
        echo '</div>';
    }
}

if (!function_exists('_render_component_text')) {
    function _render_component_text(array $data): void
    {
        $paragraphs = $data['paragraphs'] ?? [];
        if (is_array($paragraphs)) {
            foreach ($paragraphs as $paragraph) {
                if (!is_string($paragraph)) {
                    continue;
                }
                $paragraph = trim($paragraph);
                if ($paragraph === '') {
                    continue;
                }
                echo '<p>' . htmlspecialchars($paragraph, ENT_QUOTES, 'UTF-8') . '</p>';
            }
        }
        $items = $data['items'] ?? [];
        if (is_array($items) && $items !== []) {
            echo '<ul>';
            foreach ($items as $item) {
                if (!is_string($item) && !is_numeric($item)) {
                    continue;
                }
                echo '<li>' . htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8') . '</li>';
            }
            echo '</ul>';
        }
    }
}

if (!function_exists('_render_component_ebay_rotator')) {
    function _render_component_ebay_rotator(array $data): void
    {
        _render_component_mixed_catalog($data);
    }
}
