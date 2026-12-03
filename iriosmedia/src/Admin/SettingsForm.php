<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Admin;

use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\Validator;

/**
 * What the Configure page submits, validated with the same rules the store uses (CFG-4): if anything is invalid,
 * nothing is saved and every error says what to fix. A block cannot be enabled without what it needs. Pure, so it can
 * be tested on its own.
 */
class SettingsForm
{
    /**
     * @param array<string, mixed> $post the submitted form ($_POST)
     *
     * @return array{values: array<string, string>, errors: list<string>} values by setting key (without the prefix)
     */
    public static function validate(array $post): array
    {
        $field = function ($key) use ($post) {
            $name = Settings::PREFIX . $key;

            return isset($post[$name]) && is_scalar($post[$name]) ? trim((string) $post[$name]) : '';
        };
        $flag = function ($key) use ($field) {
            return $field($key) === '1' ? '1' : '0';
        };
        $errors = [];
        $values = [];

        // General
        $values['ENABLED'] = $flag('ENABLED');
        $domain = $field('JS_DOMAIN');
        $values['JS_DOMAIN'] = Validator::normalizeDomain($domain);
        if ($domain !== '' && $values['JS_DOMAIN'] === '') {
            $errors[] = 'IRIOS Media domain: write the domain only, without https:// or a path (e.g. example.iriosmedia.online).';
        }
        $store = $field('STORE_ID');
        $values['STORE_ID'] = $store;
        if ($store !== '' && !Validator::isPositiveInt($store)) {
            $errors[] = 'Store ID: it is the number of the store in IRIOS Media.';
        }
        if ($values['ENABLED'] === '1' && ($values['JS_DOMAIN'] === '' || !Validator::isPositiveInt($store))) {
            $errors[] = 'Enable IRIOS Media needs the IRIOS Media domain and the Store ID.';
        }
        $consent = $field('CONSENT_MODE');
        $values['CONSENT_MODE'] = in_array($consent, Settings::CONSENT_MODES, true) ? $consent : Settings::CONSENT_GOOGLE;
        $values['CHECK_UPDATES'] = $flag('CHECK_UPDATES');

        // Privacy
        $categories = isset($post[Settings::PREFIX . 'SENSITIVE_CATEGORIES']) ? (array) $post[Settings::PREFIX . 'SENSITIVE_CATEGORIES'] : [];
        $values['SENSITIVE_CATEGORIES'] = Settings::json(Settings::ids($categories));
        $values['SENSITIVE_SEARCHES'] = $flag('SENSITIVE_SEARCHES');

        // Sponsored Products
        $values['SPONSORED_ENABLED'] = $flag('SPONSORED_ENABLED');
        $slots = Validator::sponsoredSlots(self::rows($post, 'SPONSORED_SLOTS'));
        foreach ($slots['errors'] as $error) {
            $errors[] = 'Search results positions: ' . $error . '.';
        }
        $values['SPONSORED_SLOTS'] = Settings::json(array_map(function ($slot) {
            return ['position' => $slot['position'], 'ad_unit' => $slot['id'], 'auth' => $slot['auth']];
        }, $slots['slots']));
        if ($values['SPONSORED_ENABLED'] === '1' && $slots['slots'] === [] && $slots['errors'] === []) {
            $errors[] = 'Enable Sponsored Products needs at least one search results position.';
        }
        $values['SPONSORED_LABEL'] = mb_substr($field('SPONSORED_LABEL'), 0, 40, 'UTF-8');

        // Display
        $values['DISPLAY_ENABLED'] = $flag('DISPLAY_ENABLED');
        $display = Validator::display(self::rows($post, 'DISPLAY'), true);
        foreach ($display['errors'] as $error) {
            $errors[] = 'Placements: ' . $error . '.';
        }
        $values['DISPLAY'] = Settings::json(array_map(function ($row) {
            return [
                'tag' => $row['tag'],
                'format' => $row['format'],
                'device' => $row['device'],
                'ad_unit' => $row['id'],
                'auth' => $row['auth'],
                'position' => $row['position'],
            ];
        }, $display['display']));
        if ($values['DISPLAY_ENABLED'] === '1' && $display['display'] === [] && $display['errors'] === []) {
            $errors[] = 'Enable Display needs at least one placement.';
        }
        $grid = $field('DISPLAY_IN_GRID_AFTER');
        $values['DISPLAY_IN_GRID_AFTER'] = $grid === '' ? '6' : $grid;
        if (!Validator::isPositiveInt($values['DISPLAY_IN_GRID_AFTER'])) {
            $errors[] = 'Grid: after product: a whole number from 1.';
        }

        // Push Notifications
        $values['PUSH_ENABLED'] = $flag('PUSH_ENABLED');
        $values['PUSH_AD_UNIT'] = $field('PUSH_AD_UNIT');
        $values['PUSH_AUTH'] = $field('PUSH_AUTH');
        if ($values['PUSH_AD_UNIT'] !== '' && !Validator::isPositiveInt($values['PUSH_AD_UNIT'])) {
            $errors[] = 'Push Notifications: the Ad unit ID is a number.';
        }
        if ($values['PUSH_ENABLED'] === '1' && (!Validator::isPositiveInt($values['PUSH_AD_UNIT']) || $values['PUSH_AUTH'] === '')) {
            $errors[] = 'Enable Push Notifications needs the Ad unit ID and the Ad unit auth.';
        }
        $trigger = $field('PUSH_TRIGGER');
        $values['PUSH_TRIGGER'] = $trigger === Settings::PUSH_AFTER_PAGES ? Settings::PUSH_AFTER_PAGES : Settings::PUSH_AFTER_PURCHASE;
        $pages = $field('PUSH_AFTER_PAGES');
        $values['PUSH_AFTER_PAGES'] = $pages === '' ? '2' : $pages;
        if (!Validator::isPositiveInt($values['PUSH_AFTER_PAGES'])) {
            $errors[] = 'Number of pages: a whole number from 1.';
        }
        $repeat = $field('PUSH_REPEAT_DAYS');
        $values['PUSH_REPEAT_DAYS'] = $repeat === '' ? '30' : $repeat;
        if (preg_match('/^[0-9]{1,4}$/', $values['PUSH_REPEAT_DAYS']) !== 1) {
            $errors[] = 'Ask again after (days): a whole number from 0.';
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Rows of a table field (name[index][column]), without the template row.
     *
     * @param array<string, mixed> $post
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(array $post, string $key): array
    {
        $name = Settings::PREFIX . $key;
        $rows = [];
        foreach (isset($post[$name]) && is_array($post[$name]) ? $post[$name] : [] as $index => $row) {
            if ($index !== '__i__' && is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
