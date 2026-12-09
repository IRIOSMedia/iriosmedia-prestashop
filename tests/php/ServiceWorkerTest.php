<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Storefront;
use PHPUnit\Framework\TestCase;

class ServiceWorkerTest extends TestCase
{
    public function testTheServedFileExistsAndHandlesPushNotifications(): void
    {
        $file = dirname(__DIR__, 2) . '/iriosmedia/' . Storefront::SERVICE_WORKER_FILE;

        $this->assertFileExists($file);
        $code = (string) file_get_contents($file);
        $this->assertStringContainsString("addEventListener( 'push'", $code);
        $this->assertStringContainsString("addEventListener( 'notificationclick'", $code);
    }
}
