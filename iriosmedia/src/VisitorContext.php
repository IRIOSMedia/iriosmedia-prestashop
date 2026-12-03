<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * The visitor context (front controller "context", END-1): what a page cannot carry because it depends on the
 * visitor. Whether there is consent and, only with it, the uids of the logged-in customer and the cart events waiting
 * to be sent (PendingEvents). A logged-in customer with consent has "yes" as their last answer (CustomerConsent).
 * Never cached. It also notes the answer on the visitor's cart (CartAttribution), for the order.
 */
class VisitorContext
{
    /** @return array{consent: bool, uids: list<array>, events: list<array>} */
    public static function build(\Context $context): array
    {
        $settings = Settings::load();
        if (!$settings->isConfigured()) {
            return ['consent' => false, 'uids' => [], 'events' => []];
        }
        $granted = Consent::granted($settings, $_COOKIE);
        $idCart = $context->cart instanceof \Cart ? (int) $context->cart->id : 0;
        try {
            CartAttribution::note($idCart, $granted, Identity::browserUid(self::cookie(Identity::BROWSER_COOKIE)));
        } catch (\Throwable $e) {
            // the order then takes the answer of its own request
        }
        if (!$granted) {
            return ['consent' => false, 'uids' => [], 'events' => []];
        }
        $uids = [];
        $customer = $context->customer;
        if ($customer instanceof \Customer && $customer->isLogged() && !$customer->is_guest) {
            $uids = CustomerUids::of($customer);
            try {
                CustomerConsent::remember((int) $customer->id, true, CustomerConsent::SOURCE_STOREFRONT);
            } catch (\Throwable $e) {
                \PrestaShopLogger::addLog('IRIOS Media: the customer\'s consent could not be kept: ' . $e->getMessage(), 3);
            }
        }

        return [
            'consent' => true,
            'uids' => $uids,
            'events' => PendingEvents::forBrowser($idCart),
        ];
    }

    public static function cookie(string $name): ?string
    {
        return isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? $_COOKIE[$name] : null;
    }
}
