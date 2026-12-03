<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_') && !defined('IRIOSMEDIA_TESTS')) {
    exit;
}

// libphonenumber, bundled in the release zip's vendor folder. Not through Composer's autoloader: that one goes in front
// of PrestaShop's and could replace a library PrestaShop or another module loads. This one goes last, so a
// libphonenumber already loaded elsewhere is used instead.
spl_autoload_register(function ($class) {
    if (strpos($class, 'libphonenumber\\') !== 0) {
        return;
    }
    $file = __DIR__ . '/vendor/giggsey/libphonenumber-for-php-lite/src/' . str_replace('\\', '/', substr($class, strlen('libphonenumber\\'))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// The module's own classes: IriosMedia\PrestaShop\Foo\Bar is src/Foo/Bar.php
spl_autoload_register(function ($class) {
    $prefix = 'IriosMedia\\PrestaShop\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
