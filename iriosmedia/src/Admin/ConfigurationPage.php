<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop\Admin;

use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\Storefront;
use IriosMedia\PrestaShop\Validator;

/**
 * Modules → IRIOS Media → Configure (CFG-1 to CFG-5): one form with the four groups of the IRIOS Media integration
 * standard (General with Privacy, Sponsored Products, Display (Image and Video), Push Notifications), the exact field
 * names every integration uses, always in English (CFG-2). Saved for the shop (or all shops) the back office is set
 * to, all or nothing (SettingsForm).
 */
class ConfigurationPage
{
    const REPOSITORY = 'IRIOSMedia/iriosmedia-prestashop';

    /** Paths of marked categories named in the one-line summary; the rest are left as "…". */
    const SUMMARY_NAMES = 3;

    const POSITION_LABELS = [
        '' => 'Manual only',
        'category_before_products' => 'Category: top',
        'category_in_grid' => 'Category: in grid',
        'category_after_products' => 'Category: bottom',
        'category_sidebar' => 'Category: sidebar',
        'product_before_description' => 'Product: description',
        'product_before_related' => 'Product: related',
    ];

    /** @var \Module */
    private $module;

    /** @var \Context */
    private $context;

    public function __construct(\Module $module)
    {
        $this->module = $module;
        $this->context = \Context::getContext();
    }

    public function render(): string
    {
        $notice = '';
        $submitted = null;
        if (\Tools::isSubmit('submitIriosMedia')) {
            $result = SettingsForm::validate($_POST);
            if ($result['errors'] === []) {
                foreach ($result['values'] as $key => $value) {
                    \Configuration::updateValue(Settings::PREFIX . $key, $value);
                }
                Settings::reset();
                $notice = $this->module->displayConfirmation('Settings saved.');
            } else {
                $notice = $this->module->displayError('Nothing was saved. ' . implode(' ', $result['errors']));
                $submitted = $result['values'];
            }
        }
        $this->context->controller->addCSS($this->module->getPathUri() . 'views/css/admin.css');
        $this->context->controller->addJS($this->module->getPathUri() . 'views/js/admin.js');
        $this->context->controller->addJS($this->module->getPathUri() . 'views/js/admin-categories.js');
        $this->context->controller->addJS($this->module->getPathUri() . 'views/js/admin-display.js');

        // What was submitted stays on screen when it could not be saved
        $settings = $submitted !== null ? new Settings($submitted) : Settings::load();

        return $notice . $this->form($settings);
    }

