<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * The module's own tables. PrestaShop's tables are never altered (DAT-6): the IRIOS Media data of an order, a
 * customer or a product lives here, keyed by its id, and goes with it when it is deleted. Dates in the shop's time
 * zone, like PrestaShop's (Dates).
 */
class Tables
{
    /** Order attribution: consent and, only with it, the IRIOS browser id (PRI-9) */
    const ORDER = 'iriosmedia_order';

    /** Last answer of each registered customer (CON-1, CON-2) */
    const CUSTOMER = 'iriosmedia_customer';

    /**
     * The shopper's answer and IRIOS browser id by cart, noted while they shop: some payment modules create the order
     * from the payment provider's own request, which does not carry the shopper's cookies
     */
    const CART = 'iriosmedia_cart';

    /** Consent withdrawals, a mailbox for the sync service (RET-2, RET-4) */
    const REVOCATION = 'iriosmedia_revocation';

    /** Cart events computed on the server, until the browser sends them (EVE-5) */
    const PENDING_EVENT = 'iriosmedia_pending_event';

    /** Last stock change of each product, so that the sync API lists it as changed */
    const PRODUCT_CHANGE = 'iriosmedia_product_change';

    /** @return list<string> CREATE TABLE statements */
    public static function create(): array
    {
        $engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';
        $p = _DB_PREFIX_;
        $tail = ' ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci';

        return [
            'CREATE TABLE IF NOT EXISTS `' . $p . self::ORDER . '` (
                `id_order` INT(10) UNSIGNED NOT NULL,
                `consent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                `browser_id` VARCHAR(36) NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_order`)
            )' . $tail,
            'CREATE TABLE IF NOT EXISTS `' . $p . self::CART . '` (
                `id_cart` INT(10) UNSIGNED NOT NULL,
                `consent` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                `browser_id` VARCHAR(36) NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_cart`),
                KEY `date_upd` (`date_upd`)
            )' . $tail,
            'CREATE TABLE IF NOT EXISTS `' . $p . self::CUSTOMER . '` (
                `id_customer` INT(10) UNSIGNED NOT NULL,
                `consent` TINYINT(1) UNSIGNED NOT NULL,
                `source` VARCHAR(16) NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_customer`),
                KEY `date_upd` (`date_upd`)
            )' . $tail,
            'CREATE TABLE IF NOT EXISTS `' . $p . self::REVOCATION . '` (
                `id_revocation` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_shop` INT(10) UNSIGNED NOT NULL,
                `id_customer` INT(10) UNSIGNED NULL,
                `crm` VARCHAR(32) NULL,
                `email_sha256` CHAR(64) NULL,
                `phone_sha256` CHAR(64) NULL,
                `browser_id` VARCHAR(36) NULL,
                `revoked_at` DATETIME NOT NULL,
                `last_requested_at` DATETIME NOT NULL,
                PRIMARY KEY (`id_revocation`),
                KEY `revoked_at` (`id_shop`, `revoked_at`),
                KEY `last_requested_at` (`last_requested_at`)
            )' . $tail,
            'CREATE TABLE IF NOT EXISTS `' . $p . self::PENDING_EVENT . '` (
                `id_pending_event` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_cart` INT(10) UNSIGNED NOT NULL,
                `event_key` VARCHAR(32) NOT NULL,
                `payload` TEXT NOT NULL,
                `date_add` DATETIME NOT NULL,
                PRIMARY KEY (`id_pending_event`),
                KEY `id_cart` (`id_cart`),
                KEY `date_add` (`date_add`)
            )' . $tail,
            'CREATE TABLE IF NOT EXISTS `' . $p . self::PRODUCT_CHANGE . '` (
                `id_product` INT(10) UNSIGNED NOT NULL,
                `id_shop` INT(10) UNSIGNED NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_product`, `id_shop`),
                KEY `date_upd` (`id_shop`, `date_upd`)
            )' . $tail,
        ];
    }

    /** @return list<string> DROP TABLE statements */
    public static function drop(): array
    {
        $statements = [];
        foreach ([self::ORDER, self::CART, self::CUSTOMER, self::REVOCATION, self::PENDING_EVENT, self::PRODUCT_CHANGE] as $table) {
            $statements[] = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`';
        }

        return $statements;
    }
}
