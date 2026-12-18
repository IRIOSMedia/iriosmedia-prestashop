<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Identity;
use PHPUnit\Framework\TestCase;

class IdentityTest extends TestCase
{
    public function testUidsWithTheSameNormalizationAsEveryIntegration(): void
    {
        $uids = Identity::uids(7, '  Ana@Example.COM ', '+34600111222');
        $this->assertSame([
            ['namespace' => 'CRM', 'uid' => '7'],
            ['namespace' => 'EMAIL_SHA_256', 'uid' => hash('sha256', 'ana@example.com')],
            ['namespace' => 'PHONE_SHA_256', 'uid' => hash('sha256', '+34600111222')],
        ], $uids);
    }

    public function testNothingThatIsNotAnEmailOrAnE164Phone(): void
    {
        $this->assertSame([], Identity::uids(null, 'no-at-sign', '600111222'));
    }

    public function testE164WithTheCountryOfTheAddress(): void
    {
        if (PHP_VERSION_ID < 80000) {
            $this->markTestSkipped('libphonenumber needs PHP 8: on PHP 7 only the international format is converted');
        }
        $this->assertSame('+34600111222', Identity::e164('600 11 12 22', 'ES'));
        $this->assertSame('+33612345678', Identity::e164('06 12 34 56 78', 'fr'));
        $this->assertNull(Identity::e164('123', 'ES'));
        $this->assertNull(Identity::e164('', 'ES'));
    }

    public function testE164InTheInternationalFormatOnEveryPhpVersion(): void
    {
        $this->assertSame('+34600111222', Identity::e164('+34 600 11 12 22', 'ES'));
        $this->assertSame('+34600111222', Identity::e164('0034 600 11 12 22', 'ES'));
        $this->assertNull(Identity::e164('+34 12', 'ES'));
    }

    public function testKeyedForTheSyncApiWithTheBrowserId(): void
    {
        $keyed = Identity::keyed(Identity::uids(7, 'a@b.c'), '3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b');
        $this->assertSame(['crm', 'email_sha256', 'browser_id'], array_keys($keyed));
        $this->assertArrayNotHasKey('browser_id', Identity::keyed([], 'not-a-uuid'));
    }

    public function testBrowserIdFromTheIrs1PCookie(): void
    {
        $this->assertSame('3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b', Identity::browserUid('fc:3F2B1C9E-8A7D-4E6F-9B0A-1C2D3E4F5A6B'));
        $this->assertNull(Identity::browserUid('3f2b1c9e-8a7d-4e6f-9b0a-1c2d3e4f5a6b'));
        $this->assertNull(Identity::browserUid('fc:<script>'));
        $this->assertNull(Identity::browserUid(null));
    }
}
