<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Cart events of the visitor computed on the server (add, remove, quantity change, cart view), kept until the browser
 * sends them (EVE-5): they reach it through the visitor context (front controller "context"), which the storefront
 * reads on every page and after every cart change. Kept by cart, in the module's own table: PrestaShop's cookie is
 * too small for them. Each event has a key so that the browser sends it once even if the context is read more than
 * once; the last 20 of the cart, for one hour. Only with consent (the hooks check it).
 */
class PendingEvents
{
    const MAX = 20;

    const TTL_SECONDS = 3600;

    public static function add(int $idCart, ?array $event): void
    {
        if ($idCart <= 0 || !$event) {
            return;
        }
        $db = \Db::getInstance();
        $db->insert(Tables::PENDING_EVENT, [
            'id_cart' => (int) $idCart,
            'event_key' => bin2hex(random_bytes(8)),
            'payload' => pSQL(Http\Json::encode($event), true),
            'date_add' => Dates::now(Dates::shopTimezone()),
        ]);
        // Only the last MAX of the cart, and nothing older than the TTL in any cart
        $keep = $db->getValue(
            'SELECT `id_pending_event` FROM `' . _DB_PREFIX_ . Tables::PENDING_EVENT . '`'
            . ' WHERE `id_cart` = ' . (int) $idCart . ' ORDER BY `id_pending_event` DESC LIMIT ' . (self::MAX - 1) . ', 1'
        );
        if ($keep) {
            $db->delete(Tables::PENDING_EVENT, '`id_cart` = ' . (int) $idCart . ' AND `id_pending_event` < ' . (int) $keep);
        }
        $db->delete(Tables::PENDING_EVENT, '`date_add` < \'' . pSQL(self::oldest()) . '\'');
    }

    /**
     * For the visitor context: [{key, …event}], oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function forBrowser(int $idCart): array
    {
        if ($idCart <= 0) {
            return [];
        }
        $rows = \Db::getInstance()->executeS(
            'SELECT `event_key`, `payload` FROM `' . _DB_PREFIX_ . Tables::PENDING_EVENT . '`'
            . ' WHERE `id_cart` = ' . (int) $idCart . ' AND `date_add` >= \'' . pSQL(self::oldest()) . '\''
            . ' ORDER BY `id_pending_event` ASC'
        );
        $events = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $event = json_decode((string) $row['payload'], true);
            if (is_array($event) && isset($event['id'])) {
                $events[] = ['key' => (string) $row['event_key']] + $event;
            }
        }

        return $events;
    }

    private static function oldest(): string
    {
        return (new \DateTimeImmutable(Dates::now(Dates::shopTimezone())))
            ->modify('-' . self::TTL_SECONDS . ' seconds')
            ->format('Y-m-d H:i:s');
    }
}
