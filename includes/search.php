<?php
// /includes/search.php

if (!function_exists('render_card_word_count_search')) {
    /**
     * Renders an input field and script that filters/ranks matching elements
     * by number of matching query words across visible text and nested <a href>
     * attributes, regardless of word order.
     *
     * @param string $inputId        DOM id of the search input element
     * @param string $selector       CSS selector for searchable items/cards
     * @param string $placeholder    Input placeholder text
     * @param string $wrapperClass   CSS class for the search box wrapper
     * @param string $visibleDisplay CSS display value when matched
     * @param bool   $includeHref    Whether to include nested <a href> values in search text
     */
    function render_card_word_count_search(
        string $inputId = 'searchInput',
        string $selector = '.card',
        string $placeholder = 'Search tools...',
        string $wrapperClass = 'search-box',
        string $visibleDisplay = 'block',
        bool $includeHref = true
    ): void {
        $safeInputId      = htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8');
        $safePlaceholder  = htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8');
        $safeWrapperClass = htmlspecialchars($wrapperClass, ENT_QUOTES, 'UTF-8');

        $jsonSelector       = json_encode($selector, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $jsonVisibleDisplay = json_encode($visibleDisplay, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $jsonIncludeHref    = json_encode($includeHref);

        echo '<div class="' . $safeWrapperClass . '">';
        echo '<input type="text" id="' . $safeInputId . '" placeholder="' . $safePlaceholder . '">';
        echo '</div>';

        echo <<<SCRIPT
<script>
document.addEventListener("DOMContentLoaded", () => {
    const searchInput = document.getElementById("{$safeInputId}");
    if (!searchInput) return;

    const selector = {$jsonSelector};
    const visibleDisplay = {$jsonVisibleDisplay};
    const includeHref = {$jsonIncludeHref};
    const cards = Array.from(document.querySelectorAll(selector));
    const container = cards.length ? cards[0].parentElement : null;

    const buildSearchText = (card) => {
        const parts = [card.innerText || ""];
        if (includeHref) {
            const links = card.querySelectorAll("a[href]");
            links.forEach(link => {
                const href = link.getAttribute("href");
                if (href) {
                    parts.push(href);
                }
            });
        }
        return parts.join(" ").toLowerCase();
    };

    cards.forEach((card, index) => {
        card.dataset.initialIndex = index;
        card.dataset.searchText = buildSearchText(card);
    });

    searchInput.addEventListener("input", () => {
        const terms = searchInput.value
            .toLowerCase()
            .trim()
            .split(/\s+/)
            .filter(Boolean);

        const matchedCards = [];

        if (terms.length === 0) {
            const ordered = cards
                .slice()
                .sort((a, b) => Number(a.dataset.initialIndex) - Number(b.dataset.initialIndex));

            ordered.forEach(card => {
                card.style.display = visibleDisplay;
                card.dataset.matchCount = "0";
                if (container) container.appendChild(card);
                matchedCards.push(card);
            });

            container?.dispatchEvent(new CustomEvent("searchResultsUpdated", {
                detail: { query: "", terms: [], cards: matchedCards, count: matchedCards.length }
            }));
            return;
        }

        const uniqueTerms = Array.from(new Set(terms));

        const scored = cards.map(card => {
            const text = card.dataset.searchText;
            let matchCount = 0;
            for (const term of uniqueTerms) {
                if (text.includes(term)) {
                    matchCount++;
                }
            }
            return { card, matchCount };
        });

        scored
            .sort((a, b) => {
                if (b.matchCount !== a.matchCount) {
                    return b.matchCount - a.matchCount;
                }
                return Number(a.card.dataset.initialIndex) - Number(b.card.dataset.initialIndex);
            })
            .forEach(({ card, matchCount }) => {
                card.dataset.matchCount = String(matchCount);
                const isMatch = matchCount > 0;
                card.style.display = isMatch ? visibleDisplay : "none";
                if (container) container.appendChild(card);
                if (isMatch) {
                    matchedCards.push(card);
                }
            });

        container?.dispatchEvent(new CustomEvent("searchResultsUpdated", {
            detail: { query: searchInput.value, terms: uniqueTerms, cards: matchedCards, count: matchedCards.length }
        }));
    });
});
</script>
SCRIPT;
    }
}
