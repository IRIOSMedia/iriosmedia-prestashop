<?php
/**
 * IRIOS Media for PrestaShop
 *
 * @license GPL-2.0-or-later
 */

namespace IriosMedia\PrestaShop;

/**
 * IRIOS Media shopper events built on the server (product lines and cart changes), with the same rules as every IRIOS
 * Media integration: the product id is the one of the catalog sent to IRIOS Media (productId()), the unit price as
 * shown, rounded to 2 decimals, and the quantity ≥ 1. Pure, so it can be tested.
 */
class Events
{
    /**
     * Id of a product in IRIOS Media: "<id_product>" for a product without combinations and
     * "<id_product>-<id_product_attribute>" for a combination. Combination ids and product ids are separate sequences
     * in PrestaShop, so a combination alone could clash with a product.
     */
    public static function productId(int $idProduct, int $idProductAttribute = 0): string
    {
        return $idProductAttribute > 0 ? $idProduct . '-' . $idProductAttribute : (string) $idProduct;
    }

    /**
     * The product and combination of an IRIOS Media product id ("12" or "12-34"); null if it is not one.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function parseProductId(string $id): ?array
    {
        if (preg_match('/^([1-9][0-9]{0,9})(?:-([1-9][0-9]{0,9}))?$/', trim($id), $m) !== 1) {
            return null;
        }

        return [(int) $m[1], isset($m[2]) ? (int) $m[2] : 0];
    }

    /**
     * @param mixed $price
     * @param mixed $quantity
     *
     * @return array{id: string, price?: float, quantity: int}|null
     */
    public static function line(string $id, $price, $quantity = 1): ?array
    {
        if ($id === '' || $id === '0') {
            return null;
        }
        $line = ['id' => $id, 'quantity' => max(1, (int) round((float) $quantity))];
        if (is_numeric($price)) {
            $line['price'] = round((float) $price, 2);
        }

        return $line;
    }

    /** Event of a quantity change: the difference as add-to-cart or remove-from-cart; null without a change. */
    public static function cartChange(?array $line, float $before, float $after): ?array
    {
        $diff = (int) round($after - $before);
        if (!$line || $diff === 0) {
            return null;
        }
        $line['quantity'] = abs($diff);

        return ['id' => $diff > 0 ? 'add-to-cart' : 'remove-from-cart', 'products' => [$line]];
    }
}
