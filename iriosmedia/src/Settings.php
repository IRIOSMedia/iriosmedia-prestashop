<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * IRIOS Media settings of a shop (Modules → IRIOS Media → Configure), kept in PrestaShop's Configuration table with
 * the IRIOSMEDIA_ prefix. Each shop of a multistore install is its own IRIOS Media store, with its own settings.
 *
 * The raw values are read once (load()) and normalized here (view()), with the same rules as when saving: an invalid
 * row is left out, it never breaks the storefront. Pure apart from load(), so it can be tested on its own.
 */
class Settings
{
    const PREFIX = 'IRIOSMEDIA_';

    const CONSENT_GOOGLE = 'google_consent_mode';
    const CONSENT_EXTERNAL = 'external';
    const CONSENT_ALWAYS = 'always';
    const CONSENT_MODES = ['google_consent_mode', 'external', 'always'];

    const PUSH_AFTER_PURCHASE = 'after_purchase';
    const PUSH_AFTER_PAGES = 'after_pages';

    /** Every setting, with its default (CFG tables of the IRIOS Media integration standard) */
    const DEFAULTS = [
        'ENABLED' => '0',
        'JS_DOMAIN' => '',
        'STORE_ID' => '',
        'CONSENT_MODE' => self::CONSENT_GOOGLE,
        'CHECK_UPDATES' => '1',
        'SENSITIVE_CATEGORIES' => '[]',
        'SENSITIVE_SEARCHES' => '0',
        'SPONSORED_ENABLED' => '0',
        'SPONSORED_SLOTS' => '[]',
        'SPONSORED_LABEL' => '',
        'DISPLAY_ENABLED' => '0',
        'DISPLAY' => '[]',
        'DISPLAY_IN_GRID_AFTER' => '6',
        'PUSH_ENABLED' => '0',
        'PUSH_AD_UNIT' => '',
        'PUSH_AUTH' => '',
        'PUSH_TRIGGER' => self::PUSH_AFTER_PURCHASE,
        'PUSH_AFTER_PAGES' => '2',
        'PUSH_REPEAT_DAYS' => '30',
    ];

    /** @var array<string, string> */
    private $raw;

    /** @var array<string, mixed>|null */
    private $view;

    /** @var array<int, self> */
    private static $loaded = [];

