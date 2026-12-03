<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__DIR__) . '/autoload.php';

use IriosMedia\PrestaShop\Dates;
use IriosMedia\PrestaShop\Feed\Customers;
use IriosMedia\PrestaShop\Feed\Orders;
use IriosMedia\PrestaShop\Feed\Paging;
use IriosMedia\PrestaShop\Feed\Products;
use IriosMedia\PrestaShop\Feed\Sync;
use IriosMedia\PrestaShop\Settings;

/**
 * The IRIOS Media sync API (DAT-1, API-1), a resource of PrestaShop's Webservice: the merchant creates a Webservice key
 * with only the GET permission of "iriosmedia", and the IRIOS Media sync service calls, with that key as the user of
 * HTTP basic authentication:
 *
 *   GET /api/iriosmedia/v1/products?updated_since=…&cursor=…&limit=…   catalog, with combinations and languages
 *   GET /api/iriosmedia/v1/products/{id}
 *   GET /api/iriosmedia/v1/categories                                  category tree
 *   GET /api/iriosmedia/v1/orders?updated_since=…&cursor=…&limit=…     paid orders, hashed identifiers
 *   GET /api/iriosmedia/v1/orders/{id}
 *   GET /api/iriosmedia/v1/customers?updated_since=…&cursor=…&limit=…  customers who said yes, hashed identifiers
 *   GET /api/iriosmedia/v1/revocations?updated_since=…&cursor=…&limit=…
 *   GET /api/iriosmedia/v1/sync                                        stock notices, languages, prices and versions
 *
 * Always JSON. In a multistore install, the shop is the Webservice's (its id_shop parameter). The key never needs
 * PrestaShop's own orders, customers or addresses resources (DAT-3).
 */
class WebserviceSpecificManagementIriosmedia implements WebserviceSpecificManagementInterface
{
    /** @var WebserviceOutputBuilder */
    protected $objOutput;

    /** @var WebserviceRequest */
    protected $wsObject;

    /** @var string */
    protected $output = '';

    public function setObjectOutput(WebserviceOutputBuilder $obj)
    {
        $this->objOutput = $obj;

        return $this;
    }

    public function getObjectOutput()
    {
        return $this->objOutput;
    }

    public function setWsObject(WebserviceRequest $obj)
    {
        $this->wsObject = $obj;

        return $this;
    }

    public function getWsObject()
    {
        return $this->wsObject;
    }

    public function manage()
    {
        $segments = array_values(array_filter(array_map('strval', (array) $this->wsObject->urlSegment), 'strlen'));
        if (!isset($segments[1]) || $segments[1] !== 'v1' || !isset($segments[2])) {
            throw new WebserviceException('Unknown IRIOS Media sync API path: use /api/iriosmedia/v1/…', [100, 404]);
        }
        $context = Context::getContext();
        $idShop = (int) $context->shop->id;
        $settings = Settings::load($idShop);
        $timezone = Dates::shopTimezone();
        $params = is_array($this->wsObject->urlFragments) ? $this->wsObject->urlFragments : [];
        $id = isset($segments[3]) ? $segments[3] : null;
        if ($id !== null && preg_match('/^[1-9][0-9]{0,9}$/', $id) !== 1) {
            throw new WebserviceException('Invalid id', [101, 400]);
        }
        try {
            switch ($segments[2]) {
                case 'orders':
                    $orders = new Orders($idShop, $settings, $timezone);
                    if ($id !== null) {
                        $order = $orders->one((int) $id);
                        if ($order === null) {
                            throw new WebserviceException('Paid order not found in this IRIOS Media store', [102, 404]);
                        }
                        $body = ['data' => $order];
                    } else {
                        $body = $orders->page(Paging::fromParams($params, $timezone));
                    }
                    break;
                case 'customers':
                    $body = (new Customers($idShop, $timezone))->page(Paging::fromParams($params, $timezone));
                    break;
                case 'revocations':
                    $body = (new Customers($idShop, $timezone))->revocations(Paging::fromParams($params, $timezone));
                    break;
                case 'products':
                    $products = new Products($idShop, $timezone, $context->link);
                    $body = $id !== null
                        ? ['data' => $products->one((int) $id)]
                        : $products->page(Paging::fromParams($params, $timezone));
                    break;
                case 'categories':
                    $body = Sync::categories($idShop);
                    break;
                case 'sync':
                    $module = Module::getInstanceByName('iriosmedia');
                    $body = Sync::info($idShop, $settings, $module ? (string) $module->version : '');
                    break;
                default:
                    throw new WebserviceException('Unknown IRIOS Media sync API resource "' . $segments[2] . '"', [103, 404]);
            }
        } catch (\InvalidArgumentException $e) {
            throw new WebserviceException($e->getMessage(), [104, 400]);
        }
        $this->objOutput->setHeaderParams('Content-Type', 'application/json; charset=utf-8');
        $this->objOutput->setHeaderParams('Cache-Control', 'no-store');
        $this->output = \IriosMedia\PrestaShop\Http\Json::encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function getContent()
    {
        return $this->output;
    }
}
