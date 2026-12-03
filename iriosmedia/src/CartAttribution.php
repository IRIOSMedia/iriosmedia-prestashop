<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * The shopper's answer and IRIOS browser id, noted on their cart while they shop (visitor context, checkout pages).
 * When the order is placed in the shopper's own request, its attribution is read from their cookies; when a payment
 * module creates it from the payment provider's request (a notification without the shopper's cookies), it is read
 * from here. Rows of carts that were not ordered go after 30 days.
 */
class CartAttribution
{
    const RETENTION_DAYS = 30;

    /** Notes the answer of the cart's shopper; only a change is written. */
    public static function note(int $idCart, bool $consent, ?string $browserId): void
    {
        if ($idCart <= 0) {
            return;
        }
        $browserId = $consent ? $browserId : null;
        $row = self::read($idCart);
        if ($row !== null && $row['consent'] === $consent && $row['browser_id'] === $browserId) {
            return;
        }
        $db = \Db::getInstance();
        $db->insert(Tables::CART, [
            'id_cart' => (int) $idCart,
            'consent' => $consent ? 1 : 0,
            'browser_id' => $browserId !== null ? pSQL($browserId) : null,
            'date_upd' => Dates::now(Dates::shopTimezone()),
        ], true, true, \Db::REPLACE);
        if (mt_rand(1, 100) === 1) {
            $before = (new \DateTimeImmutable(Dates::now(Dates::shopTimezone())))
                ->modify('-' . self::RETENTION_DAYS . ' days')->format('Y-m-d H:i:s');
            $db->delete(Tables::CART, '`date_upd` < \'' . pSQL($before) . '\'');
        }
    }

    /** @return array{consent: bool, browser_id: ?string}|null */
    public static function read(int $idCart): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT `consent`, `browser_id` FROM `' . _DB_PREFIX_ . Tables::CART . '` WHERE `id_cart` = ' . (int) $idCart,
            false
        );
        if (!is_array($row)) {
            return null;
        }

        return [
            'consent' => (bool) $row['consent'],
            'browser_id' => $row['browser_id'] !== null && $row['browser_id'] !== '' ? (string) $row['browser_id'] : null,
        ];
    }
}
