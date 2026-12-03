<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Where in a theme's HTML each thing is: the product listing, a product of it, the sidebar, the product description,
 * the related products. Ads are placed by finding these, and a theme that names them differently needs them changed
 * (TEM-2).
 *
 * The defaults cover PrestaShop's Classic and Hummingbird themes and the themes based on them. A theme or module that
 * renders something else changes them, without waiting for a version of the module, with the hook
 * actionIriosMediaSelectors, which receives the selectors by reference:
 *
 *     public function hookActionIriosMediaSelectors(array $params)
 *     {
 *         $params['selectors']['sidebar'] = '.my-sidebar';
 *     }
 *
 * The storefront JS keeps the same defaults, so a cached page printed without them still works.
 */
class Selectors
{
    const DEFAULTS = [
        // The product listing of a category or of the search results.
        'grid' => '#js-product-list .products',
        // One product of that listing.
        'item' => '.js-product-miniature, .product-miniature',
        // Pagination and "back to top" below the listing: a placement goes after them, not between them.
        'listingControls' => '.pagination, .products__pagination, #js-product-list-bottom, .up',
        // The left column of a category page.
        'sidebar' => '#left-column',
        // The description of a product page (Classic: its tabs; Hummingbird: its accordion).
        'productTabs' => '.product-page .tabs, #product .tabs, #product_accordion, .product__accordion',
        // Related products of a product page (accessories, same category).
        'related' => '.product-accessories, .featured-products, .product-accessories__list',
    ];

    /**
     * The selectors with what the hook changed; a value that is not a non-empty text keeps its default.
     *
     * @param array<string, mixed> $given
     *
     * @return array<string, string>
     */
    public static function merge(array $given): array
    {
        $merged = [];
        foreach (self::DEFAULTS as $name => $default) {
            $value = isset($given[$name]) ? $given[$name] : null;
            $merged[$name] = is_string($value) && trim($value) !== '' ? trim($value) : $default;
        }

        return $merged;
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        $selectors = self::DEFAULTS;
        try {
            \Hook::exec('actionIriosMediaSelectors', ['selectors' => &$selectors]);
        } catch (\Throwable $e) {
            // a broken hook never breaks the store
        }

        return self::merge($selectors);
    }
}
