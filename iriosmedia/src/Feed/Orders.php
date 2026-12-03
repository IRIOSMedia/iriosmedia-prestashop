<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Feed;

use IriosMedia\PrestaShop\CustomerUids;
use IriosMedia\PrestaShop\Dates;
use IriosMedia\PrestaShop\Events;
use IriosMedia\PrestaShop\Identity;
use IriosMedia\PrestaShop\Sensitivity;
use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\Tables;

/**
 * Paid orders of the shop for the IRIOS Media sync service (DAT-1, COM-1): valid orders (PrestaShop marks an order
 * valid once its state counts as paid: payment accepted, processing, shipped, delivered), without the ones with a
 * sensitive product (SEN-3). The identifiers only with consent, hashed here, in the store.
 *
 * Amounts in the order's currency, split as IRIOS Media wants them (IMP-3): without tax, with all the tax in `tax`.
 * PrestaShop keeps the cart rule discounts per order, not per line: each line gets its share in proportion to its
 * amount. A free shipping rule is not a discount but a cheaper shipping: it is taken off the shipping. Gift wrapping
 * counts as shipping.
 */
class Orders
{
    /** @var int */
    private $idShop;

    /** @var string */
    private $timezone;

    /** @var Sensitivity */
    private $sensitivity;

    public function __construct(int $idShop, Settings $settings, string $timezone)
    {
        $this->idShop = $idShop;
        $this->timezone = $timezone;
        $this->sensitivity = new Sensitivity($settings);
    }

    /** @return array{data: list<array<string, mixed>>, next_cursor: ?string} */
    public function page(Paging $paging): array
    {
        $rows = \Db::getInstance()->executeS(
            $this->select() . ' AND ' . $paging->where('o.`date_upd`', 'o.`id_order`')
            . ' ORDER BY o.`date_upd` ASC, o.`id_order` ASC LIMIT ' . ($paging->limit + 1),
            true,
            false
        );
        list($page, $next) = $paging->page(is_array($rows) ? $rows : [], 'date_upd', 'id_order');
        // The cursor goes after the last order read, even if it is left out: a page may have fewer orders than the limit
        $data = [];
        foreach ($page as $row) {
            $order = $this->order($row);
            if ($order !== null) {
                $data[] = $order;
            }
        }

        return ['data' => $data, 'next_cursor' => $next];
    }

    /**
     * One paid order; null if it is not paid, not of this shop or has a sensitive product (it does not exist for IRIOS
     * Media: the sync service neither sends it nor retries).
     *
     * @return array<string, mixed>|null
     */
    public function one(int $idOrder): ?array
    {
        $row = \Db::getInstance()->getRow($this->select() . ' AND o.`id_order` = ' . (int) $idOrder, false);

        return is_array($row) ? $this->order($row) : null;
    }

    private function select(): string
    {
        $p = _DB_PREFIX_;

        return 'SELECT o.*, io.`consent` AS irios_consent, io.`browser_id` AS irios_browser_id,'
            . ' c.`email` AS customer_email, c.`is_guest` AS customer_is_guest, cu.`iso_code` AS currency_iso,'
            . ' ca.`name` AS carrier_name'
            . ' FROM `' . $p . 'orders` o'
            . ' LEFT JOIN `' . $p . Tables::ORDER . '` io ON io.`id_order` = o.`id_order`'
            . ' LEFT JOIN `' . $p . 'customer` c ON c.`id_customer` = o.`id_customer`'
            . ' LEFT JOIN `' . $p . 'currency` cu ON cu.`id_currency` = o.`id_currency`'
            . ' LEFT JOIN `' . $p . 'carrier` ca ON ca.`id_carrier` = o.`id_carrier`'
            . ' WHERE o.`id_shop` = ' . (int) $this->idShop . ' AND o.`valid` = 1';
    }

