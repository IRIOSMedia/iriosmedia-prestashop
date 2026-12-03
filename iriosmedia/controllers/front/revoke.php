<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use IriosMedia\PrestaShop\CartAttribution;
use IriosMedia\PrestaShop\Consent;
use IriosMedia\PrestaShop\CustomerUids;
use IriosMedia\PrestaShop\Http\Json;
use IriosMedia\PrestaShop\Identity;
use IriosMedia\PrestaShop\Revocations;
use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\VisitorContext;

/**
 * POST: the shopper withdrew consent (RET-2) → {"recorded": bool}. Sent by the storefront JS before it clears the
 * irs1P cookie: the IRIOS browser id is read from this request's own cookie, never from its body. For a logged-in
 * customer the revocation also carries their hashed uids and makes "no" their last answer. Recorded only when the
 * store no longer has consent, so a stray request cannot erase a shopper who still consents, and only from a page of
 * this shop.
 */
class IriosmediaRevokeModuleFrontController extends ModuleFrontController
{
    protected $content_only = true;

    public function displayAjax()
    {
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
            || !Json::fromThisShop((string) $this->context->shop->domain_ssl ?: (string) $this->context->shop->domain)) {
            Json::send(['recorded' => false], 403);

            return;
        }
        $recorded = false;
        try {
            $settings = Settings::load();
            if ($settings->isConfigured() && !Consent::granted($settings, $_COOKIE)) {
                $idCustomer = null;
                $uids = [];
                $customer = $this->context->customer;
                if ($customer instanceof Customer && $customer->isLogged() && !$customer->is_guest) {
                    $idCustomer = (int) $customer->id;
                    $uids = Identity::keyed(CustomerUids::of($customer));
                }
                $recorded = Revocations::record(
                    (int) $this->context->shop->id,
                    $idCustomer,
                    $uids,
                    Identity::browserUid(VisitorContext::cookie(Identity::BROWSER_COOKIE))
                );
                if ($this->context->cart instanceof Cart && $this->context->cart->id) {
                    CartAttribution::note((int) $this->context->cart->id, false, null);
                }
            }
        } catch (\Throwable $e) {
            PrestaShopLogger::addLog('IRIOS Media: the consent revocation could not be recorded: ' . $e->getMessage(), 3);
        }
        Json::send(['recorded' => $recorded]);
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
