<?php

namespace Tests\Feature\Install;

use Tests\TestCase;

/**
 * N10 (colours, variant 1): the palette of the installer (ks_palette_css() in installer/kasmin-setup.php) keeps the contrast of
 * WCAG 2.2 AA – text 4.5:1, controls, frames, edges of hints and the focus ring 3:1 – and has the same values as the tokens of
 * the app (resources/css/app.css), so that the installer, the portal and the public forms look the same.
 */
class PaletteTest extends TestCase
{
    /** @var array<string, string> */
    private array $ks = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! defined('KASMIN_SETUP_FUNCTIONS_ONLY')) {
            define('KASMIN_SETUP_FUNCTIONS_ONLY', true);
        }
        require_once base_path('installer/kasmin-setup.php');
        preg_match_all('/--ks-([a-z-]+):(#[0-9a-f]{3,6})/', \ks_palette_css(), $m, PREG_SET_ORDER);
        foreach ($m as [, $name, $hex]) {
            $this->ks[$name] = $hex;
        }
    }

    public function test_the_pairs_of_the_installer_have_enough_contrast(): void
    {
        $pairs = [
            // [foreground, background, minimum]
            ['text', 'surface', 4.5], ['text', 'page', 4.5], ['muted', 'surface', 4.5], ['muted', 'page', 4.5],
            ['on-primary', 'primary', 4.5], ['on-primary', 'primary-hover', 4.5], ['link', 'surface', 4.5],
            ['primary', 'surface', 3.0], ['field', 'surface', 3.0], ['focus', 'surface', 3.0], ['focus', 'page', 3.0],
            ['primary-hover', 'primary', 1.5], ['text', 'step-current-bg', 4.5], ['on-primary', 'step-current', 4.5],
            ['step-done', 'surface', 3.0], ['primary', 'step-current-bg', 3.0],
        ];
        foreach (['success', 'info', 'warning', 'error'] as $kind) {
            $pairs[] = [$kind.'-text', $kind.'-bg', 4.5];
            $pairs[] = [$kind.'-edge', $kind.'-bg', 3.0];
        }
        foreach ($pairs as [$fg, $bg, $min]) {
            $ratio = $this->contrast($this->ks[$fg], $this->ks[$bg]);
            $this->assertGreaterThanOrEqual($min, round($ratio, 2), "{$fg} on {$bg}: ".round($ratio, 2).':1');
        }
    }

    public function test_the_installer_and_the_app_use_the_same_values(): void
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));
        $same = [
            'kasmin-600' => 'primary', 'kasmin-700' => 'primary-hover', 'kasmin-page' => 'page', 'kasmin-line' => 'line',
            'kasmin-field' => 'field', 'kasmin-text' => 'text', 'kasmin-muted' => 'muted', 'kasmin-link' => 'link',
            'kasmin-focus' => 'focus',
        ];
        foreach (['success', 'info', 'warning', 'error'] as $kind) {
            foreach (['bg', 'text', 'edge'] as $part) {
                $same["notice-{$kind}-{$part}"] = "{$kind}-{$part}";
            }
        }
        foreach ($same as $token => $ks) {
            $this->assertMatchesRegularExpression('/--color-'.preg_quote($token, '/').':\s*'.preg_quote($this->ks[$ks], '/').';/', $css, $token);
        }
    }

    private function contrast(string $a, string $b): float
    {
        [$la, $lb] = [$this->luminance($a), $this->luminance($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $channel = static function (string $part): float {
            $c = hexdec($part) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(substr($hex, 0, 2)) + 0.7152 * $channel(substr($hex, 2, 2)) + 0.0722 * $channel(substr($hex, 4, 2));
    }
}