    /**
     * @param array<string, mixed> $o
     *
     * @return array<string, mixed>|null
     */
    private function order(array $o): ?array
    {
        $lines = \Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order` = ' . (int) $o['id_order']
            . ' ORDER BY `id_order_detail` ASC',
            true,
            false
        );
        $lines = is_array($lines) ? $lines : [];
        $productIds = [];
        foreach ($lines as $line) {
            $productIds[] = (int) $line['product_id'];
        }
        if ($this->sensitivity->anySensitive($productIds)) {
            return null;
        }
        $consent = (bool) $o['irios_consent'];
        $address = $consent ? new \Address((int) $o['id_address_invoice']) : null;
        $address = $address !== null && \Validate::isLoadedObject($address) ? $address : null;
        $amounts = self::amounts($o, $this->freeShipping((int) $o['id_order']));
        $items = self::items($lines, $amounts['discount_excl_tax'], (float) $o['total_products']);

        return [
            'id' => (string) $o['id_order'],
            'number' => (string) $o['reference'],
            'created_at' => Dates::toIso((string) $o['date_add'], $this->timezone),
            'updated_at' => Dates::toIso((string) $o['date_upd'], $this->timezone),
            'state' => (string) $o['current_state'],
            'consent' => $consent,
            'customer_id' => $consent && !(int) $o['customer_is_guest'] && (int) $o['id_customer'] > 0 ? (string) $o['id_customer'] : null,
            // An object even when empty (json_encode would write an empty array as [])
            'uids' => $consent ? (object) Identity::keyed(
                Identity::uids(
                    !(int) $o['customer_is_guest'] && (int) $o['id_customer'] > 0 ? (int) $o['id_customer'] : null,
                    (string) $o['customer_email'],
                    CustomerUids::phone($address)
                ),
                $o['irios_browser_id']
            ) : null,
            'address' => $consent ? CustomerUids::traits($address) : null,
            'currency' => (string) $o['currency_iso'],
            'total' => Paging::money($o['total_paid_tax_incl']),
            'tax' => Paging::money($amounts['tax']),
            'subtotal_excl_tax' => Paging::money($o['total_products']),
            'subtotal_incl_tax' => Paging::money($o['total_products_wt']),
            'shipping_excl_tax' => Paging::money($amounts['shipping_excl_tax']),
            'shipping_tax' => Paging::money($amounts['shipping_tax']),
            'discount_excl_tax' => Paging::money($amounts['discount_excl_tax']),
            'discount_incl_tax' => Paging::money($amounts['discount_incl_tax']),
            // Names as the shopper saw them at the checkout; null when the order has none (a virtual order has no carrier)
            'payment_method' => self::text($o['payment']),
            'shipping_method' => (int) $o['id_carrier'] > 0 ? self::text($o['carrier_name']) : null,
            'items' => $items,
        ];
    }

    /**
     * The order's amounts without tax: shipping (with gift wrapping) less its free shipping rules, discounts without
     * the free shipping part, and the tax of everything. total = subtotal - discount + shipping + tax.
     *
     * @param array<string, mixed> $o
     * @param array{excl: float, incl: float} $freeShipping value of the free shipping rules
     *
     * @return array{shipping_excl_tax: float, shipping_tax: float, discount_excl_tax: float, discount_incl_tax: float, tax: float}
     */
    public static function amounts(array $o, array $freeShipping): array
    {
        $shippingExcl = (float) $o['total_shipping_tax_excl'] + (float) $o['total_wrapping_tax_excl'];
        $shippingIncl = (float) $o['total_shipping_tax_incl'] + (float) $o['total_wrapping_tax_incl'];
        $freeExcl = min($freeShipping['excl'], (float) $o['total_shipping_tax_excl']);
        $freeIncl = min($freeShipping['incl'], (float) $o['total_shipping_tax_incl']);
        $shippingExcl = max(0.0, $shippingExcl - $freeExcl);
        $shippingIncl = max(0.0, $shippingIncl - $freeIncl);

        return [
            'shipping_excl_tax' => round($shippingExcl, 4),
            'shipping_tax' => round(max(0.0, $shippingIncl - $shippingExcl), 4),
            'discount_excl_tax' => round(max(0.0, (float) $o['total_discounts_tax_excl'] - $freeExcl), 4),
            'discount_incl_tax' => round(max(0.0, (float) $o['total_discounts_tax_incl'] - $freeIncl), 4),
            'tax' => round(max(0.0, (float) $o['total_paid_tax_incl'] - (float) $o['total_paid_tax_excl']), 4),
        ];
    }

    /**
     * Lines: the product or combination (its IRIOS Media id), unit prices before and after its share of the order's
     * discounts.
     *
     * @param list<array<string, mixed>> $lines order_detail rows
     *
     * @return list<array<string, mixed>>
     */
    public static function items(array $lines, float $discountExcl, float $subtotalExcl): array
    {
        $items = [];
        foreach ($lines as $line) {
            $quantity = (int) $line['product_quantity'];
            if ($quantity <= 0) {
                continue;
            }
            $rowExcl = (float) $line['total_price_tax_excl'];
            $rowIncl = (float) $line['total_price_tax_incl'];
            $share = $subtotalExcl > 0 ? $discountExcl * $rowExcl / $subtotalExcl : 0.0;
            $rate = $rowExcl > 0 ? $rowIncl / $rowExcl : 1.0;
            $combination = (int) $line['product_attribute_id'];
            $items[] = [
                'product_id' => Events::productId((int) $line['product_id'], $combination),
                'parent_id' => $combination > 0 ? (string) $line['product_id'] : null,
                'sku' => (string) $line['product_reference'],
                'quantity' => $quantity,
                'price_excl_tax' => Paging::money($line['unit_price_tax_excl']),
                'price_incl_tax' => Paging::money($line['unit_price_tax_incl']),
                'price_after_discounts_excl_tax' => Paging::money(max(0.0, $rowExcl - $share) / $quantity),
                'price_after_discounts_incl_tax' => Paging::money(max(0.0, $rowIncl - $share * $rate) / $quantity),
                'row_total_excl_tax' => Paging::money($rowExcl),
                'row_total_incl_tax' => Paging::money($rowIncl),
                'row_discount_excl_tax' => Paging::money($share),
                'row_tax' => Paging::money($rowIncl - $rowExcl),
            ];
        }

        return $items;
    }

    /** @return array{excl: float, incl: float} the order's free shipping rules */
    private function freeShipping(int $idOrder): array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT COALESCE(SUM(`value_tax_excl`), 0) AS excl, COALESCE(SUM(`value`), 0) AS incl'
            . ' FROM `' . _DB_PREFIX_ . 'order_cart_rule` WHERE `id_order` = ' . (int) $idOrder . ' AND `free_shipping` = 1'
            . (self::hasDeletedColumn() ? ' AND `deleted` = 0' : ''),
            false
        );

        return ['excl' => is_array($row) ? (float) $row['excl'] : 0.0, 'incl' => is_array($row) ? (float) $row['incl'] : 0.0];
    }

    private static function hasDeletedColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = (bool) \Db::getInstance()->executeS(
                'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'order_cart_rule` LIKE \'deleted\''
            );
        }

        return $has;
    }

    /** @param mixed $value */
    private static function text($value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
