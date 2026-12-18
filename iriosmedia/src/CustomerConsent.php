<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * The last answer of each registered customer about IRIOS Media consent (CON-1, CON-2), in the module's own table. It
 * decides whether the customer is sent to IRIOS Media (the sync API's customers):
 *
 * - yes when the visitor context is read with consent for the logged-in customer;
 * - no when the customer withdraws consent (Revocations);
 * - the answer of each order they place. An order without consent after a "yes" is a withdrawal (RET-3): the customer
 *   was sent to IRIOS Media and is erased there (OrderTracker).
 *
 * A customer without a row counts with the consent of their most recent order. Only a change is written, with its
 * date, so that the sync API lists the customer as changed.
 */
class CustomerConsent
{
    const SOURCE_STOREFRONT = 'storefront';
    const SOURCE_ORDER = 'order';
    const SOURCE_REVOCATION = 'revocation';

    /** The customer's last answer, or null if there is none yet. */
    public static function answer(int $idCustomer): ?bool
    {
        $value = \Db::getInstance()->getValue(
            'SELECT `consent` FROM `' . _DB_PREFIX_ . Tables::CUSTOMER . '` WHERE `id_customer` = ' . (int) $idCustomer
        );

        return $value === false || $value === null ? null : (bool) $value;
    }

    /**
     * Whether the customer counts as consenting: their last answer is yes or, with none yet, their most recent order
     * was placed with consent. The same rule as the sync API's customers, so it says whether they are sent to IRIOS
     * Media.
     */
    public static function given(int $idCustomer): bool
    {
        $answer = self::answer($idCustomer);
        if ($answer !== null) {
            return $answer;
        }
        $p = _DB_PREFIX_;
        $consent = \Db::getInstance()->getValue(
            'SELECT io.`consent` FROM `' . $p . 'orders` o'
            . ' INNER JOIN `' . $p . Tables::ORDER . '` io ON io.`id_order` = o.`id_order`'
            . ' WHERE o.`id_customer` = ' . (int) $idCustomer
            . ' ORDER BY o.`date_add` DESC, o.`id_order` DESC'
        );

        return $consent !== false && $consent !== null && (bool) $consent;
    }

    /** Whether the customer's last answer is a "no" given by withdrawing consent (not by an order without consent). */
    public static function withdrawn(int $idCustomer): bool
    {
        $row = \Db::getInstance()->getRow(
            'SELECT `consent`, `source` FROM `' . _DB_PREFIX_ . Tables::CUSTOMER . '` WHERE `id_customer` = '
            . (int) $idCustomer
        );

        return is_array($row) && !(bool) $row['consent'] && $row['source'] === self::SOURCE_REVOCATION;
    }

    /** Keeps the customer's answer; nothing is written when it is the one already kept. */
    public static function remember(int $idCustomer, bool $consent, string $source): void
    {
        if ($idCustomer <= 0 || self::answer($idCustomer) === $consent) {
            return;
        }
        \Db::getInstance()->insert(Tables::CUSTOMER, [
            'id_customer' => (int) $idCustomer,
            'consent' => $consent ? 1 : 0,
            'source' => pSQL($source),
            'date_upd' => Dates::now(Dates::shopTimezone()),
        ], false, true, \Db::REPLACE);
    }
}
