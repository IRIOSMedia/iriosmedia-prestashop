<?php
/**
 * IRIOS Media for PrestaShop: shopper events, Sponsored Products, display (image and video) and push notifications
 * from the IRIOS Media retail media network.
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/autoload.php';

use IriosMedia\PrestaShop\Admin\ConfigurationPage;
use IriosMedia\PrestaShop\CartTracker;
use IriosMedia\PrestaShop\Installer;
use IriosMedia\PrestaShop\OrderAttribution;
use IriosMedia\PrestaShop\OrderTracker;
use IriosMedia\PrestaShop\PageContext;
use IriosMedia\PrestaShop\PageResolver;
use IriosMedia\PrestaShop\ProductChanges;
use IriosMedia\PrestaShop\Sensitivity;
use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\Storefront;
use IriosMedia\PrestaShop\Tables;
use PrestaShop\PrestaShop\Core\Module\WidgetInterface;

class IriosMedia extends Module implements WidgetInterface
{
    /** Hooks the module listens to (Installer registers them) */
    const HOOKS = [
        'displayHeader',
        'actionFrontControllerSetMedia',
        'actionCartUpdateQuantityBefore',
        'actionCartSave',
        'actionObjectProductInCartDeleteBefore',
        'actionObjectProductInCartDeleteAfter',
        'actionValidateOrder',
        'actionUpdateQuantity',
        'actionObjectOrderDeleteAfter',
        'actionObjectCustomerDeleteAfter',
        'actionObjectProductDeleteAfter',
        'addWebserviceResources',
        'moduleRoutes',
    ];

    public function __construct()
    {
        $this->name = 'iriosmedia';
        $this->tab = 'advertising_marketing';
        $this->version = '1.0.0';
        $this->author = 'IRIOS Media';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.1.0', 'max' => '9.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        // The back office is always in English (CFG-2)
        $this->displayName = 'IRIOS Media';
        $this->description = 'Shopper events (only with consent), Sponsored Products, display (image and video) and push notifications from the IRIOS Media retail media network.';
        $this->confirmUninstall = 'IRIOS Media will stop showing ads and its settings will be deleted. Continue?';
    }

    public function install()
    {
        return parent::install() && Installer::install($this);
    }

    public function uninstall()
    {
        return Installer::uninstall() && parent::uninstall();
    }

    /** Configure: the settings page (CFG-1). */
    public function getContent()
    {
        return (new ConfigurationPage($this))->render();
    }

    // ---- Storefront ---------------------------------------------------------------------------------------------

    /** Preconnect, the queue of early calls, the configuration of the storefront JS and the anti-flicker style. */
    public function hookDisplayHeader($params)
    {
        try {
            $settings = Settings::load();
            if (!$settings->isConfigured()) {
                return '';
            }
            $context = $this->context;

            return (new Storefront($context, $settings, new PageResolver($context, new Sensitivity($settings))))->head();
        } catch (\Throwable $e) {
            return ''; // never break the store (TIE-1)
        }
    }

    /** The storefront JS, deferred, at the end of the page; the cart page's cart-view. */
    public function hookActionFrontControllerSetMedia($params)
    {
        try {
            if (!Settings::load()->isConfigured()) {
                return;
            }
            $controller = $this->context->controller;
            $controller->registerJavascript(
                'module-iriosmedia',
                'modules/' . $this->name . '/views/js/irios.js',
                ['position' => 'bottom', 'priority' => 900, 'attributes' => 'defer', 'version' => $this->version]
            );
            if (isset($controller->php_self) && $controller->php_self === 'cart' && $this->context->cart) {
                CartTracker::viewed($this->context->cart);
            }
        } catch (\Throwable $e) {
            // never break the store
        }
    }

    // ---- Cart, orders, stock --------------------------------------------------------------------------------------

    public function hookActionCartUpdateQuantityBefore($params)
    {
        $this->safely(function () use ($params) {
            if (isset($params['cart'], $params['product']) && $params['cart'] instanceof Cart) {
                CartTracker::before($params['cart'], (int) $params['product']->id, (int) $params['id_product_attribute']);
            }
        });
    }

    public function hookActionCartSave($params)
    {
        $this->safely(function () use ($params) {
            if (isset($params['cart']) && $params['cart'] instanceof Cart) {
                CartTracker::after($params['cart']);
            }
        });
    }

    public function hookActionObjectProductInCartDeleteBefore($params)
    {
        $this->safely(function () use ($params) {
            if ($this->context->cart && isset($params['id_product'])) {
                CartTracker::before($this->context->cart, (int) $params['id_product'], (int) $params['id_product_attribute']);
            }
        });
    }

    public function hookActionObjectProductInCartDeleteAfter($params)
    {
        $this->safely(function () {
            if ($this->context->cart) {
                CartTracker::after($this->context->cart);
            }
        });
    }

    public function hookActionValidateOrder($params)
    {
        if (isset($params['order']) && $params['order'] instanceof Order) {
            OrderTracker::placed($params['order']); // never throws
        }
    }

    /** A stock change: the product counts as changed in the sync API. */
    public function hookActionUpdateQuantity($params)
    {
        $this->safely(function () use ($params) {
            if (isset($params['id_product'])) {
                ProductChanges::touch((int) $params['id_product'], isset($params['id_shop']) ? (int) $params['id_shop'] : 0);
            }
        });
    }

    public function hookActionObjectOrderDeleteAfter($params)
    {
        $this->safely(function () use ($params) {
            if (isset($params['object']) && $params['object'] instanceof Order) {
                OrderAttribution::delete((int) $params['object']->id);
            }
        });
    }

    public function hookActionObjectCustomerDeleteAfter($params)
    {
        $this->safely(function () use ($params) {
            if (isset($params['object']) && $params['object'] instanceof Customer) {
                Db::getInstance()->delete(Tables::CUSTOMER, '`id_customer` = ' . (int) $params['object']->id);
            }
        });
    }

    public function hookActionObjectProductDeleteAfter($params)
    {
        $this->safely(function () use ($params) {
            if (isset($params['object']) && $params['object'] instanceof Product) {
                ProductChanges::touch((int) $params['object']->id, 0);
            }
        });
    }

    // ---- Sync API and service worker ----------------------------------------------------------------------------

    /**
     * The sync API for the IRIOS Media sync service, as a resource of PrestaShop's Webservice: GET only, with the
     * Webservice key the merchant creates for it (DAT-1, END-3).
     */
    public function hookAddWebserviceResources($params)
    {
        require_once __DIR__ . '/classes/WebserviceSpecificManagementIriosmedia.php';

        return [
            'iriosmedia' => [
                'description' => 'IRIOS Media sync API: catalog, paid orders, customers and consent withdrawals, with hashed identifiers (read only)',
                'specific_management' => true,
                'forbidden_method' => ['PUT', 'POST', 'PATCH', 'DELETE', 'HEAD'],
            ],
        ];
    }

    /**
     * /irios-sw: the push service worker, at the shop's root so that it covers every page (ANU-11). Not /irios-sw.js:
     * PrestaShop's dispatcher never routes a URL ending in .js.
     */
    public function hookModuleRoutes($params)
    {
        return [
            'module-iriosmedia-sw' => [
                'controller' => 'sw',
                'rule' => \IriosMedia\PrestaShop\Storefront::SERVICE_WORKER_PATH,
                'keywords' => [],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'sw'],
            ],
        ];
    }

    // ---- Placing display placements by hand (ANU-9) -----------------------------------------------------------------

    /**
     * {widget name='iriosmedia' tag='home-main'} in a template; page_type for pages the module does not classify.
     */
    public function renderWidget($hookName, array $configuration)
    {
        $variables = $this->getWidgetVariables($hookName, $configuration);
        if ($variables === []) {
            return '';
        }
        $this->smarty->assign($variables);

        return $this->fetch('module:' . $this->name . '/views/templates/widget/display.tpl');
    }

    public function getWidgetVariables($hookName, array $configuration)
    {
        $tag = isset($configuration['tag']) ? strtolower(trim((string) $configuration['tag'])) : '';
        if (preg_match('/^[a-z0-9_-]{1,40}$/', $tag) !== 1 || !Settings::load()->isConfigured()) {
            return [];
        }
        $pageType = isset($configuration['page_type']) ? strtoupper(trim((string) $configuration['page_type'])) : '';

        return [
            'irios_tag' => $tag,
            'irios_page_type' => in_array($pageType, PageContext::DISPLAY_PAGE_TYPES, true) ? $pageType : '',
        ];
    }

    private function safely(callable $fn)
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            // never break the store (TIE-1)
        }
    }
}
