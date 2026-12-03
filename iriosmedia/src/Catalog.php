<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Catalog data the storefront and the sync API share, with the same rules everywhere so that what the browser sends
 * matches the catalog in IRIOS Media:
 *
 * - category path: names from the top-level category down, without the tree root and the shop's root category
 *   ("Home"), which shoppers never see as a category (CAT-4, ANU-1);
 * - a product's category: its deepest active one in the shop; on a tie, the lowest id;
 * - price: as a shopper who is not logged in sees it (with or without tax as the Visitor group shows prices), with the
 *   current reductions (IMP-1);
 * - the combination a product page stands for: the default one if in stock, else the first in stock, else the first
 *   (EVE-2).
 */
class Catalog
{
    /** @var array<string, list<string>> */
    private static $paths = [];

    /**
     * Names of a category and its parents, from the top-level one down, in a language and shop.
     *
     * @return list<string>
     */
    public static function categoryPath(int $idCategory, int $idLang, int $idShop): array
    {
        $key = $idCategory . '/' . $idLang . '/' . $idShop;
        if (isset(self::$paths[$key])) {
            return self::$paths[$key];
        }
        $p = _DB_PREFIX_;
        $rows = \Db::getInstance()->executeS(
            'SELECT parent.`id_category`, parent.`level_depth`, cl.`name`'
            . ' FROM `' . $p . 'category` c'
            . ' INNER JOIN `' . $p . 'category` parent ON parent.`nleft` <= c.`nleft` AND parent.`nright` >= c.`nright`'
            . ' LEFT JOIN `' . $p . 'category_lang` cl ON cl.`id_category` = parent.`id_category`'
            . ' AND cl.`id_lang` = ' . (int) $idLang . ' AND cl.`id_shop` = ' . (int) $idShop
            . ' WHERE c.`id_category` = ' . (int) $idCategory
            . ' AND parent.`level_depth` > ' . (int) self::rootDepth($idShop)
            . ' ORDER BY parent.`level_depth` ASC'
        );
        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $name = trim((string) $row['name']);
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return self::$paths[$key] = $names;
    }

