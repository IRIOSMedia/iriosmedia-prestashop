<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Page context of the page being rendered: its type from the front controller (PageContext::BY_CONTROLLER) and what
 * that type requires, the events that only carry catalog data, and the combinations of a product page. Nothing about
 * the visitor: the page may be cached by a cache module or a proxy (TIE-3).
 */
class PageResolver
{
    /** @var \Context */
    private $context;

    /** @var Sensitivity */
    private $sensitivity;

    /** @var string */
    private $controller;

    public function __construct(\Context $context, Sensitivity $sensitivity)
    {
        $this->context = $context;
        $this->sensitivity = $sensitivity;
        $controller = $context->controller;
        $this->controller = $controller instanceof \FrontController && isset($controller->php_self)
            ? (string) $controller->php_self : '';
    }

    public function pageType(): string
    {
        return isset(PageContext::BY_CONTROLLER[$this->controller]) ? PageContext::BY_CONTROLLER[$this->controller] : '';
    }

    /** @return array{pageType: string, category?: list<string>, searchQuery?: string} */
    public function context(): array
    {
        $type = $this->pageType();
        if ($type === 'CATEGORY') {
            return PageContext::context($type, ['category' => $this->categoryPath($this->categoryId())]);
        }
        if ($type === 'PRODUCT_DETAIL') {
            $product = $this->productId();
            $category = $product > 0 ? Catalog::deepestCategory($product, $this->shopId()) : null;

            return PageContext::context($type, ['category' => $category ? $this->categoryPath($category) : []]);
        }
        if ($type === 'SEARCH') {
            return PageContext::context($type, ['searchQuery' => $this->searchQuery()]);
        }

        return PageContext::context($type);
    }

    /**
     * Whether this page is sensitive: a page of a sensitive category, of a sensitive product, or a search when every
     * search is. A category page whose category cannot be read is sensitive when there are sensitive categories.
     */
    public function sensitive(): bool
    {
        $type = $this->pageType();
        if ($type === 'SEARCH') {
            return $this->sensitivity->searches();
        }
        if (!$this->sensitivity->enabled()) {
            return false;
        }
        if ($type === 'CATEGORY') {
            $category = $this->categoryId();

            return $category <= 0 || $this->sensitivity->isCategory($category);
        }
        if ($type === 'PRODUCT_DETAIL') {
            $product = $this->productId();

            // A product page with no product reveals nothing
            return $product > 0 && $this->sensitivity->anySensitive([$product]);
        }

        return false;
    }

    /**
     * Events of this page that only carry catalog data: category-view, search, product-view and checkout-step.
     * page-view is sent by the browser; the cart events come from the server (PendingEvents). None on a sensitive
     * page; checkout-step is never sensitive (SEN-2b).
     *
     * @return list<array<string, mixed>>
     */
    public function events(): array
    {
        if ($this->controller === 'order') {
            return [['id' => 'checkout-step', 'value' => 'checkout']];
        }
        if ($this->sensitive()) {
            return [];
        }
        $type = $this->pageType();
        if ($type === 'CATEGORY') {
            $path = $this->categoryPath($this->categoryId());

            return $path ? [['id' => 'category-view', 'value' => implode(' > ', $path)]] : [];
        }
        if ($type === 'SEARCH') {
            $query = trim($this->searchQuery());

            return $query !== '' ? [['id' => 'search', 'value' => mb_substr($query, 0, 255, 'UTF-8')]] : [];
        }
        if ($type === 'PRODUCT_DETAIL') {
            $product = $this->productId();
            if ($product <= 0) {
                return [];
            }
            $combination = $this->requestedCombination($product);
            $line = Events::line(
                Events::productId($product, $combination),
                Catalog::shownPrice($product, $combination),
                1
            );

            return $line ? [['id' => 'product-view', 'products' => [$line]]] : [];
        }

        return [];
    }

    /**
     * Combinations of the product of this page, for the product-view of the one the shopper chooses.
     *
     * @return list<array<string, mixed>>|null
     */
    public function variants(): ?array
    {
        if ($this->pageType() !== 'PRODUCT_DETAIL' || $this->productId() <= 0) {
            return null;
        }
        $variants = Catalog::variants($this->productId(), $this->shopId());
        if ($variants === null) {
            return null;
        }
        foreach ($variants as $i => $variant) {
            unset($variants[$i]['combination']);
        }

        return $variants;
    }

    /** The search text of a search results page. */
    public function searchQuery(): string
    {
        $query = \Tools::getValue('s');
        if (!is_string($query) || trim($query) === '') {
            $query = \Tools::getValue('search_query');
        }

        return is_string($query) ? trim($query) : '';
    }

    /**
     * The combination shown first: the one in the URL (a link to a combination), else the representative one.
     */
    private function requestedCombination(int $product): int
    {
        $requested = (int) \Tools::getValue('id_product_attribute');
        if ($requested > 0 && (int) \Db::getInstance()->getValue(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product_attribute` = ' . $requested
        ) === $product) {
            return $requested;
        }

        return Catalog::representativeCombination($product, $this->shopId());
    }

    /** @return list<string> */
    private function categoryPath(?int $idCategory): array
    {
        return $idCategory ? Catalog::categoryPath($idCategory, (int) $this->context->language->id, $this->shopId()) : [];
    }

    private function categoryId(): int
    {
        $controller = $this->context->controller;
        if (method_exists($controller, 'getCategory')) {
            try {
                $category = $controller->getCategory();
                if ($category instanceof \Category && $category->id) {
                    return (int) $category->id;
                }
            } catch (\Throwable $e) {
                // falls back to the request
            }
        }

        return (int) \Tools::getValue('id_category');
    }

    private function productId(): int
    {
        $controller = $this->context->controller;
        if (method_exists($controller, 'getProduct')) {
            try {
                $product = $controller->getProduct();
                if ($product instanceof \Product && $product->id) {
                    return (int) $product->id;
                }
            } catch (\Throwable $e) {
                // falls back to the request
            }
        }

        return (int) \Tools::getValue('id_product');
    }

    private function shopId(): int
    {
        return (int) $this->context->shop->id;
    }
}
