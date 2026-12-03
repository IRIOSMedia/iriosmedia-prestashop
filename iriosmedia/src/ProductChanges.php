<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * PrestaShop does not change a product's date_upd when only its stock changes (an order, a stock movement in the back
 * office), so the module notes the date of each stock change here (hook actionUpdateQuantity): the sync API lists a
 * product as changed from the later of the two, and the sync service sends its new stock at the next periodic read.
 * Also noted when a product is deleted, so that it is listed and removed from IRIOS Media.
 */
class ProductChanges
{
    /**
     * @param int $idShop the shop of the change; 0 for all shops (stock shared by a group, a deleted product)
     */
    public static function touch(int $idProduct, int $idShop): void
    {
        if ($idProduct <= 0) {
            return;
        }
        $shops = $idShop > 0 ? [$idShop] : array_map('intval', \Shop::getShops(false, null, true));
        $now = Dates::now(Dates::shopTimezone());
        $rows = [];
        foreach ($shops as $shop) {
            $rows[] = ['id_product' => (int) $idProduct, 'id_shop' => (int) $shop, 'date_upd' => $now];
        }
        if ($rows !== []) {
            \Db::getInstance()->insert(Tables::PRODUCT_CHANGE, $rows, false, true, \Db::REPLACE);
        }
    }
}
