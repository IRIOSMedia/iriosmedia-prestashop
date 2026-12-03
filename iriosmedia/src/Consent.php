<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Shopper consent for IRIOS Media (personalised advertising), on the server: needed to return uids and to keep the
 * IRIOS uid on the order. Without consent there are still ads (contextual), but no tracker, uids or session.
 *
 * PrestaShop has no cookie notice of its own, so the answer is always read in the browser and kept in the
 * irios_consent cookie ("1" or "0"), which the server reads here:
 *
 * - google_consent_mode (default): the store's cookie module sets Google Consent Mode v2; the storefront JS reads its
 *   consent commands from dataLayer.
 * - external: the consent platform calls window.IriosPrestaShop.setConsent(true | false).
 * - always: the merchant handles consent elsewhere.
 */
class Consent
{
    const COOKIE = 'irios_consent';

    /**
     * @param array<string, mixed> $cookies the request's cookies ($_COOKIE)
     */
    public static function granted(Settings $settings, array $cookies): bool
    {
        if ($settings->view()['consentMode'] === Settings::CONSENT_ALWAYS) {
            return true;
        }

        return self::answer($cookies) === true;
    }

    /**
     * The answer kept in the irios_consent cookie: true, false, or null when the shopper has not answered.
     *
     * @param array<string, mixed> $cookies
     */
    public static function answer(array $cookies): ?bool
    {
        if (!isset($cookies[self::COOKIE]) || !is_string($cookies[self::COOKIE])) {
            return null;
        }
        if ($cookies[self::COOKIE] === '1') {
            return true;
        }

        return $cookies[self::COOKIE] === '0' ? false : null;
    }
}