    /**
     * @param array<string, mixed> $raw values by key without the prefix; missing ones take their default
     */
    public function __construct(array $raw)
    {
        $this->raw = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = array_key_exists($key, $raw) && $raw[$key] !== null && $raw[$key] !== false ? $raw[$key] : $default;
            $this->raw[$key] = is_scalar($value) ? (string) $value : $default;
        }
    }

    /**
     * Settings of a shop (the current one by default), read once per request.
     */
    public static function load(?int $idShop = null): self
    {
        $idShop = $idShop ?: (int) \Context::getContext()->shop->id;
        if (!isset(self::$loaded[$idShop])) {
            $raw = [];
            foreach (array_keys(self::DEFAULTS) as $key) {
                $raw[$key] = \Configuration::get(self::PREFIX . $key, null, null, $idShop);
            }
            self::$loaded[$idShop] = new self($raw);
        }

        return self::$loaded[$idShop];
    }

    /** Forgets what load() read: after saving. */
    public static function reset(): void
    {
        self::$loaded = [];
    }

    public function raw(string $key): string
    {
        return isset($this->raw[$key]) ? $this->raw[$key] : '';
    }

    /** Enabled, with a valid domain and store id: otherwise nothing is added to the store (TIE-2). */
    public function isConfigured(): bool
    {
        return $this->view()['configured'];
    }

    /**
     * The settings as the storefront and the sync API use them.
     *
     * @return array{configured:bool, jsDomain:string, storeId:?int, consentMode:string, checkUpdates:bool,
     *     sponsoredUnits:list<array>, sponsoredLabel:string, display:list<array>, displayInGridAfter:int,
     *     push:?array, sensitiveSearches:bool, sensitiveCategories:list<int>}
     */
    public function view(): array
    {
        if ($this->view !== null) {
            return $this->view;
        }
        $jsDomain = Validator::normalizeDomain($this->raw['JS_DOMAIN']);
        $storeId = Validator::isPositiveInt($this->raw['STORE_ID']) ? (int) $this->raw['STORE_ID'] : null;
        $consent = $this->raw['CONSENT_MODE'];
        $slots = Validator::sponsoredSlots(self::rows($this->raw['SPONSORED_SLOTS']))['slots'];
        $display = Validator::display(self::rows($this->raw['DISPLAY']))['display'];
        $pushUnit = $this->raw['PUSH_AD_UNIT'];
        $pushAuth = trim($this->raw['PUSH_AUTH']);
        $repeat = trim($this->raw['PUSH_REPEAT_DAYS']);

        return $this->view = [
            'configured' => $this->flag('ENABLED') && $jsDomain !== '' && $storeId !== null,
            'jsDomain' => $jsDomain,
            'storeId' => $storeId,
            'consentMode' => in_array($consent, self::CONSENT_MODES, true) ? $consent : self::CONSENT_GOOGLE,
            'checkUpdates' => $this->flag('CHECK_UPDATES'),
            'sponsoredUnits' => $this->flag('SPONSORED_ENABLED') ? Validator::sponsoredUnits($slots) : [],
            'sponsoredLabel' => trim($this->raw['SPONSORED_LABEL']),
            'display' => $this->flag('DISPLAY_ENABLED') ? $display : [],
            'displayInGridAfter' => Validator::isPositiveInt($this->raw['DISPLAY_IN_GRID_AFTER'])
                ? (int) $this->raw['DISPLAY_IN_GRID_AFTER'] : 6,
            'push' => $this->flag('PUSH_ENABLED') && Validator::isPositiveInt($pushUnit) && $pushAuth !== ''
                ? [
                    'id' => (int) $pushUnit,
                    'auth' => $pushAuth,
                    'trigger' => $this->raw['PUSH_TRIGGER'] === self::PUSH_AFTER_PAGES
                        ? self::PUSH_AFTER_PAGES : self::PUSH_AFTER_PURCHASE,
                    'afterPages' => Validator::isPositiveInt($this->raw['PUSH_AFTER_PAGES'])
                        ? (int) $this->raw['PUSH_AFTER_PAGES'] : 2,
                    'repeatDays' => preg_match('/^[0-9]{1,4}$/', $repeat) === 1 ? (int) $repeat : 30,
                ]
                : null,
            // Every search (results page and live search) is treated as sensitive (Sensitivity)
            'sensitiveSearches' => $this->flag('SENSITIVE_SEARCHES'),
            'sensitiveCategories' => self::ids($this->raw['SENSITIVE_CATEGORIES']),
        ];
    }

    /**
     * Rows of a table setting, stored as JSON.
     *
     * @param mixed $stored
     *
     * @return array<mixed>
     */
    public static function rows($stored): array
    {
        if (is_array($stored)) {
            return $stored;
        }
        if (!is_string($stored) || trim($stored) === '') {
            return [];
        }
        $rows = json_decode($stored, true);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Category ids stored as a JSON list (or a comma-separated one): positive, unique, sorted.
     *
     * @param mixed $stored
     *
     * @return list<int>
     */
    public static function ids($stored): array
    {
        $values = is_array($stored) ? $stored : null;
        if ($values === null && is_string($stored)) {
            $decoded = json_decode($stored, true);
            $values = is_array($decoded) ? $decoded : explode(',', $stored);
        }
        $ids = [];
        foreach ((array) $values as $value) {
            if (Validator::isPositiveInt($value)) {
                $ids[(int) $value] = (int) $value;
            }
        }
        ksort($ids);

        return array_values($ids);
    }

    /** JSON as kept in the Configuration table: no "<", ">" or "&", which PrestaShop strips or escapes. */
    public static function json($value): string
    {
        return (string) json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }

    private function flag(string $key): bool
    {
        return in_array(strtolower(trim($this->raw[$key])), ['1', 'yes', 'true', 'on'], true);
    }
}
