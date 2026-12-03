<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Installs and uninstalls the module: its own tables (DAT-6), its hooks and its default settings. Uninstalling deletes
 * the tables and the settings: with them go the orders' attribution and the customers' answers, which IRIOS Media
 * cannot use without the module.
 */
class Installer
{
    public static function install(\Module $module): bool
    {
        $db = \Db::getInstance();
        foreach (Tables::create() as $statement) {
            if (!$db->execute($statement)) {
                return false;
            }
        }
        foreach (Settings::DEFAULTS as $key => $default) {
            if (\Configuration::get(Settings::PREFIX . $key) === false) {
                \Configuration::updateGlobalValue(Settings::PREFIX . $key, $default);
            }
        }

        return $module->registerHook(\IriosMedia::HOOKS);
    }

    public static function uninstall(): bool
    {
        $db = \Db::getInstance();
        foreach (Tables::drop() as $statement) {
            $db->execute($statement);
        }
        foreach (array_keys(Settings::DEFAULTS) as $key) {
            \Configuration::deleteByName(Settings::PREFIX . $key);
        }
        \Configuration::deleteByName(StockNotice::SECRET_KEY);

        return true;
    }
}