    private function form(Settings $s): string
    {
        $action = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->module->name]);
        $html = '<div id="irios-update" class="alert alert-info" hidden data-check="' . ($s->view()['checkUpdates'] ? 'true' : 'false')
            . '" data-version="' . self::e($this->module->version) . '" data-repository="' . self::REPOSITORY . '"></div>';
        $html .= '<form method="post" action="' . self::e($action) . '" class="form-horizontal irios-settings">';
        $html .= $this->general($s) . $this->sponsored($s) . $this->display($s) . $this->push($s);
        $html .= '</form>';

        return $html;
    }

    private function general(Settings $s): string
    {
        $body = $this->staticRow('Version', self::e($this->module->version));
        $body .= $this->checkbox('ENABLED', 'Enable IRIOS Media', $s->raw('ENABLED'), 'Sends the shopper events to IRIOS Media (only with consent) and shows its ads. Without it, or without the IRIOS Media domain and the Store ID, the store stays exactly as without the integration.');
        $body .= $this->text('JS_DOMAIN', 'IRIOS Media domain', $s->raw('JS_DOMAIN'), 'Without https:// or path, e.g. example.iriosmedia.online. irios-tracker.js and irios-loader.js are loaded from it.');
        $body .= $this->text('STORE_ID', 'Store ID', $s->raw('STORE_ID'), 'Numeric ID of the store in IRIOS Media.');
        $body .= $this->select('CONSENT_MODE', 'Consent', $s->raw('CONSENT_MODE'), [
            Settings::CONSENT_GOOGLE => 'Google Consent Mode v2 (recommended)',
            Settings::CONSENT_EXTERNAL => 'External consent platform (it calls window.IriosPrestaShop.setConsent(true | false))',
            Settings::CONSENT_ALWAYS => 'Always (consent handled elsewhere)',
        ], 'PrestaShop has no cookie notice of its own. Google Consent Mode v2: your cookie module (iubenda, Cookiebot, Axeptio…) sets it, and the visitor consents when ad_storage is granted and neither ad_user_data nor ad_personalization is denied. Until then, only contextual ads are requested: no identifiers, no IRIOS Media cookies and no events.');
        $body .= $this->checkbox('CHECK_UPDATES', 'Tell me about new versions', $s->raw('CHECK_UPDATES'), 'At most twice a day, your browser asks GitHub for the latest release of the module when you open this page. Nothing about the store is sent.');
        $body .= '<h4 class="irios-subtitle">Privacy</h4><p class="help-block">What a shopper looks at or buys can reveal their health (GDPR, art. 9), and ads cannot be based on profiles built with it (DSA, art. 26.3). On sensitive pages and searches no events are sent to IRIOS Media and the ads are requested without identifiers, as without consent; cart events leave out the sensitive products, and orders with a sensitive product are not sent to IRIOS Media.</p>';
        $body .= $this->row('Sensitive categories', $this->categories($s), 'Each category includes all its subcategories, also those created later. A product is sensitive if any of its categories is. A marked category that no longer exists is removed when you save.');
        $body .= $this->checkbox('SENSITIVE_SEARCHES', 'Treat all searches as sensitive', $s->raw('SENSITIVE_SEARCHES'), 'A search is free text and can reveal a health condition from any page. When checked, no search events are sent and the ads of the search results and of the live search are requested without identifiers.');

        return $this->panel('General', '', $body, false);
    }

    private function sponsored(Settings $s): string
    {
        $slots = Settings::rows($s->raw('SPONSORED_SLOTS'));
        $cells = function ($index, array $row) {
            return [
                '<input type="number" min="1" max="' . Validator::MAX_SLOTS . '" step="1" class="form-control" name="' . $this->name('SPONSORED_SLOTS', $index, 'position') . '" value="' . self::e(self::cell($row, 'position')) . '" placeholder="1">',
                '<input type="text" class="form-control" name="' . $this->name('SPONSORED_SLOTS', $index, 'ad_unit') . '" value="' . self::e(self::cell($row, 'ad_unit')) . '" placeholder="1234">',
                '<input type="text" class="form-control" name="' . $this->name('SPONSORED_SLOTS', $index, 'auth') . '" value="' . self::e(self::cell($row, 'auth')) . '" placeholder="ad unit auth">',
            ];
        };
        $body = $this->checkbox('SPONSORED_ENABLED', 'Enable Sponsored Products', $s->raw('SPONSORED_ENABLED'), 'Product ads in the search results and in the live search, with the same card as the other products and the ad label.', 'sponsored');
        $depends = '<div data-irios-depends="sponsored">';
        $depends .= $this->row('Search results positions', $this->table('irios-slots', ['Position', 'Ad unit ID', 'Auth'], $cells, $slots, 'Add position'), 'One ad per row. The position is the place in the results: 1 is the first product, counted in reading order (left to right, row by row). The same ad unit can take several positions. In the live search dropdown there is at most one ad, at the top: the one of the lowest position.');
        $depends .= $this->text('SPONSORED_LABEL', 'Sponsored label', $s->raw('SPONSORED_LABEL'), 'Text added to the sponsored cards. Empty: "Sponsored" in the language of each page. For advertising transparency, do not leave the ads without it.');
        $depends .= '</div>';

        return $this->panel('Sponsored Products', '', $body . $depends, false);
    }

    private function display(Settings $s): string
    {
        $rows = Settings::rows($s->raw('DISPLAY'));
        $cells = function ($index, array $row) {
            $position = '';
            foreach (self::POSITION_LABELS as $value => $label) {
                $unit = isset(Validator::POSITION_AD_UNITS[$value]) ? Validator::POSITION_AD_UNITS[$value] : '';
                $position .= '<option value="' . self::e($value) . '"' . ($unit !== '' ? ' data-ad-unit-name="' . self::e($unit) . '"' : '')
                    . (self::cell($row, 'position') === $value ? ' selected' : '') . '>' . self::e($label . ($unit !== '' ? ' (' . $unit . ')' : '')) . '</option>';
            }

            return [
                '<input type="text" class="form-control" name="' . $this->name('DISPLAY', $index, 'tag') . '" value="' . self::e(self::cell($row, 'tag')) . '" placeholder="home-main">',
                $this->options($this->name('DISPLAY', $index, 'format'), self::cell($row, 'format') ?: 'image', ['image' => 'Image', 'video' => 'Video']),
                $this->options($this->name('DISPLAY', $index, 'device'), self::cell($row, 'device') ?: 'all', ['all' => 'All', 'desktop' => 'Desktop', 'mobile' => 'Mobile']),
                '<input type="text" class="form-control" name="' . $this->name('DISPLAY', $index, 'ad_unit') . '" value="' . self::e(self::cell($row, 'ad_unit')) . '" placeholder="1234">',
                '<input type="text" class="form-control" name="' . $this->name('DISPLAY', $index, 'auth') . '" value="' . self::e(self::cell($row, 'auth')) . '" placeholder="ad unit auth">',
                '<select class="form-control irios-position" name="' . $this->name('DISPLAY', $index, 'position') . '">' . $position . '</select>',
            ];
        };
        $body = $this->checkbox('DISPLAY_ENABLED', 'Enable Display', $s->raw('DISPLAY_ENABLED'), 'Image and video ads in placements of the shop: in an automatic position, or placed by hand where you want them. When disabled, the placements placed by hand show nothing.', 'display');
        $depends = '<div data-irios-depends="display">';
        $depends .= $this->row('Placements', $this->table('irios-display', ['Tag', 'Format', 'Device', 'Ad unit ID', 'Auth', 'Position'], $cells, $rows, 'Add placement'), 'Tag in lowercase, without spaces; choosing a position with the tag empty fills it with the name of that position\'s ad unit (with -mobile for a Mobile row). Format: that of the ad unit in IRIOS Media. Device: the same spot can have one row per device (desktop from 768 px wide). Position: Manual only, placed by hand with {widget name=\'iriosmedia\' tag=\'TAG\'} in a template or <div data-irios-display="TAG"></div> in any HTML content (a CMS page, a text block); the home page is always placed by hand (home-main, home-secondary). Or automatic: above the category products, inside them, after them, the category sidebar (desktop only), before the product description or before the related products. In brackets, the name of the ad unit to create in IRIOS Media for that position (with -mobile at the end for the mobile one).');
        $depends .= $this->text('DISPLAY_IN_GRID_AFTER', 'Grid: after product', $s->raw('DISPLAY_IN_GRID_AFTER'), 'For the "Category: in grid" position: the placement goes after this product of the listing, the full width of the listing.', 'number');
        $depends .= '</div>';

        return $this->panel('Display (Image and Video)', '', $body . $depends, false);
    }

    private function push(Settings $s): string
    {
        $worker = parse_url(rtrim((string) $this->context->shop->getBaseURL(true, true), '/') . '/' . Storefront::SERVICE_WORKER_PATH, PHP_URL_PATH);
        $intro = 'Brand notifications for the shoppers who subscribe in their browser, only with consent. The service worker is served at ' . $worker
            . ' (friendly URLs must be on, as they are by default): send IRIOS Media that path, with the leading slash, to set it as the service worker of your store.';
        $body = $this->checkbox('PUSH_ENABLED', 'Enable Push Notifications', $s->raw('PUSH_ENABLED'), 'Ask shoppers to subscribe to IRIOS Media push notifications.', 'push');
        $depends = '<div data-irios-depends="push">';
        $depends .= $this->text('PUSH_AD_UNIT', 'Ad unit ID', $s->raw('PUSH_AD_UNIT'), '');
        $depends .= $this->text('PUSH_AUTH', 'Ad unit auth', $s->raw('PUSH_AUTH'), '');
        $depends .= $this->select('PUSH_TRIGGER', 'When to ask for permission', $s->raw('PUSH_TRIGGER'), [
            Settings::PUSH_AFTER_PURCHASE => 'After a purchase',
            Settings::PUSH_AFTER_PAGES => 'After a number of pages',
        ], 'The browser permission prompt is shown only with consent, never on a sensitive page: after a purchase (on the order confirmation page) or after a number of pages of the visit.');
        $depends .= '<div data-irios-pages>' . $this->text('PUSH_AFTER_PAGES', 'Number of pages', $s->raw('PUSH_AFTER_PAGES'), '', 'number') . '</div>';
        $depends .= $this->text('PUSH_REPEAT_DAYS', 'Ask again after (days)', $s->raw('PUSH_REPEAT_DAYS'), 'If the shopper says no (NO in the invitation, or the browser prompt closed without allowing), they are not invited again until these days have passed (0: on every visit). A shopper who leaves without answering is invited again on the next visit.', 'number');
        $depends .= '</div>';

        return $this->panel('Push Notifications', $intro, $body . $depends, true);
    }

    // ---- Sensitive categories: a folded tree of checkboxes (SEN-6) -----------------------------------------------

    private function categories(Settings $s): string
    {
        $field = Settings::PREFIX . 'SENSITIVE_CATEGORIES';
        $tree = $this->categoryTree();
        $marked = array_flip($s->view()['sensitiveCategories']);
        $paths = [];
        self::markedPaths($tree ?: [], $marked, $paths);
        $one = '%1$d category marked: %2$s';
        $many = '%1$d categories marked: %2$s';
        $html = '<div class="irios-cat-tree" role="group" data-none="No sensitive categories" data-one="' . self::e($one) . '" data-many="' . self::e($many)
            . '" data-show="Show categories" data-hide="Hide categories" data-limit="' . self::SUMMARY_NAMES . '">';
        $html .= '<input type="hidden" name="' . $field . '[]" value="">';
        $html .= '<p class="irios-cat-head"><span class="irios-cat-summary" aria-live="polite">' . self::e(self::summary($paths, $one, $many))
            . '</span> <button type="button" class="btn btn-link irios-cat-toggle" aria-expanded="false" aria-controls="irios-cat-panel">Show categories</button></p>';
        $html .= '<div class="irios-cat-panel" id="irios-cat-panel" hidden>';
        if ($tree === null) {
            // The categories cannot be read: what is saved is kept as it is (SEN-5, SEN-6)
            foreach (array_keys($marked) as $id) {
                $html .= '<input type="hidden" name="' . $field . '[]" value="' . (int) $id . '">';
            }
            $html .= '<p class="irios-cat-empty">The categories could not be read. The sensitive categories already saved are kept.</p>';
        } elseif ($tree === []) {
            $html .= '<p class="irios-cat-empty">The store has no product categories yet.</p>';
        } else {
            $html .= '<p class="irios-cat-search"><label class="sr-only" for="irios-cat-filter">Filter categories</label>'
                . '<input type="search" class="form-control irios-cat-filter" id="irios-cat-filter" placeholder="Filter categories" autocomplete="off"></p>'
                . '<p class="irios-cat-nomatch" hidden>No category matches the filter.</p>'
                . self::categoryList($tree, $marked, $field, false, 'irios-cat-root', true);
        }

        return $html . '</div></div>';
    }

    /**
     * The shop's categories below its root ("Home"), as a tree in the order of the back office: id, name, path
     * ("Parent > Child") and children.
     *
     * @return list<array{id: int, name: string, path: string, children: array}>|null null if they cannot be read
     */
    private function categoryTree(): ?array
    {
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;
        $root = (int) (new \Shop($idShop ?: (int) \Configuration::get('PS_SHOP_DEFAULT')))->id_category;
        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_category`, c.`id_parent`, cl.`name` FROM `' . _DB_PREFIX_ . 'category` c'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'category` r ON r.`id_category` = ' . $root . ' AND c.`nleft` > r.`nleft` AND c.`nright` < r.`nright`'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang
            . ' AND cl.`id_shop` = ' . ($idShop ?: (int) \Configuration::get('PS_SHOP_DEFAULT'))
            . ' ORDER BY c.`nleft` ASC'
        );
        if (!is_array($rows)) {
            return null;
        }
        $children = [];
        foreach ($rows as $row) {
            $children[(int) $row['id_parent']][] = ['id' => (int) $row['id_category'], 'name' => (string) $row['name']];
        }
        $build = function ($parent, $path) use (&$build, $children) {
            $nodes = [];
            foreach (isset($children[$parent]) ? $children[$parent] : [] as $child) {
                $name = $child['name'] !== '' ? $child['name'] : '#' . $child['id'];
                $full = $path === '' ? $name : $path . ' > ' . $name;
                $nodes[] = ['id' => $child['id'], 'name' => $name, 'path' => $full, 'children' => $build($child['id'], $full)];
            }

            return $nodes;
        };

        return $build($root, '');
    }

    /**
     * @param list<array{id: int, name: string, path: string, children: array}> $nodes
     * @param array<int, int> $marked
     */
    private static function categoryList(array $nodes, array $marked, string $field, bool $covered, string $id, bool $open): string
    {
        $html = '<ul class="irios-cat-list" id="' . self::e($id) . '"' . ($open ? '' : ' hidden') . '>';
        foreach ($nodes as $node) {
            $own = isset($marked[$node['id']]);
            $box = 'irios-cat-' . $node['id'];
            $list = 'irios-cat-children-' . $node['id'];
            $unfold = self::containsMarked($node['children'], $marked);
            $branch = $node['children'] === []
                ? '<span class="irios-cat-leaf" aria-hidden="true"></span>'
                : '<button type="button" class="irios-cat-branch" aria-expanded="' . ($unfold ? 'true' : 'false') . '" aria-controls="' . $list
                    . '"><span class="sr-only">Subcategories of ' . self::e($node['name']) . '</span></button>';
            $html .= '<li class="irios-cat-item' . ($covered ? ' is-included' : '') . '" data-path="' . self::e($node['path']) . '"><span class="irios-cat-row">'
                . $branch . '<input type="checkbox" id="' . $box . '" name="' . $field . '[]" value="' . (int) $node['id'] . '" data-marked="' . ($own ? '1' : '0') . '"'
                . ($own || $covered ? ' checked="checked"' : '') . ($covered ? ' disabled="disabled"' : '') . '> <label for="' . $box . '">' . self::e($node['name'])
                . '</label> <span class="irios-cat-included"' . ($covered ? '' : ' hidden') . '>included</span></span>'
                . ($node['children'] === [] ? '' : self::categoryList($node['children'], $marked, $field, $covered || $own, $list, $unfold))
                . '</li>';
        }

        return $html . '</ul>';
    }

    /**
     * @param list<array{id: int, name: string, path: string, children: array}> $nodes
     * @param array<int, int> $marked
     */
    private static function containsMarked(array $nodes, array $marked): bool
    {
        foreach ($nodes as $node) {
            if (isset($marked[$node['id']]) || self::containsMarked($node['children'], $marked)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Paths of the marked categories in the order of the tree; a mark below another one is included in it.
     *
     * @param list<array{id: int, name: string, path: string, children: array}> $nodes
     * @param array<int, int> $marked
     * @param list<string> $paths
     */
    private static function markedPaths(array $nodes, array $marked, array &$paths)
    {
        foreach ($nodes as $node) {
            if (isset($marked[$node['id']])) {
                $paths[] = $node['path'];
            } else {
                self::markedPaths($node['children'], $marked, $paths);
            }
        }
    }

    /** @param list<string> $paths */
    private static function summary(array $paths, string $one, string $many): string
    {
        if ($paths === []) {
            return 'No sensitive categories';
        }
        $names = implode(', ', array_slice($paths, 0, self::SUMMARY_NAMES)) . (count($paths) > self::SUMMARY_NAMES ? '…' : '');

        return sprintf(count($paths) === 1 ? $one : $many, count($paths), $names);
    }

    // ---- Form pieces (PrestaShop's back office markup) ---------------------------------------------------------------

    private function panel(string $title, string $intro, string $body, bool $last): string
    {
        return '<div class="panel"><div class="panel-heading">' . self::e($title) . '</div>'
            . ($intro !== '' ? '<p class="help-block">' . self::e($intro) . '</p>' : '')
            . '<div class="form-wrapper">' . $body . '</div>'
            . '<div class="panel-footer"><button type="submit" name="submitIriosMedia" value="1" class="btn btn-default pull-right"><i class="process-icon-save"></i> Save</button></div>'
            . '</div>';
    }

    private function row(string $label, string $control, string $help): string
    {
        return '<div class="form-group"><label class="control-label col-lg-3">' . self::e($label) . '</label><div class="col-lg-9">'
            . $control . ($help !== '' ? '<p class="help-block">' . self::e($help) . '</p>' : '') . '</div></div>';
    }

    private function staticRow(string $label, string $value): string
    {
        return $this->row($label, '<p class="form-control-static">' . $value . '</p>', '');
    }

    private function checkbox(string $key, string $label, string $value, string $help, string $toggle = ''): string
    {
        $name = Settings::PREFIX . $key;

        return $this->row($label, '<input type="hidden" name="' . $name . '" value="0"><div class="checkbox"><label><input type="checkbox" name="' . $name . '" value="1"'
            . ($value === '1' ? ' checked' : '') . ($toggle !== '' ? ' data-irios-toggle="' . $toggle . '"' : '') . '> ' . self::e($label) . '</label></div>', $help);
    }

    private function text(string $key, string $label, string $value, string $help, string $type = 'text'): string
    {
        return $this->row($label, '<input type="' . $type . '" class="form-control fixed-width-xxl" name="' . Settings::PREFIX . $key . '" value="' . self::e($value) . '"'
            . ($type === 'number' ? ' min="0" step="1"' : '') . '>', $help);
    }

    /** @param array<string, string> $options */
    private function select(string $key, string $label, string $value, array $options, string $help): string
    {
        return $this->row($label, $this->options(Settings::PREFIX . $key, $value, $options), $help);
    }

    /** @param array<string, string> $options */
    private function options(string $name, string $value, array $options): string
    {
        $html = '<select class="form-control" name="' . self::e($name) . '">';
        foreach ($options as $option => $label) {
            $html .= '<option value="' . self::e((string) $option) . '"' . ((string) $option === $value ? ' selected' : '') . '>' . self::e($label) . '</option>';
        }

        return $html . '</select>';
    }

    /**
     * A table of rows with "Add …" and a hidden template row (views/js/admin.js).
     *
     * @param list<string> $columns
     * @param list<array<string, mixed>> $rows
     */
    private function table(string $id, array $columns, callable $cells, array $rows, string $add): string
    {
        $html = '<table class="table irios-rows" id="' . $id . '" data-next="' . count($rows) . '"><thead><tr>';
        foreach ($columns as $column) {
            $html .= '<th>' . self::e($column) . '</th>';
        }
        $html .= '<th></th></tr></thead><tbody>';
        foreach (array_values($rows) as $index => $row) {
            $html .= '<tr class="irios-rows-row"><td>' . implode('</td><td>', $cells((string) $index, is_array($row) ? $row : [])) . '</td>'
                . '<td><a href="#" class="btn btn-default irios-rows-remove" title="Remove">×</a></td></tr>';
        }
        $template = '<tr class="irios-rows-template" hidden><td>' . implode('</td><td>', $cells('__i__', [])) . '</td>'
            . '<td><a href="#" class="btn btn-default irios-rows-remove" title="Remove">×</a></td></tr>';
        // The template's fields are not submitted until a copy of it is added
        $html .= str_replace(['<input ', '<select '], ['<input disabled ', '<select disabled '], $template);

        return $html . '</tbody></table><a href="#" class="btn btn-default irios-rows-add" data-table="' . $id . '"><i class="icon-plus"></i> ' . self::e($add) . '</a>';
    }

    private function name(string $key, string $index, string $column): string
    {
        return Settings::PREFIX . $key . '[' . $index . '][' . $column . ']';
    }

    /** @param array<string, mixed> $row */
    private static function cell(array $row, string $key): string
    {
        return isset($row[$key]) && is_scalar($row[$key]) ? (string) $row[$key] : '';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
