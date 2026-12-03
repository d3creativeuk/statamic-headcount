<?php

namespace D3Creative\Headcount\Tests\Unit;

use D3Creative\Headcount\View\Theme;
use PHPUnit\Framework\TestCase;

class ThemeTest extends TestCase
{
    private const VIEWS = [
        __DIR__ . '/../../resources/views/utilities/headcount.blade.php',
        __DIR__ . '/../../resources/views/widgets/headcount.blade.php',
    ];

    private const STYLESHEET = __DIR__ . '/../../resources/css/headcount.css';

    public function test_the_views_take_every_colour_from_the_theme(): void
    {
        foreach (self::VIEWS as $view) {
            $source = (string) file_get_contents($view);

            // A fixed colour would stay light in dark mode.
            $this->assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(|oklch\(/i', $source, basename(dirname($view)));
            $this->assertStringContainsString('data-headcount ', $source);

            preg_match_all('/var\(--headcount-([a-z0-9-]+)\)/', $source, $used);

            foreach (array_unique($used[1]) as $name) {
                $this->assertArrayHasKey($name, Theme::PALETTE + Theme::LIGHT, "--headcount-{$name} isn't in View\\Theme");
            }
        }
    }

    public function test_dark_mode_overrides_every_light_colour(): void
    {
        $css = (string) file_get_contents(self::STYLESHEET);

        $this->assertSame(1, preg_match('/\.dark \[data-headcount\] \{(.*?)\}/s', $css, $block));

        // Translucent, so it suits either mode as it is.
        $sameInBoth = ['divider'];

        foreach (array_diff(array_keys(Theme::LIGHT), $sameInBoth) as $name) {
            $this->assertMatchesRegularExpression("/--headcount-{$name}:[^;]+!important;/", $block[1], "No dark value for --headcount-{$name}");
        }
    }

    public function test_variables_are_inline_declarations(): void
    {
        $this->assertStringStartsWith('--headcount-humans:#456990; ', Theme::variables());
        $this->assertStringContainsString(' --headcount-card:#ffffff; ', Theme::variables());
    }
}
