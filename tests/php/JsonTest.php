<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Http\Json;
use PHPUnit\Framework\TestCase;

class JsonTest extends TestCase
{
    public function testAPageOfTheShopWithOrWithoutAPort(): void
    {
        $this->assertTrue(Json::sameShop('https://shop.example/cart', ['shop.example', 'shop.example']));
        $this->assertTrue(Json::sameShop('http://localhost:8090', ['localhost:8090', 'localhost:8090']));
        $this->assertTrue(Json::sameShop('https://Shop.Example', ['', 'shop.example']));
    }

    public function testAnotherSiteOrAnotherPortIsNot(): void
    {
        $this->assertFalse(Json::sameShop('https://evil.example', ['shop.example']));
        $this->assertFalse(Json::sameShop('https://shop.example.evil.example', ['shop.example']));
        $this->assertFalse(Json::sameShop('http://localhost:9999', ['localhost:8090']));
        $this->assertFalse(Json::sameShop('http://localhost:8090', ['localhost']));
        $this->assertFalse(Json::sameShop('', ['shop.example']));
        $this->assertFalse(Json::sameShop('null', ['shop.example']));
    }
}