    /**
     * The product's deepest active category in the shop (on a tie, the lowest id), below the shop's root; null if it
     * has none.
     */
    public static function deepestCategory(int $idProduct, int $idShop): ?int
    {
        $p = _DB_PREFIX_;
        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_category`, c.`level_depth` FROM `' . $p . 'category_product` cp'
            . ' INNER JOIN `' . $p . 'category` c ON c.`id_category` = cp.`id_category` AND c.`active` = 1'
            . ' INNER JOIN `' . $p . 'category_shop` cs ON cs.`id_category` = c.`id_category` AND cs.`id_shop` = ' . (int) $idShop
            . ' WHERE cp.`id_product` = ' . (int) $idProduct
            . ' AND c.`level_depth` > ' . (int) self::rootDepth($idShop)
        );
        $levels = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $levels[(int) $row['id_category']] = (int) $row['level_depth'];
        }

        return PageContext::deepest($levels);
    }

    /** Depth of the shop's root category ("Home"); the categories below it are the ones shoppers see. */
    public static function rootDepth(int $idShop): int
    {
        $shop = new \Shop($idShop);
        $root = (int) $shop->id_category;
        if ($root <= 0) {
            return 1;
        }
        $depth = \Db::getInstance()->getValue(
            'SELECT `level_depth` FROM `' . _DB_PREFIX_ . 'category` WHERE `id_category` = ' . $root
        );

        return $depth === false ? 1 : (int) $depth;
    }

    /** Whether visitors (the Visitor group) see prices with tax (most EU stores) or without (US stores). */
    public static function pricesWithTax(): bool
    {
        $group = (int) \Configuration::get('PS_UNIDENTIFIED_GROUP');

        return (int) \Group::getPriceDisplayMethod($group) === (int) PS_TAX_INC;
    }

    /** Price of a product or combination as a visitor sees it, or null if it cannot be computed. */
    public static function shownPrice(int $idProduct, int $idProductAttribute = 0): ?float
    {
        try {
            $price = \Product::getPriceStatic(
                $idProduct,
                self::pricesWithTax(),
                $idProductAttribute > 0 ? $idProductAttribute : null,
                6
            );
        } catch (\Throwable $e) {
            return null;
        }

        return is_numeric($price) ? round((float) $price, 2) : null;
    }

    /**
     * The combination a product page stands for in its product-view: none for a product without combinations; else
     * the default one if in stock, else the first in stock, else the default one (or the first).
     */
    public static function representativeCombination(int $idProduct, int $idShop): int
    {
        $p = _DB_PREFIX_;
        $rows = \Db::getInstance()->executeS(
            'SELECT pas.`id_product_attribute`, pas.`default_on`, COALESCE(sa.`quantity`, 0) AS quantity'
            . ' FROM `' . $p . 'product_attribute_shop` pas'
            . ' LEFT JOIN `' . $p . 'stock_available` sa ON sa.`id_product` = pas.`id_product`'
            . ' AND sa.`id_product_attribute` = pas.`id_product_attribute` AND sa.`id_shop` IN (0, ' . (int) $idShop . ')'
            . ' WHERE pas.`id_product` = ' . (int) $idProduct . ' AND pas.`id_shop` = ' . (int) $idShop
            . ' ORDER BY pas.`id_product_attribute` ASC'
        );
        if (!is_array($rows) || $rows === []) {
            return 0;
        }
        $default = null;
        $firstInStock = null;
        foreach ($rows as $row) {
            if ((int) $row['default_on'] === 1 && $default === null) {
                $default = $row;
            }
            if ($firstInStock === null && (int) $row['quantity'] > 0) {
                $firstInStock = (int) $row['id_product_attribute'];
            }
        }
        if ($default !== null && (int) $default['quantity'] > 0) {
            return (int) $default['id_product_attribute'];
        }
        if ($firstInStock !== null) {
            return $firstInStock;
        }

        return $default !== null ? (int) $default['id_product_attribute'] : (int) $rows[0]['id_product_attribute'];
    }

    /**
     * Combinations of a product for its page: id in IRIOS Media, price as shown and its options (attribute group id →
     * attribute id, as the product page's group[…] fields). Null for a product without combinations.
     *
     * @return list<array{id: string, combination: int, price: ?float, options: array<string, string>}>|null
     */
    public static function variants(int $idProduct, int $idShop): ?array
    {
        $p = _DB_PREFIX_;
        $rows = \Db::getInstance()->executeS(
            'SELECT pac.`id_product_attribute`, a.`id_attribute_group`, pac.`id_attribute`'
            . ' FROM `' . $p . 'product_attribute_combination` pac'
            . ' INNER JOIN `' . $p . 'product_attribute_shop` pas ON pas.`id_product_attribute` = pac.`id_product_attribute`'
            . ' AND pas.`id_shop` = ' . (int) $idShop
            . ' INNER JOIN `' . $p . 'attribute` a ON a.`id_attribute` = pac.`id_attribute`'
            . ' WHERE pas.`id_product` = ' . (int) $idProduct
            . ' ORDER BY pac.`id_product_attribute` ASC'
        );
        if (!is_array($rows) || $rows === []) {
            return null;
        }
        $options = [];
        foreach ($rows as $row) {
            $options[(int) $row['id_product_attribute']][(string) $row['id_attribute_group']] = (string) $row['id_attribute'];
        }
        $variants = [];
        foreach ($options as $combination => $chosen) {
            $variants[] = [
                'id' => Events::productId($idProduct, $combination),
                'combination' => $combination,
                'price' => self::shownPrice($idProduct, $combination),
                'options' => $chosen,
            ];
        }

        return $variants;
    }
}
