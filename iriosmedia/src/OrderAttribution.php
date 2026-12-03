<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * IRIOS Media attribution of the orders (PRI-9): the shopper's answer when they placed it and, only with consent, the
 * IRIOS browser id (irs1P cookie). Kept in the module's own table (DAT-6), one row per order, deleted with it. The
 * module never sends the purchase: the IRIOS Media sync service reads it from the sync API and sends it once.
 */
class OrderAttribution
{
    public static function save(int $idOrder, bool $consent, ?string $browserId): void
    {
        \Db::getInstance()->insert(Tables::ORDER, [
            'id_order' => (int) $idOrder,
            'consent' => $consent ? 1 : 0,
            'browser_id' => $consent && $browserId !== null ? pSQL($browserId) : null,
            'date_add' => Dates::now(Dates::shopTimezone()),
        ], true, true, \Db::REPLACE);
    }

    public static function delete(int $idOrder): void
    {
        \Db::getInstance()->delete(Tables::ORDER, '`id_order` = ' . (int) $idOrder);
    }
}
