<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Dates;
use IriosMedia\PrestaShop\Feed\Orders;
use IriosMedia\PrestaShop\Feed\Paging;
use IriosMedia\PrestaShop\Feed\Products;
use IriosMedia\PrestaShop\Revocations;
use IriosMedia\PrestaShop\Sensitivity;
use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\StockNotice;
use PHPUnit\Framework\TestCase;

class FeedTest extends TestCase
{
    /** An order of 2 lines (100 + 50 without tax, 21 % VAT), 10 of shipping, a 15 coupon and a free shipping rule */
    private function order(): array
    {
        return [
            'total_products' => '150.00', 'total_products_wt' => '181.50',
            'total_shipping_tax_excl' => '10.00', 'total_shipping_tax_incl' => '12.10',
            'total_wrapping_tax_excl' => '0.00', 'total_wrapping_tax_incl' => '0.00',
            'total_discounts_tax_excl' => '25.00', 'total_discounts_tax_incl' => '30.25',
            'total_paid_tax_excl' => '135.00', 'total_paid_tax_incl' => '163.35',
        ];
    }

    public function testFreeShippingIsACheaperShippingNotADiscount(): void
    {
        $amounts = Orders::amounts($this->order(), ['excl' => 10.0, 'incl' => 12.1]);
        $this->assertEqualsWithDelta(0.0, $amounts['shipping_excl_tax'], 0.0001);
        $this->assertEqualsWithDelta(15.0, $amounts['discount_excl_tax'], 0.0001);
        $this->assertEqualsWithDelta(28.35, $amounts['tax'], 0.0001);
        // IMP-4: total = subtotal - discount + shipping + tax
        $this->assertEqualsWithDelta(163.35, 150.0 - $amounts['discount_excl_tax'] + $amounts['shipping_excl_tax'] + $amounts['tax'], 0.0001);
    }

    public function testTheTotalsAddUpWithoutFreeShippingAndWithGiftWrapping(): void
    {
        $order = ['total_wrapping_tax_excl' => '2.00', 'total_wrapping_tax_incl' => '2.42', 'total_discounts_tax_excl' => '15.00',
            'total_discounts_tax_incl' => '18.15', 'total_paid_tax_excl' => '147.00', 'total_paid_tax_incl' => '177.87'] + $this->order();
        $amounts = Orders::amounts($order, ['excl' => 0.0, 'incl' => 0.0]);
        $this->assertEqualsWithDelta(12.0, $amounts['shipping_excl_tax'], 0.0001);
        $this->assertEqualsWithDelta(2.52, $amounts['shipping_tax'], 0.0001); // 2.10 of the shipping and 0.42 of the wrapping
        $this->assertEqualsWithDelta(177.87, 150.0 - $amounts['discount_excl_tax'] + $amounts['shipping_excl_tax'] + $amounts['tax'], 0.0001);
    }

    public function testEachLineGetsItsShareOfTheDiscount(): void
    {
        $items = Orders::items([
            ['product_id' => '3', 'product_attribute_id' => '7', 'product_reference' => 'A', 'product_quantity' => '2',
                'unit_price_tax_excl' => '50', 'unit_price_tax_incl' => '60.5', 'total_price_tax_excl' => '100', 'total_price_tax_incl' => '121'],
            ['product_id' => '4', 'product_attribute_id' => '0', 'product_reference' => 'B', 'product_quantity' => '1',
                'unit_price_tax_excl' => '50', 'unit_price_tax_incl' => '60.5', 'total_price_tax_excl' => '50', 'total_price_tax_incl' => '60.5'],
            ['product_id' => '5', 'product_attribute_id' => '0', 'product_reference' => 'C', 'product_quantity' => '0',
                'unit_price_tax_excl' => '1', 'unit_price_tax_incl' => '1', 'total_price_tax_excl' => '0', 'total_price_tax_incl' => '0'],
        ], 15.0, 150.0);
        $this->assertCount(2, $items);
        $this->assertSame('3-7', $items[0]['product_id']);
        $this->assertSame('3', $items[0]['parent_id']);
        $this->assertSame('10.00', $items[0]['row_discount_excl_tax']);
        $this->assertSame('45.00', $items[0]['price_after_discounts_excl_tax']);
        $this->assertSame('54.45', $items[0]['price_after_discounts_incl_tax']);
        $this->assertSame('4', $items[1]['product_id']);
        $this->assertNull($items[1]['parent_id']);
        $this->assertSame('5.00', $items[1]['row_discount_excl_tax']);
        $this->assertSame('10.50', $items[1]['row_tax']);
    }

