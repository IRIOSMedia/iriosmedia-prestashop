<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * IRIOS Media page context: `pageType` of every ad request (except push) and what that type requires. A type without
 * what it requires is not changed into another type: no ads are requested on that page (pageType ''). CATEGORY and
 * PRODUCT_DETAIL require the category path, SEARCH and SEARCH_BAR the search. Pure, so it can be tested on its own.
 */
class PageContext
{
    const PAGE_TYPES = ['HOMEPAGE', 'SEARCH', 'SEARCH_BAR', 'CATEGORY', 'PRODUCT_DETAIL', 'MERCHANDISING',
        'CHECKOUT', 'CONFIRMATION', 'AI_ASSISTANT', 'PROMOTIONS'];

    /** Types a placement placed by hand may set on pages the module does not classify (CMS pages…) */
    const DISPLAY_PAGE_TYPES = ['HOMEPAGE', 'MERCHANDISING', 'CHECKOUT', 'CONFIRMATION', 'AI_ASSISTANT', 'PROMOTIONS'];

    /** Page type of each PrestaShop front controller (its php_self) the module classifies by itself */
    const BY_CONTROLLER = [
        'index' => 'HOMEPAGE',
        'search' => 'SEARCH',
        'category' => 'CATEGORY',
        'product' => 'PRODUCT_DETAIL',
        // Listings that are not a category: brand, supplier, best sellers, new products, prices drop
        'manufacturer' => 'MERCHANDISING',
        'supplier' => 'MERCHANDISING',
        'best-sales' => 'MERCHANDISING',
        'new-products' => 'MERCHANDISING',
        'prices-drop' => 'MERCHANDISING',
        'cart' => 'CHECKOUT',
        'order' => 'CHECKOUT',
        'order-confirmation' => 'CONFIRMATION',
    ];

    /**
     * @param array{category?: list<string>, searchQuery?: string} $extra
     *
     * @return array{pageType: string, category?: list<string>, searchQuery?: string}
     */
    public static function context(string $pageType, array $extra = []): array
    {
        if (!in_array($pageType, self::PAGE_TYPES, true)) {
            return ['pageType' => ''];
        }
        if ($pageType === 'CATEGORY' || $pageType === 'PRODUCT_DETAIL') {
            $category = [];
            foreach (isset($extra['category']) ? (array) $extra['category'] : [] as $name) {
                $name = trim((string) $name);
                if ($name !== '') {
                    $category[] = $name;
                }
            }

            return $category !== [] ? ['pageType' => $pageType, 'category' => $category] : ['pageType' => ''];
        }
        if ($pageType === 'SEARCH' || $pageType === 'SEARCH_BAR') {
            $query = mb_substr(trim(isset($extra['searchQuery']) ? (string) $extra['searchQuery'] : ''), 0, 255, 'UTF-8');

            return $query !== '' ? ['pageType' => $pageType, 'searchQuery' => $query] : ['pageType' => ''];
        }

        return ['pageType' => $pageType];
    }

    /**
     * The deepest category (on a tie, the lowest id), the same rule as the catalog sent to IRIOS Media (CAT-4).
     *
     * @param array<int, int> $levels category id => depth in the tree
     */
    public static function deepest(array $levels): ?int
    {
        $best = null;
        foreach ($levels as $id => $level) {
            if ($best === null || $level > $levels[$best] || ($level === $levels[$best] && $id < $best)) {
                $best = (int) $id;
            }
        }

        return $best;
    }
}
