<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Feed;

use IriosMedia\PrestaShop\Catalog;
use IriosMedia\PrestaShop\Dates;
use IriosMedia\PrestaShop\Events;
use IriosMedia\PrestaShop\Tables;

/**
 * The shop's catalog for the IRIOS Media sync service (CAT-1 to CAT-11). PrestaShop's Webservice does not give what
 * IRIOS Media needs (the public link of a product, the public URL of its image, the price a shopper sees for each
 * combination), so the module gives it here, in every active language of the shop:
 *
 * - one product with its combinations, each one with its IRIOS Media id (Events::productId), the same the storefront
 *   sends in its events;
 * - published: active, visible somewhere (catalog or search), in this shop and available for order (decided on 3
 *   December 2026: an ad for a product shoppers cannot buy is a lost click); the service removes the others;
 * - price as a visitor sees it, with the current reductions (IMP-1); stock and whether it can be ordered;
 * - brand: PrestaShop's manufacturer;
 * - categories: the deepest one (CAT-4) and its path of names in each language;
 * - attributes: the combination's attribute groups and values in each language.
 *
 * A product changes when PrestaShop updates it or its stock (ProductChanges). A deleted product is listed once as
 * {"id": …, "deleted": true}.
 */
class Products
{
    /** @var int */
    private $idShop;

    /** @var string */
    private $timezone;

    /** @var list<array{id_lang: int, iso_code: string}> */
    private $languages;

    /** @var \Link */
    private $link;

    /** @var string */
    private $imageType;

    public function __construct(int $idShop, string $timezone, \Link $link)
    {
        $this->idShop = $idShop;
        $this->timezone = $timezone;
        $this->link = $link;
        $this->languages = Sync::languages($idShop);
        $this->imageType = self::imageType();
    }

    /** @return array{data: list<array<string, mixed>>, next_cursor: ?string} */
    public function page(Paging $paging): array
    {
        $p = _DB_PREFIX_;
        $shop = (int) $this->idShop;
        $rows = \Db::getInstance()->executeS(
            'SELECT t.`id_product`, t.`changed_at` FROM ('
            . 'SELECT ps.`id_product`, GREATEST(ps.`date_upd`, COALESCE(pc.`date_upd`, ps.`date_upd`)) AS changed_at'
            . ' FROM `' . $p . 'product_shop` ps'
            . ' LEFT JOIN `' . $p . Tables::PRODUCT_CHANGE . '` pc ON pc.`id_product` = ps.`id_product` AND pc.`id_shop` = ps.`id_shop`'
            . ' WHERE ps.`id_shop` = ' . $shop
            . ' UNION ALL '
            // Products deleted, or removed from this shop, since they were last changed
            . 'SELECT pc.`id_product`, pc.`date_upd` AS changed_at FROM `' . $p . Tables::PRODUCT_CHANGE . '` pc'
            . ' LEFT JOIN `' . $p . 'product_shop` ps ON ps.`id_product` = pc.`id_product` AND ps.`id_shop` = pc.`id_shop`'
            . ' WHERE pc.`id_shop` = ' . $shop . ' AND ps.`id_product` IS NULL'
            . ') t WHERE ' . $paging->where('t.`changed_at`', 't.`id_product`')
            . ' ORDER BY t.`changed_at` ASC, t.`id_product` ASC LIMIT ' . ($paging->limit + 1),
            true,
            false
        );
        list($page, $next) = $paging->page(is_array($rows) ? $rows : [], 'changed_at', 'id_product');
        $data = [];
        foreach ($page as $row) {
            $data[] = $this->product((int) $row['id_product'], (string) $row['changed_at']);
        }

        return ['data' => $data, 'next_cursor' => $next];
    }

    /** @return array<string, mixed> */
    public function one(int $idProduct): array
    {
        // The same change date as the listing: the later of the product's and its last stock change
        $changed = \Db::getInstance()->getValue(
            'SELECT GREATEST(ps.`date_upd`, COALESCE(pc.`date_upd`, ps.`date_upd`)) FROM `' . _DB_PREFIX_ . 'product_shop` ps'
            . ' LEFT JOIN `' . _DB_PREFIX_ . Tables::PRODUCT_CHANGE . '` pc ON pc.`id_product` = ps.`id_product` AND pc.`id_shop` = ps.`id_shop`'
            . ' WHERE ps.`id_product` = ' . (int) $idProduct . ' AND ps.`id_shop` = ' . (int) $this->idShop,
            false
        );

        return $this->product($idProduct, is_string($changed) ? $changed : '');
    }

