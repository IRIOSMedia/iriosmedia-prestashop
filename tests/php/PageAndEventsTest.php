<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Consent;
use IriosMedia\PrestaShop\Events;
use IriosMedia\PrestaShop\PageContext;
use IriosMedia\PrestaShop\Settings;
use IriosMedia\PrestaShop\Storefront;
use PHPUnit\Framework\TestCase;

class PageAndEventsTest extends TestCase
{
    public function testEveryPageTypeWithWhatItRequires(): void
    {
        $this->assertSame(['pageType' => 'HOMEPAGE'], PageContext::context('HOMEPAGE'));
        $this->assertSame(['pageType' => 'CATEGORY', 'category' => ['Men', 'Shirts']], PageContext::context('CATEGORY', ['category' => [' Men ', '', 'Shirts']]));
        $this->assertSame(['pageType' => ''], PageContext::context('CATEGORY', ['category' => []]));
        $this->assertSame(['pageType' => ''], PageContext::context('SEARCH', ['searchQuery' => '  ']));
        $this->assertSame(['pageType' => ''], PageContext::context('UNKNOWN'));
        $this->assertSame(255, mb_strlen(PageContext::context('SEARCH', ['searchQuery' => str_repeat('é', 300)])['searchQuery']));
    }

    public function testPrestaShopControllers(): void
    {
        $this->assertSame('HOMEPAGE', PageContext::BY_CONTROLLER['index']);
        $this->assertSame('CHECKOUT', PageContext::BY_CONTROLLER['order']);
        $this->assertSame('CONFIRMATION', PageContext::BY_CONTROLLER['order-confirmation']);
        $this->assertSame('MERCHANDISING', PageContext::BY_CONTROLLER['manufacturer']);
    }

    public function testDeepestCategoryAndLowestIdOnATie(): void
    {
        $this->assertSame(4, PageContext::deepest([12 => 3, 9 => 4, 4 => 4]));
        $this->assertNull(PageContext::deepest([]));
    }

    public function testProductIdsOfCombinations(): void
    {
        $this->assertSame('12', Events::productId(12));
        $this->assertSame('12-34', Events::productId(12, 34));
        $this->assertSame([12, 34], Events::parseProductId('12-34'));
        $this->assertSame([12, 0], Events::parseProductId(' 12 '));
        $this->assertNull(Events::parseProductId('12-'));
        $this->assertNull(Events::parseProductId('0'));
        $this->assertNull(Events::parseProductId('a-1'));
    }

    public function testCartChangesWithTheDifference(): void
    {
        $line = Events::line('1-2', '10.005', 1);
        $this->assertSame(['id' => 'add-to-cart', 'products' => [['id' => '1-2', 'quantity' => 2, 'price' => 10.01]]], Events::cartChange($line, 1, 3));
        $this->assertSame('remove-from-cart', Events::cartChange($line, 3, 0)['id']);
        $this->assertNull(Events::cartChange($line, 2, 2));
    }

    public function testConsentFromTheCookie(): void
    {
        $external = new Settings(['CONSENT_MODE' => 'external']);
        $this->assertTrue(Consent::granted($external, ['irios_consent' => '1']));
        $this->assertFalse(Consent::granted($external, ['irios_consent' => '0']));
        $this->assertFalse(Consent::granted($external, []));
        $this->assertFalse(Consent::granted($external, ['irios_consent' => ['1']]));
        $this->assertTrue(Consent::granted(new Settings(['CONSENT_MODE' => 'always']), []));
        $this->assertTrue(Consent::granted(new Settings([]), ['irios_consent' => '1']));
        $this->assertNull(Consent::answer(['irios_consent' => 'x']));
    }

    public function testLanguageOfTheAuctions(): void
    {
        $this->assertSame('es-ES', Storefront::language('es-ES'));
        $this->assertSame('es-ES', Storefront::language('es_es'));
        $this->assertSame('es', Storefront::language('es-419'));
        $this->assertSame('fr', Storefront::language('', 'fr'));
        $this->assertNull(Storefront::language('', '1'));
    }

    public function testLiveSearchTakesTheAdUnitOfTheLowestPosition(): void
    {
        $this->assertSame(
            [['adUnit' => 20, 'auth' => 'b', 'positions' => [1]]],
            Storefront::liveSearchUnits([['adUnit' => 10, 'auth' => 'a', 'positions' => [3]], ['adUnit' => 20, 'auth' => 'b', 'positions' => [2, 5]]])
        );
        $this->assertNull(Storefront::liveSearchUnits([]));
    }

    public function testTheInlineQueueIsOneLineOfEs5(): void
    {
        $this->assertStringNotContainsString("\n", Storefront::QUEUE_SCRIPT);
        $this->assertStringContainsString('w.IriosPrestaShop={_queued:true', Storefront::QUEUE_SCRIPT);
    }
}
