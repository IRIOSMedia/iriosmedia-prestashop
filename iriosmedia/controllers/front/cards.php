<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

use IriosMedia\PrestaShop\Events;
use IriosMedia\PrestaShop\Http\Json;
use IriosMedia\PrestaShop\Settings;
use PrestaShop\PrestaShop\Adapter\Image\ImageRetriever;
use PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter;
use PrestaShop\PrestaShop\Adapter\Product\PriceFormatter;
use PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever;

/**
 * GET ?ids=12,12-34: the cards of the Sponsored Products that won an auction (ANU-4), as the theme renders them in a
 * listing (catalog/_partials/miniatures/product.tpl), with today's price and stock: {"cards": [{id, productId, link,
 * title, image, priceHtml}], "html": "…"}. Only products the shop shows (active, visible, in this shop); at most 20.
 * Never cached: prices and stock change, and a logged-in customer may have their own prices.
 */
class IriosmediaCardsModuleFrontController extends ModuleFrontController
{
    const MAX_CARDS = 20;

    protected $content_only = true;

    public function init()
    {
        parent::init();
        $this->ajax = true;
    }

    public function displayAjax()
    {
        if (!Settings::load()->isConfigured()) {
            Json::send(['cards' => [], 'html' => ''], 404);

            return;
        }
        try {
            Json::send($this->cards($this->requestedIds()));
        } catch (\Throwable $e) {
            Json::send(['cards' => [], 'html' => '']);
        }
    }

    protected function canonicalRedirection($canonical_url = '')
    {
    }

    /**
     * @return list<array{0: string, 1: int, 2: int}> [IRIOS Media id, product, combination], at most MAX_CARDS
     */
    private function requestedIds(): array
    {
        $ids = [];
        foreach (explode(',', (string) Tools::getValue('ids')) as $id) {
            $parsed = Events::parseProductId($id);
            if ($parsed !== null && !isset($ids[trim($id)])) {
                $ids[trim($id)] = [trim($id), $parsed[0], $parsed[1]];
            }
        }

        return array_slice(array_values($ids), 0, self::MAX_CARDS);
    }

    /**
     * @param list<array{0: string, 1: int, 2: int}> $ids
     *
     * @return array{cards: list<array<string, mixed>>, html: string}
     */
    private function cards(array $ids): array
    {
        if ($ids === []) {
            return ['cards' => [], 'html' => ''];
        }
        $assembler = new ProductAssembler($this->context);
        $presenterFactory = new ProductPresenterFactory($this->context);
        $settings = $presenterFactory->getPresentationSettings();
        $presenter = new ProductListingPresenter(
            new ImageRetriever($this->context->link),
            $this->context->link,
            new PriceFormatter(),
            new ProductColorsRetriever(),
            $this->context->getTranslator()
        );
        $cards = [];
        $html = '';
        foreach ($ids as $id) {
            list($iriosId, $idProduct, $idProductAttribute) = $id;
            if (!$this->visible($idProduct, $idProductAttribute)) {
                continue; // not shown by the shop: neither shown nor tracked
            }
            $product = $presenter->present(
                $settings,
                $assembler->assembleProduct(['id_product' => $idProduct, 'id_product_attribute' => $idProductAttribute]),
                $this->context->language
            );
            $this->context->smarty->assign(['product' => $product, 'position' => 0, 'productClasses' => '']);
            $html .= $this->context->smarty->fetch('catalog/_partials/miniatures/product.tpl');
            $cover = isset($product['cover']['bySize']['small_default']['url']) ? $product['cover']['bySize']['small_default']['url']
                : (isset($product['cover']['small']['url']) ? $product['cover']['small']['url'] : '');
            $cards[] = [
                'id' => $iriosId,
                'productId' => $idProduct,
                'link' => (string) $product['url'],
                'title' => (string) $product['name'],
                'image' => (string) $cover,
                'priceHtml' => isset($product['price']) && $settings->showPrices ? htmlspecialchars((string) $product['price'], ENT_QUOTES) : '',
            ];
        }

        return ['cards' => $cards, 'html' => $html];
    }

    /** Active, visible in listings or search, available in this shop, and the combination is the product's. */
    private function visible(int $idProduct, int $idProductAttribute): bool
    {
        $row = Db::getInstance()->getRow(
            'SELECT ps.`active`, ps.`visibility` FROM `' . _DB_PREFIX_ . 'product_shop` ps'
            . ' WHERE ps.`id_product` = ' . (int) $idProduct . ' AND ps.`id_shop` = ' . (int) $this->context->shop->id
        );
        if (!is_array($row) || !(int) $row['active'] || $row['visibility'] === 'none') {
            return false;
        }
        if ($idProductAttribute <= 0) {
            return true;
        }

        return (int) Db::getInstance()->getValue(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_attribute_shop` WHERE `id_product_attribute` = ' . (int) $idProductAttribute
            . ' AND `id_shop` = ' . (int) $this->context->shop->id
        ) === $idProduct;
    }
}
