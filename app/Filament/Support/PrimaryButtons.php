<?php

namespace App\Filament\Support;

use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;

/**
 * N10 (colours, variant 1): the filled buttons in the primary colour are the dark Kasmin green 600 (#187f22) with white text
 * (5.1:1) and get clearly darker on hover – 700 (#0e5216, 9.4:1; 1.8:1 against 600), in the light and in the dark mode.
 * Filament picks the shades by itself and prefers dark text as soon as a dark shade of the palette reaches 4.5:1: with the
 * Kasmin palette it took the light green 400 with dark text and the even lighter 300 on hover. Every other colour (and the
 * outlined buttons) keeps Filament's choice. Bound in AppServiceProvider (ButtonComponent::make() resolves from the container).
 */
class PrimaryButtons extends ButtonComponent
{
    /**
     * @param  array<int, string>  $color
     * @return array<string, int>
     */
    public function getColorMap(array $color): array
    {
        if ($this->isOutlined || $color !== FilamentColor::getColor('primary')) {
            return parent::getColorMap($color);
        }

        // 0: white text (Filament's class fi-text-color-0).
        return [
            'bg' => 600, 'hover:bg' => 700, 'dark:bg' => 600, 'dark:hover:bg' => 700,
            'text' => 0, 'hover:text' => 0, 'dark:text' => 0, 'dark:hover:text' => 0,
        ];
    }
}