    /** @return array<string, mixed> */
    private function product(int $idProduct, string $changedAt): array
    {
        $product = new \Product($idProduct, false, null, $this->idShop);
        if (!\Validate::isLoadedObject($product) || !$this->inShop($idProduct)) {
            return ['id' => (string) $idProduct, 'deleted' => true, 'updated_at' => Dates::toIso($changedAt, $this->timezone)];
        }
        $category = Catalog::deepestCategory($idProduct, $this->idShop);
        $cover = \Product::getCover($idProduct);
        $data = [
            'id' => (string) $idProduct,
            'deleted' => false,
            'updated_at' => Dates::toIso($changedAt, $this->timezone),
            // A product shoppers cannot buy (Available for order off, or the shop in catalog mode) is not advertised
            'published' => (bool) $product->active && in_array($product->visibility, ['both', 'catalog', 'search'], true)
                && (bool) $product->available_for_order && !\Configuration::get('PS_CATALOG_MODE', null, null, $this->idShop),
            'visibility' => (string) $product->visibility,
            'available_for_order' => (bool) $product->available_for_order,
            'reference' => (string) $product->reference,
            'ean13' => (string) $product->ean13,
            'brand' => (int) $product->id_manufacturer > 0 ? (string) \Manufacturer::getNameById((int) $product->id_manufacturer) : null,
            'category_id' => $category !== null ? (string) $category : null,
            'category_ids' => array_map('strval', \Product::getProductCategories($idProduct)),
            'localizations' => [],
            'combinations' => [],
        ];
        $simple = $this->offer($idProduct, 0);
        foreach ($this->languages as $language) {
            $idLang = $language['id_lang'];
            $data['localizations'][$language['iso_code']] = [
                'name' => self::lang($product->name, $idLang),
                'description' => self::plainText(self::lang($product->description, $idLang)) ?: self::plainText(self::lang($product->description_short, $idLang)),
                'link' => $this->link->getProductLink($product, null, null, null, $idLang, $this->idShop),
                'image' => $cover ? $this->image($product, (int) $cover['id_image'], $idLang) : null,
                'category' => $category !== null ? Catalog::categoryPath($category, $idLang, $this->idShop) : [],
            ];
        }
        $combinations = $this->combinations($idProduct);
        if ($combinations === []) {
            $data += ['product_id' => Events::productId($idProduct)] + $simple;

            return $data;
        }
        foreach ($combinations as $idAttribute => $attributes) {
            $images = $this->combinationImage($idAttribute) ?: ($cover ? (int) $cover['id_image'] : 0);
            $combination = ['product_id' => Events::productId($idProduct, $idAttribute), 'combination_id' => (string) $idAttribute]
                + $this->offer($idProduct, $idAttribute)
                + ['localizations' => []];
            foreach ($this->languages as $language) {
                $idLang = $language['id_lang'];
                $combination['localizations'][$language['iso_code']] = [
                    'link' => $this->link->getProductLink($product, null, null, null, $idLang, $this->idShop, $idAttribute),
                    'image' => $images ? $this->image($product, $images, $idLang) : null,
                    'attributes' => isset($attributes[$idLang]) ? $attributes[$idLang] : [],
                ];
            }
            $data['combinations'][] = $combination;
        }

        return $data;
    }

