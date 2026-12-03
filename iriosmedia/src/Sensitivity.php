<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Sensitive categories (Configure → General → Privacy): what a shopper looks at or buys there may reveal their health,
 * which the GDPR (art. 9) treats as a special category of data, and the Digital Services Act (art. 26.3) does not allow
 * ads based on profiles built with it. So nothing of those categories, their products (and, if the store says so, the
 * searches) is tied to a person (SEN-1 to SEN-5):
 *   · the storefront sends no event of those pages, and cart events go without those products;
 *   · the ads on those pages are requested without identifiers (contextual, as without consent);
 *   · the sync API leaves out the orders with any of those products, so the purchase never reaches IRIOS Media.
 *
 * A marked category covers its whole subtree, including categories created later (PrestaShop's nested set: nleft and
 * nright). A product is sensitive if any of its categories is; its combinations go with it. What cannot be checked (a
 * product that no longer exists, a database error) counts as sensitive.
 */
class Sensitivity
{
    /** @var list<int> */
    private $marked;

    /** @var bool */
    private $searches;

    /** @var array<int, bool> product id => sensitive, already checked */
    private $known = [];

    /** @var list<array{0: int, 1: int}>|null nested-set ranges of the marked categories */
    private $ranges;

    public function __construct(Settings $settings)
    {
        $view = $settings->view();
        $this->marked = $view['sensitiveCategories'];
        $this->searches = $view['sensitiveSearches'];
    }

    /** Whether every search (results page and live search) is sensitive. */
    public function searches(): bool
    {
        return $this->searches;
    }

    /** Without marked categories nothing in the catalog is sensitive (the searches may still be). */
    public function enabled(): bool
    {
        return $this->marked !== [];
    }

    /** Whether a category is a marked one or inside one. A category that cannot be read is sensitive. */
    public function isCategory(int $idCategory): bool
    {
        if (!$this->enabled()) {
            return false;
        }
        $ranges = $this->ranges();
        $row = $ranges === null ? false : \Db::getInstance()->getRow(
            'SELECT `nleft`, `nright` FROM `' . _DB_PREFIX_ . 'category` WHERE `id_category` = ' . (int) $idCategory
        );
        if (!is_array($row)) {
            return true;
        }

        return self::inRanges((int) $row['nleft'], (int) $row['nright'], $ranges);
    }

    /**
     * The sensitive ones among these products: id => true. An id that is not a product (0, deleted) is sensitive,
     * under the key 0 when it is not a positive number.
     *
     * @param list<mixed> $productIds
     *
     * @return array<int, true>
     */
    public function sensitiveProducts(array $productIds): array
    {
        if (!$this->enabled() || $productIds === []) {
            return [];
        }
        $ids = [];
        $sensitive = [];
        foreach ($productIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = true;
            } else {
                $sensitive[0] = true;
            }
        }
        $unknown = array_keys(array_diff_key($ids, $this->known));
        if ($unknown !== []) {
            $found = $this->productsInMarked($unknown);
            foreach ($unknown as $id) {
                $this->known[$id] = $found === null || !isset($found[$id]) || $found[$id];
            }
        }
        foreach (array_keys($ids) as $id) {
            if ($this->known[$id]) {
                $sensitive[$id] = true;
            }
        }

        return $sensitive;
    }

    /**
     * @param list<mixed> $productIds
     */
    public function anySensitive(array $productIds): bool
    {
        return $this->sensitiveProducts($productIds) !== [];
    }

    /**
     * Whether a category range [nleft, nright] is inside any of the ranges.
     *
     * @param list<array{0: int, 1: int}> $ranges
     */
    public static function inRanges(int $nleft, int $nright, array $ranges): bool
    {
        foreach ($ranges as $range) {
            if ($nleft >= $range[0] && $nright <= $range[1]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Of these products, which exist (key) and whether any of their categories is inside a marked one (value); null if
     * they cannot be read.
     *
     * @param list<int> $productIds
     *
     * @return array<int, bool>|null
     */
    private function productsInMarked(array $productIds): ?array
    {
        $ranges = $this->ranges();
        if ($ranges === null) {
            return null;
        }
        try {
            $db = \Db::getInstance();
            $in = implode(',', array_map('intval', $productIds));
            $existing = $db->executeS('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` IN (' . $in . ')');
            if (!is_array($existing)) {
                return null;
            }
            $result = [];
            foreach ($existing as $row) {
                $result[(int) $row['id_product']] = false;
            }
            $rows = $db->executeS(
                'SELECT cp.`id_product`, c.`nleft`, c.`nright` FROM `' . _DB_PREFIX_ . 'category_product` cp'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = cp.`id_category`'
                . ' WHERE cp.`id_product` IN (' . $in . ')'
            );
            if (!is_array($rows)) {
                return null;
            }
            foreach ($rows as $row) {
                $id = (int) $row['id_product'];
                if (isset($result[$id]) && !$result[$id]) {
                    $result[$id] = self::inRanges((int) $row['nleft'], (int) $row['nright'], $ranges);
                }
            }

            return $result;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Nested-set ranges of the marked categories that still exist; null if they cannot be read. A marked category
     * that no longer exists covers nothing (SEN-6).
     *
     * @return list<array{0: int, 1: int}>|null
     */
    private function ranges(): ?array
    {
        if ($this->ranges !== null) {
            return $this->ranges;
        }
        try {
            $rows = \Db::getInstance()->executeS(
                'SELECT `nleft`, `nright` FROM `' . _DB_PREFIX_ . 'category`'
                . ' WHERE `id_category` IN (' . implode(',', array_map('intval', $this->marked)) . ')'
            );
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($rows)) {
            return null;
        }
        $this->ranges = [];
        foreach ($rows as $row) {
            $this->ranges[] = [(int) $row['nleft'], (int) $row['nright']];
        }

        return $this->ranges;
    }
}
