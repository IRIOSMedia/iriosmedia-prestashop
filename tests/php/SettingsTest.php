<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Admin\SettingsForm;
use IriosMedia\PrestaShop\Settings;
use PHPUnit\Framework\TestCase;

class SettingsTest extends TestCase
{
    public function testDefaultsOfTheStandard(): void
    {
        $view = (new Settings([]))->view();
        $this->assertFalse($view['configured']);
        $this->assertSame('google_consent_mode', $view['consentMode']);
        $this->assertTrue($view['checkUpdates']);
        $this->assertSame(6, $view['displayInGridAfter']);
        $this->assertNull($view['push']);
        $this->assertFalse($view['sensitiveSearches']);
        $this->assertSame([], $view['sensitiveCategories']);
    }

    public function testConfiguredOnlyWhenEnabledWithDomainAndStore(): void
    {
        $this->assertTrue((new Settings(['ENABLED' => '1', 'JS_DOMAIN' => 'shop.iriosmedia.online', 'STORE_ID' => '7']))->isConfigured());
        $this->assertFalse((new Settings(['ENABLED' => '0', 'JS_DOMAIN' => 'shop.iriosmedia.online', 'STORE_ID' => '7']))->isConfigured());
        $this->assertFalse((new Settings(['ENABLED' => '1', 'JS_DOMAIN' => 'https://x/y', 'STORE_ID' => '7']))->isConfigured());
        $this->assertFalse((new Settings(['ENABLED' => '1', 'JS_DOMAIN' => 'shop.iriosmedia.online', 'STORE_ID' => 'abc']))->isConfigured());
    }

    public function testBlocksOnlyWhenEnabled(): void
    {
        $raw = [
            'SPONSORED_SLOTS' => '[{"position":1,"ad_unit":10,"auth":"a"}]',
            'DISPLAY' => '[{"tag":"home-main","ad_unit":5,"auth":"x","position":""}]',
            'PUSH_AD_UNIT' => '9',
            'PUSH_AUTH' => 'p',
        ];
        $off = (new Settings($raw))->view();
        $this->assertSame([], $off['sponsoredUnits']);
        $this->assertSame([], $off['display']);
        $this->assertNull($off['push']);
        $on = (new Settings($raw + ['SPONSORED_ENABLED' => '1', 'DISPLAY_ENABLED' => '1', 'PUSH_ENABLED' => '1', 'PUSH_TRIGGER' => 'after_pages', 'PUSH_REPEAT_DAYS' => '0']))->view();
        $this->assertSame([['adUnit' => 10, 'auth' => 'a', 'positions' => [1]]], $on['sponsoredUnits']);
        $this->assertSame('home-main', $on['display'][0]['tag']);
        $this->assertSame(['id' => 9, 'auth' => 'p', 'trigger' => 'after_pages', 'afterPages' => 2, 'repeatDays' => 0], $on['push']);
    }

    public function testCategoryIds(): void
    {
        $this->assertSame([3, 12], Settings::ids('[12,"3","x",0,12]'));
        $this->assertSame([4, 5], Settings::ids('5,4'));
        $this->assertSame([], Settings::ids(null));
    }

    public function testJsonKeptWithoutCharactersPrestaShopStrips(): void
    {
        $json = Settings::json([['auth' => '<a&b>']]);
        $this->assertStringNotContainsString('<', $json);
        $this->assertSame([['auth' => '<a&b>']], json_decode($json, true));
    }

    public function testTheFormSavesNothingWithAnError(): void
    {
        $result = SettingsForm::validate([
            'IRIOSMEDIA_ENABLED' => '1',
            'IRIOSMEDIA_JS_DOMAIN' => 'shop.iriosmedia.online',
            'IRIOSMEDIA_STORE_ID' => '',
        ]);
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('Store ID', implode(' ', $result['errors']));
    }

    public function testABlockCannotBeEnabledWithoutWhatItNeeds(): void
    {
        $errors = SettingsForm::validate([
            'IRIOSMEDIA_SPONSORED_ENABLED' => '1',
            'IRIOSMEDIA_DISPLAY_ENABLED' => '1',
            'IRIOSMEDIA_PUSH_ENABLED' => '1',
        ])['errors'];
        $this->assertSame([
            'Enable Sponsored Products needs at least one search results position.',
            'Enable Display needs at least one placement.',
            'Enable Push Notifications needs the Ad unit ID and the Ad unit auth.',
        ], $errors);
    }

    public function testTheFormKeepsOnlyTheRealRowsAndMarkedCategories(): void
    {
        $result = SettingsForm::validate([
            'IRIOSMEDIA_ENABLED' => '1',
            'IRIOSMEDIA_JS_DOMAIN' => 'https://shop.iriosmedia.online',
            'IRIOSMEDIA_STORE_ID' => '7',
            'IRIOSMEDIA_CONSENT_MODE' => 'external',
            'IRIOSMEDIA_SENSITIVE_CATEGORIES' => ['', '12', '4'],
            'IRIOSMEDIA_SPONSORED_ENABLED' => '1',
            'IRIOSMEDIA_SPONSORED_SLOTS' => [
                '__i__' => ['position' => '', 'ad_unit' => '', 'auth' => ''],
                '0' => ['position' => '2', 'ad_unit' => '10', 'auth' => 'a'],
            ],
            'IRIOSMEDIA_DISPLAY' => [['tag' => '', 'format' => 'image', 'device' => 'all', 'ad_unit' => '', 'auth' => '', 'position' => '']],
        ]);
        $this->assertSame([], $result['errors']);
        $this->assertSame('shop.iriosmedia.online', $result['values']['JS_DOMAIN']);
        $this->assertSame('external', $result['values']['CONSENT_MODE']);
        $this->assertSame('[4,12]', $result['values']['SENSITIVE_CATEGORIES']);
        $this->assertSame([['position' => 2, 'ad_unit' => 10, 'auth' => 'a']], json_decode($result['values']['SPONSORED_SLOTS'], true));
        $this->assertSame('[]', $result['values']['DISPLAY']);
        $this->assertSame('6', $result['values']['DISPLAY_IN_GRID_AFTER']);
        $this->assertSame('30', $result['values']['PUSH_REPEAT_DAYS']);
    }
}
