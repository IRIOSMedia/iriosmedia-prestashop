<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Feed;

use IriosMedia\PrestaShop\CustomerUids;
use IriosMedia\PrestaShop\Dates;
use IriosMedia\PrestaShop\Identity;
use IriosMedia\PrestaShop\Revocations;
use IriosMedia\PrestaShop\Tables;

/**
 * Registered customers whose last answer is yes (USU-1, CON-3), with their hashed uids and traits (country, region,
 * postcode, sign-up date). A customer with no answer of their own counts with the consent of their most recent order.
 * When the answer turns yes the customer counts as changed, so the incremental read picks them up even without any
 * order. Also the consent withdrawals (RET-2), oldest first.
 */
class Customers
{
    /** @var int */
    private $idShop;

    /** @var string */
    private $timezone;

    public function __construct(int $idShop, string $timezone)
    {
        $this->idShop = $idShop;
        $this->timezone = $timezone;
    }

    /** @return array{data: list<array<string, mixed>>, next_cursor: ?string} */
    public function page(Paging $paging): array
    {
        $p = _DB_PREFIX_;
        $changed = 'GREATEST(c.`date_upd`, COALESCE(ic.`date_upd`, c.`date_upd`))';
        $lastOrderConsent = 'SELECT lio.`consent` FROM `' . $p . 'orders` lo'
            . ' INNER JOIN `' . $p . Tables::ORDER . '` lio ON lio.`id_order` = lo.`id_order`'
            . ' WHERE lo.`id_customer` = c.`id_customer` ORDER BY lo.`date_add` DESC, lo.`id_order` DESC LIMIT 1';
        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_customer`, c.`email`, c.`date_add`, ' . $changed . ' AS changed_at'
            . ' FROM `' . $p . 'customer` c'
            . ' LEFT JOIN `' . $p . Tables::CUSTOMER . '` ic ON ic.`id_customer` = c.`id_customer`'
            . ' WHERE c.`id_shop` = ' . (int) $this->idShop . ' AND c.`is_guest` = 0 AND c.`deleted` = 0'
            // The customer's last answer is yes; no order needed
            . ' AND COALESCE(ic.`consent`, (' . $lastOrderConsent . ')) = 1'
            . ' AND ' . $paging->where($changed, 'c.`id_customer`')
            . ' ORDER BY changed_at ASC, c.`id_customer` ASC LIMIT ' . ($paging->limit + 1),
            true,
            false
        );
        list($page, $next) = $paging->page(is_array($rows) ? $rows : [], 'changed_at', 'id_customer');
        $data = [];
        foreach ($page as $row) {
            $address = CustomerUids::address((int) $row['id_customer']);
            $data[] = [
                'id' => (string) $row['id_customer'],
                'created_at' => Dates::toIso((string) $row['date_add'], $this->timezone),
                'updated_at' => Dates::toIso((string) $row['changed_at'], $this->timezone),
                'uids' => (object) Identity::keyed(Identity::uids(
                    (int) $row['id_customer'],
                    (string) $row['email'],
                    CustomerUids::phone($address)
                )),
                'address' => CustomerUids::traits($address),
            ];
        }

        return ['data' => $data, 'next_cursor' => $next];
    }

    /** @return array{data: list<array<string, mixed>>, next_cursor: ?string} */
    public function revocations(Paging $paging): array
    {
        Revocations::purge(); // RET-4: PrestaShop has no cron; the mailbox is cleaned when it is read
        $rows = \Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . Tables::REVOCATION . '` r'
            . ' WHERE r.`id_shop` = ' . (int) $this->idShop . ' AND ' . $paging->where('r.`revoked_at`', 'r.`id_revocation`')
            . ' ORDER BY r.`revoked_at` ASC, r.`id_revocation` ASC LIMIT ' . ($paging->limit + 1),
            true,
            false
        );
        list($page, $next) = $paging->page(is_array($rows) ? $rows : [], 'revoked_at', 'id_revocation');
        $data = [];
        foreach ($page as $row) {
            $data[] = [
                'id' => (string) $row['id_revocation'],
                'revoked_at' => Dates::toIso((string) $row['revoked_at'], $this->timezone),
                'uids' => (object) Revocations::uidsOf($row),
            ];
        }

        return ['data' => $data, 'next_cursor' => $next];
    }
}
