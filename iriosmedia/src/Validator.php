<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Validation of the IRIOS Media settings, with the same rules as every IRIOS Media integration. Pure (no PrestaShop
 * classes) so it can be tested on its own. Used when saving the configuration (errors shown in the back office) and
 * when reading it (an invalid row is left out, it never breaks the storefront).
 */
class Validator
{
    const MAX_SLOTS = 50;

    const FORMAT_IMAGE = 'image';
    const FORMAT_VIDEO = 'video';

    /** IRIOS Media ad unit type of each format */
    const AD_UNIT_TYPE = ['image' => 'banner', 'video' => 'video'];

    const DEVICE_ALL = 'all';
    const DEVICE_DESKTOP = 'desktop';
    const DEVICE_MOBILE = 'mobile';
    const DEVICES = ['all', 'desktop', 'mobile'];

    /** Automatic positions of the common catalog, '' = manual only (the widget or a data-irios-display element) */
    const POSITIONS = [
        '',
        'category_before_products',
        'category_in_grid',
        'category_after_products',
        'category_sidebar',
        'product_before_description',
        'product_before_related',
    ];

    /** Name of the IRIOS Media ad unit of each automatic position (the tag it is proposed with) */
    const POSITION_AD_UNITS = [
        'category_before_products' => 'plp-top',
        'category_in_grid' => 'plp-in-grid',
        'category_after_products' => 'plp-bottom',
        'category_sidebar' => 'plp-sidebar',
        'product_before_description' => 'pdp-main',
        'product_before_related' => 'pdp-secondary',
    ];

    /**
     * Domain without scheme or path (`example.iriosmedia.online`); '' if invalid.
     *
     * @param mixed $value
     */
    public static function normalizeDomain($value): string
    {
        $domain = strtolower(trim(is_scalar($value) ? (string) $value : ''));
        $domain = (string) preg_replace('#^https?://#', '', $domain);
        $domain = rtrim($domain, '/');

        return preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain) === 1 ? $domain : '';
    }

    /**
     * @param mixed $value
     */
    public static function isPositiveInt($value): bool
    {
        return is_scalar($value) && preg_match('/^[1-9][0-9]{0,9}$/', trim((string) $value)) === 1;
    }

    /**
     * Sponsored Products slots: unique position 1…50, numeric ad unit id and its auth. Sorted by position; empty rows
     * are ignored and invalid ones dropped with their error.
     *
     * @param array<mixed> $rows [{position, ad_unit, auth}]
     *
     * @return array{slots: list<array{position:int,id:int,auth:string}>, errors: list<string>}
     */
    public static function sponsoredSlots(array $rows): array
    {
        $slots = [];
        $errors = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $position = self::text($row, 'position');
            $id = self::text($row, 'ad_unit');
            $auth = self::text($row, 'auth');
            if ($position === '' && $id === '' && $auth === '') {
                continue;
            }
            if (!self::isPositiveInt($position) || (int) $position > self::MAX_SLOTS) {
                $errors[] = sprintf('Invalid position "%s": a number from 1 to %d', $position, self::MAX_SLOTS);
            } elseif (isset($slots[(int) $position])) {
                $errors[] = sprintf('Duplicate position %d', (int) $position);
            } elseif (!self::isPositiveInt($id) || $auth === '') {
                $errors[] = sprintf('Position %d: the numeric ad unit id or its auth is missing', (int) $position);
            } else {
                $slots[(int) $position] = ['position' => (int) $position, 'id' => (int) $id, 'auth' => $auth];
            }
        }
        ksort($slots);

        return ['slots' => array_values($slots), 'errors' => $errors];
    }

    /**
     * Slots grouped by ad unit, for the auction: each ad unit requests as many ads as it has positions.
     *
     * @param list<array{position:int,id:int,auth:string}> $slots
     *
     * @return list<array{adUnit:int,auth:string,positions:list<int>}>
     */
    public static function sponsoredUnits(array $slots): array
    {
        $units = [];
        foreach ($slots as $slot) {
            if (!isset($units[$slot['id']])) {
                $units[$slot['id']] = ['adUnit' => $slot['id'], 'auth' => $slot['auth'], 'positions' => []];
            }
            $units[$slot['id']]['positions'][] = $slot['position'];
        }

        return array_values($units);
    }

    /**
     * Display placements (image or video): unique tag (a-z, 0-9, - and _, up to 40), format, device, numeric ad unit
     * id and auth, optional automatic position (common catalog). A row without a format is an image and one without a
     * device is for all devices. The category sidebar is a desktop-only spot: when saving, any other device is an
     * error; a stored row for all devices is read as desktop.
     *
     * @param array<mixed> $rows [{tag, format, device, ad_unit, auth, position}]
     * @param bool $forSave validating what is about to be saved
     *
     * @return array{display: list<array{tag:string,format:string,type:string,device:string,id:int,auth:string,
     *     position:string}>, errors: list<string>}
     */
    public static function display(array $rows, bool $forSave = false): array
    {
        $placements = [];
        $errors = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $tag = strtolower(self::text($row, 'tag'));
            $format = self::text($row, 'format');
            $format = $format !== '' ? $format : self::FORMAT_IMAGE;
            $device = self::text($row, 'device');
            $device = $device !== '' ? $device : self::DEVICE_ALL;
            $id = self::text($row, 'ad_unit');
            $auth = self::text($row, 'auth');
            $position = self::text($row, 'position');
            if ($tag === '' && $id === '' && $auth === '') {
                continue;
            }
            if (preg_match('/^[a-z0-9_-]{1,40}$/', $tag) !== 1) {
                $errors[] = sprintf('Invalid tag "%s": use lowercase letters, numbers, - or _', $tag);
            } elseif (isset($placements[$tag])) {
                $errors[] = sprintf('Duplicate tag "%s"', $tag);
            } elseif (!isset(self::AD_UNIT_TYPE[$format])) {
                $errors[] = sprintf('Placement "%s": unknown format "%s"', $tag, $format);
            } elseif (!in_array($device, self::DEVICES, true)) {
                $errors[] = sprintf('Placement "%s": unknown device "%s"', $tag, $device);
            } elseif (!self::isPositiveInt($id) || $auth === '') {
                $errors[] = sprintf('Placement "%s": the numeric ad unit id or its auth is missing', $tag);
            } elseif (!in_array($position, self::POSITIONS, true)) {
                $errors[] = sprintf('Placement "%s": unknown position "%s"', $tag, $position);
            } elseif ($position === 'category_sidebar' && $device !== self::DEVICE_DESKTOP
                && ($forSave || $device === self::DEVICE_MOBILE)) {
                $errors[] = sprintf(
                    'Placement "%s": the category sidebar is only shown on desktop, set its device to Desktop',
                    $tag
                );
            } else {
                $placements[$tag] = [
                    'tag' => $tag,
                    'format' => $format,
                    'type' => self::AD_UNIT_TYPE[$format],
                    'device' => $position === 'category_sidebar' ? self::DEVICE_DESKTOP : $device,
                    'id' => (int) $id,
                    'auth' => $auth,
                    'position' => $position,
                ];
            }
        }

        return ['display' => array_values($placements), 'errors' => $errors];
    }

    /**
     * @param array<mixed> $row
     */
    private static function text(array $row, string $key): string
    {
        return isset($row[$key]) && is_scalar($row[$key]) ? trim((string) $row[$key]) : '';
    }
}
