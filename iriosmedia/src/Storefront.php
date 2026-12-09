<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * What the module adds to the <head> of every storefront page (hook displayHeader): a preconnect to the IRIOS Media
 * domain, the configuration of the storefront JS (views/js/irios.js) and a tiny inline queue. Only shop settings and
 * the page context, never anything of the visitor: a page may be cached by a cache module or a proxy, so consent,
 * uids and cart events come from the visitor context (front controller "context"), which is never cached (TIE-3).
 */
class Storefront
{
    /**
     * Keeps the calls to window.IriosPrestaShop made before the module's deferred script loads (a consent platform's
     * setConsent(), track(), onReady()), which the script then applies (PRI-2b). It also asks the store for the
     * visitor context (the URL in its data-context attribute) right away, from the <head>, instead of when the
     * deferred script runs: the ads wait for that answer (TIE-5). ES5, one line.
     */
    const QUEUE_SCRIPT = <<<'JS'
(function(w,d){if(w.IriosPrestaShop){return;}var q=[],c=null,s=d.currentScript,u=s&&s.getAttribute('data-context');function k(n){return function(){q.push([n,Array.prototype.slice.call(arguments)]);};}if(u&&w.fetch){c=w.fetch(u,{credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}}).then(function(r){return r.ok?r.json():null;})['catch'](function(){return null;});}w.IriosPrestaShop={_queued:true,_queue:q,_context:c,setConsent:k('setConsent'),track:k('track'),onReady:k('onReady')};})(window,document);
JS;

    /**
     * Path of the push service worker at the shop's root (hook moduleRoutes). Without ".js": PrestaShop never routes a
     * URL that ends in .js (it takes it for a static file). The browser accepts it, served as JavaScript.
     */
    const SERVICE_WORKER_PATH = 'irios-sw';

    /** The push service worker's code, in the module folder; served by controllers/front/sw.php. */
    const SERVICE_WORKER_FILE = 'views/js/irios-sw.js';

    /** @var \Context */
    private $context;

    /** @var Settings */
    private $settings;

    /** @var PageResolver */
    private $page;

    public function __construct(\Context $context, Settings $settings, PageResolver $page)
    {
        $this->context = $context;
        $this->settings = $settings;
        $this->page = $page;
    }

    /**
     * The HTML of the <head>: nothing when the integration is not configured (TIE-2).
     */
    public function head(): string
    {
        if (!$this->settings->isConfigured()) {
            return '';
        }
        $view = $this->settings->view();
        $html = '<link rel="preconnect" href="' . htmlspecialchars('https://' . $view['jsDomain'], ENT_QUOTES) . '">' . "\n";
        $html .= '<script data-context="' . htmlspecialchars($this->contextUrl(), ENT_QUOTES) . '">' . self::QUEUE_SCRIPT . '</script>' . "\n";
        $html .= '<script type="application/json" id="irios-config">' . $this->configJson() . '</script>' . "\n";
        $html .= $this->antiFlicker();

        return $html;
    }

    /** JSON for a <script type="application/json"> block: "<", ">" and "&" escaped so it cannot close the tag. */
    public function configJson(): string
    {
        return Http\Json::encode(
            $this->config(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    /** @return array<string, mixed> */
    public function config(): array
    {
        $view = $this->settings->view();
        $texts = Texts::forLanguage((string) $this->context->language->iso_code);
        $page = $this->page->context();

        return [
            'jsDomain' => $view['jsDomain'],
            'storeId' => $view['storeId'],
            'consentMode' => $view['consentMode'],
            'consentCookie' => Consent::COOKIE,
            // Language of every banner, video and Sponsored Products auction: the page's (ANU-3b)
            'language' => self::language(
                isset($this->context->language->locale) ? (string) $this->context->language->locale : '',
                isset($this->context->language->language_code) ? (string) $this->context->language->language_code : '',
                (string) $this->context->language->iso_code
            ),
            'page' => $page,
            // Sensitive categories (Sensitivity): on a sensitive page no event is sent and ads go without identifiers
            'sensitive' => [
                'page' => $this->page->sensitive(),
                'searches' => $view['sensitiveSearches'],
            ],
            // Catalog data only (the page may be cached): category-view, search, product-view, checkout-step
            'events' => $this->page->events(),
            'variants' => $this->page->variants(),
            'sponsored' => $view['sponsoredUnits'] !== [] ? [
                'units' => $view['sponsoredUnits'],
                'label' => $view['sponsoredLabel'] !== '' ? $view['sponsoredLabel'] : $texts['sponsored'],
                // Live search: at most one ad, at the top (the ad unit of the lowest search position, ANU-6)
                'liveSearch' => self::liveSearchUnits($view['sponsoredUnits']),
            ] : null,
            'sponsoredLabel' => $view['sponsoredLabel'] !== '' ? $view['sponsoredLabel'] : $texts['sponsored'],
            'adInfo' => $view['sponsoredUnits'] !== [] || $view['display'] !== [] ? $this->adInfo($texts) : null,
            'selectors' => Selectors::all(),
            'display' => $view['display'],
            'displayInGridAfter' => $view['displayInGridAfter'],
            // The service worker at the shop's root and its scope: the store in IRIOS Media must have that path as its
            // service worker (ANU-11)
            'push' => $view['push'] === null ? null : $view['push'] + [
                'serviceWorker' => $this->baseUrl() . self::SERVICE_WORKER_PATH,
                'scope' => $this->basePath(),
            ],
            'urls' => [
                'context' => $this->contextUrl(),
                'cards' => $this->moduleUrl('cards'),
                'revoke' => $this->moduleUrl('revoke'),
                // The cart page: its requests are cart changes, for a theme without PrestaShop's updateCart event
                'cart' => (string) $this->context->link->getPageLink('cart', true),
            ],
        ];
    }

    /**
     * The ad unit of the lowest search position, with a single position: the live search shows at most one ad, at the
     * top, as in every IRIOS Media integration.
     *
     * @param list<array{adUnit: int, auth: string, positions: list<int>}> $units
     *
     * @return list<array{adUnit: int, auth: string, positions: list<int>}>|null
     */
    public static function liveSearchUnits(array $units): ?array
    {
        $best = null;
        foreach ($units as $unit) {
            if ($unit['positions'] !== [] && ($best === null || min($unit['positions']) < min($best['positions']))) {
                $best = $unit;
            }
        }

        return $best === null ? null : [['adUnit' => $best['adUnit'], 'auth' => $best['auth'], 'positions' => [1]]];
    }

    /**
     * First usable locale as the language irios-loader.js requires for banner, video and product auctions: es-ES or
     * es_ES → es-ES; a region it does not accept (es-419) → the language alone (es). Null if none has a language:
     * then the storefront requests no ads instead of having the loader reject the auction.
     */
    public static function language(string ...$locales): ?string
    {
        foreach ($locales as $locale) {
            $parts = preg_split('/[_-]/', trim($locale));
            $language = strtolower((string) $parts[0]);
            $tag = $language . (isset($parts[1]) ? '-' . strtoupper($parts[1]) : '');
            foreach ([$tag, $language] as $candidate) {
                if (preg_match('/^[a-z]{2,3}(-[A-Z]{2,3})?$/', $candidate) === 1) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /** URL of the visitor context, read by the storefront JS. */
    public function contextUrl(): string
    {
        return $this->moduleUrl('context');
    }

    /**
     * Search results with Sponsored Products: the results stay hidden until the ads are placed (the storefront JS
     * adds irios-ads-ready to <html>), so they do not jump; at most 1.5 s, even if the JS never runs (ANU-5).
     */
    private function antiFlicker(): string
    {
        if ($this->settings->view()['sponsoredUnits'] === [] || $this->page->pageType() !== 'SEARCH') {
            return '';
        }

        return '<style>@keyframes irios-reveal{to{visibility:visible}}'
            . 'html:not(.irios-ads-ready) #js-product-list{visibility:hidden;animation:irios-reveal 0s 1.5s forwards}</style>' . "\n";
    }

    /**
     * Texts of "About this ad", in the page's language.
     *
     * @param array<string, string> $texts
     *
     * @return array<string, mixed>
     */
    private function adInfo(array $texts): array
    {
        $reasons = [];
        foreach (['SEARCH', 'STORE_CATEGORY', 'PAGE_TYPE', 'LOCATION', 'LANGUAGE', 'DEVICE', 'CUSTOM_PARAM', 'SEGMENT', 'ADVERTISER_AUDIENCE'] as $type) {
            $reasons[$type] = $texts[$type];
        }
        $info = [];
        foreach (['button', 'title', 'why', 'because', 'noTargeting', 'profiling', 'privacy', 'advertiser', 'name', 'payer', 'unknown', 'ok'] as $key) {
            $info[$key] = $texts[$key];
        }
        $info['reasons'] = $reasons;
        $info['privacyUrl'] = $this->privacyUrl();

        return $info;
    }

    /**
     * The shop's privacy policy: the CMS page whose URL says so ("privacy", "privacidad", "confidentialite"…), or ''.
     */
    private function privacyUrl(): string
    {
        try {
            $idLang = (int) $this->context->language->id;
            $id = \Db::getInstance()->getValue(
                'SELECT c.`id_cms` FROM `' . _DB_PREFIX_ . 'cms` c'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'cms_lang` cl ON cl.`id_cms` = c.`id_cms` AND cl.`id_lang` = ' . $idLang
                . ' AND cl.`id_shop` = ' . (int) $this->context->shop->id
                . ' WHERE c.`active` = 1 AND cl.`link_rewrite` REGEXP \'privac|confidential|datenschutz|riservatezza\''
                . ' ORDER BY c.`id_cms` ASC'
            );

            return $id ? (string) $this->context->link->getCMSLink((int) $id) : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function moduleUrl(string $controller): string
    {
        return (string) $this->context->link->getModuleLink('iriosmedia', $controller, [], true);
    }

    /** The shop's base URL, with its folder if it has one: https://shop.example/ or https://example.com/shop/ */
    private function baseUrl(): string
    {
        return rtrim((string) $this->context->shop->getBaseURL(true, true), '/') . '/';
    }

    private function basePath(): string
    {
        $path = (string) parse_url($this->baseUrl(), PHP_URL_PATH);

        return $path !== '' ? $path : '/';
    }
}
