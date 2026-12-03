<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use IriosMedia\PrestaShop\Http\Json;
use IriosMedia\PrestaShop\VisitorContext;

/**
 * GET: the visitor context (consent and, only with it, the uids of the logged-in customer and the pending cart
 * events). Never cached. {"consent": false, "uids": [], "events": []} when the integration is not configured.
 */
class IriosmediaContextModuleFrontController extends ModuleFrontController
{
    /** No page around the answer */
    protected $content_only = true;

    public function displayAjax()
    {
        try {
            $body = VisitorContext::build($this->context);
        } catch (\Throwable $e) {
            $body = ['consent' => false, 'uids' => [], 'events' => [], 'unknown' => true];
        }
        Json::send($body);
    }

    /** Always JSON, whatever the request's Accept header (PrestaShop decides it in the constructor). */
    public function init()
    {
        parent::init();
        $this->ajax = true;
    }

    /** Nothing of the page's template is needed. */
    public function initContent()
    {
    }

    protected function canonicalRedirection($canonical_url = '')
    {
    }
}
