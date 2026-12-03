<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    public function testDomainWithoutSchemeOrPath(): void
    {
        $this->assertSame('shop.iriosmedia.online', Validator::normalizeDomain(' https://Shop.IriosMedia.online/ '));
        $this->assertSame('', Validator::normalizeDomain('https://shop.iriosmedia.online/path'));
        $this->assertSame('', Validator::normalizeDomain('not a domain'));
        $this->assertSame('', Validator::normalizeDomain(null));
    }

    public function testPositiveInt(): void
    {
        $this->assertTrue(Validator::isPositiveInt('12'));
        $this->assertTrue(Validator::isPositiveInt(3));
        $this->assertFalse(Validator::isPositiveInt('0'));
        $this->assertFalse(Validator::isPositiveInt('-1'));
        $this->assertFalse(Validator::isPositiveInt('1.5'));
        $this->assertFalse(Validator::isPositiveInt([]));
    }

    public function testSponsoredSlotsSortedAndGroupedByAdUnit(): void
    {
        $result = Validator::sponsoredSlots([
            ['position' => '3', 'ad_unit' => '10', 'auth' => 'a'],
            ['position' => '1', 'ad_unit' => '10', 'auth' => 'a'],
            ['position' => '', 'ad_unit' => '', 'auth' => ''],
            ['position' => '2', 'ad_unit' => '20', 'auth' => 'b'],
        ]);
        $this->assertSame([], $result['errors']);
        $this->assertSame([1, 2, 3], array_column($result['slots'], 'position'));
        $this->assertSame(
            [['adUnit' => 10, 'auth' => 'a', 'positions' => [1, 3]], ['adUnit' => 20, 'auth' => 'b', 'positions' => [2]]],
            Validator::sponsoredUnits($result['slots'])
        );
    }

    public function testSponsoredSlotsErrors(): void
    {
        $result = Validator::sponsoredSlots([
            ['position' => '51', 'ad_unit' => '10', 'auth' => 'a'],
            ['position' => '1', 'ad_unit' => '10', 'auth' => 'a'],
            ['position' => '1', 'ad_unit' => '11', 'auth' => 'b'],
            ['position' => '2', 'ad_unit' => 'x', 'auth' => 'b'],
        ]);
        $this->assertCount(3, $result['errors']);
        $this->assertCount(1, $result['slots']);
    }

    public function testDisplayRowsWithDefaultsAndTheSidebarOnDesktop(): void
    {
        $result = Validator::display([
            ['tag' => 'Home-Main', 'ad_unit' => '5', 'auth' => 'x', 'position' => ''],
            ['tag' => 'plp-sidebar', 'format' => 'video', 'device' => 'all', 'ad_unit' => '6', 'auth' => 'y', 'position' => 'category_sidebar'],
        ]);
        $this->assertSame([], $result['errors']);
        $this->assertSame('home-main', $result['display'][0]['tag']);
        $this->assertSame('banner', $result['display'][0]['type']);
        $this->assertSame('all', $result['display'][0]['device']);
        $this->assertSame('video', $result['display'][1]['type']);
        $this->assertSame('desktop', $result['display'][1]['device']);
    }

    public function testDisplayErrorsWhenSaving(): void
    {
        $result = Validator::display([
            ['tag' => 'bad tag', 'ad_unit' => '5', 'auth' => 'x'],
            ['tag' => 'a', 'ad_unit' => '5', 'auth' => 'x', 'position' => 'nowhere'],
            ['tag' => 'b', 'ad_unit' => '5', 'auth' => 'x', 'position' => 'category_sidebar', 'device' => 'all'],
            ['tag' => 'c', 'ad_unit' => '5', 'auth' => '', 'position' => ''],
            ['tag' => 'd', 'format' => 'gif', 'ad_unit' => '5', 'auth' => 'x'],
        ], true);
        $this->assertCount(5, $result['errors']);
        $this->assertSame([], $result['display']);
    }

    public function testEveryPositionHasTheNameOfItsAdUnit(): void
    {
        foreach (Validator::POSITIONS as $position) {
            if ($position !== '') {
                $this->assertArrayHasKey($position, Validator::POSITION_AD_UNITS);
            }
        }
        $this->assertSame(['plp-top', 'plp-in-grid', 'plp-bottom', 'plp-sidebar', 'pdp-main', 'pdp-secondary'], array_values(Validator::POSITION_AD_UNITS));
    }
}
