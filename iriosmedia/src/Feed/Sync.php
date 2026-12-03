<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Feed;

use IriosMedia\PrestaShop\Catalog;
use IriosMedia\PrestaShop\Dates;
use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\StockNotice;

/**
 * What the sync service needs to know about the shop and the module: where the stock notices go and the secret that
 * signs them (DAT-8, SEG-1), the shop's languages (CAT-10), whether its prices include tax (IMP-1), its currency and
 * time zone, and the module's version. Also the category tree (CTG-1, CTG-2).
 */
class Sync
{
    /** @return array<string, mixed> */
    public static function info(int $idShop, Settings $settings, string $moduleVersion): array
    {
        $currency = \Currency::getDefaultCurrency();

        return StockNotice::sync($settings) + [
            'module_version' => $moduleVersion,
            'platform_version' => _PS_VERSION_,
            'store_id' => $settings->view()['storeId'],
            'languages' => self::languages($idShop),
            'default_language' => (string) \Language::getIsoById((int) \Configuration::get('PS_LANG_DEFAULT', null, null, $idShop)),
            'prices_include_tax' => Catalog::pricesWithTax(),
            'currency' => $currency ? (string) $currency->iso_code : null,
            'timezone' => Dates::shopTimezone(),
        ];
    }

    /**
     * Active languages of the shop.
     *
     * @return list<array{id_lang: int, iso_code: string, locale: string}>
     */
    public static function languages(int $idShop): array
    {
        $languages = [];
        foreach (\Language::getLanguages(true, $idShop) as $language) {
            $languages[] = [
                'id_lang' => (int) $language['id_lang'],
                'iso_code' => strtolower((string) $language['iso_code']),
                'locale' => isset($language['locale']) ? (string) $language['locale'] : (string) $language['language_code'],
            ];
        }

        return $languages;
    }

    /**
     * Every category of the shop below its root ("Home"), parents first: id, parent (null for a top-level one),
     * depth (1 = top level), whether it is active, and its name and path of names in each language.
     *
     * @return array{data: list<array<string, mixed>>}
     */
    public static function categories(int $idShop): array
    {
        $p = _DB_PREFIX_;
        $rootDepth = Catalog::rootDepth($idShop);
        $languages = self::languages($idShop);
        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, c.`active`, c.`nleft`'
            . ' FROM `' . $p . 'category` c'
            . ' INNER JOIN `' . $p . 'category_shop` cs ON cs.`id_category` = c.`id_category` AND cs.`id_shop` = ' . (int) $idShop
            . ' WHERE c.`level_depth` > ' . (int) $rootDepth
            . ' ORDER BY c.`level_depth` ASC, c.`nleft` ASC',
            true,
            false
        );
        $data = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $localizations = [];
            foreach ($languages as $language) {
                $path = Catalog::categoryPath((int) $row['id_category'], $language['id_lang'], $idShop);
                $localizations[$language['iso_code']] = [
                    'name' => $path !== [] ? (string) end($path) : '',
                    'path' => $path,
                ];
            }
            $depth = (int) $row['level_depth'] - $rootDepth;
            $data[] = [
                'id' => (string) $row['id_category'],
                'parent_id' => $depth > 1 ? (string) $row['id_parent'] : null,
                'depth' => $depth,
                'active' => (bool) $row['active'],
                'localizations' => $localizations,
            ];
        }

        return ['data' => $data];
    }
}