    /**
     * Price, stock and whether it can be ordered when out of stock, of the product or a combination.
     *
     * @return array{price: ?string, quantity: int, in_stock: bool, sku: string}
     */
    private function offer(int $idProduct, int $idAttribute): array
    {
        $quantity = (int) \StockAvailable::getQuantityAvailableByProduct($idProduct, $idAttribute ?: null, $this->idShop);
        $price = Catalog::shownPrice($idProduct, $idAttribute);
        $sku = $idAttribute > 0
            ? (string) \Db::getInstance()->getValue('SELECT `reference` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product_attribute` = ' . (int) $idAttribute)
            : (string) \Db::getInstance()->getValue('SELECT `reference` FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $idProduct);

        return [
            'price' => $price !== null ? Paging::money($price) : null,
            'quantity' => $quantity,
            'in_stock' => $quantity > 0 || \Product::isAvailableWhenOutOfStock(\StockAvailable::outOfStock($idProduct, $this->idShop)),
            'sku' => $sku,
        ];
    }

    /**
     * Combinations of the product in this shop: id → language → [{name, value}].
     *
     * @return array<int, array<int, list<array{name: string, value: string}>>>
     */
    private function combinations(int $idProduct): array
    {
        $p = _DB_PREFIX_;
        $ids = [];
        foreach ($this->languages as $language) {
            $ids[] = (int) $language['id_lang'];
        }
        $rows = \Db::getInstance()->executeS(
            'SELECT pas.`id_product_attribute`, agl.`id_lang`, agl.`public_name`, al.`name`'
            . ' FROM `' . $p . 'product_attribute_shop` pas'
            . ' LEFT JOIN `' . $p . 'product_attribute_combination` pac ON pac.`id_product_attribute` = pas.`id_product_attribute`'
            . ' LEFT JOIN `' . $p . 'attribute` a ON a.`id_attribute` = pac.`id_attribute`'
            . ' LEFT JOIN `' . $p . 'attribute_group_lang` agl ON agl.`id_attribute_group` = a.`id_attribute_group`'
            . ($ids ? ' AND agl.`id_lang` IN (' . implode(',', $ids) . ')' : '')
            . ' LEFT JOIN `' . $p . 'attribute_lang` al ON al.`id_attribute` = a.`id_attribute` AND al.`id_lang` = agl.`id_lang`'
            . ' LEFT JOIN `' . $p . 'attribute_group` ag ON ag.`id_attribute_group` = a.`id_attribute_group`'
            . ' WHERE pas.`id_product` = ' . (int) $idProduct . ' AND pas.`id_shop` = ' . (int) $this->idShop
            . ' ORDER BY pas.`id_product_attribute` ASC, ag.`position` ASC',
            true,
            false
        );
        $combinations = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['id_product_attribute'];
            if (!isset($combinations[$id])) {
                $combinations[$id] = [];
            }
            if ($row['id_lang'] !== null) {
                $combinations[$id][(int) $row['id_lang']][] = ['name' => (string) $row['public_name'], 'value' => (string) $row['name']];
            }
        }

        return $combinations;
    }

    /** The first image of a combination; 0 if it has none (then the product's cover). */
    private function combinationImage(int $idAttribute): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT pai.`id_image` FROM `' . _DB_PREFIX_ . 'product_attribute_image` pai'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'image` i ON i.`id_image` = pai.`id_image`'
            . ' WHERE pai.`id_product_attribute` = ' . (int) $idAttribute . ' ORDER BY i.`position` ASC'
        );
    }

    private function image(\Product $product, int $idImage, int $idLang): ?string
    {
        if ($idImage <= 0) {
            return null;
        }
        $rewrite = self::lang($product->link_rewrite, $idLang);

        return (string) $this->link->getImageLink($rewrite !== '' ? $rewrite : 'product', (string) $idImage, $this->imageType);
    }

    private function inShop(int $idProduct): bool
    {
        return (bool) \Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'product_shop` WHERE `id_product` = ' . (int) $idProduct . ' AND `id_shop` = ' . (int) $this->idShop,
            false
        );
    }

    /** The shop's large product image type ("large_default" in Classic and Hummingbird). */
    private static function imageType(): string
    {
        try {
            $name = (string) \ImageType::getFormattedName('large');
        } catch (\Throwable $e) {
            $name = '';
        }

        return $name !== '' ? $name : 'large_default';
    }

    /**
     * @param mixed $field a multilingual field (id_lang → text) or a text
     */
    private static function lang($field, int $idLang): string
    {
        if (is_array($field)) {
            return isset($field[$idLang]) ? trim((string) $field[$idLang]) : '';
        }

        return is_scalar($field) ? trim((string) $field) : '';
    }

    /** Text without HTML: tags removed, entities decoded, spaces collapsed. */
    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>'], [' <br', ' </p>', ' </li>'], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
