<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * A new order (hook actionValidateOrder). The module never sends the purchase (REP-2): it keeps the shopper's answer
 * and, only with consent, the IRIOS browser id on the order (PRI-9), makes that answer the customer's last one (CON-1:
 * buying without consent counts as a "no"; after a "yes" it is a withdrawal, RET-3) and tells the sync service which
 * products changed stock (DAT-7). Never breaks the checkout.
 */
class OrderTracker
{
    public static function placed(\Order $order): void
    {
        try {
            $settings = Settings::load((int) $order->id_shop);
            if (!$settings->isConfigured()) {
                return;
            }
            list($consent, $browserId) = self::attribution($order, $settings);
            $customer = new \Customer((int) $order->id_customer);
            $registered = \Validate::isLoadedObject($customer) && !$customer->is_guest;
            // Read before this order is saved: with no answer of their own, the customer counts with their last order
            $withdraws = $registered && !$consent && CustomerConsent::given((int) $customer->id);
            OrderAttribution::save((int) $order->id, $consent, $browserId);
            if ($withdraws) {
                // The customer was sent to IRIOS Media with their "yes": a "no" now asks IRIOS Media to erase them, as
                // withdrawing consent on the storefront does (RET-3). No browser id: without consent there is none
                Revocations::record(
                    (int) $order->id_shop,
                    (int) $customer->id,
                    Identity::keyed(CustomerUids::of($customer)),
                    null
                );
            } elseif ($registered) {
                CustomerConsent::remember((int) $customer->id, $consent, CustomerConsent::SOURCE_ORDER);
            }
        } catch (\Throwable $e) {
            \PrestaShopLogger::addLog('IRIOS Media: the IRIOS uid could not be kept on the order: ' . $e->getMessage(), 3);

            return;
        }
        StockNotice::send($settings, $order->getProducts() ?: [], (string) $order->reference);
    }

    /**
     * The order's consent and browser id: from the shopper's cookies when the order is placed in their own request,
     * else from what was noted on their cart (CartAttribution); without either, no consent (unless "always").
     *
     * @return array{0: bool, 1: ?string}
     */
    private static function attribution(\Order $order, Settings $settings): array
    {
        if ($settings->view()['consentMode'] === Settings::CONSENT_ALWAYS) {
            $browserId = self::isShopperRequest($order) ? Identity::browserUid(VisitorContext::cookie(Identity::BROWSER_COOKIE)) : null;
            if ($browserId === null) {
                $noted = CartAttribution::read((int) $order->id_cart);
                $browserId = $noted !== null ? $noted['browser_id'] : null;
            }

            return [true, $browserId];
        }
        if (self::isShopperRequest($order)) {
            $consent = Consent::granted($settings, $_COOKIE);

            return [$consent, $consent ? Identity::browserUid(VisitorContext::cookie(Identity::BROWSER_COOKIE)) : null];
        }
        $noted = CartAttribution::read((int) $order->id_cart);

        return $noted !== null && $noted['consent'] ? [true, $noted['browser_id']] : [false, null];
    }

    /** The order is being placed from the storefront, by the shopper whose cart it is. */
    private static function isShopperRequest(\Order $order): bool
    {
        $context = \Context::getContext();

        return $context->controller instanceof \FrontController
            && isset($context->cookie)
            && (int) $context->cookie->id_cart === (int) $order->id_cart;
    }
}
