<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Consent withdrawals (RET-2), in the module's own table, for the IRIOS Media sync service to erase the shopper in
 * IRIOS Media (the sync API's revocations). Only hashed uids and the IRIOS browser id are kept, never an email or a
 * phone in the clear.
 *
 * A withdrawal of a logged-in customer also makes "no" their last answer (CustomerConsent). The same withdrawal sent
 * again, with no consent given in between, is recorded once (RET-3).
 *
 * The table is a mailbox for the sync service, which reads it every few minutes, not an archive: rows older than 90
 * days are deleted (RET-4) when the sync service reads it, since PrestaShop has no cron of its own. A row's age counts
 * from the last time the storefront sent that withdrawal: a repeat refreshes it instead of adding a row.
 */
class Revocations
{
    /** Days a revocation row is kept after the storefront last sent it */
    const RETENTION_DAYS = 90;

    /**
     * @param array<string, string> $uids keyed as the sync API serves them (Identity::keyed), without browser_id
     *
     * @return bool whether a new revocation was recorded
     */
    public static function record(int $idShop, ?int $idCustomer, array $uids, ?string $browserId): bool
    {
        $idCustomer = $idCustomer ?: null;
        if ($idCustomer === null && $browserId === null) {
            return false; // nobody to erase
        }
        $answeredNo = $idCustomer !== null && CustomerConsent::answer($idCustomer) === false;
        // The customer's erasure was already asked for when they withdrew: saying no again asks for nothing new about
        // them (RET-3). It happens when another tab that still had the old consent learns of the "no": its request has
        // no browser id any more, the first one cleared the cookie
        $customerErased = $idCustomer !== null && CustomerConsent::withdrawn($idCustomer);
        if ($idCustomer !== null) {
            CustomerConsent::remember($idCustomer, false, CustomerConsent::SOURCE_REVOCATION);
        }
        $now = Dates::now(Dates::shopTimezone());
        // A new consent gives a new browser id (the old cookie is cleared) and makes the customer's answer "yes" again
        if ($idCustomer === null || $answeredNo) {
            $recorded = self::recorded($idShop, $idCustomer, $browserId, $customerErased && $browserId === null);
            if ($recorded !== null) {
                \Db::getInstance()->update(
                    Tables::REVOCATION,
                    ['last_requested_at' => $now],
                    '`id_revocation` = ' . (int) $recorded
                );

                return false;
            }
        }
        if ($customerErased) {
            if ($browserId === null) {
                return false; // nothing left to erase
            }
            $uids = []; // only the browser: a cookie set after the customer's withdrawal
        }
        $row = [
            'id_shop' => (int) $idShop,
            'id_customer' => $idCustomer,
            'browser_id' => $browserId !== null ? pSQL($browserId) : null,
            'revoked_at' => $now,
            'last_requested_at' => $now,
        ];
        foreach (['crm', 'email_sha256', 'phone_sha256'] as $key) {
            $row[$key] = isset($uids[$key]) ? pSQL($uids[$key]) : null;
        }

        return (bool) \Db::getInstance()->insert(Tables::REVOCATION, $row, true);
    }

    /**
     * Deletes the rows the storefront has not sent for RETENTION_DAYS. The sync service read them long before.
     */
    public static function purge(): void
    {
        $before = (new \DateTimeImmutable(Dates::now(Dates::shopTimezone())))
            ->modify('-' . self::RETENTION_DAYS . ' days')
            ->format('Y-m-d H:i:s');
        \Db::getInstance()->delete(Tables::REVOCATION, '`last_requested_at` < \'' . pSQL($before) . '\'');
    }

    /**
     * The uids of a revocation row, only the ones it has: {crm?, email_sha256?, phone_sha256?, browser_id?}.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, string>
     */
    public static function uidsOf(array $row): array
    {
        $uids = [];
        foreach (['crm', 'email_sha256', 'phone_sha256', 'browser_id'] as $key) {
            if (isset($row[$key]) && $row[$key] !== '') {
                $uids[$key] = (string) $row[$key];
            }
        }

        return $uids;
    }

    /** The id of the same withdrawal already recorded (anyBrowser: the customer's, whatever its browser), or null. */
    private static function recorded(int $idShop, ?int $idCustomer, ?string $browserId, bool $anyBrowser = false): ?int
    {
        $browser = $browserId === null ? '`browser_id` IS NULL' : '`browser_id` = \'' . pSQL($browserId) . '\'';
        $id = \Db::getInstance()->getValue(
            'SELECT `id_revocation` FROM `' . _DB_PREFIX_ . Tables::REVOCATION . '`'
            . ' WHERE `id_shop` = ' . (int) $idShop
            . ' AND ' . ($idCustomer === null ? '`id_customer` IS NULL' : '`id_customer` = ' . (int) $idCustomer)
            . ($anyBrowser ? '' : ' AND ' . $browser)
            . ' ORDER BY `id_revocation` DESC'
        );

        return $id === false || $id === null ? null : (int) $id;
    }
}
