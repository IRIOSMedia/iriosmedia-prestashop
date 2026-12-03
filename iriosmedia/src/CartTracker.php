<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * Cart events computed on the server (EVE-2, EVE-5): add-to-cart and remove-from-cart with the difference of
 * quantity, and cart-view. The theme's AJAX cart calls do not tell the page what changed, so the change is measured
 * here, around PrestaShop's own update:
 *
 * - before (hooks actionCartUpdateQuantityBefore and actionObjectProductInCartDeleteBefore) the line's quantity is
 *   noted;
 * - after (hooks actionCartSave and actionObjectProductInCartDeleteAfter) the new quantity is read, and the difference
 *   is kept as a pending event of the cart (PendingEvents), which the browser picks up from the visitor context.
 *
 * A change that PrestaShop refused (no stock) leaves the quantity as it was: no event. Only on the storefront, with
 * consent, and never with a sensitive product (SEN-2b).
 */
class CartTracker
{
    /** @var array<string, array{cart: int, product: int, combination: int, before: int}> lines noted before a change */
    private static $noted = [];

    /**
     * A line is about to change: its quantity now.
     */
    public static function before(\Cart $cart, int $idProduct, int $idProductAttribute): void
    {
        if (!$cart->id || $idProduct <= 0 || !self::tracking()) {
            return;
        }
        $key = $cart->id . '/' . $idProduct . '/' . $idProductAttribute;
        if (!isset(self::$noted[$key])) {
            self::$noted[$key] = [
                'cart' => (int) $cart->id,
                'product' => $idProduct,
                'combination' => $idProductAttribute,
                'before' => self::quantity($cart, $idProduct, $idProductAttribute),
            ];
        }
    }

    /**
     * The cart was saved (or a line deleted): the events of the lines noted before.
     */
    public static function after(\Cart $cart): void
    {
        foreach (self::$noted as $key => $line) {
            if ($line['cart'] !== (int) $cart->id) {
                continue;
            }
            unset(self::$noted[$key]);
            $now = self::quantity($cart, $line['product'], $line['combination']);
            if ($now === $line['before'] || self::sensitive([$line['product']])) {
                continue;
            }
            $event = Events::cartChange(
                Events::line(
                    Events::productId($line['product'], $line['combination']),
                    Catalog::shownPrice($line['product'], $line['combination'])
                ),
                (float) $line['before'],
                (float) $now
            );
            PendingEvents::add((int) $cart->id, $event);
        }
    }

    /**
     * The cart page: cart-view with the lines of the cart, without the sensitive ones; nothing if none is left.
     */
    public static function viewed(\Cart $cart): void
    {
        if (!$cart->id || !self::tracking()) {
            return;
        }
        $products = $cart->getProducts();
        $ids = [];
        foreach ($products as $row) {
            $ids[] = (int) $row['id_product'];
        }
        $sensitive = self::sensitivity()->sensitiveProducts($ids);
        $withTax = Catalog::pricesWithTax();
        $lines = [];
        foreach ($products as $row) {
            if (isset($sensitive[(int) $row['id_product']])) {
                continue;
            }
            $line = Events::line(
                Events::productId((int) $row['id_product'], (int) $row['id_product_attribute']),
                $withTax ? $row['price_wt'] : $row['price'],
                $row['cart_quantity']
            );
            if ($line) {
                $lines[] = $line;
            }
        }
        if ($lines !== []) {
            PendingEvents::add((int) $cart->id, ['id' => 'cart-view', 'products' => $lines]);
        }
    }

    /** Storefront requests of a configured shop with consent only. */
    private static function tracking(): bool
    {
        $context = \Context::getContext();
        if (!$context->controller instanceof \FrontController) {
            return false;
        }
        $settings = Settings::load();

        return $settings->isConfigured() && Consent::granted($settings, $_COOKIE);
    }

    /**
     * @param list<int> $ids
     */
    private static function sensitive(array $ids): bool
    {
        return self::sensitivity()->anySensitive($ids);
    }

    private static function sensitivity(): Sensitivity
    {
        return new Sensitivity(Settings::load());
    }

    /** The line's quantity, read from the database (never PrestaShop's query cache: it changes in this request). */
    private static function quantity(\Cart $cart, int $idProduct, int $idProductAttribute): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COALESCE(SUM(`quantity`), 0) FROM `' . _DB_PREFIX_ . 'cart_product`'
            . ' WHERE `id_cart` = ' . (int) $cart->id . ' AND `id_product` = ' . (int) $idProduct
            . ' AND `id_product_attribute` = ' . (int) $idProductAttribute,
            false
        );
    }
}
