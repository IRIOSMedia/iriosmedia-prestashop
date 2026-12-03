<?php
/**
 * Unit tests without PrestaShop: the module's autoloader, libphonenumber, and stubs of the few PrestaShop functions
 * the pure classes call.
 */
define('IRIOSMEDIA_TESTS', true);
define('_DB_PREFIX_', 'ps_');

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (!function_exists('pSQL')) {
    /** PrestaShop's escaping for SQL strings */
    function pSQL($string, $htmlOK = false)
    {
        return addslashes((string) $string);
    }
}