    public function testPagingByDateAndCursor(): void
    {
        $paging = Paging::fromParams(['updated_since' => '2026-12-01T10:00:00Z', 'limit' => '1000'], 'Europe/Madrid');
        $this->assertSame(500, $paging->limit);
        $this->assertSame('2026-12-01 10:59:59', $paging->since);
        $cursor = Paging::cursor('2026-12-01 11:00:00', 42);
        $next = Paging::fromParams(['cursor' => $cursor, 'updated_since' => '2020-01-01T00:00:00Z'], 'UTC');
        $this->assertSame('2026-12-01 11:00:00', $next->since);
        $this->assertSame(42, $next->afterId);
        $this->assertSame("(d > '2026-12-01 11:00:00' OR (d = '2026-12-01 11:00:00' AND i > 42))", $next->where('d', 'i'));
        $this->assertSame('1', Paging::fromParams([], 'UTC')->where('d', 'i'));
        [$page, $cursorAfter] = $next->page([['d' => '2026-12-01 12:00:00', 'i' => 1]], 'd', 'i');
        $this->assertNull($cursorAfter);
        $this->assertCount(1, $page);
    }

    public function testInvalidCursorOrDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Paging::fromParams(['cursor' => 'not-a-cursor'], 'UTC');
    }

    public function testDatesOfTheShopAsUtc(): void
    {
        $this->assertSame('2026-07-01T08:00:00Z', Dates::toIso('2026-07-01 10:00:00', 'Europe/Madrid'));
        $this->assertNull(Dates::toIso('0000-00-00 00:00:00', 'Europe/Madrid'));
        $this->assertSame('2026-01-01 11:00:00', Dates::fromIso('2026-01-01T10:00:00Z', 'Europe/Madrid'));
        $this->assertNull(Dates::fromIso('yesterday-ish', 'UTC'));
    }

    public function testPlainTextDescription(): void
    {
        $this->assertSame('Soft cotton & a slim fit. Wash cold.', Products::plainText('<p>Soft cotton &amp; a slim fit.</p><p>Wash  cold.</p>'));
    }

    public function testStockNotices(): void
    {
        $this->assertSame('', StockNotice::url(new Settings([])));
        $this->assertSame(
            'https://shop.iriosmedia.online/v1/webhooks/prestashop/7',
            StockNotice::url(new Settings(['ENABLED' => '1', 'JS_DOMAIN' => 'shop.iriosmedia.online', 'STORE_ID' => '7']))
        );
        $this->assertSame(['3', '4'], StockNotice::productIds([['product_id' => '3'], ['product_id' => '3'], ['product_id' => '4'], ['product_id' => '0']]));
        $this->assertCount(100, StockNotice::productIds(array_map(function ($i) {
            return ['product_id' => $i];
        }, range(1, 150))));
        $this->assertSame(base64_encode(hash_hmac('sha256', '{"product_ids":["3"]}', 's', true)), StockNotice::signature('{"product_ids":["3"]}', 's'));
    }

    public function testRevocationUidsOnlyTheOnesItHas(): void
    {
        $this->assertSame(['crm' => '7', 'browser_id' => 'b'], Revocations::uidsOf(['crm' => '7', 'email_sha256' => null, 'phone_sha256' => '', 'browser_id' => 'b']));
    }

    public function testNestedSetRanges(): void
    {
        $this->assertTrue(Sensitivity::inRanges(5, 6, [[2, 10]]));
        $this->assertTrue(Sensitivity::inRanges(2, 10, [[2, 10]]));
        $this->assertFalse(Sensitivity::inRanges(11, 12, [[2, 10]]));
    }
}
