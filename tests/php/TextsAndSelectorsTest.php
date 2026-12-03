<?php

namespace IriosMedia\PrestaShop\Tests;

use IriosMedia\PrestaShop\Selectors;
use IriosMedia\PrestaShop\Texts;
use PHPUnit\Framework\TestCase;

class TextsAndSelectorsTest extends TestCase
{
    public function testEveryTranslationHasEveryText(): void
    {
        foreach (Texts::TRANSLATIONS as $iso => $texts) {
            $this->assertSame(array_keys(Texts::EN), array_keys($texts), "Texts of $iso");
        }
    }

    public function testTheLanguageOfThePageOrEnglish(): void
    {
        $this->assertSame('Patrocinado', Texts::forLanguage('es')['sponsored']);
        $this->assertSame('Sponsorisé', Texts::forLanguage('FR')['sponsored']);
        $this->assertSame('Sponsored', Texts::forLanguage('ja')['sponsored']);
    }

    public function testAThemeChangesOnlyTheSelectorsItGives(): void
    {
        $merged = Selectors::merge(['sidebar' => ' .my-sidebar ', 'grid' => '', 'unknown' => 'x']);
        $this->assertSame('.my-sidebar', $merged['sidebar']);
        $this->assertSame(Selectors::DEFAULTS['grid'], $merged['grid']);
        $this->assertArrayNotHasKey('unknown', $merged);
    }

    public function testTheStorefrontJsKeepsTheSameDefaults(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2) . '/iriosmedia/views/js/irios.js');
        foreach (Selectors::DEFAULTS as $name => $default) {
            $this->assertStringContainsString('"' . $name . '", "' . $default . '"', str_replace("'", '"', $js), "Selector $name");
        }
    }
}
