<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\Storefront;

/**
 * The IRIOS Media push service worker (views/js/irios-sw.js) at /irios-sw (hook moduleRoutes), at the shop's root
 * so that its scope covers every page (ANU-11), with the shop's name for notifications without a title. 404 when push
 * notifications are not set up. The browser checks it for updates: not cached for long. Served before PrestaShop
 * renders anything, without redirections.
 */
class IriosmediaSwModuleFrontController extends ModuleFrontController
{
    public function init()
    {
        $settings = Settings::load();
        if (!$settings->isConfigured() || $settings->view()['push'] === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit;
        }
        $worker = @file_get_contents(_PS_MODULE_DIR_ . 'iriosmedia/' . Storefront::SERVICE_WORKER_FILE);
        if ($worker === false || $worker === '') {
            // Never an empty worker: the browser would install it and push notifications would silently do nothing
            PrestaShopLogger::addLog('IRIOS Media: the push service worker file is missing: ' . Storefront::SERVICE_WORKER_FILE, 3);
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit;
        }
        $defaults = json_encode(
            ['title' => (string) Configuration::get('PS_SHOP_NAME')],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
        );
        header('Content-Type: application/javascript; charset=utf-8');
        header('Service-Worker-Allowed: /');
        header('Cache-Control: no-cache, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo 'self.IRIOS_DEFAULTS = ' . $defaults . ";\n" . $worker;
        exit;
    }
}
