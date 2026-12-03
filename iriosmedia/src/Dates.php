<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * PrestaShop keeps its dates (orders, customers, products) in the shop's time zone (Configuration PS_TIMEZONE), not in
 * UTC. The module's own tables do the same, so that they can be compared with PrestaShop's. The sync API speaks UTC
 * (ISO 8601 with Z): these convert between the two. Pure, so it can be tested.
 */
class Dates
{
    /** A database date of the shop as ISO 8601 in UTC; null if empty or not a date. */
    public static function toIso(?string $date, string $timezone): ?string
    {
        if ($date === null || $date === '' || strpos($date, '0000-00-00') === 0) {
            return null;
        }
        try {
            $value = new \DateTimeImmutable($date, self::zone($timezone));
        } catch (\Exception $e) {
            return null;
        }

        return $value->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * An ISO 8601 date as a database date of the shop; null if it is not a date.
     */
    public static function fromIso(string $iso, string $timezone): ?string
    {
        try {
            $value = new \DateTimeImmutable($iso);
        } catch (\Exception $e) {
            return null;
        }

        return $value->setTimezone(self::zone($timezone))->format('Y-m-d H:i:s');
    }

    /** Now, as a database date of the shop. */
    public static function now(string $timezone): string
    {
        return (new \DateTimeImmutable('now', self::zone($timezone)))->format('Y-m-d H:i:s');
    }

    /** The shop's time zone, as PrestaShop sets it for PHP. */
    public static function shopTimezone(): string
    {
        $zone = (string) \Configuration::get('PS_TIMEZONE');

        return $zone !== '' ? $zone : date_default_timezone_get();
    }

    private static function zone(string $timezone): \DateTimeZone
    {
        try {
            return new \DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        } catch (\Exception $e) {
            return new \DateTimeZone('UTC');
        }
    }
}
